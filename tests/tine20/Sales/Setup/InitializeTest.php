<?php

/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Sales
 * @subpackage  Setup
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Cornelius Weiß <c.weiss@metaways.de>
 */

declare(strict_types=1);

/**
 * Test class for Sales_Setup_Initialize
 */
class Sales_Setup_InitializeTest extends TestCase
{
    /**
     * the code list of the units of measure: all units with their localizations, without system notes and modlog,
     * the controllers write notes and modlog again afterwards
     */
    public function testInitializeEDocumentUnitOfMeasure(): void
    {
        $db = Tinebase_Core::getDb();
        $uomTable = SQL_TABLE_PREFIX . Sales_Model_EDocument_UnitOfMeasure::TABLE_NAME;
        $localizationTable = $uomTable . '_localization';
        // in the test transaction: rolled back afterwards
        $db->query('SET FOREIGN_KEY_CHECKS = 0');
        $db->delete($localizationTable);
        $db->delete($uomTable);
        $db->query('SET FOREIGN_KEY_CHECKS = 1');
        $count = fn(string $sql) => (int)$db->query($sql)->fetchColumn();
        $models = $db->quote([Sales_Model_EDocument_UnitOfMeasure::class,
            Sales_Model_EDocument_UnitOfMeasureLocalization::class]);
        $modlogSql = 'SELECT COUNT(*) FROM ' . SQL_TABLE_PREFIX . "timemachine_modlog WHERE record_type IN ($models)";
        $notesSql = 'SELECT COUNT(*) FROM ' . SQL_TABLE_PREFIX . "notes WHERE record_model IN ($models)";
        $modlogBefore = $count($modlogSql);
        $notesBefore = $count($notesSql);

        Sales_Setup_Initialize::initializeEDocumentUnitOfMeasure();

        $uomCount = $count("SELECT COUNT(*) FROM $uomTable");
        $this->assertGreaterThan(1700, $uomCount);
        $this->assertSame(7, $count("SELECT COUNT(*) FROM $uomTable WHERE active = 1"));
        $this->assertSame($uomCount, $count("SELECT COUNT(*) FROM $localizationTable WHERE language = 'en'"));
        $this->assertSame($uomCount, $count("SELECT COUNT(*) FROM $localizationTable WHERE language = 'de'"));
        $this->assertSame(0, $count("SELECT COUNT(*) FROM $uomTable WHERE created_by IS NULL"));
        $this->assertSame(0, $count("SELECT COUNT(*) FROM $uomTable WHERE creation_time IS NULL"));
        $this->assertSame($modlogBefore, $count($modlogSql), 'no modlog for the code list');
        $this->assertSame($notesBefore, $count($notesSql), 'no system notes for the code list');

        $hour = Sales_Controller_EDocument_UnitOfMeasure::getInstance()->getByCode('HUR');
        Tinebase_Record_Expander::expandRecord($hour);
        $this->assertSame('Stunde', $hour->{Sales_Model_EDocument_UnitOfMeasure::FLD_NAME}
            ->find(Sales_Model_EDocument_UnitOfMeasureLocalization::FLD_LANGUAGE, 'de')
            ?->{Sales_Model_EDocument_UnitOfMeasureLocalization::FLD_TEXT});

        $controllers = [
            Sales_Controller_EDocument_UnitOfMeasure::getInstance(),
            Sales_Controller_EDocument_UnitOfMeasureLocalization::getInstance(),
        ];
        foreach ($controllers as $controller) {
            $this->assertTrue($controller->useNotes(), get_class($controller) . ': notes again');
            $this->assertTrue($controller->modlogActive(), get_class($controller) . ': modlog again');
        }
    }

    /**
     * the code list VATEX: all codes with their localizations, without system notes and modlog - also when it runs
     * again on the existing codes (the update path, e.g. Sales update 17); the controllers write notes and modlog again
     * afterwards
     */
    public function testInitializeEDocumentVATEX(): void
    {
        $db = Tinebase_Core::getDb();
        $vatexTable = SQL_TABLE_PREFIX . Sales_Model_EDocument_VATEX::TABLE_NAME;
        $localizationTable = $vatexTable . '_localization';
        $count = fn(string $sql) => (int)$db->query($sql)->fetchColumn();
        // the install created the code list: the import has to create the same again
        $vatexCount = $count("SELECT COUNT(*) FROM $vatexTable");
        $localizationCount = $count("SELECT COUNT(*) FROM $localizationTable");
        $this->assertGreaterThan(50, $vatexCount);
        // in the test transaction: rolled back afterwards
        $db->query('SET FOREIGN_KEY_CHECKS = 0');
        $db->delete($localizationTable);
        $db->delete($vatexTable);
        $db->query('SET FOREIGN_KEY_CHECKS = 1');
        $models = $db->quote([Sales_Model_EDocument_VATEX::class, Sales_Model_EDocument_VATEXLocalization::class]);
        $modlogSql = 'SELECT COUNT(*) FROM ' . SQL_TABLE_PREFIX . "timemachine_modlog WHERE record_type IN ($models)";
        $notesSql = 'SELECT COUNT(*) FROM ' . SQL_TABLE_PREFIX . "notes WHERE record_model IN ($models)";
        $modlogBefore = $count($modlogSql);
        $notesBefore = $count($notesSql);

        foreach (['create', 'update'] as $run) {
            Sales_Setup_Initialize::initializeEDocumentVATEX();

            $this->assertSame($vatexCount, $count("SELECT COUNT(*) FROM $vatexTable"), $run);
            $this->assertSame($localizationCount, $count("SELECT COUNT(*) FROM $localizationTable"), $run);
            $this->assertSame(0, $count("SELECT COUNT(*) FROM $vatexTable WHERE created_by IS NULL"), $run);
            $this->assertSame($modlogBefore, $count($modlogSql), "$run: no modlog for the code list");
            $this->assertSame($notesBefore, $count($notesSql), "$run: no system notes for the code list");
        }

        $vatex = Sales_Controller_EDocument_VATEX::getInstance()->getByCode('vatex-eu-ae');
        Tinebase_Record_Expander::expandRecord($vatex);
        foreach (['en', 'de'] as $lang) {
            $this->assertNotEmpty($vatex->{Sales_Model_EDocument_VATEX::FLD_NAME}
                ->find(Sales_Model_EDocument_VATEXLocalization::FLD_LANGUAGE, $lang)
                ?->{Sales_Model_EDocument_VATEXLocalization::FLD_TEXT}, "name of vatex-eu-ae in $lang");
        }

        $controllers = [
            Sales_Controller_EDocument_VATEX::getInstance(),
            Sales_Controller_EDocument_VATEXLocalization::getInstance(),
        ];
        foreach ($controllers as $controller) {
            $this->assertTrue($controller->useNotes(), get_class($controller) . ': notes again');
            $this->assertTrue($controller->modlogActive(), get_class($controller) . ': modlog again');
        }
    }
}
