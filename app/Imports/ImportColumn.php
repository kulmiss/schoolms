<?php

declare(strict_types=1);

namespace App\Imports;

/** One column of an import file. */
final readonly class ImportColumn
{
    /**
     * @param  string  $key  name in the file header, for example "first_name"
     * @param  string  $label  text key shown to people
     * @param  string  $example  an example value for the template help
     * @param  string|null  $help  text key that explains the column
     */
    public function __construct(
        public string $key,
        public string $label,
        public bool $required = false,
        public string $example = '',
        public ?string $help = null,
    ) {}
}
