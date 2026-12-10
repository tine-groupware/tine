<?php
/**
 * Tine 2.0 - http://www.tine20.com
 *
 * Test class for Tinebase_ModelConfiguration, using the test class from hr
 *
 * @package     Tinebase
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2013-2024 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Alexander Stintzing <a.stintzing@metaways.de>
 */
class Tinebase_ModelConfigurationTest extends TestCase
{
    protected function setUp(): void
    {
        if (! Tinebase_Application::getInstance()->isInstalled('Timetracker')) {
            self::markTestSkipped('Timetracker is needed for the tests');
        }

        parent::setUp();
    }

    protected function tearDown(): void
    {
        if (Tinebase_Application::getInstance()->getApplicationsByState(Tinebase_Application::DISABLED)
                ->filter('name', 'Sales')->count() === 1) {
            Tinebase_Application::getInstance()->setApplicationStatus('Sales', Tinebase_Application::ENABLED);
        }

        parent::tearDown();

        // reset mc config to prevent problems with following tests
        $customer = new Timetracker_Model_Timeaccount([], true);
        $customer->resetConfiguration();
    }

    /**
     * tests if the modelconfiguration gets created for the traditional models
     */
    public function testModelCreationTraditional()
    {
        $contact = new Addressbook_Model_Industry([], true);
        $cObj = $contact->getConfiguration();

        // at first this is just null
        $this->assertNull($cObj);
    }

    /**
     * testModelConfigWithDisabledRelationApp
     */
    public function testModelConfigWithDisabledRelationApp()
    {
        $sales = Tinebase_Application::getInstance()->getApplicationByName('Sales');
        Tinebase_Application::getInstance()->setApplicationStatus($sales->getId(),
            Tinebase_Application::DISABLED);
        Tinebase_ModelConfiguration::resetAvailableApps();
        Timetracker_Model_Timeaccount::resetConfiguration();
        $cObj = Timetracker_Model_Timeaccount::getConfiguration();
        $fields = $cObj->getFields();
        $found = false;
        foreach ($fields as $name => $field) {
            if ($name === 'contract') {
                self::assertTrue(!isset($field['label']) || $field['label'] === null,
                    'contract field should have no label: ' . print_r($field, true));
                $found = true;
            }
        }
        self::assertTrue($found);
        $filterModel = $cObj->getFilterModel();
        self::assertGreaterThan(10, count($filterModel['_filterModel']));
        foreach ($filterModel['_filterModel'] as $name => $filter) {
            if ($name === 'contract') {
                self::fail('filter model should not contain contract filter: ' . print_r($filter, true));
            }
        }
    }

    /**
     * testRelationCopyOmit
     */
    public function testRelationCopyOmit()
    {
        $timeaccount = new Timetracker_Model_Timeaccount([], true);
        $cObj = $timeaccount->getConfiguration();
        $fields = $cObj->getFields();
        foreach ($fields as $name => $fieldconfig) {
            if ($name === 'relations') {
                self::assertTrue($fieldconfig['copyOmit'],
                    'TA relations should be omitted on copy: ' . print_r($fieldconfig, true));
            }
        }

        $task = new Tasks_Model_Task([], true);
        $cObj = $task->getConfiguration();
        $fields = $cObj->getFields();
        foreach ($fields as $name => $fieldconfig) {
            if ($name === 'relations') {
                self::assertFalse($fieldconfig['copyOmit'],
                    'Tasks_Model_Task relations should not be omitted on copy: ' . print_r($fieldconfig, true));
            }
        }
    }

    public function testRelationFilter()
    {
        // do not have generic "Relation" filter
        $record = new Sales_Model_OrderConfirmation([], true);
        $cObj = $record->getConfiguration();

        $filterModel = $cObj->getFilterModel();
        self::assertFalse(isset($filterModel['_filterModel']['relations']), print_r($filterModel, true));
    }

