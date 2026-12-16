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

    /**
     * @var array<int, int> column (1 = A) => length of the longest value of the current sheet
     */
    protected array $_columnWidths = [];

    protected function _exportRecords()
    {
        $form = $this->_exportForm = $this->_getExportForm();
        $language = $this->_getExportLanguage();

        // one pass over the responses: the answers are written chunk by chunk while the evaluation counts them
        $answers = $this->_startSheet($this->_spreadsheet->getActiveSheet(), $this->_translate->_('Answers'));
        $evaluation = Forms_Controller_Evaluation::getInstance()->evaluate(
            $form,
            $this->_getRequestedLanguage(),
            $this->_startAnswerRows($form, $language)
        );
        $this->_finishSheet($answers);

        $sheet = $this->_startSheet($this->_spreadsheet->createSheet(), $this->_translate->_('Evaluation'));
        $this->_writeRows($this->_getEvaluationRows($evaluation), true);
        $this->_finishSheet($sheet);

        // opened with the answers
        $this->_spreadsheet->setActiveSheetIndex(0);

        $this->_onAfterExportRecords(['totalcount' => $evaluation['responses'], 'results' => []]);
    }

    /**
     * the rows written next go to this sheet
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
     * numbers as numbers, everything else as text: the answers come from the public form and must never become
     * formulas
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
