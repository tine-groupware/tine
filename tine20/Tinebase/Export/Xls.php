<?php
/**
 * Tinebase Xls/Xlsx generation class
 *
 * @package     Tinebase
 * @subpackage  Export
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 * @copyright   Copyright (c) 2017-2019 Metaways Infosystems GmbH (http://www.metaways.de)
 */

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Row;
use Tinebase_ModelConfiguration_Const as TMCC;

/**
 * Tinebase Xls/Xlsx generation class
 *
 * @package     Tinebase
 * @subpackage  Export
 */

class Tinebase_Export_Xls extends Tinebase_Export_Abstract implements Tinebase_Record_IteratableInterface, Tinebase_Export_Convertible {
    use Tinebase_Export_Convertible_PreviewServicePdf;
    
    /**
     * the document
     *
     * @var PhpOffice\PhpSpreadsheet\Spreadsheet
     */
    protected $_spreadsheet;

    protected $_xslxFiles = [];
    protected $_overwriteContentTypes = [];

    /**
     * format strings
     *
     * @var string
     */
    protected $_format = 'xls';

    protected $_rowOffset = 0;

    protected $_rowCount = 0;

    protected $_columnCount = 1;

    protected $_cloneRow = [];
    protected $_cloneRowStyles = [];
    protected $_cloneRowMergedCells = [];

    protected $_cloneGroupStartRowStyles = null;
    protected $_cloneGroupStartRow = null;
    protected $_cloneGroupStartMergedCells = [];
    protected $_cloneGroupEndRowStyles = null;
    protected $_cloneGroupEndRow = null;
    protected $_cloneGroupEndMergedCells = [];

    protected $_excelVersion;

    protected $_findCellCacheOff = false;

    protected $_overwriteDrawing = false;

    /**
     * the constructor
     *
     * @param Tinebase_Model_Filter_FilterGroup $_filter
     * @param Tinebase_Controller_Record_Interface $_controller (optional)
     * @param array $_additionalOptions (optional) additional options
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_InvalidArgument
     * @throws Tinebase_Exception_NotFound
     */
    public function __construct(?\Tinebase_Model_Filter_FilterGroup $_filter = null, ?\Tinebase_Controller_Record_Interface $_controller = NULL, $_additionalOptions = array())
    {
        parent::__construct($_filter, $_controller, $_additionalOptions);

        if (empty($this->_config->writer)) {
            $this->_excelVersion = 'Xlsx';
        } else {
            $this->_excelVersion = $this->_config->writer;
        }

        if (!empty($this->_config->overwriteDrawings)) {
            $this->_overwriteDrawing = true;
        }
    }

    public static function getDefaultFormat()
    {
        return 'xlsx';
    }

    /**
     * get excel object
     *
     * @return PhpOffice\PhpSpreadsheet\Spreadsheet
     */
    public function getDocument()
    {
        return $this->_spreadsheet;
    }

    /**
     * get export content type
     *
     * @return string
     */
    public function getDownloadContentType()
    {
        $contentType = ('Xlsx' === $this->_excelVersion)
            // Excel 2007 content type
            ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            // Excel 5 content type or other
            : 'application/vnd.ms-excel';

        return $contentType;
    }

    /**
     * return download filename
     * @param string $_appName
     * @param string $_format
     * @return string
     */
    public function getDownloadFilename($_appName = null, $_format = null)
    {
        $result = parent::getDownloadFilename($_appName, $_format);

        if ('Xlsx' === $this->_excelVersion && $_format !== 'xlsx') {
            // excel2007 extension is .xlsx
            $result .= 'x';
        }

        return $result;
    }

    /**
     * get export format string (csv, ...)
     *
     * @return string
     * @throws Tinebase_Exception_NotFound
     */
    public function getFormat()
    {
        if ('xls' === $this->_format && 'Xlsx' === $this->_excelVersion) {
            // excel2007 extension is .xlsx
            return 'xlsx';
        }

        if ($this->_format === null) {
            throw new Tinebase_Exception_NotFound('Format string not found.');
        }
        
        return $this->_format;
    }