    /**
     * test config value as default
     */
    public function testConfigViaDefault()
    {
        $invoice = new Sales_Model_Invoice([], true);
        $cObj = $invoice->getConfiguration();
        $fields = $cObj->getFields();
        self::assertTrue(isset($fields['sales_tax']['default']), print_r($fields['sales_tax'], true));
        self::assertEquals(19.0, $fields['sales_tax']['default'], print_r($fields['sales_tax'], true));
    }

    public function testModelExpanderWithoutRecordApp()
    {
        if (! Tinebase_Application::getInstance()->isInstalled('Inventory')) {
            self::markTestSkipped('Inventory is needed for the test');
        }
        if (! Tinebase_Application::getInstance()->isInstalled('Sales')) {
            self::markTestSkipped('Sales is needed for the test');
        }
        $inventoryMC = Inventory_Model_InventoryItem::getConfiguration();
        if ($inventoryMC->jsonExpander) {
            self::assertArrayHasKey('invoice', $inventoryMC->jsonExpander['properties'], print_r($inventoryMC->jsonExpander, true));
        }

        // disable Sales
        Tinebase_Application::getInstance()->setApplicationStatus('Sales', Tinebase_Application::DISABLED);
        Tinebase_ModelConfiguration::resetAvailableApps();
        Inventory_Model_InventoryItem::resetConfiguration();
        $inventoryMC = Inventory_Model_InventoryItem::getConfiguration();
        if ($inventoryMC->jsonExpander) {
            self::assertArrayNotHasKey('invoice', $inventoryMC->jsonExpander['properties'], print_r($inventoryMC->jsonExpander, true));
        }
    }

    /**
     * replicas must not create the cascade customfield of denormalized models themselves - they get it from the
     * primary via replication (else applying the primary's modlog fails with a duplicate entry)
     */
    public function testNoDenormalizationCascadeCustomFieldOnReplica()
    {
        if (! Tinebase_Application::getInstance()->isInstalled('Sales')) {
            self::markTestSkipped('Sales is needed for the test');
        }

        $db = Tinebase_Core::getDb();
        $cfTable = SQL_TABLE_PREFIX . 'customfield_config';
        $salesAppId = Tinebase_Application::getInstance()->getApplicationByName(Sales_Config::APP_NAME)->getId();
        $cfName = Tinebase_ModelConfiguration::CASCADE . Sales_Config::APP_NAME
            . Sales_Model_Document_Boilerplate::MODEL_NAME_PART;
        $where = [
            $db->quoteInto($db->quoteIdentifier('application_id') . ' = ?', $salesAppId),
            $db->quoteInto($db->quoteIdentifier('model') . ' = ?', Sales_Model_Boilerplate::class),
            $db->quoteInto($db->quoteIdentifier('name') . ' = ?', $cfName),
        ];
        $countCascadeCf = fn() => (int)$db->select()->from($cfTable, 'COUNT(*)')->where(implode(' AND ', $where))
            ->query()->fetchColumn();

        // state of a replica before the primary's customfield got replicated
        self::assertSame(1, $countCascadeCf(), 'cascade customfield should exist on the primary');
        $db->delete($cfTable, $where);
        Tinebase_CustomField::getInstance()->clearCacheForConfig();

        $replicaProp = new ReflectionProperty(Tinebase_Core::class, '_isReplicationSlave');
        $primaryProp = new ReflectionProperty(Tinebase_Core::class, '_isReplicationMaster');
        $oldReplica = $replicaProp->getValue();
        $oldPrimary = $primaryProp->getValue();
        try {
            $replicaProp->setValue(null, true);
            $primaryProp->setValue(null, false);

            Sales_Model_Document_Boilerplate::resetConfiguration();
            self::assertNotNull(Sales_Model_Document_Boilerplate::getConfiguration());
        } finally {
            $replicaProp->setValue(null, $oldReplica);
            $primaryProp->setValue(null, $oldPrimary);
        }

        self::assertSame(0, $countCascadeCf(), 'replica must not create the cascade customfield');
    }
}
