<?php

namespace App\Services\Import;

use App\Exceptions\ImportFileException;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Reader\IReader;
use PhpOffice\PhpSpreadsheet\Reader\Xls;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;
use ZipArchive;

/** Reads uploaded .xlsx, .xls and .csv files as plain text. Formulas and macros are never run. */
class SheetReader
{
    public const EXTENSIONS = ['xlsx', 'xls', 'csv'];

    private const MIME_TYPES = [
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        'xls' => ['application/vnd.ms-excel', 'application/x-ole-storage', 'application/CDFV2', 'application/vnd.ms-office', 'application/octet-stream'],
        'csv' => ['text/plain', 'text/csv', 'application/csv', 'text/x-csv', 'application/vnd.ms-excel'],
    ];

    /** Rows at the top in which the header is looked for. */
    private const HEADER_SEARCH_ROWS = 10;

    private const MAX_COLUMNS = 60;

    /** Rows read at most, so that a sheet with a huge blank area cannot use up the memory. */
    private const MAX_ROW_NUMBER = 20000;

    private const LONGEST_CELL = 10000;

    public function __construct(private ColumnMatcher $matcher) {}

    /** Checks the extension, the type of the content and that the file opens as a spreadsheet. */
    public function check(UploadedFile $file): void
    {
        $extension = strtolower($file->getClientOriginalExtension());

        if (! in_array($extension, self::EXTENSIONS, true)) {
            throw new ImportFileException('Choose an Excel file (.xlsx or .xls) or a .csv file.');
        }
        if (! in_array($file->getMimeType(), self::MIME_TYPES[$extension], true)) {
            throw new ImportFileException("This file is not a real .{$extension} file. Open it in Excel and save it again.");
        }
        if ($extension === 'xlsx') {
            $this->checkUnpackedSize($file->getRealPath());
        }

        $this->open(fn () => $this->reader($file->getRealPath(), $extension)->canRead($file->getRealPath()) ?: throw new ImportFileException('unreadable'));

        if ($this->sheetNames($file->getRealPath(), $extension) === []) {
            throw new ImportFileException('This file has no sheets.');
        }
    }

    /** @return list<string> */
    public function sheetNames(string $path, string $extension): array
    {
        if ($extension === 'csv') {
            return ['CSV'];
        }

        return $this->open(fn () => array_values($this->reader($path, $extension)->listWorksheetNames($path)));
    }

    /**
     * Reads one sheet.
     *
     * @param  bool  $previewOnly  Reads only the first rows, enough to show the headers and some examples
     * @return array{headers: array<int, string>, rows: array<int, array<int, string>>} Rows are keyed by their number in the sheet
     */
    public function read(string $path, string $extension, ?string $sheetName, bool $previewOnly = false): array
    {
        $reader = $this->reader($path, $extension);

        if (! $previewOnly) {
            $this->checkRowNumbers($reader, $path, $sheetName);
        }

        $reader->setReadFilter(new SheetWindow($previewOnly ? self::HEADER_SEARCH_ROWS + 20 : self::MAX_ROW_NUMBER, self::MAX_COLUMNS));
        if ($extension !== 'csv' && $sheetName !== null) {
            $reader->setLoadSheetsOnly([$sheetName]);
        }

        $workbook = $this->open(fn () => $reader->load($path));

        try {
            return $this->extract($workbook->getActiveSheet(), $previewOnly);
        } finally {
            $workbook->disconnectWorksheets();
        }
    }

    /** @return array{headers: array<int, string>, rows: array<int, array<int, string>>} */
    private function extract(Worksheet $sheet, bool $previewOnly): array
    {
        $lastRow = $sheet->getHighestDataRow();
        $lastColumn = min(self::MAX_COLUMNS, Coordinate::columnIndexFromString($sheet->getHighestDataColumn()));

        $top = [];
        for ($row = 1; $row <= min($lastRow, self::HEADER_SEARCH_ROWS); $row++) {
            $top[$row] = $this->rowText($sheet, $row, $lastColumn);
        }
        $top = $this->fillMergedCells($sheet, $top);

        $headerRow = $this->findHeaderRow($top);
        if ($headerRow === null) {
            throw new ImportFileException('This sheet is empty.');
        }

        $headers = array_filter($top[$headerRow], fn (string $text) => $text !== '');
        $firstDataRow = $this->lastRowOfHeader($sheet, $headerRow) + 1;

        $rows = [];
        for ($row = $firstDataRow; $row <= $lastRow; $row++) {
            $cells = $this->rowText($sheet, $row, $lastColumn);
            if (implode('', $cells) === '') {
                continue;
            }

            $rows[$row] = $cells;
            if (! $previewOnly && count($rows) > config('crm.import.max_rows')) {
                throw new ImportFileException('This sheet has more than '.number_format(config('crm.import.max_rows')).' rows. Split it into smaller files.');
            }
        }

        if ($rows === []) {
            throw new ImportFileException('This sheet has headings but no rows below them.');
        }

        return ['headers' => $headers, 'rows' => $rows];
    }

    /** @return array<int, string> Text of each cell, starting at column 1 */
    private function rowText(Worksheet $sheet, int $row, int $lastColumn): array
    {
        $cells = [];
        for ($column = 1; $column <= $lastColumn; $column++) {
            $address = Coordinate::stringFromColumnIndex($column).$row;
            $cells[$column] = $sheet->cellExists($address) ? $this->text($sheet, $sheet->getCell($address)) : '';
        }

        return $cells;
    }

