<?php

namespace App\Services\Import\Clubs;

use App\Enums\DataImportFailure;
use App\Exceptions\ImportFileException;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use Throwable;

/**
 * Turns a stored club file into rows of trimmed text, keyed by line number.
 */
class ClubSheetReader
{
    public const MAX_ROWS = 5000;

    private const DISK = 'local';

    private const DELIMITERS = [',', ';', "\t"];

    /**
     * @return array{rows: array<int, array<string, string>>, ignored: list<string>, csv: bool}
     *
     * @throws ImportFileException
     */
    public function read(string $path): array
    {
        $csv = ! str_ends_with(strtolower($path), '.xlsx');
        $import = $csv ? new ClubSheetImport($this->delimiter($path)) : new ClubWorkbookImport;

        try {
            $sheet = Excel::toArray($import, $path, self::DISK, $csv ? ExcelType::CSV : ExcelType::XLSX)[0] ?? [];
        } catch (Throwable $exception) {
            report($exception);

            throw new ImportFileException(DataImportFailure::UnreadableFile, previous: $exception);
        } finally {
            // The binder is global; a failed read must not leave it behind in a queue worker.
            Cell::setValueBinder(new DefaultValueBinder);
        }

        if ($import->overflowed) {
            $this->tooManyRows();
        }

        if ($sheet === []) {
            throw new ImportFileException(DataImportFailure::EmptyFile);
        }

        // Columns without a heading are numbered by the reader.
        $headings = array_values(array_filter(array_keys($sheet[0]), is_string(...)));
        $missing = array_diff(ClubSheetColumns::REQUIRED, $headings);

        if ($missing !== []) {
            throw new ImportFileException(DataImportFailure::MissingColumns, ['columns' => implode(', ', $missing)]);
        }

        $rows = [];

        foreach ($sheet as $index => $cells) {
            $row = [];

            foreach (ClubSheetColumns::COLUMNS as $column) {
                $row[$column] = $this->text($cells[$column] ?? null);
            }

            if (implode('', $row) !== '') {
                // Line 1 holds the headings.
                $rows[$index + 2] = $row;
            }
        }

        if ($rows === []) {
            throw new ImportFileException(DataImportFailure::EmptyFile);
        }

        if (count($rows) > self::MAX_ROWS) {
            $this->tooManyRows();
        }

        return [
            'rows' => $rows,
            'ignored' => array_values(array_diff($headings, ClubSheetColumns::COLUMNS, ClubSheetColumns::READ_ONLY)),
            'csv' => $csv,
        ];
    }

    /**
     * Excel writes a comma or a semicolon depending on the computer's language.
     * The heading line holds no free text, so counting it is reliable.
     */
    private function delimiter(string $path): string
    {
        $head = substr((string) Storage::disk(self::DISK)->get($path), 0, 65536);

        $head = match (substr($head, 0, 2)) {
            "\xFF\xFE" => mb_convert_encoding(substr($head, 2), 'UTF-8', 'UTF-16LE'),
            "\xFE\xFF" => mb_convert_encoding(substr($head, 2), 'UTF-8', 'UTF-16BE'),
            default => $head,
        };

        foreach (preg_split('/\r\n|\r|\n/', $head) ?: [] as $line) {
            if (trim($line) === '' || stripos($line, 'sep=') !== false) {
                continue;
            }

            $counts = [];

            foreach (self::DELIMITERS as $delimiter) {
                $counts[$delimiter] = substr_count($line, $delimiter);
            }

            arsort($counts);

            return (string) array_key_first($counts);
        }

        return self::DELIMITERS[0];
    }

    private function text(mixed $value): string
    {
        // A number typed into a spreadsheet arrives as a float; keep it readable.
        if (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
            return number_format($value, 0, '.', '');
        }

        return trim((string) $value);
    }

    private function tooManyRows(): never
    {
        throw new ImportFileException(DataImportFailure::TooManyRows, ['max' => self::MAX_ROWS]);
    }
}
