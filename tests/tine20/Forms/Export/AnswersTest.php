<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Test
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Test class for the exports of the answers and the evaluation of a form of the app (Forms_Export_*)
 */
class Forms_Export_AnswersTest extends TestCase
{
    use Forms_AppFormTestTrait;

    protected ?Forms_Model_Form $_form = null;

    protected function setUp(): void
    {
        if (!Tinebase_Application::getInstance()->isInstalled(Forms_Config::APP_NAME)) {
            self::markTestSkipped('App is not installed');
        }
        parent::setUp();
        $this->_ids = [];
    }

    public function testAnswersCsv(): void
    {
        $this->_createFormWithResponses();

        $export = $this->_getExport('forms_answers_csv', [$this->_form->getId()]);
        $rows = $this->_generateCsv($export);

        $this->_assertAnswerRows($rows);
        // csv injection escaping of an answer of the public form
        self::assertSame('\'=1+1', $this->_getRowByName($rows, '\'=1+1')[3]);
        self::assertSame(
            'Answers_' . str_replace(' ', '_', $this->_form->{Forms_Model_Form::FLD_NAME}) . '.csv',
            $export->getDownloadFilename('Forms', 'newCsv')
        );
    }

    public function testEvaluationCsv(): void
    {
        $this->_createFormWithResponses();

        $export = $this->_getExport('forms_evaluation_csv', [$this->_form->getId()]);
        $this->_assertEvaluationRows($this->_generateCsv($export));
        self::assertStringStartsWith('Evaluation_', $export->getDownloadFilename('Forms', 'newCsv'));
    }

    public function testAnswersXlsx(): void
    {
        $this->_createFormWithResponses();

        $export = $this->_getExport('forms_answers_xlsx', [$this->_form->getId()]);
        $spreadsheet = $this->_generateSpreadsheet($export, 'xlsx');

        self::assertSame(['Answers', 'Evaluation'], $spreadsheet->getSheetNames());
        self::assertSame(0, $spreadsheet->getActiveSheetIndex());
        $sheet = $spreadsheet->getSheet(0);
        $rows = $sheet->toArray('', false, false);
        $this->_assertAnswerRows($rows);
        self::assertTrue($sheet->getStyle('A1')->getFont()->getBold());

        // an answer of the public form never becomes a formula
        $row = array_search('=1+1', array_column($rows, 3), true) + 1;
        $cell = $sheet->getCell([4, $row]);
        self::assertSame(DataType::TYPE_STRING, $cell->getDataType());
        self::assertSame('=1+1', $cell->getValue());

        $evaluation = $spreadsheet->getSheet(1);
        $this->_assertEvaluationRows($evaluation->toArray('', false, false));
        // counts and percentages are numbers
        self::assertSame(DataType::TYPE_NUMERIC, $evaluation->getCell([3, 2])->getDataType());

        self::assertStringEndsWith('.xlsx', $export->getDownloadFilename('Forms', 'xlsx'));
    }

    public function testAnswersOds(): void
    {
        $this->_createFormWithResponses();

        $export = $this->_getExport('forms_answers_ods', [$this->_form->getId()]);
        $spreadsheet = $this->_generateSpreadsheet($export, 'ods');

        self::assertSame(['Answers', 'Evaluation'], $spreadsheet->getSheetNames());
        $this->_assertAnswerRows($spreadsheet->getSheet(0)->toArray('', false, false));
        $this->_assertEvaluationRows($spreadsheet->getSheet(1)->toArray('', false, false));
        self::assertStringEndsWith('.ods', $export->getDownloadFilename('Forms', 'ods'));
        // the http export writes it like xlsx ("ods" would be the old ods export with a file name as result)
        self::assertSame('newOds', $export->getFormat());
    }

    public function testTextsOfTheFormInTheLanguageOfTheExport(): void
    {
        $this->_createFormWithResponses();

        $rows = $this->_generateCsv($this->_getExport('forms_answers_csv', [$this->_form->getId()], 'de'));
        self::assertSame(['Name', 'Zimmer', 'Kennzeichen'], array_slice($rows[0], 3));
        // the responses are in German: the texts at the time of answering
        self::assertSame('Doppelzimmer', $this->_getRowByName($rows, 'Bob')[4]);
    }

    public function testExportOfMoreThanOneFormFails(): void
    {
        $this->_createFormWithResponses();
        $other = $this->_createAppForm();

        $export = $this->_getExport('forms_answers_csv', [$this->_form->getId(), $other->getId()]);
        $this->expectException(Tinebase_Exception_SystemGeneric::class);
        $export->generate();
    }

    public function testExportNeedsTheExportGrant(): void
    {
        $container = $this->_getSharedFormContainer('sclever', [Tinebase_Model_Grants::GRANT_READ => true]);
        $this->_createFormWithResponses($container->getId());

        Tinebase_Core::setUser($this->_personas['sclever']);
        try {
            $export = $this->_getExport('forms_answers_csv', [$this->_form->getId()]);
            $this->expectException(Tinebase_Exception_SystemGeneric::class);
            $export->generate();
        } finally {
            Tinebase_Core::setUser($this->_originalTestUser);
        }
    }

