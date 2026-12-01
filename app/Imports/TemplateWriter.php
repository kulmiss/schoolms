<?php

declare(strict_types=1);

namespace App\Imports;

use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * Empty template files: the header row only (so nothing is imported by mistake),
 * plus a "Help" sheet in Excel that explains every column with an example.
 */
final class TemplateWriter
{
    /**
     * @param  list<ImportColumn>  $columns
     * @return string the file's path (a temporary file)
     */
    public function write(array $columns, string $format): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'tpl');
        $headers = array_map(fn (ImportColumn $c): string => $c->key, $columns);

        if ($format === 'csv') {
            $writer = new CsvWriter;
            $writer->openToFile($path);
            $writer->addRow(Row::fromValues($headers));
            $writer->close();

            return $path;
        }

        $bold = (new Style)->setFontBold();
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $writer->getCurrentSheet()->setName((string) __('Data'));
        $writer->addRow(Row::fromValues($headers, $bold));

        $help = $writer->addNewSheetAndMakeItCurrent();
        $help->setName((string) __('Help'));
        $writer->addRow(Row::fromValues([(string) __('Column'), (string) __('Needed'), (string) __('Example'), (string) __('What to write')], $bold));

        foreach ($columns as $column) {
            $writer->addRow(Row::fromValues([
                $column->key,
                $column->required ? (string) __('Yes') : '',
                $column->example,
                $column->help === null ? (string) __($column->label) : (string) __($column->help),
            ]));
        }

        $writer->close();

        return $path;
    }
}
