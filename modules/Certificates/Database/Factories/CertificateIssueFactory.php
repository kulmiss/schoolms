<?php

declare(strict_types=1);

namespace Modules\Certificates\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Certificates\Models\CertificateIssue;
use Modules\Students\Models\Student;

/**
 * @extends Factory<CertificateIssue>
 */
class CertificateIssueFactory extends Factory
{
    protected $model = CertificateIssue::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['student_id' => Student::factory(), 'number' => 'LET-2027-'.str_pad((string) fake()->unique()->numberBetween(1, 9999), 4, '0', STR_PAD_LEFT),
            'kind' => 'letter', 'title' => 'Study letter', 'body' => 'Text', 'signers' => ['Principal'], 'paper' => 'A4', 'issued_on' => '2027-01-10'];
    }
}
