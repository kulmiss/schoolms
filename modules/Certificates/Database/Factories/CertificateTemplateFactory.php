<?php

declare(strict_types=1);

namespace Modules\Certificates\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Certificates\Models\CertificateTemplate;

/**
 * @extends Factory<CertificateTemplate>
 */
class CertificateTemplateFactory extends Factory
{
    protected $model = CertificateTemplate::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['kind' => 'letter', 'name' => 'Study letter', 'title' => 'Study letter',
            'body' => '{student_name} is a student of {school_name}.', 'signers' => ['Principal'], 'paper' => 'A4'];
    }
}