    /**
     * output result
     *
     * @param string $_target
     * @throws \PhpOffice\PhpSpreadsheet\Writer\Exception
     */
    public function write($_target = 'php://output')
    {
        Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' Creating and sending xls to client (Format: ' . $this->_excelVersion . ').');
        $xlswriter = IOFactory::createWriter($this->_spreadsheet, $this->_excelVersion);

        // precalculating formula values costs tons of time, because sum formulas are like SUM C1:C65000
        /** @noinspection PhpUndefinedMethodInspection */
        $xlswriter->setPreCalculateFormulas(FALSE);

        \PhpOffice\PhpSpreadsheet\Writer\Xlsx\Rels::$keepOrgDrawingRelPath = true;

        if ($this->_xslxFiles) {
            $tempfile = Tinebase_TempFile::getTempPath();
            $xlswriter->save($tempfile);
            $zip = new ZipArchive();
            $zip->open($tempfile);
            $contentTypes = null;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $filename = $zip->getNameIndex($i);
                if (str_starts_with($filename, 'xl/charts/') || str_starts_with($filename, 'xl/drawings/')) {
                    $zip->deleteIndex($i);
                } elseif ('[content_types].xml' === strtolower($filename)) {
                    $contentTypes = $zip->getFromIndex($i);
                    $contentTypes = preg_replace('#<Override[^>]+PartName="/?(xl/(charts|drawings)/[^"]+)[^>]+>#i', '', $contentTypes);
                    $overwrite = '';
                    foreach ($this->_overwriteContentTypes as $newOverwrite) {
                        $overwrite .= $newOverwrite;
                    }
                    $overwrite .= '</Types>';
                    $contentTypes = str_replace('</Types>', $overwrite, $contentTypes);
                    $zip->deleteIndex($i);
                }
            }
            if (null !== $contentTypes) {
                $zip->addFromString('[Content_Types].xml', $contentTypes);
            }
            foreach ($this->_xslxFiles as $file => $content) {
                $zip->addFromString($file, $content);
            }
            $zip->close();

            if (!is_resource($_target)) {
                $_target = fopen($_target, 'wb');
            }

