<?php

/**
 * tine Groupware
 *
 * @package     Tinebase
 * @subpackage  Export
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * the rows of Tinebase_Export_RowsTrait in a spreadsheet (Tinebase_Export_Xls, _Ods), one or more sheets: values with
 * explicit types (numbers as numbers, everything else as text - never a formula, e.g. answers of a public form), the
 * header bold and fixed, an auto filter and columns as wide as their values (up to $_maxColumnWidth).
 *
 * _startSheet() before the rows of a sheet, _finishSheet() after them.
 *
 * @package     Tinebase
 * @subpackage  Export
 */
trait Tinebase_Export_SpreadsheetRowsTrait
{
    /**
     * maximum width of a column (characters) - long values don't make the columns wider
     */
    protected int $_maxColumnWidth = 60;

    /**
     * @var array<int, int> column (1 = A) => length of the longest value of the current sheet
     */
    protected array $_columnWidths = [];

    /**
     * the rows written next go to this sheet (e.g. the first one: $this->_spreadsheet->getActiveSheet(), more:
     * $this->_spreadsheet->createSheet())
     */
    protected function _startSheet(Worksheet $sheet, string $title): Worksheet
    {
        $this->_spreadsheet->setActiveSheetIndex($this->_spreadsheet->getIndex($sheet));
        // without the characters excel doesn't allow in the name of a sheet
        $sheet->setTitle(mb_substr(str_replace(['*', ':', '/', '\\', '?', '[', ']'], '', $title), 0, 31));

        $this->_rowCount = 0;
        $this->_columnWidths = [];
        return $sheet;
    }

    /**
     * the header bold and fixed, the auto filter, and the widths of the columns
     */
    protected function _finishSheet(Worksheet $sheet): void
    {
        $lastColumn = $sheet->getHighestColumn();
        $sheet->getStyle('A1:' . $lastColumn . '1')->getFont()->setBold(true);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:' . $lastColumn . $sheet->getHighestRow());

        foreach ($this->_columnWidths as $column => $width) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($column))
                ->setWidth(min(max($width, 8), $this->_maxColumnWidth) + 2);
        }
    }

    /**
     * numbers as numbers, everything else as text (never a formula, leading zeros of e.g. phone numbers stay)
     *
     * @param mixed $_value
     * @param ?string $_type
     */
    protected function _writeValue($_value, ?string $_type = null)
    {
        $column = $this->_columnCount++;
        $this->_columnWidths[$column] = max($this->_columnWidths[$column] ?? 0, mb_strlen((string)$_value));
        $cell = $this->_spreadsheet->getActiveSheet()
            ->getCell(Coordinate::stringFromColumnIndex($column) . $this->_rowCount);
        if (is_int($_value) || is_float($_value)) {
            $cell->setValueExplicit($_value, DataType::TYPE_NUMERIC);
        } else {
            $cell->setValueExplicit((string)$_value, DataType::TYPE_STRING);
        }
    }
}
