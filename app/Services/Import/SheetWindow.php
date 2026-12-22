<?php

namespace App\Services\Import;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

/** Limits how much of a sheet is loaded into memory. */
class SheetWindow implements IReadFilter
{
    public function __construct(private int $lastRow, private int $lastColumn) {}

    public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
    {
        return $row <= $this->lastRow && Coordinate::columnIndexFromString($columnAddress) <= $this->lastColumn;
    }
}
