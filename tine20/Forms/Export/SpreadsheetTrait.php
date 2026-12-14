<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Export
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * the answers and the evaluation of a form of the app on two sheets of a spreadsheet (xlsx, ods)
 *
 * @package     Forms
 * @subpackage  Export
 */
trait Forms_Export_SpreadsheetTrait
{
    /**
     * maximum width of a column (characters) - long answers don't make the columns wider
     */
    protected int $_maxColumnWidth = 60;

    protected function _exportRecords()
    {
        $form = $this->_exportForm = $this->_getExportForm();
        $language = $this->_getExportLanguage();
        $responses = $this->_getExportResponses($form);

        $this->_writeSheet(
            $this->_spreadsheet->getActiveSheet(),
            $this->_translate->_('Answers'),
            $this->_getAnswerRows($form, $responses, $language)
        );
        $this->_writeSheet(
            $this->_spreadsheet->createSheet(),
            $this->_translate->_('Evaluation'),
            $this->_getEvaluationRows($form, $responses, $language)
        );
        // opened with the answers
        $this->_spreadsheet->setActiveSheetIndex(0);

        $this->_onAfterExportRecords(['totalcount' => $responses->count(), 'results' => []]);
    }

    /**
     * @param array<int, array<int, string|int|float>> $rows the header first
     */
    protected function _writeSheet(Worksheet $sheet, string $title, array $rows): void
    {
        $this->_spreadsheet->setActiveSheetIndex($this->_spreadsheet->getIndex($sheet));
        // without the characters excel doesn't allow in the name of a sheet
        $sheet->setTitle(mb_substr(str_replace(['*', ':', '/', '\\', '?', '[', ']'], '', $title), 0, 31));

        $this->_rowCount = 0;
        $this->_writeRows($rows);

        $lastColumn = $sheet->getHighestColumn();
        $sheet->getStyle('A1:' . $lastColumn . '1')->getFont()->setBold(true);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:' . $lastColumn . $sheet->getHighestRow());

        $widths = [];
        foreach ($rows as $row) {
            foreach (array_values($row) as $index => $value) {
                $widths[$index] = max($widths[$index] ?? 0, mb_strlen((string)$value));
            }
        }
        foreach ($widths as $index => $width) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index + 1))
                ->setWidth(min(max($width, 8), $this->_maxColumnWidth) + 2);
        }
    }

    /**
     * numbers as numbers, everything else as text: the answers come from the public form and must never become
     * formulas
     *
     * @param mixed $_value
     * @param ?string $_type
     */
    protected function _writeValue($_value, ?string $_type = null)
    {
        $cell = $this->_spreadsheet->getActiveSheet()
            ->getCell(Coordinate::stringFromColumnIndex($this->_columnCount++) . $this->_rowCount);
        if (is_int($_value) || is_float($_value)) {
            $cell->setValueExplicit($_value, DataType::TYPE_NUMERIC);
        } else {
            $cell->setValueExplicit((string)$_value, DataType::TYPE_STRING);
        }
    }
}
