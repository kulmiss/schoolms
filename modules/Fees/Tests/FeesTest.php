<?php

declare(strict_types=1);

namespace Modules\Fees\Tests;

use App\Access\DefaultRoles;
use App\Features\Features;
use App\Features\SwitchScope;
use App\Models\School;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Academic\Models\AcademicYear;
use Modules\Academic\Models\Section;
use Modules\Fees\Models\StudentCharge;
use Modules\Students\Models\Enrollment;
use Modules\Students\Models\Student;
use Tests\TestCase;

final class FeesTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $owner;

    private string $year;

    private string $grade1;

    private string $grade1A;

    private string $grade2;

    private string $grade2A;

    private string $tuition;

    /** @var array<string, string> first name => id */
    private array $students = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-10-20 10:00:00', 'Africa/Nairobi'));
        $this->school = $this->makeSchool(['timezone' => 'Africa/Nairobi', 'currency' => 'KES']);
        $this->owner = $this->withRole($this->school, DefaultRoles::OWNER);
        $this->actingAs($this->owner)->fromApp();

        $this->year = (string) $this->postJson('/api/v1/academic/years', ['name' => '2026/2027', 'starts_on' => '2026-09-01', 'ends_on' => '2027-07-31'])
            ->assertCreated()->json('id');
        foreach (['Grade 1' => 'grade1', 'Grade 2' => 'grade2'] as $name => $field) {
            $class = $this->postJson('/api/v1/academic/classes', ['name' => $name, 'level' => 'primary'])->assertCreated()->json();
            $this->{$field} = (string) $class['id'];
            $this->{$field.'A'} = (string) $class['sections'][0]['id'];
        }

        foreach (['Amina', 'Brian'] as $name) {
            $this->students[$name] = $this->admit($name, '2026-09-01');
        }

        $this->tuition = (string) $this->postJson('/api/v1/fees/types', ['name' => 'Tuition', 'code' => 'tui'])->assertCreated()->json('id');
    }

    private function admit(string $name, string $on, ?string $section = null): string
    {
        return (string) $this->postJson('/api/v1/students', [
            'first_name' => $name, 'last_name' => 'Otieno', 'gender' => 'female', 'date_of_birth' => '2019-03-02',
            'admitted_on' => $on, 'section' => $section ?? $this->grade1A,
        ])->assertCreated()->json('id');
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3?: string|null}>  $lines  name, amount, due, id
     */
    private function plan(array $lines, ?string $class = null, ?string $type = null): TestResponse
    {
        return $this->putJson('/api/v1/fees/plans', ['year' => $this->year, 'class' => $class ?? $this->grade1, 'type' => $type ?? $this->tuition,
            'instalments' => array_map(fn (array $l): array => ['id' => $l[3] ?? null, 'name' => $l[0], 'amount' => $l[1], 'due_on' => $l[2]], $lines)]);
    }

    private function terms(): TestResponse
    {
        return $this->plan([['Term 1', '15000', '2026-09-05'], ['Term 2', '15000.50', '2027-01-05'], ['Term 3', '14999.5', '2027-04-20']]);
    }

    /**
     * @return array<string, array<string, mixed>> description => charge
     */
    private function account(string $name): array
    {
        return collect($this->getJson('/api/v1/fees/students/'.$this->students[$name])->assertOk()->json('charges'))->keyBy('description')->all();
    }

    private function charge(string $name, string $description): StudentCharge
    {
        return $this->inSchool($this->school, fn () => StudentCharge::query()
            ->where('student_id', Student::query()->where('ulid', $this->students[$name])->value('id'))->where('description', $description)->sole());
    }

    public function test_students_are_found_with_what_they_owe(): void
    {
        $this->terms()->assertOk();
        $this->assertSame([['name' => 'Amina Otieno', 'balance' => '45000.00']], array_map(fn (array $s): array => ['name' => $s['name'], 'balance' => $s['balance']],
            $this->getJson('/api/v1/fees/students?q=ami')->assertOk()->json('data')));
        $this->assertSame([], $this->getJson('/api/v1/fees/students?q=a')->json('data'));
    }

    public function test_fee_types_have_unique_codes_in_capitals(): void
    {
        $this->getJson('/api/v1/fees/setup')->assertOk()->assertJsonPath('types.0.code', 'TUI')->assertJsonPath('currency', 'KES');
        $this->postJson('/api/v1/fees/types', ['name' => 'Tuition again', 'code' => 'TUI'])->assertJsonValidationErrors('code');
        $this->postJson('/api/v1/fees/types', ['name' => 'Bus', 'code' => 'bus fee'])->assertJsonValidationErrors('code');
        $bus = $this->postJson('/api/v1/fees/types', ['name' => 'Bus', 'code' => 'bus'])->assertCreated()->json('id');
        $this->putJson("/api/v1/fees/types/$bus", ['name' => 'Transport', 'code' => 'BUS'])->assertOk()->assertJsonPath('name', 'Transport');

        $this->terms()->assertOk();
        $this->deleteJson("/api/v1/fees/types/$this->tuition")->assertJsonValidationErrors('type');
        $this->deleteJson("/api/v1/fees/types/$bus")->assertNoContent();
    }

    public function test_a_plan_charges_the_class_exactly(): void
    {
        $saved = $this->terms()->assertOk()->assertJsonPath('added', 6);
        $plan = $saved->json('plans.0');
        $this->assertSame(['15000.00', '15000.50', '14999.50'], array_column($plan['instalments'], 'amount'));
        $this->assertSame('45000.00', $plan['total']);

        $this->inSchool($this->school, fn () => $this->assertSame(
            [1500000, 1500050, 1499950, 1500000, 1500050, 1499950],
            StudentCharge::query()->orderBy('student_id')->orderBy('due_on')->pluck('amount')->all()));

        // Today is 2026-10-20: Term 1 is overdue.
        $account = $this->getJson('/api/v1/fees/students/'.$this->students['Amina'])->assertOk()
            ->assertJsonPath('totals', ['charged' => '45000.00', 'discount' => '0.00', 'paid' => '0.00', 'balance' => '45000.00', 'overdue' => '15000.00']);
        $this->assertSame([true, false, false], array_column($account->json('charges'), 'overdue'));

        // Saving the same plan again adds nothing.
        $lines = array_map(fn (array $i): array => [$i['name'], $i['amount'], $i['due_on'], $i['id']], $plan['instalments']);
        $this->plan($lines)->assertOk()->assertJsonPath('added', 0)->assertJsonPath('kept', 0);
        $this->postJson('/api/v1/fees/charge-year', ['year' => $this->year])->assertOk()->assertJsonPath('added', 0);
    }

    public function test_a_student_who_joins_mid_year_owes_only_what_is_still_to_come(): void
    {
        $this->terms()->assertOk();
        $this->travelTo(CarbonImmutable::parse('2027-01-06 09:00:00', 'Africa/Nairobi'));
        $this->students['Chebet'] = $this->admit('Chebet', '2027-01-06');

        $this->assertSame(['Tuition · Term 3'], array_keys($this->account('Chebet')));
    }

    public function test_changing_a_plan_updates_what_students_owe(): void
    {
        $plan = $this->terms()->json('plans.0.instalments');
        [$t1, $t2, $t3] = array_column($plan, 'id');

        // Amina's Term 3 date was moved by hand; Brian already paid part of Term 2.
        $this->patchJson('/api/v1/fees/charges/'.$this->charge('Amina', 'Tuition · Term 3')->ulid, ['due_on' => '2027-05-30'])->assertOk();
        $this->inSchool($this->school, fn () => $this->charge('Brian', 'Tuition · Term 2')->update(['paid' => 100]));

        $saved = $this->plan([['Term 1', '15000', '2026-09-05', $t1], ['Second term', '16000', '2027-01-05', $t2], ['Term 3', '14999.5', '2027-04-22', $t3]])
            ->assertOk()->assertJsonPath('kept', 1)->assertJsonPath('added', 0);
        $this->assertSame('16000.00', $saved->json('plans.0.instalments.1.amount'));

        $amina = $this->account('Amina');
        $this->assertSame(['16000.00', '2027-05-30', true], [$amina['Tuition · Second term']['amount'], $amina['Tuition · Term 3']['due_on'],
            $amina['Tuition · Term 3']['moved']]);
        $brian = $this->account('Brian');
        // Something was paid: the amount stays; the date still follows the plan.
        $this->assertSame(['15000.50', '2027-04-22'], [$brian['Tuition · Term 2']['amount'], $brian['Tuition · Term 3']['due_on']]);

        // Term 2 cannot go while Brian has paid part of it; Term 1 can (its charges are cancelled).
        $this->plan([['Term 1', '15000', '2026-09-05', $t1], ['Term 3', '14999.5', '2027-04-22', $t3]])->assertJsonValidationErrors('instalments');
        $this->plan([['Second term', '16000', '2027-01-05', $t2], ['Term 3', '14999.5', '2027-04-22', $t3]])->assertOk();
        $this->assertSame('Removed from the fee plan', $this->account('Amina')['Tuition · Term 1']['cancelled']['reason']);
        $this->getJson('/api/v1/fees/students/'.$this->students['Amina'])->assertJsonPath('totals.charged', '30999.50');

        // A plan changed by someone else meanwhile.
        $this->plan([['Gone', '1', '2026-09-05', $t1]])->assertJsonValidationErrors('instalments');
    }

    public function test_moving_class_does_not_charge_the_same_fee_twice(): void
    {
        $this->terms()->assertOk();
        $this->plan([['Term 1', '20000', '2026-09-05'], ['Term 2', '20000', '2027-01-05'], ['Term 3', '20000', '2027-04-20'], ['Trip', '500', '2027-03-01']],
            $this->grade2)->assertOk();
        $this->postJson("/api/v1/students/{$this->students['Brian']}/enrollments", ['section' => $this->grade2A, 'year' => $this->year,
            'starts_on' => '2026-11-01'])->assertSuccessful();

        // In due-date order: the Grade 2 trip (March) is new; the terms are not charged twice.
        $this->assertSame(['Tuition · Term 1', 'Tuition · Term 2', 'Tuition · Trip', 'Tuition · Term 3'], array_keys($this->account('Brian')));
        $this->assertSame('15000.50', $this->account('Brian')['Tuition · Term 2']['amount']);
    }

    public function test_charges_by_hand_moved_and_cancelled(): void
    {
        $bus = $this->postJson('/api/v1/fees/types', ['name' => 'Trip', 'code' => 'TRIP'])->json('id');
        $url = '/api/v1/fees/students/'.$this->students['Amina'].'/charges';
        $this->postJson($url, ['year' => $this->year, 'type' => $bus, 'description' => 'Museum trip', 'amount' => '0', 'due_on' => '2026-11-01'])
            ->assertJsonValidationErrors('amount');
        $this->postJson($url, ['year' => $this->year, 'type' => $bus, 'description' => 'Museum trip', 'amount' => '12.345', 'due_on' => '2026-11-01'])
            ->assertJsonValidationErrors('amount');
        $this->postJson($url, ['year' => $this->year, 'type' => $bus, 'description' => 'Museum trip', 'amount' => '750', 'due_on' => '2026-11-01'])
            ->assertOk()->assertJsonPath('charges.0.by_hand', true)->assertJsonPath('totals.balance', '750.00');

        $charge = $this->charge('Amina', 'Museum trip');
        $this->postJson("/api/v1/fees/charges/$charge->ulid/cancel", ['reason' => ''])->assertJsonValidationErrors('reason');
        $this->inSchool($this->school, fn () => $charge->update(['paid' => 1]));
        $this->postJson("/api/v1/fees/charges/$charge->ulid/cancel", ['reason' => 'Trip off'])->assertJsonValidationErrors('reason');
        $this->inSchool($this->school, fn () => $charge->update(['paid' => 0]));
        $this->postJson("/api/v1/fees/charges/$charge->ulid/cancel", ['reason' => 'Trip off'])->assertOk()->assertJsonPath('totals.balance', '0.00');
        $this->patchJson("/api/v1/fees/charges/$charge->ulid", ['due_on' => '2026-12-01'])->assertJsonValidationErrors('charge');
        $this->postJson("/api/v1/fees/charges/$charge->ulid/cancel", ['reason' => 'Again'])->assertJsonValidationErrors('charge');
    }

    public function test_amounts_and_dates_are_checked(): void
    {
        $this->plan([['Term 1', '15000.555', '2026-09-05']])->assertJsonValidationErrors('instalments.0.amount');
        $this->plan([['Term 1', '-5', '2026-09-05']])->assertJsonValidationErrors('instalments.0.amount');
        $this->plan([['Term 1', '0', '2026-09-05']])->assertJsonValidationErrors('amount');
        $this->plan([['Term 1', '100', '2027-08-01']])->assertJsonValidationErrors('instalments.0.due_on');
        $this->plan([['Early', '100', '2026-03-02']])->assertOk();
        $this->plan([['Too early', '100', '2026-03-01']])->assertJsonValidationErrors('instalments.0.due_on');
        $this->plan(array_fill(0, 25, ['T', '1', '2026-09-05']))->assertJsonValidationErrors('instalments');
        // An empty list removes the plan.
        $this->plan([])->assertOk()->assertJsonPath('plans', []);
    }

    public function test_the_currency_is_fixed_once_fees_exist(): void
    {
        $this->patchJson('/api/v1/school', ['currency' => 'USD'])->assertOk();
        $this->patchJson('/api/v1/school', ['currency' => 'KES'])->assertOk();
        $this->terms()->assertOk();
        $this->patchJson('/api/v1/school', ['currency' => 'USD'])
            ->assertJsonPath('errors.currency.0', 'The currency cannot change after fees or payments are recorded.');
        $this->patchJson('/api/v1/school', ['currency' => 'KES', 'name' => 'Same currency is fine'])->assertOk();
    }

    public function test_an_archived_year_cannot_change_and_new_years_are_charged_on_request(): void
    {
        $this->terms()->assertOk();
        $next = (string) $this->postJson('/api/v1/academic/years', ['name' => '2027/2028', 'starts_on' => '2027-09-01', 'ends_on' => '2028-07-31'])->json('id');
        $nextYear = $this->inSchool($this->school, fn () => AcademicYear::query()->where('ulid', $next)->firstOrFail());
        $this->putJson('/api/v1/fees/plans', ['year' => $next, 'class' => $this->grade2, 'type' => $this->tuition,
            'instalments' => [['id' => null, 'name' => 'Term 1', 'amount' => '20000', 'due_on' => '2027-09-05']]])->assertOk()->assertJsonPath('added', 0);

        // Moving up puts students in the new year in bulk (no events): the office brings charges up to date.
        $this->inSchool($this->school, function () use ($nextYear): void {
            $section = Section::query()->where('ulid', $this->grade2A)->firstOrFail();
            foreach (Student::query()->get() as $student) {
                Enrollment::query()->insert(['school_id' => $this->school->id, 'student_id' => $student->id, 'academic_year_id' => $nextYear->id,
                    'section_id' => $section->id, 'branch_id' => $section->branch_id, 'starts_on' => '2027-09-01', 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        $this->postJson('/api/v1/fees/charge-year', ['year' => $next])->assertOk()->assertJsonPath('added', 2);

        $this->postJson("/api/v1/academic/years/$this->year/archive")->assertStatus(409);
        $this->postJson("/api/v1/academic/years/$next/current")->assertOk();
        $this->postJson("/api/v1/academic/years/$this->year/archive")->assertOk();
        $this->terms()->assertJsonValidationErrors('year');
        $this->patchJson('/api/v1/fees/charges/'.$this->charge('Amina', 'Tuition · Term 3')->ulid, ['due_on' => '2027-05-30'])->assertJsonValidationErrors('year');
    }

    public function test_no_fees_when_the_module_is_off(): void
    {
        $this->terms()->assertOk();
        app(Features::class)->set(SwitchScope::School, $this->school->id, 'fees', false);
        $this->app->forgetScopedInstances();
        $this->students['Dawit'] = $this->admit('Dawit', '2026-10-20');

        $this->inSchool($this->school, fn () => $this->assertSame(0, StudentCharge::query()
            ->where('student_id', Student::query()->where('ulid', $this->students['Dawit'])->value('id'))->count()));
        $this->getJson('/api/v1/fees/setup')->assertForbidden();
    }

    public function test_rights_and_schools_stay_apart(): void
    {
        $this->terms()->assertOk();
        $accountant = $this->withRole($this->school, DefaultRoles::ACCOUNTANT);
        $this->actingAs($accountant)->getJson('/api/v1/fees/students/'.$this->students['Amina'])->assertOk();
        $this->actingAs($accountant)->postJson('/api/v1/fees/types', ['name' => 'Lunch', 'code' => 'LUN'])->assertCreated();

        $vice = $this->withRole($this->school, DefaultRoles::VICE_PRINCIPAL);
        $this->actingAs($vice)->getJson('/api/v1/fees/setup')->assertOk();
        $this->actingAs($vice)->postJson('/api/v1/fees/types', ['name' => 'Lunch 2', 'code' => 'LU2'])->assertForbidden();

        $teacher = $this->withRole($this->school, DefaultRoles::TEACHER);
        $this->actingAs($teacher)->getJson('/api/v1/fees/setup')->assertForbidden();

        $stranger = $this->withRole($this->makeSchool(), DefaultRoles::OWNER);
        $this->actingAs($stranger)->getJson('/api/v1/fees/students/'.$this->students['Amina'])->assertNotFound();
        $charge = $this->charge('Amina', 'Tuition · Term 1');
        $this->actingAs($stranger)->postJson("/api/v1/fees/charges/$charge->ulid/cancel", ['reason' => 'x'])->assertNotFound();
        $this->actingAs($stranger)->putJson('/api/v1/fees/plans', ['year' => $this->year, 'class' => $this->grade1, 'type' => $this->tuition,
            'instalments' => []])->assertJsonValidationErrors('year');
    }
}
