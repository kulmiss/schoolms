<?php

declare(strict_types=1);

namespace App\Imports;

use DateInterval;
use DateTimeInterface;
use Illuminate\Validation\ValidationException;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;

/**
 * Reads the first sheet of an .xlsx file, or a .csv file (comma or semicolon), into rows of text.
 * Stops early when a file has more rows than allowed.
 */
final class SpreadsheetReader
{
    /**
     * @return list<list<string>> rows of cell texts (the header row first)
     */
    public function read(string $path, string $extension, int $maxRows): array
    {
        $extension = strtolower($extension);

        if (! in_array($extension, ['xlsx', 'csv', 'txt'], true)) {
            throw ValidationException::withMessages(['file' => __('Use an Excel (.xlsx) or CSV file.')]);
        }

        try {
            $reader = $extension === 'xlsx' ? new XlsxReader : new CsvReader($this->csvOptions($path));
            $reader->open($path);
        } catch (Throwable) {
            throw ValidationException::withMessages(['file' => __('This file cannot be read. Save it again as .xlsx or .csv and try once more.')]);
        }

        $rows = [];

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $cells = array_map($this->text(...), $row->toArray());

                    // Fully empty lines are ignored.
                    if (implode('', $cells) === '') {
                        continue;
                    }

                    $rows[] = $cells;

                    // Header + the most rows allowed + one more (to say "too many").
                    if (count($rows) > $maxRows + 1) {
                        throw ValidationException::withMessages(['file' => __('The file has more than :max rows. Split it into smaller files.', ['max' => (string) $maxRows])]);
                    }
                }

                break; // Only the first sheet.
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable) {
            throw ValidationException::withMessages(['file' => __('This file cannot be read. Save it again as .xlsx or .csv and try once more.')]);
        } finally {
            $reader->close();
        }

        return $rows;
    }

    /** Excel sometimes saves CSV with semicolons; old Excel saves in Windows-1252 instead of UTF-8. */
    private function csvOptions(string $path): CsvOptions
    {
        $options = new CsvOptions;
        $start = (string) file_get_contents($path, false, null, 0, 4096);
        $firstLine = strtok($start, "\n") ?: '';
        $options->FIELD_DELIMITER = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        if (! mb_check_encoding($start, 'UTF-8')) {
            $options->ENCODING = 'Windows-1252';
        }

        return $options;
    }

    private function text(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            $value instanceof DateInterval => '',
            is_bool($value) => $value ? '1' : '0',
            // Whole numbers typed in Excel (for example phone numbers) without ".0".
            is_float($value) && floor($value) === $value && abs($value) < 1e15 => (string) (int) $value,
            is_scalar($value) => trim(str_replace("\u{FEFF}", '', (string) $value)),
            default => '',
        };
    }
}
