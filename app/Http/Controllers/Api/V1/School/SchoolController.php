<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\School;

use App\Http\Controllers\Controller;
use App\Models\School;
use App\Money\MoneyInUse;
use App\Schools\SchoolRules;
use App\Settings\SchoolSettings;
use App\Tenancy\CurrentSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * School basics + settings. Also used by the setup wizard.
 */
final class SchoolController extends Controller
{
    public function __construct(
        private readonly CurrentSchool $context,
        private readonly SchoolSettings $settings,
    ) {}

    public function show(): JsonResponse
    {
        return response()->json($this->present($this->school()));
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(SchoolRules::basics(partial: true));
        $school = $this->school();

        // Every amount is stored in the school's one currency: it is fixed once money is recorded.
        if (isset($data['currency']) && $data['currency'] !== $school->currency && app(MoneyInUse::class)->inUse($school)) {
            throw ValidationException::withMessages(['currency' => __('The currency cannot change after fees or payments are recorded.')]);
        }

        if (array_key_exists('weekend_days', $data)) {
            $days = array_map(intval(...), (array) $data['weekend_days']);
            sort($days);
            $data['weekend_days'] = array_values(array_unique($days));
        }

        $school->fill($data)->save();

        return response()->json($this->present($school));
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $request->validate(['settings' => ['required', 'array']]);
        $values = (array) $request->input('settings');

        foreach (array_keys($values) as $key) {
            if (! in_array($key, SchoolSettings::keys(), true)) {
                abort(422, __('Unknown setting: :key', ['key' => (string) $key]));
            }
        }

        $this->settings->update($values);

        return response()->json($this->present($this->school()));
    }

    public function completeSetup(): JsonResponse
    {
        $school = $this->school();

        if ($this->settings->get('school.levels') === []) {
            abort(422, __('Choose at least one level (for example primary).'));
        }

        $school->forceFill(['setup_completed_at' => $school->setup_completed_at ?? now()])->save();

        return response()->json($this->present($school));
    }

    private function school(): School
    {
        return $this->context->get() ?? abort(403, __('Please choose a school first.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(School $school): array
    {
        return [
            'id' => $school->ulid,
            'name' => $school->name,
            'code' => $school->code,
            'country' => $school->country,
            'currency' => $school->currency,
            'timezone' => $school->timezone,
            'locale' => $school->locale,
            'calendar' => $school->calendar,
            'date_format' => $school->date_format,
            'week_start' => $school->week_start,
            'weekend_days' => $school->weekend_days ?? [],
            'status' => $school->status,
            'setup_completed' => $school->setup_completed_at !== null,
            'brand_color' => $school->brand_color,
            'logo' => $school->logo_file_id !== null,
            'settings' => $this->settings->all(),
        ];
    }
}
