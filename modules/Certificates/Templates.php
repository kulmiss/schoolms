<?php

declare(strict_types=1);

namespace Modules\Certificates;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Certificates\Models\CertificateTemplate;

/**
 * The school's templates. Four ready ones are made the first time they are needed (like the
 * built-in grading scales); the school may change or delete them and add its own.
 */
final class Templates
{
    public const MAX_SIGNERS = 3;

    /**
     * @return array<string, array{kind: string, name: string, title: string, body: string, signers: list<string>}>
     */
    public static function builtIn(): array
    {
        return [
            'achievement' => [
                'kind' => 'certificate', 'name' => (string) __('Certificate of achievement'), 'title' => (string) __('Certificate of Achievement'),
                'body' => (string) __('of {class}, for excellent work in the {year} school year.'),
                'signers' => [(string) __('Class teacher'), (string) __('Principal')],
            ],
            'participation' => [
                'kind' => 'certificate', 'name' => (string) __('Certificate of participation'), 'title' => (string) __('Certificate of Participation'),
                'body' => (string) __('of {class}, for taking part in the school activities of {year}.'),
                'signers' => [(string) __('Principal')],
            ],
            'study' => [
                'kind' => 'letter', 'name' => (string) __('Study letter'), 'title' => (string) __('To whom it may concern'),
                'body' => (string) __("This is to confirm that {student_name} (student number {student_number}), born on {date_of_birth}, is a student of {school_name}. {He_She} is in {section} in the {year} school year.\n\nThis letter is given at the request of {his_her} family."),
                'signers' => [(string) __('Principal')],
            ],
            'leaving' => [
                'kind' => 'letter', 'name' => (string) __('Leaving letter'), 'title' => (string) __('Leaving letter'),
                'body' => (string) __("This is to confirm that {student_name} (student number {student_number}), born on {date_of_birth}, studied at {school_name} from {admitted_on} to {left_on}. {His_Her} last class was {section}.\n\nWe thank {him_her} and wish {him_her} every success."),
                'signers' => [(string) __('Principal')],
            ],
        ];
    }

    /**
     * Every template, after making the ready ones once (never again after a school deletes one).
     *
     * @return Collection<int, CertificateTemplate>
     */
    public function all(): Collection
    {
        if (! CertificateTemplate::query()->withTrashed()->whereNotNull('built_in')->exists()) {
            try {
                DB::transaction(function (): void {
                    foreach (self::builtIn() as $key => $template) {
                        CertificateTemplate::query()->create($template + ['built_in' => $key, 'paper' => 'A4']);
                    }
                });
            } catch (UniqueConstraintViolationException) {
                // Someone else's first visit made them at the same moment.
            }
        }

        return CertificateTemplate::query()->orderBy('kind')->orderBy('name')->get();
    }

    /**
     * @param  array{kind: string, name: string, title: string, body: string, signers: list<string>, paper: string}  $data
     */
    public function save(?CertificateTemplate $template, array $data): CertificateTemplate
    {
        $unknown = array_merge(Placeholders::unknown($data['title']), Placeholders::unknown($data['body']));

        if ($unknown !== []) {
            throw ValidationException::withMessages(['body' => __('Unknown placeholder: :names. Use the buttons to add one.', [
                'names' => implode(', ', array_map(fn (string $k): string => '{'.$k.'}', array_values(array_unique($unknown)))),
            ])]);
        }

        $values = ['name' => trim($data['name']), 'title' => trim($data['title']), 'body' => trim(str_replace("\r\n", "\n", $data['body'])),
            'signers' => array_values(array_filter(array_map('trim', $data['signers']), fn (string $s): bool => $s !== '')),
            'paper' => $data['paper']];

        if ($template === null) {
            return CertificateTemplate::query()->create($values + ['kind' => $data['kind']]);
        }

        $template->update($values);

        return $template;
    }
}