    private function text(Worksheet $sheet, Cell $cell): string
    {
        // For a formula, use the result that Excel saved in the file.
        $isFormula = $cell->getDataType() === DataType::TYPE_FORMULA;
        $value = $isFormula ? $cell->getOldCalculatedValue() : $cell->getValue();

        if ($value instanceof RichText) {
            $value = $value->getPlainText();
        }
        if (is_array($value) || $value === null || $cell->getDataType() === DataType::TYPE_ERROR) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? 'TRUE' : 'FALSE';
        }

        $isNumber = is_int($value) || is_float($value) || ($isFormula && is_numeric($value));
        if ($isNumber) {
            $format = $sheet->getParentOrThrow()->getCellXfByIndex($cell->getXfIndex())->getNumberFormat()->getFormatCode();
            if (Date::isDateTimeFormatCode((string) $format) && $value > 0 && $value < 2958466) {
                return Date::excelToDateTimeObject((float) $value)->format(config('crm.date_format'));
            }

            // Written out in full, so a phone number never becomes 9.87E+09.
            return floor((float) $value) === (float) $value && abs((float) $value) < 1e15
                ? number_format((float) $value, 0, '', '')
                : (string) $value;
        }

        return self::clean((string) $value);
    }

    /** Removes extra spaces and invisible characters. Line breaks are kept. */
    private static function clean(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');
        $text = preg_replace('/[\x{200B}\x{FEFF}\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', str_replace(["\r\n", "\r"], "\n", $text));
        $text = preg_replace('/[^\S\n]+/u', ' ', $text);

        return mb_substr(trim($text), 0, self::LONGEST_CELL);
    }

    /**
     * Copies the text of a merged cell to every cell it covers.
     *
     * @param  array<int, array<int, string>>  $rows
     * @return array<int, array<int, string>>
     */
    private function fillMergedCells(Worksheet $sheet, array $rows): array
    {
        foreach ($sheet->getMergeCells() as $range) {
            [[$left, $first], [$right, $last]] = Coordinate::rangeBoundaries($range);
            $text = $rows[$first][$left] ?? '';

            for ($row = $first; $row <= min($last, self::HEADER_SEARCH_ROWS); $row++) {
                for ($column = $left; $column <= $right; $column++) {
                    if (isset($rows[$row][$column])) {
                        $rows[$row][$column] = $text;
                    }
                }
            }
        }

        return $rows;
    }

    /**
     * The header is the row with the most known column names, or else the first row
     * with text. A title above the table is skipped this way.
     *
     * @param  array<int, array<int, string>>  $rows
     */
    private function findHeaderRow(array $rows): ?int
    {
        $best = null;
        $bestScore = 0;
        $firstFilled = null;

        foreach ($rows as $number => $cells) {
            if (implode('', $cells) !== '') {
                $firstFilled ??= $number;
            }

            $score = count(array_unique($this->matcher->guess($cells)));
            if ($score > $bestScore) {
                [$best, $bestScore] = [$number, $score];
            }
        }

        return $best ?? $firstFilled;
    }

    /** A header cell that is merged downwards can cover more than one row. */
    private function lastRowOfHeader(Worksheet $sheet, int $headerRow): int
    {
        $last = $headerRow;
        foreach ($sheet->getMergeCells() as $range) {
            [[, $top], [, $bottom]] = Coordinate::rangeBoundaries($range);
            if ($top <= $headerRow && $bottom >= $headerRow) {
                $last = max($last, $bottom);
            }
        }

        return $last;
    }

    private function reader(string $path, string $extension): IReader
    {
        if ($extension === 'csv') {
            $reader = new Csv;
            $reader->setInputEncoding(Csv::guessEncoding($path));
            // Keeps "=1+1", long numbers and leading zeros exactly as they are in the file.
            $reader->setValueBinder(new StringValueBinder);

            return $reader;
        }

        $reader = $extension === 'xls' ? new Xls : new Xlsx;
        $reader->setReadEmptyCells(false);
        $reader->setAllowExternalImages(false);

        return $reader;
    }

    private function checkRowNumbers(IReader $reader, string $path, ?string $sheetName): void
    {
        $sheets = $this->open(fn () => $reader->listWorksheetInfo($path));

        foreach ($sheets as $sheet) {
            $isChosen = $reader instanceof Csv || $sheetName === null || $sheet['worksheetName'] === $sheetName;
            if ($isChosen && $sheet['totalRows'] > self::MAX_ROW_NUMBER) {
                throw new ImportFileException('This sheet is too long. It runs to row '.number_format($sheet['totalRows']).'. Delete the unused rows at the bottom, or split it into smaller files.');
            }
        }
    }

    /** A small .xlsx file can unpack to gigabytes. Refuse it before it is opened. */
    private function checkUnpackedSize(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new ImportFileException('This file could not be opened. Open it in Excel, save it again and retry.');
        }

        $size = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $size += $zip->statIndex($i)['size'] ?? 0;
        }
        $zip->close();

        if ($size > config('crm.import.max_unpacked_mb') * 1024 * 1024) {
            throw new ImportFileException('This file is too large once opened. Remove images and unused sheets, then try again.');
        }
    }

    private function open(callable $action): mixed
    {
        try {
            return $action();
        } catch (Throwable $error) {
            if (! $error instanceof ImportFileException) {
                report($error);
            }

            throw new ImportFileException('This file could not be opened as a spreadsheet. It may be damaged or protected by a password.', previous: $error);
        }
    }
}
