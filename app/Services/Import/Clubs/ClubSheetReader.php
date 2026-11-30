<?php

namespace App\Services\Import\Clubs;

use App\Enums\DataImportFailure;
use App\Exceptions\ImportFileException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Turns a stored club file into rows of trimmed text, keyed by line number.
 *
 * Formulas are never calculated here: a workbook already holds the result the
 * spreadsheet program saved, and recalculating would silently turn functions
 * this library does not know into zero. Cells without a usable result are
 * reported as broken.
 */
class ClubSheetReader
{
    public const MAX_ROWS = 5000;

    private const DISK = 'local';

    private const DELIMITERS = [',', ';', "\t"];

    /** Other ways people write a column name. */
    private const HEADING_ALIASES = [
        'e_mail' => 'email',
        'postcode' => 'postal_code',
        'postalcode' => 'postal_code',
        'sports' => 'sport',
    ];

    /** What a spreadsheet shows instead of a value when a formula fails. */
    private const ERROR_VALUES = [
        '#NULL!', '#DIV/0!', '#VALUE!', '#REF!', '#NAME?', '#NUM!', '#N/A', '#CALC!', '#SPILL!',
    ];

    /**
     * @return array{
     *     rows: array<int, array<string, string>>,
     *     broken: array<int, list<string>>,
     *     ignored: list<string>
     * }
     *
     * @throws ImportFileException
     */
    public function read(string $path): array
    {
        [$headings, $sheet] = str_ends_with(strtolower($path), '.xlsx')
            ? $this->readWorkbook($path)
            : $this->readCsv($path);

        if ($sheet === []) {
            throw new ImportFileException(DataImportFailure::EmptyFile);
        }

        $columns = $this->columns($headings);
        $missing = array_diff(ClubSheetColumns::REQUIRED, array_keys($columns));

        if ($missing !== []) {
            throw new ImportFileException(DataImportFailure::MissingColumns, ['columns' => implode(', ', $missing)]);
        }

        $rows = [];
        $broken = [];

        foreach ($sheet as $line => $cells) {
            $row = [];

            foreach (ClubSheetColumns::COLUMNS as $column) {
                $cell = isset($columns[$column]) ? ($cells[$columns[$column]] ?? null) : null;
                $row[$column] = $cell['text'] ?? '';

                if ($cell !== null && $cell['broken']) {
                    $broken[$line][] = $column;
                }
            }

            if (implode('', $row) !== '' || isset($broken[$line])) {
                $rows[$line] = $row;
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
            'broken' => $broken,
            'ignored' => array_values(array_diff($headings, $columns, ClubSheetColumns::READ_ONLY)),
        ];
    }

    /**
     * Which heading of the file feeds each known column. The exact name wins
     * over another spelling of it.
     *
     * @param  list<string>  $headings
     * @return array<string, string>
     */
    private function columns(array $headings): array
    {
        $columns = [];

        foreach (ClubSheetColumns::COLUMNS as $column) {
            if (in_array($column, $headings, true)) {
                $columns[$column] = $column;
            }
        }

        foreach (self::HEADING_ALIASES as $alias => $column) {
            if (! isset($columns[$column]) && in_array($alias, $headings, true)) {
                $columns[$column] = $alias;
            }
        }

        return $columns;
    }

    /**
     * @return array{0: list<string>, 1: array<int, array<string, array{text: string, broken: bool}>>}
     */
    private function readCsv(string $path): array
    {
        $import = new ClubSheetImport($this->delimiter($path));

        try {
            $sheet = Excel::toArray($import, $path, self::DISK, ExcelType::CSV)[0] ?? [];
        } catch (Throwable $exception) {
            $this->unreadable($exception);
        } finally {
            // The binder is global; a failed read must not leave it behind in a queue worker.
            Cell::setValueBinder(new DefaultValueBinder);
        }

        if ($import->overflowed) {
            $this->tooManyRows();
        }

        // Columns without a heading are numbered by the reader.
        $headings = array_values(array_filter(array_keys($sheet[0] ?? []), is_string(...)));
        $rows = [];

        foreach ($sheet as $index => $cells) {
            // Line 1 holds the headings.
            foreach ($headings as $heading) {
                $text = $this->text($cells[$heading] ?? null);
                $rows[$index + 2][$heading] = [
                    'text' => $text,
                    'broken' => str_starts_with($text, '=') || $this->isErrorValue($text),
                ];
            }
        }

        return [$headings, $rows];
    }

    /**
     * Only the first worksheet is read; others may hold notes or instructions.
     *
     * @return array{0: list<string>, 1: array<int, array<string, array{text: string, broken: bool}>>}
     */
    private function readWorkbook(string $path): array
    {
        $filter = new ClubSheetImport;

        try {
            $file = Storage::disk(self::DISK)->path($path);
            $reader = new XlsxReader;
            $reader->setReadDataOnly(true);
            // Formatted but empty cells, as the template has them, are not data.
            $reader->setReadEmptyCells(false);
            $reader->setReadFilter($filter);
            $reader->setLoadSheetsOnly([$reader->listWorksheetNames($file)[0]]);
            $sheet = $reader->load($file)->getSheet(0);
        } catch (Throwable $exception) {
            $this->unreadable($exception);
        }

        if ($filter->overflowed) {
            $this->tooManyRows();
        }

        $lastColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
        $headings = [];

        for ($column = 1; $column <= $lastColumn; $column++) {
            $heading = Str::slug($this->cell($sheet, $column, 1)['text'], '_');

            if ($heading !== '') {
                $headings[$column] = $heading;
            }
        }

        $rows = [];

        for ($line = 2; $line <= $sheet->getHighestDataRow(); $line++) {
            foreach ($headings as $column => $heading) {
                $rows[$line][$heading] = $this->cell($sheet, $column, $line);
            }
        }

        return [array_values($headings), $rows];
    }

    /**
     * @return array{text: string, broken: bool}
     */
    private function cell(Worksheet $sheet, int $column, int $line): array
    {
        $coordinate = Coordinate::stringFromColumnIndex($column).$line;

        if (! $sheet->cellExists($coordinate)) {
            return ['text' => '', 'broken' => false];
        }

        $cell = $sheet->getCell($coordinate);
        $type = $cell->getDataType();
        $value = $type === DataType::TYPE_FORMULA ? $cell->getOldCalculatedValue() : $cell->getValue();

        // A formula saved without its result.
        if ($type === DataType::TYPE_FORMULA && $value === null) {
            return ['text' => trim((string) $cell->getValue()), 'broken' => true];
        }

        $text = $this->text($value);

        return [
            'text' => $text,
            'broken' => $type === DataType::TYPE_ERROR
                || ($type === DataType::TYPE_FORMULA && $this->isErrorValue($text)),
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

    private function isErrorValue(string $text): bool
    {
        return in_array(strtoupper($text), self::ERROR_VALUES, true);
    }

    private function text(mixed $value): string
    {
        // A number typed into a spreadsheet arrives as a float; keep it readable.
        if (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
            return number_format($value, 0, '.', '');
        }

        return trim((string) $value);
    }

    private function unreadable(Throwable $exception): never
    {
        report($exception);

        throw new ImportFileException(DataImportFailure::UnreadableFile, previous: $exception);
    }

    private function tooManyRows(): never
    {
        throw new ImportFileException(DataImportFailure::TooManyRows, ['max' => self::MAX_ROWS]);
    }
}