            fwrite($_target, file_get_contents($tempfile));
        } else {
            $xlswriter->save($_target);
        }
    }

    /**
     * @param string $_target
     * @throws \PhpOffice\PhpSpreadsheet\Writer\Exception
     */
    public function save($_target = null)
    {
        $this->write($_target);    
    }

    public function generateToStream($stream)
    {
        $this->generate();
        $tempfile = Tinebase_TempFile::getTempPath();

        try {
            $this->write($tempfile);
            $fh = fopen($tempfile, 'r');
            stream_copy_to_stream($fh, $stream);
        } finally {
            unlink($tempfile);
        }
    }

    /**
     * generate export
     * @throws Tinebase_Exception
     */
    public function generate()
    {
        $this->_rowCount = 0;
        $this->_columnCount = 1;
        $this->_createDocument();
        $this->_exportRecords();
        $this->_replaceTine20ImagePaths();
    }

    protected function _startRow()
    {
        $this->_rowCount += 1;
        $this->_columnCount = 1;

        // insert cloned row
        if ($this->_rowOffset > 0) {
            $newRowOffset = $this->_rowOffset + $this->_rowCount - 1;
            $sheet = $this->_spreadsheet->getActiveSheet();

            if ($this->_rowCount > 1) {
                $sheet->insertNewRowBefore($newRowOffset);
            }

            foreach ($this->_cloneRow as $newRow) {
                $cell = $sheet->getCell($newRow['column'] . $newRowOffset);
                $cell->setValue(preg_replace('/\$\{twig:.+?[^%=]\}/', '$0#' . $this->_rowCount, $newRow['value']));
                $cell->setXfIndex($newRow['XFIndex']);
            }

            $rowDimension = $sheet->getRowDimension($newRowOffset);
            foreach ($this->_cloneRowStyles as $func => $value) {
                call_user_func(array($rowDimension, $func), $value);
            }

            foreach ($this->_cloneRowMergedCells as $mergedCell) {
                $sheet->mergeCells($mergedCell[0] . $newRowOffset . ':' . $mergedCell[1] . $newRowOffset);
            }
        }
    }

    protected function _startGroup()
    {
        parent::_startGroup();

        if (null === $this->_cloneGroupStartRow) {
            return;
        }

        $this->_rowCount += 1;
        //insert cloned row
        if ($this->_rowOffset > 0) {
            $newRowOffset = $this->_rowOffset + $this->_rowCount - 1;
            $sheet = $this->_spreadsheet->getActiveSheet();

            if ($this->_rowCount > 1) {
                $sheet->insertNewRowBefore($newRowOffset);
            }

            foreach($this->_cloneGroupStartRow as $newRow) {
                $cell = $sheet->getCell($newRow['column'] . $newRowOffset);
                $cell->setValue(preg_replace('/\$\{twig:.+?[^%=]\}/', '$0#' . $this->_rowCount, $newRow['value']));
                $cell->setXfIndex($newRow['XFIndex']);
            }

            $rowDimension = $sheet->getRowDimension($newRowOffset);
            foreach($this->_cloneGroupStartRowStyles as $func => $value) {
                call_user_func(array($rowDimension, $func), $value);
            }

            foreach ($this->_cloneGroupStartMergedCells as $mergedCell) {
                $sheet->mergeCells($mergedCell[0] . $newRowOffset . ':' . $mergedCell[1] . $newRowOffset);
            }
        }

        $this->_findCellCacheOff = true;
        $this->_renderTwigTemplate();
        $this->_findCellCacheOff = false;
    }

    protected function _endGroup()
    {
        parent::_endGroup();

        if (null === $this->_cloneGroupEndRow) {
            return;
        }

        $this->_rowCount += 1;
        // insert cloned row
        if ($this->_rowOffset > 0) {
            $newRowOffset = $this->_rowOffset + $this->_rowCount - 1;
            $sheet = $this->_spreadsheet->getActiveSheet();

            if ($this->_rowCount > 1) {
                $sheet->insertNewRowBefore($newRowOffset);
            }

            foreach($this->_cloneGroupEndRow as $newRow) {
                $cell = $sheet->getCell($newRow['column'] . $newRowOffset);
                $cell->setValue(preg_replace('/\$\{twig:.+?[^%=]\}/', '$0#' . $this->_rowCount, $newRow['value']));
                $cell->setXfIndex($newRow['XFIndex']);
            }

            $rowDimension = $sheet->getRowDimension($newRowOffset);
            foreach($this->_cloneGroupEndRowStyles as $func => $value) {
                call_user_func(array($rowDimension, $func), $value);
            }

            foreach ($this->_cloneGroupEndMergedCells as $mergedCell) {
                $sheet->mergeCells($mergedCell[0] . $newRowOffset . ':' . $mergedCell[1] . $newRowOffset);
            }
        }

        $this->_findCellCacheOff = true;
        $this->_renderTwigTemplate();
        $this->_findCellCacheOff = false;
    }

    protected function _createDocument()
    {
        Tinebase_Export_Spreadsheet_NumberFormat::fillBuiltInFormatCodes();

        $templateFile = $this->_getTemplateFilename();

        if ($templateFile !== NULL) {
            // autodetection works much better with file ending, thanks to phpspreadsheet we can simply use the reader
            //   version! (at least until ms will change the file endings) :-)
            $tmpFile = Tinebase_TempFile::getTempPath() . '.' . strtolower((string) $this->_excelVersion);
            Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' Copy template file to temp path: '
                . $templateFile . ' -> ' . $tmpFile);
            if (false === copy($templateFile, $tmpFile)) {
                Tinebase_Core::getLogger()->err(__METHOD__ . '::' . __LINE__ . ' could not copy template file to temp path');
                throw new Tinebase_Exception('could not copy template file to temp path');
            }

            if (! $this->_config->reader || 'autodetection' === $this->_config->reader) {
                $this->_spreadsheet = IOFactory::load($tmpFile, PhpOffice\PhpSpreadsheet\Reader\IReader::LOAD_WITH_CHARTS);
            } else {
                $reader = IOFactory::createReader($this->_config->reader);
                $this->_spreadsheet = $reader->load($tmpFile, PhpOffice\PhpSpreadsheet\Reader\IReader::LOAD_WITH_CHARTS);
            }

            if ($this->_overwriteDrawing) {
                $zip = new ZipArchive();
                $zip->open($tmpFile);
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $filename = $zip->getNameIndex($i);
                    if (str_starts_with($filename, 'xl/charts/') || str_starts_with($filename, 'xl/drawings/')) {
                        $this->_xslxFiles[$filename] = $zip->getFromIndex($i);
                    } elseif ('[content_types].xml' === strtolower($filename)) {
                        $contentTypes = $zip->getFromIndex($i);
                        preg_match_all('#<Override[^>]+PartName="/?(xl/(charts|drawings)/[^"]+)[^>]+>#i', $contentTypes, $matches, PREG_SET_ORDER);
                        foreach ($matches as $match) {
                            $this->_overwriteContentTypes[$match[1]] = $match[0];
                        }
                    }
                }
            }
            
            $activeSheet = $this->_config->sheet ?? 0;
            $this->_spreadsheet->setActiveSheetIndex($activeSheet);

            $this->_hasTemplate = true;
            $this->_dumpRecords = true;
            $this->_writeGenericHeader = true;
        } else {
            Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' Creating new PhpSpreadsheet object.');
            $this->_spreadsheet = new PhpOffice\PhpSpreadsheet\Spreadsheet();
        }
    }

    /**
     * TODO performance?
     * TODO performance: cache cells with replacement tokens, update cache when cloning a row
     * TODO not just replace first, replace all!
     *
     * @param string $_key
     * @param string $_value
     */
    protected function _setValue($_key, $_value)
    {
        if (true !== $this->_iterationDone) {
            $_key = $_key . '#' . $this->_rowCount;
        }

        if (null !== ($cell = $this->_findCell($_key))) {
            $templateValue = $cell->getValue();
            $value = str_replace($_key, $_value, $templateValue);
            if (\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_FORMULA === $cell->getDataType()) {
                // a formula of the template
                $cell->setValue($value);
            } else {
                $this->_setCellValue($cell, $value);
            }
        }

        foreach($this->_spreadsheet->getActiveSheet()->getDrawingCollection() as $drawing) {
            $desc = $drawing->getDescription();
            if (str_contains($desc, $_key)) {
                $drawing->setDescription(str_replace($_key, $_value, $desc));
            }
        }
    }

    /**
     * @param string $_search
     * @return Cell
     */
    protected function _findCell($_search)
    {
        static $notFound = [];
        $parts = explode('#', $_search);
        $key = null;
        if (!$this->_findCellCacheOff && count($parts) > 1 && is_numeric($parts[count($parts)-1])) {
            $parts[count($parts)-1] = '0';
            $key = join('#', $parts);
            if (isset($notFound[$key]) && $notFound[$key]) {
                return null;
            }
        }

        $sheet = $this->_spreadsheet->getActiveSheet();

        $rowIter = $sheet->getRowIterator()->seek($sheet->getHighestRow());

        while($rowIter->valid()) {
            /** @var Row $row */
            $row = $rowIter->current();
            $rowIter->prev();
            $cellIter = $row->getCellIterator();
            try {
                $cellIter->setIterateOnlyExistingCells(true);
            } catch (\PhpOffice\PhpSpreadsheet\Exception) {
                continue;
            }
            /** @var Cell $cell */
            foreach($cellIter as $cell) {
                if (str_contains((string)$cell->getValue(), $_search)) {
                    if (null !== $key) {
                        $notFound[$key] = false;
                    }
                    return $cell;
                }
            }
        }

        if (null !== $key && ($notFound[$key] ?? true)) {
            $notFound[$key] = true;
        }
        return null;
    }

    /**
     * @param mixed $_value
     * @param ?string $_type
     * @throws \PhpOffice\PhpSpreadsheet\Exception
     */
    protected function _writeValue($_value, ?string $_type = null)
    {
        $sheet = $this->_spreadsheet->getActiveSheet();

        $cell = $sheet->getCellByColumnAndRow($this->_columnCount++, $this->_rowCount);

        switch ($_type) {
            case TMCC::TYPE_INTEGER:
                $type = \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC;
                $_value = intval($_value);
                break;
            case TMCC::TYPE_FLOAT:
                $type = \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC;
                $_value = floatval($_value);
                break;
            case TMCC::TYPE_DATE:
            case TMCC::TYPE_DATETIME:
                $type = \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_ISO_DATE;
                break;
            default:
                $type = null;
        }

        if (null !== $type) {
            $cell->setValueExplicit($_value, $type);
        } else {
            $this->_setCellValue($cell, $_value);
        }
    }

    /**
     * sets a value of the data (records, the markers of a template) into a cell: a text that starts with "=" stays a
     * text, setValue() would make it a formula. Numbers, dates and the other texts as before.
     *
     * @param mixed $_value
     */
    protected function _setCellValue(Cell $_cell, $_value): void
    {
        if (is_string($_value) && strlen($_value) > 1 && '=' === $_value[0]) {
            $_cell->setValueExplicit($_value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        } else {
            $_cell->setValue($_value);
        }
    }

    /**
     * TODO build up cache of replacement tokens so that _setValue can be implemented faster!
     *
     * @return string
     */
    public function _getTwigSource()
    {
        $i = 0;
        $source = '[';

        $sheet = $this->_spreadsheet->getActiveSheet();

        $rowIter = $sheet->getRowIterator();
        /** @var Row $row */
        foreach($rowIter as $row) {
            $cellIter = $row->getCellIterator();
            try {
                $cellIter->setIterateOnlyExistingCells(true);
            } catch (\PhpOffice\PhpSpreadsheet\Exception) {
                continue;
            }
            /** @var Cell $cell */
            foreach($cellIter as $cell) {
                if (str_contains((string)$cell->getValue(), '${twig:') &&
                        preg_match_all('/(\${twig:(.+?[^%=])})/s', (string) $cell->getValue(), $matches, PREG_SET_ORDER)) {
                    foreach($matches as $match) {
                        $this->_twigMapping[$i] = $match[1];
                        $source .= ($i === 0 ? '' : ',') .
                            (str_contains($match[2], '{{') || str_contains($match[2], '{%') ?
                                str_replace('=}', '}}', $match[2])
                                : '{{' . $match[2] . '}}');
                        ++$i;
                    }
                }
            }
        }

        foreach($this->_spreadsheet->getActiveSheet()->getDrawingCollection() as $drawing) {
            $desc = $drawing->getDescription();
            if (str_contains((string)$desc, '${twig:') &&
                preg_match_all('/(\${twig:(.+?[^%=])})/s', $desc, $matches, PREG_SET_ORDER)
            ) {
                foreach ($matches as $match) {
                    $this->_twigMapping[$i] = $match[1];
                    $source .= ($i === 0 ? '' : ',') .
                        (str_contains($match[2], '{{') || str_contains($match[2], '{%') ?
                            str_replace('=}', '}}', $match[2])
                            : '{{' . $match[2] . '}}');
                    ++$i;
                }
            }
        }

        $source .= ']';

        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
            . ' returning twig template source: ' . $source);

        return $source;
    }

    protected function _findFirstFreeRow()
    {
        $sheet = $this->_spreadsheet->getActiveSheet();

        $rowIter = $sheet->getRowIterator();
        /** @var Row $row */
        /** @noinspection PhpUnusedLocalVariableInspection */
        foreach($rowIter as $row) {
            ++$this->_rowCount;
        }
    }

    protected function _onBeforeExportRecords()
    {
        // TODO header row?

        if (null === ($block = $this->_findCell('${ROW}'))) {
            $this->_findFirstFreeRow();
            return;
        }
        $startColumn = $block->getColumn();
        $this->_rowOffset = $block->getRow();

        if (null === ($block = $this->_findCell('${/ROW}'))) {
            $this->_findFirstFreeRow();
            return;
        }

        $this->_dumpRecords = false;
        $this->_writeGenericHeader = false;

        $endColumn = $block->getColumn();
        if ($block->getRow() !== $this->_rowOffset) {
            if (Tinebase_Core::isLogLevel(Zend_Log::WARN))
                Tinebase_Core::getLogger()->warn(__METHOD__ . ' ' . __LINE__ . ' block tags need to be in the same row');
            throw new Tinebase_Exception_UnexpectedValue('block tags need to be in the same row');
        }

        $endColumn = $this->_findAndStoreMergedCellsForCloning($this->_rowOffset,
            \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($startColumn),
            \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($endColumn),
            $this->_cloneRowMergedCells);

        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG))
            Tinebase_Core::getLogger()->debug(__METHOD__ . ' ' . __LINE__ . ' found block...');

        $sheet = $this->_spreadsheet->getActiveSheet();

        /** @var  $rowIterator */
        $rowIterator = $sheet->getRowIterator($this->_rowOffset);
        $row = $rowIterator->current();
        $rowDimension = $sheet->getRowDimension($row->getRowIndex());
        $this->_cloneRowStyles = array(
            'setCollapsed'      => $rowDimension->getCollapsed(),
            'setOutlineLevel'   => $rowDimension->getOutlineLevel(),
            'setRowHeight'      => $rowDimension->getRowHeight(),
            'setVisible'        => $rowDimension->getVisible(),
            'setXfIndex'        => $rowDimension->getXfIndex(),
            'setZeroHeight'     => $rowDimension->getZeroHeight()
        );
        $cellIterator = $row->getCellIterator($startColumn, $endColumn);

        $replace = array('${ROW}', '${/ROW}');
        /** @var Cell $cell */
        foreach ($cellIterator as $cell) {
            $this->_cloneRow[] = array(
                'column'        => $cell->getColumn(),
                'value'         => str_replace($replace, '', $cell->getValue()),
                'XFIndex'       => $cell->getXfIndex()
            );
            $cell->setValue(null);
            $cell->setXfIndex(0);
        }

        if ($this->_config->group) {
            $this->_findGroupStart();
            $this->_findGroupEnd();
        }
    }

    protected function _findAndStoreMergedCellsForCloning(int $rowOffset, int $startColumnIndex, int $endColumnIndex, &$store)
    {
        $endColumn = PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($endColumnIndex);
        foreach ($this->_spreadsheet->getActiveSheet()->getMergeCells() as $mergeRange) {
            $merged = PhpOffice\PhpSpreadsheet\Cell\Coordinate::rangeBoundaries($mergeRange);
            foreach ($merged as &$val) {
                foreach ($val as &$valVal) {
                    $valVal = intval($valVal);
                }
            }

            // if the end column is in a range, it needs to be set to the end of the range, only single line ranges are allowed
            if ($merged[0][1] === $rowOffset && $merged[1][1] === $rowOffset &&
                    $merged[0][0] <= $endColumnIndex && $merged[1][0] >= $endColumnIndex) {
                $endColumnIndex = $merged[1][0];
                $endColumn = PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($merged[1][0]);
            }

            // range needs to be either completely outside of our group boundaries, or be completely inside
            // having range intersections is not valid and throws

            // first check if we have any kind of intersection, either completely within or not
            if ($merged[0][1] <= $rowOffset && $merged[0][0] <= $endColumnIndex &&
                    $merged[1][1] >= $rowOffset && $merged[1][0] >= $startColumnIndex) {

                // now check for not completely within and throw, otherwise we are fine
                if ($merged[0][1] < $rowOffset || $merged[0][0] < $startColumnIndex ||
                        $merged[1][1] > $rowOffset || $merged[1][0] > $endColumnIndex) {
                    throw new Tinebase_Exception_UnexpectedValue('merged cells: ' . $mergeRange .
                        ' badly intersects with group');
                }

                $store[] = [
                    PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($merged[0][0]),
                    PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($merged[1][0]),
                ];
            }
        }

        return $endColumn;
    }

    protected function _findGroupStart()
    {
        if (null === ($block = $this->_findCell('${GROUP_START}'))) {
            return;
        }
        $startColumn = $block->getColumn();
        $rowOffset = $block->getRow();

        if (null === ($block = $this->_findCell('${/GROUP_START}'))) {
            return;
        }

        if ($this->_rowOffset > $rowOffset) {
            $this->_rowOffset = $rowOffset;
        }

        $endColumn = $block->getColumn();
        if ($block->getRow() !== $rowOffset) {
            if (Tinebase_Core::isLogLevel(Zend_Log::WARN))
                Tinebase_Core::getLogger()->warn(__METHOD__ . ' ' . __LINE__ . ' block tags need to be in the same row');
            throw new Tinebase_Exception_UnexpectedValue('block tags need to be in the same row');
        }

        $endColumn = $this->_findAndStoreMergedCellsForCloning($rowOffset,
            \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($startColumn),
            \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($endColumn),
            $this->_cloneGroupStartMergedCells);

        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG))
            Tinebase_Core::getLogger()->debug(__METHOD__ . ' ' . __LINE__ . ' found group start...');

        $sheet = $this->_spreadsheet->getActiveSheet();
        /** @var  $rowIterator */
        $rowIterator = $sheet->getRowIterator($rowOffset);
        $row = $rowIterator->current();
        $rowDimension = $sheet->getRowDimension($row->getRowIndex());
        $this->_cloneGroupStartRowStyles = array(
            'setCollapsed'      => $rowDimension->getCollapsed(),
            'setOutlineLevel'   => $rowDimension->getOutlineLevel(),
            'setRowHeight'      => $rowDimension->getRowHeight(),
            'setVisible'        => $rowDimension->getVisible(),
            'setXfIndex'        => $rowDimension->getXfIndex(),
            'setZeroHeight'     => $rowDimension->getZeroHeight()
        );
        $cellIterator = $row->getCellIterator($startColumn, $endColumn);

        $replace = array('${GROUP_START}', '${/GROUP_START}');
        /** @var Cell $cell */
        foreach ($cellIterator as $cell) {
            $this->_cloneGroupStartRow[] = array(
                'column'        => $cell->getColumn(),
                'value'         => str_replace($replace, '', $cell->getValue() ?? ''),
                'XFIndex'       => $cell->getXfIndex()
            );
            $cell->setValue(null);
            $cell->setXfIndex(0);
        }
    }

    protected function _findGroupEnd()
    {
        if (null === ($block = $this->_findCell('${GROUP_END}'))) {
            return;
        }
        $startColumn = $block->getColumn();
        $rowOffset = $block->getRow();

        if (null === ($block = $this->_findCell('${/GROUP_END}'))) {
            return;
        }

        $endColumn = $block->getColumn();
        if ($block->getRow() !== $rowOffset) {
            if (Tinebase_Core::isLogLevel(Zend_Log::WARN))
                Tinebase_Core::getLogger()->warn(__METHOD__ . ' ' . __LINE__ . ' block tags need to be in the same row');
            throw new Tinebase_Exception_UnexpectedValue('block tags need to be in the same row');
        }

        $endColumn = $this->_findAndStoreMergedCellsForCloning($rowOffset,
            \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($startColumn),
            \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($endColumn),
            $this->_cloneGroupEndMergedCells);

        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG))
            Tinebase_Core::getLogger()->debug(__METHOD__ . ' ' . __LINE__ . ' found group end...');

        $sheet = $this->_spreadsheet->getActiveSheet();

        /** @var  $rowIterator */
        $rowIterator = $sheet->getRowIterator($rowOffset);
        $row = $rowIterator->current();
        $rowDimension = $sheet->getRowDimension($row->getRowIndex());
        $this->_cloneGroupEndRowStyles = array(
            'setCollapsed'      => $rowDimension->getCollapsed(),
            'setOutlineLevel'   => $rowDimension->getOutlineLevel(),
            'setRowHeight'      => $rowDimension->getRowHeight(),
            'setVisible'        => $rowDimension->getVisible(),
            'setXfIndex'        => $rowDimension->getXfIndex(),
            'setZeroHeight'     => $rowDimension->getZeroHeight()
        );
        $cellIterator = $row->getCellIterator($startColumn, $endColumn);

        $replace = array('${GROUP_END}', '${/GROUP_END}');
        /** @var Cell $cell */
        foreach($cellIterator as $cell) {
            $this->_cloneGroupEndRow[] = array(
                'column'        => $cell->getColumn(),
                'value'         => str_replace($replace, '', (string)$cell->getValue()),
                'XFIndex'       => $cell->getXfIndex()
            );
            $cell->setValue(null);
            $cell->setXfIndex(0);
        }
    }

    /**
     * @throws Tinebase_Exception_UnexpectedValue
     */
    protected function _replaceTine20ImagePaths()
    {
        /** @var Drawing $drawing */
        foreach($this->_spreadsheet->getActiveSheet()->getDrawingCollection() as $drawing) {
            $desc = $drawing->getDescription();
            if (str_contains($desc, '://')) {
                $desc = trim($desc);
                if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG))
                    Tinebase_Core::getLogger()->debug(__METHOD__ . ' ' . __LINE__ . ' found url: ' . $desc);

                if (!in_array(mb_strtolower(pathinfo($desc, PATHINFO_EXTENSION)), array('jpg', 'jpeg', 'png', 'gif'))) {
                    if (Tinebase_Core::isLogLevel(Zend_Log::INFO))
                        Tinebase_Core::getLogger()->info(__METHOD__ . ' ' . __LINE__ . ' unsupported file extension: ' . $desc);
                    continue;
                }

                $fileContent = file_get_contents($desc);
                if (!empty($fileContent)) {

                    $tempFile = Tinebase_TempFile::getTempPath();
                    if (strlen($fileContent) !== file_put_contents($tempFile, $fileContent)) {
                        throw new Tinebase_Exception('could not store filecontents in a temp file');
                    }

                    $this->_replaceDrawing($tempFile, $drawing);
                } else {
                    if (Tinebase_Core::isLogLevel(Zend_Log::WARN))
                        Tinebase_Core::getLogger()->warn(__METHOD__ . ' ' . __LINE__ . ' could not get file content: ' . $desc);

                    throw new Tinebase_Exception_UnexpectedValue('could not get file content: ' . $desc);
                }
            }
        }
    }

    protected function _replaceDrawing($filePath, Drawing $drawing)
    {
        [$newWidth, $newHeight] = getimagesize($filePath);
        $oldWidth = $drawing->getWidth();
        $oldHeight = $drawing->getHeight();

        $drawing->setResizeProportional(false);
        if ($newWidth <= $oldWidth && $newHeight <= $oldHeight) {
            $drawing->setWidth($newWidth);
            $drawing->setHeight($newHeight);
        } else {
            // 0,25         1           4
            // 4            4           1
            $oldRatio = $oldWidth / $oldHeight;
            // 0,75         3           4
            $newRatio = $newWidth / $newHeight;

            if ($newRatio >= $oldRatio) {
                $drawing->setWidth($oldWidth);
                $drawing->setHeight((int)($newHeight * $oldWidth / $newWidth));
            } else {
                $drawing->setHeight($oldHeight);
                $drawing->setWidth((int)($newWidth * $oldHeight / $newHeight));
            }
        }

        $drawing->setPath($filePath);
    }


    /**
     * @param $to
     * @param $from
     * @return null|string
     * @throws Tinebase_Exception_NotFound
     * @throws \PhpOffice\PhpSpreadsheet\Writer\Exception
     */
    function convert($to, $from = null)
    {
        if (!$from) {
            $from = Tinebase_TempFile::getTempPath();
            $this->save($from);
        }
        
        return match ($to) {
            Tinebase_Export_Convertible::PDF => $this->convertToPdf($from),
            default => null,
        };
    }
}