    /**
     * header: received, from, language, the questions name, room and licence plate (only shown for a double room)
     */
    protected function _assertAnswerRows(array $rows): void
    {
        self::assertCount(4, $rows);
        self::assertSame(['Received', 'From', 'Language', 'Name', 'Room', 'Licence plate'], $rows[0]);

        $anna = $this->_getRowByName($rows, 'Anna');
        self::assertNotEmpty($anna[0]);
        self::assertSame(Tinebase_Core::getUser()->accountDisplayName, $anna[1]);
        self::assertSame('German', $anna[2]);
        // the response is in German, the export in English: the current text of the option in English
        self::assertSame('Single room', $anna[4]);
        self::assertSame('', $anna[5]);

        $bob = $this->_getRowByName($rows, 'Bob');
        self::assertSame(['Double room', 'HH-AB 123'], array_slice($bob, 4));
    }

    /**
     * header, the number of responses, then per question the number of its answers and its rows
     */
    protected function _assertEvaluationRows(array $rows): void
    {
        self::assertSame(['Question', 'Answer', 'Count', 'Percent', 'Value'], $rows[0]);
        self::assertEquals(['Responses', '', 3, '', ''], $rows[1]);
        $byLabel = [];
        foreach (array_slice($rows, 2) as $row) {
            $byLabel[$row[0] . ': ' . $row[1]] = array_slice($row, 2);
        }
        self::assertEquals([3, 100, ''], $byLabel['Name: Answered']);
        self::assertEquals([1, 33.3, ''], $byLabel['Name: Bob']);
        self::assertEquals([3, 100, ''], $byLabel['Room: Answered']);
        self::assertEquals([2, 66.7, ''], $byLabel['Room: Single room']);
        self::assertEquals([1, 33.3, ''], $byLabel['Room: Double room']);
        self::assertEquals([1, 33.3, ''], $byLabel['Licence plate: Answered']);
        self::assertEquals([1, 100, ''], $byLabel['Licence plate: HH-AB 123']);
    }

    protected function _getRowByName(array $rows, string $name): array
    {
        foreach ($rows as $row) {
            if (($row[3] ?? null) === $name) {
                return $row;
            }
        }
        self::fail('no row of ' . $name);
    }

    /**
     * Anna (single room), Bob (double room with licence plate) and "=1+1" (single room)
     */
    protected function _createFormWithResponses(?string $containerId = null): void
    {
        $this->_form = $this->_createAppForm($containerId);
        foreach ([
            ['Anna', 'single', []],
            ['Bob', 'double', [[
                Forms_Model_Answer::FLD_ITEM_ID     => $this->_ids['car'],
                Forms_Model_Answer::FLD_VALUE_TEXT  => 'HH-AB 123',
            ]]],
            ['=1+1', 'single', []],
        ] as [$name, $room, $more]) {
            $this->_asOwner(fn() => Forms_Controller_FormResponse::getInstance()->create(new Forms_Model_FormResponse([
                Forms_Model_FormResponse::FLD_FORM_ID       => $this->_form->getId(),
                Forms_Model_FormResponse::FLD_OWNER_MODEL   => Forms_Model_Form::class,
                Forms_Model_FormResponse::FLD_OWNER_ID      => $this->_form->getId(),
                Forms_Model_FormResponse::FLD_LANGUAGE      => 'de',
                Forms_Model_FormResponse::FLD_ANSWERS       => $this->_getAnswersData($name, $room, $more),
            ])));
        }
    }

    protected function _getExport(
        string $definitionName,
        array $formIds,
        string $locale = 'en'
    ): Tinebase_Export_Abstract {
        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_Form::class, [
            ['field' => 'id', 'operator' => 'in', 'value' => $formIds],
        ]);
        return Tinebase_Export::factory($filter, [
            'definitionId'  => Tinebase_ImportExportDefinition::getInstance()->getByName($definitionName)->getId(),
            'locale'        => $locale,
        ], Forms_Controller_Form::getInstance());
    }

    protected function _generateCsv(Tinebase_Export_Abstract $export): array
    {
        $export->generate();
        $fh = fopen('php://memory', 'r+');
        $export->write($fh);
        rewind($fh);
        $rows = [];
        while (false !== ($row = fgetcsv($fh, null, ';', '"', '\\'))) {
            $rows[] = $row;
        }
        fclose($fh);
        return $rows;
    }

    protected function _generateSpreadsheet(
        Tinebase_Export_Abstract $export,
        string $extension
    ): \PhpOffice\PhpSpreadsheet\Spreadsheet {
        $export->generate();
        $file = Tinebase_TempFile::getTempPath() . '.' . $extension;
        try {
            $export->write($file);
            return IOFactory::load($file);
        } finally {
            @unlink($file);
        }
    }
}
