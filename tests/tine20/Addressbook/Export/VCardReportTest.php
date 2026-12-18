<?php
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Addressbook
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2020 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 * 
 */

/**
 * Addressbook_Export_VCardReport
 */
class Addressbook_Export_VCardReportTest extends Calendar_TestCase
{
    protected const EXPORT_FOLDER = '/Filemanager/folders/shared/unittestexport';

    protected $_testContainer = null;

    public function tearDown(): void
    {
        $this->_deleteCommittedTestData();

        parent::tearDown();
    }

    /**
     * the test commits its data (_testNeedsTransaction()), so the rollback of the tearDown doesn't remove it: purge the
     * contacts of the test address book, delete the address book and the export folder. Otherwise they stay for all
     * later tests of the PHPUnit process - e.g. Calendar_TestCase::tearDown() purges the containers marked as deleted
     * and fails on the foreign key of the contacts if something marks this address book as deleted
     */
    protected function _deleteCommittedTestData(): void
    {
        if (null !== $this->_testContainer) {
            $contactController = Addressbook_Controller_Contact::getInstance();
            $contactIds = $contactController->search(new Addressbook_Model_ContactFilter([
                ['field' => 'container_id', 'operator' => 'equals', 'value' => $this->_testContainer->getId()],
            ]), null, false, true);
            $oldPurgeRecords = $contactController->purgeRecords(true);
            try {
                $contactController->delete($contactIds);
            } finally {
                $contactController->purgeRecords($oldPurgeRecords);
            }
            // marks the address book as deleted - Calendar_TestCase::tearDown() purges it
            Tinebase_Container::getInstance()->deleteContainer($this->_testContainer, true);
            $this->_testContainer = null;
        }

        $fileSystem = Tinebase_FileSystem::getInstance();
        if ($fileSystem->isDir(self::EXPORT_FOLDER)) {
            $fileSystem->rmdir(self::EXPORT_FOLDER, true);
        }
    }

    public function testExportContainerToFilemanager()
    {
        $this->_testNeedsTransaction();

        $this->_importDemoData(
            'Addressbook',
            Addressbook_Model_Contact::class, [
            'definition' => 'adb_tine_import_csv',
            'file' => 'Contact.csv',
            'duplicateResolveStrategy' => 'keep', // we want the duplicates!
        ], $this->_getTestAddressbook()
        );

        // export container to filemanager path
        $definition = Tinebase_ImportExportDefinition::getInstance()->getByName('adb_default_vcard_report');
        Tinebase_FileSystem::getInstance()->mkdir(self::EXPORT_FOLDER);
        $fileLocation = new Tinebase_Model_Tree_FileLocation([
            Tinebase_Model_Tree_FileLocation::FLD_TYPE      => Tinebase_Model_Tree_FileLocation::TYPE_FM_NODE,
            Tinebase_Model_Tree_FileLocation::FLD_FM_PATH   => '/shared/unittestexport/',
        ]);
        $exporter = Tinebase_Export::factory(null, [
            'definitionId' => $definition->getId(),
            'sources' => [
                $this->_getTestAddressbook()->toArray()
            ],
            'target' => $fileLocation->toArray(),
        ], null);
        $exporter->generate();
        $exporter->save();

        // check if file exists in path and has the right contents
        $exportFilenamePath = 'Filemanager/folders/shared/unittestexport/0_'
            . str_replace([' ', DIRECTORY_SEPARATOR], '', $this->_getTestAddressbook()->name . '.vcf');
        $vcf = file_get_contents('tine20:///' . $exportFilenamePath);
        self::assertStringContainsString('Platz der Deutschen Einheit 4', $vcf);
        self::assertStringContainsString('BEGIN:VCARD', $vcf);
        self::assertEquals(7, substr_count($vcf, 'BEGIN:VCARD'),
            'expected 7 contacts');
    }

    protected function _getTestAddressbook()
    {
        if ($this->_testContainer === null) {
            $this->_testContainer = $this->_getTestContainer('Addressbook', Addressbook_Model_Contact::class);
        }
        return $this->_testContainer;
    }
}
