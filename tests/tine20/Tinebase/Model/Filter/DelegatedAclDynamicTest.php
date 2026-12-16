<?php

/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     Tinebase
 * @subpackage  Filter
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

declare(strict_types=1);

use Tinebase_Model_Filter_DelegatedAclDynamicTestRecord as TestRecord;
use Tinebase_Model_Filter_DelegatedAclDynamicTestChild as TestChild;
use Tinebase_Controller_Record_Abstract as RecordController;
use HumanResources_Model_DivisionGrants as DivisionGrants;

/**
 * tests for the acl delegation to a dynamic record field (contact or employee)
 */
class Tinebase_Model_Filter_DelegatedAclDynamicTest extends TestCase
{
    /**
     * @var array<string, TestRecord> holder name => test record
     */
    protected array $_records = [];

    protected Tinebase_Controller_Filter_DelegatedAclDynamicTestRecord $_ctrl;

    protected function setUp(): void
    {
        parent::setUp();

        // a temporary table doesn't commit the test transaction
        $db = Tinebase_Core::getDb();
        $table = $db->quoteIdentifier(SQL_TABLE_PREFIX . TestRecord::TABLE_NAME);
        $db->query('DROP TEMPORARY TABLE IF EXISTS ' . $table);
        // same collation as the other tables, the acl filter compares ids of them
        $collation = $db->fetchOne(
            'SELECT TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [SQL_TABLE_PREFIX . 'addressbook']
        );
        $db->query('CREATE TEMPORARY TABLE ' . $table . ' (`id` varchar(40) NOT NULL, ' .
            '`holder_model` varchar(255) DEFAULT NULL, `holder_id` varchar(40) DEFAULT NULL, ' .
            // is_deleted: the join of a nested delegation (Tinebase_Model_Filter_DelegatedAcl) checks it
            '`container_id` varchar(40) DEFAULT NULL, `is_deleted` tinyint(1) NOT NULL DEFAULT 0, ' .
            'PRIMARY KEY (`id`))' .
            ($collation ? ' COLLATE ' . $collation : ''));
        $childTable = $db->quoteIdentifier(SQL_TABLE_PREFIX . TestChild::TABLE_NAME);
        $db->query('DROP TEMPORARY TABLE IF EXISTS ' . $childTable);
        $db->query('CREATE TEMPORARY TABLE ' . $childTable . ' (`id` varchar(40) NOT NULL, ' .
            '`record_id` varchar(40) DEFAULT NULL, `name` varchar(255) DEFAULT NULL, PRIMARY KEY (`id`))' .
            ($collation ? ' COLLATE ' . $collation : ''));

        $this->_ctrl = Tinebase_Controller_Filter_DelegatedAclDynamicTestRecord::getInstance();
    }

    protected function tearDown(): void
    {
        $db = Tinebase_Core::getDb();
        $db->query('DROP TEMPORARY TABLE IF EXISTS ' .
            $db->quoteIdentifier(SQL_TABLE_PREFIX . TestRecord::TABLE_NAME));
        $db->query('DROP TEMPORARY TABLE IF EXISTS ' .
            $db->quoteIdentifier(SQL_TABLE_PREFIX . TestChild::TABLE_NAME));
        Tinebase_Controller_Filter_DelegatedAclDynamicTestRecord::destroyInstance();
        Tinebase_Controller_Filter_DelegatedAclDynamicTestChild::destroyInstance();

        parent::tearDown();
    }

    /**
     * creates test records (as the test user) for contacts and employees with different grants of sclever:
     *
     * - contactRead:  read grant on the addressbook
     * - contactEdit:  read + edit grant on the addressbook
     * - contactNone:  no grant
     * - employeeRead: readEmployeeData grant on the division
     * - employeeOwn:  employee of sclever, readOwnData grant on the division
     * - employeeNone: no grant
     */
    protected function _createTestRecords(): void
    {
        $grantsData = [
            'contactRead' => [Tinebase_Model_Grants::GRANT_READ],
            'contactEdit' => [Tinebase_Model_Grants::GRANT_READ, Tinebase_Model_Grants::GRANT_EDIT],
            'contactNone' => [],
        ];
        foreach ($grantsData as $name => $grants) {
            $container = $this->_getTestContainer(
                Addressbook_Config::APP_NAME,
                Addressbook_Model_Contact::class,
                true,
                $name . Tinebase_Record_Abstract::generateUID(8)
            );
            $this->_setScleverGrants($container, $grants);
            $contact = Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
                'n_family' => $name,
                'container_id' => $container->getId(),
            ]));
            $this->_records[$name] = $this->_ctrl->create(new TestRecord([
                TestRecord::FLD_HOLDER_MODEL => Addressbook_Model_Contact::class,
                TestRecord::FLD_HOLDER_ID => $contact->getId(),
            ]));
        }

        $grantsData = [
            'employeeRead' => [DivisionGrants::READ_EMPLOYEE_DATA],
            'employeeOwn'  => [DivisionGrants::READ_OWN_DATA],
            'employeeNone' => [],
        ];
        foreach ($grantsData as $name => $grants) {
            $division = HumanResources_Controller_Division::getInstance()->create(
                new HumanResources_Model_Division(['title' => $name . Tinebase_Record_Abstract::generateUID(8)])
            );
            $this->_setScleverGrants($division->container_id, $grants);
            $employee = $this->_getEmployee($name, $division);
            $this->_records[$name] = $this->_ctrl->create(new TestRecord([
                TestRecord::FLD_HOLDER_MODEL => HumanResources_Model_Employee::class,
                TestRecord::FLD_HOLDER_ID => $employee->getId(),
            ]));
        }
    }

    /**
     * creates test records without holder (container fallback) in folders with different grants of sclever:
     *
     * - folderRead: read grant on the folder
     * - folderEdit: read + edit grant on the folder
     * - folderNone: no grant
     */
    protected function _createFolderRecords(): void
    {
        $grantsData = [
            'folderRead' => [Tinebase_Model_Grants::GRANT_READ],
            'folderEdit' => [Tinebase_Model_Grants::GRANT_READ, Tinebase_Model_Grants::GRANT_EDIT],
            'folderNone' => [],
        ];
        foreach ($grantsData as $name => $grants) {
            $container = $this->_getTestContainer(
                Tinebase_Config::APP_NAME,
                TestRecord::class,
                true,
                $name . Tinebase_Record_Abstract::generateUID(8)
            );
            $this->_setScleverGrants($container, $grants);
            $this->_records[$name] = $this->_ctrl->create(new TestRecord([
                TestRecord::FLD_CONTAINER_ID => $container->getId(),
            ]));
        }
    }

    /**
     * returns an employee in $division, for 'employeeOwn' the employee of sclever
     */
    protected function _getEmployee(
        string $name,
        HumanResources_Model_Division $division
    ): HumanResources_Model_Employee {
        $employeeCtrl = HumanResources_Controller_Employee::getInstance();
        $sclever = $this->_personas['sclever'];

        if ('employeeOwn' === $name) {
            // the demo data might already contain the employee of sclever
            $employee = $employeeCtrl->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
                HumanResources_Model_Employee::class,
                [['field' => 'account_id', 'operator' => 'equals', 'value' => $sclever->getId()]]
            ))->getFirstRecord();
            if ($employee) {
                $employee->division_id = $division->getId();
                return $employeeCtrl->update($employee);
            }
        }

        return $employeeCtrl->create(new HumanResources_Model_Employee([
            'number' => random_int(900000, 999999),
            'n_fn' => $name,
            'n_family' => $name,
            'account_id' => 'employeeOwn' === $name ? $sclever->getId() : null,
            'employment_begin' => Tinebase_DateTime::now()->subMonth(1),
            'division_id' => $division->getId(),
        ]));
    }

    /**
     * all grants for the test user, only $grants for sclever, nothing for anyone else
     */
    protected function _setScleverGrants($container, array $grants): void
    {
        $container = Tinebase_Container::getInstance()->getContainerById($container);
        $grantClass = $container->getGrantClass();
        $adminGrants = ['account_id' => Tinebase_Core::getUser()->getId(), 'account_type' => 'user'];
        foreach ($grantClass::getAllGrants() as $grant) {
            $adminGrants[$grant] = true;
        }
        $scleverGrants = ['account_id' => $this->_personas['sclever']->getId(), 'account_type' => 'user'];
        foreach ($grants as $grant) {
            $scleverGrants[$grant] = true;
        }
        Tinebase_Container::getInstance()->setGrants(
            $container,
            new Tinebase_Record_RecordSet($grantClass, [$adminGrants, $scleverGrants]),
            true
        );
    }

    protected function _getNames(array $ids): array
    {
        $names = [];
        foreach ($this->_records as $name => $record) {
            if (in_array($record->getId(), $ids)) {
                $names[] = $name;
            }
        }
        sort($names);
        return $names;
    }

    public function testSearchAppliesAclOfDelegateModels()
    {
        $this->_createTestRecords();

        $this->assertCount(6, $this->_ctrl->search(null, null, false, true), 'test user should see all records');

        Tinebase_Core::setUser($this->_personas['sclever']);

        $this->assertSame(
            ['contactEdit', 'contactRead', 'employeeOwn', 'employeeRead'],
            $this->_getNames($this->_ctrl->search(null, null, false, true))
        );

        // the delegate controllers apply their own grants for the action
        $this->assertSame(
            ['contactEdit'],
            $this->_getNames($this->_ctrl->search(null, null, false, true, RecordController::ACTION_UPDATE))
        );

        // works also in combination with other filters
        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(TestRecord::class, [
            [
                'field' => TestRecord::FLD_HOLDER_MODEL,
                'operator' => 'equals',
                'value' => HumanResources_Model_Employee::class,
            ],
        ]);
        $this->assertSame(
            ['employeeOwn', 'employeeRead'],
            $this->_getNames($this->_ctrl->search($filter, null, false, true))
        );
        $this->assertSame(2, $this->_ctrl->searchCount($filter));
    }

    public function testGetAndCheckGrantDelegateToRecordModel()
    {
        $this->_createTestRecords();

        Tinebase_Core::setUser($this->_personas['sclever']);

        foreach (['contactRead', 'contactEdit', 'employeeRead', 'employeeOwn'] as $name) {
            $id = $this->_records[$name]->getId();
            $this->assertSame($id, $this->_ctrl->get($id)->getId());
        }
        foreach (['contactNone', 'employeeNone'] as $name) {
            try {
                $this->_ctrl->get($this->_records[$name]->getId());
                $this->fail('sclever must not get ' . $name);
            } catch (Tinebase_Exception_AccessDenied) {
            }
        }

        $this->assertTrue(
            $this->_ctrl->checkGrant($this->_records['contactEdit'], RecordController::ACTION_UPDATE, false)
        );
        $this->assertFalse(
            $this->_ctrl->checkGrant($this->_records['contactRead'], RecordController::ACTION_UPDATE, false)
        );
        $this->assertFalse(
            $this->_ctrl->checkGrant($this->_records['employeeRead'], RecordController::ACTION_UPDATE, false)
        );
    }

    /**
     * filters "<field>~<model>" as created by the client for dynamic record fields
     */
    public function testFilterOfDelegateModel()
    {
        $this->_createTestRecords();
        $contact = Addressbook_Controller_Contact::getInstance()->get(
            $this->_records['contactRead']->getIdFromProperty(TestRecord::FLD_HOLDER_ID)
        );

        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(TestRecord::class, [
            [
                'field' => TestRecord::FLD_HOLDER_ID . '~' . Addressbook_Model_Contact::class,
                'operator' => 'definedBy',
                'value' => [['field' => 'container_id', 'operator' => 'equals', 'value' => $contact->getIdFromProperty('container_id')]],
            ],
        ]);
        $this->assertSame(['contactRead'], $this->_getNames($this->_ctrl->search($filter, null, false, true)));

        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(TestRecord::class, [
            [
                'field' => TestRecord::FLD_HOLDER_ID . '~' . HumanResources_Model_Employee::class,
                'operator' => 'in',
                'value' => [
                    $this->_records['employeeRead']->getIdFromProperty(TestRecord::FLD_HOLDER_ID),
                    $contact->getId(),
                ],
            ],
        ]);
        $this->assertSame(
            ['employeeRead'],
            $this->_getNames($this->_ctrl->search($filter, null, false, true)),
            'the contact id must not match, it is no employee'
        );
    }

    /**
     * a model with a container and a dynamic delegate acl field: a record without holder has the grants of its
     * folder, a record with holder the grants of the holder (and no folder)
     */
    public function testRecordsWithoutDelegateHaveTheGrantsOfTheirContainer()
    {
        $this->_createTestRecords();
        $this->_createFolderRecords();
        $this->assertEmpty($this->_records['contactRead']->{TestRecord::FLD_CONTAINER_ID}, 'a holder, no folder');

        $this->assertCount(9, $this->_ctrl->search(null, null, false, true), 'test user should see all records');

        Tinebase_Core::setUser($this->_personas['sclever']);

        $this->assertSame(
            ['contactEdit', 'contactRead', 'employeeOwn', 'employeeRead', 'folderEdit', 'folderRead'],
            $this->_getNames($this->_ctrl->search(null, null, false, true))
        );
        $this->assertSame(
            ['contactEdit', 'folderEdit'],
            $this->_getNames($this->_ctrl->search(null, null, false, true, RecordController::ACTION_UPDATE))
        );
        $this->assertSame(
            6,
            $this->_ctrl->searchCount(Tinebase_Model_Filter_FilterGroup::getFilterForModel(TestRecord::class, []))
        );

        $id = $this->_records['folderRead']->getId();
        $this->assertSame($id, $this->_ctrl->get($id)->getId());
        try {
            $this->_ctrl->get($this->_records['folderNone']->getId());
            $this->fail('sclever must not get folderNone');
        } catch (Tinebase_Exception_AccessDenied) {
        }
        $this->assertTrue(
            $this->_ctrl->checkGrant($this->_records['folderEdit'], RecordController::ACTION_UPDATE, false)
        );
        $this->assertFalse(
            $this->_ctrl->checkGrant($this->_records['folderRead'], RecordController::ACTION_UPDATE, false)
        );
        $this->assertFalse(
            $this->_ctrl->checkGrant(new TestRecord([], true), RecordController::ACTION_GET, false),
            'neither holder nor folder'
        );

        // the account grants come from the folder or the holder
        Tinebase_Record_Expander_DataRequest_AccountGrants::clearCache();
        $records = new Tinebase_Record_RecordSet(TestRecord::class, [
            $this->_records['folderRead'],
            $this->_records['folderEdit'],
            $this->_records['contactEdit'],
        ]);
        (new Tinebase_Record_Expander(TestRecord::class, [
            Tinebase_Record_Expander::EXPANDER_PROPERTY_CLASSES => [
                Tinebase_Record_Expander::PROPERTY_CLASS_ACCOUNT_GRANTS => [],
            ],
        ]))->expand($records);
        Tinebase_Record_Expander_DataRequest_AccountGrants::clearCache();
        foreach (['folderRead' => false, 'folderEdit' => true, 'contactEdit' => true] as $name => $edit) {
            $grants = $records->getById($this->_records[$name]->getId())->{TestRecord::FLD_ACCOUNT_GRANTS};
            $this->assertTrue((bool)$grants->{Tinebase_Model_Grants::GRANT_READ}, $name);
            $this->assertSame($edit, (bool)$grants->{Tinebase_Model_Grants::GRANT_EDIT}, $name);
        }
    }

    /**
     * a model delegating its acl to a model with a dynamic delegate acl field (nested delegation): a child has the
     * acl of the holder or of the folder of its record
     */
    public function testNestedDelegationToADynamicDelegate()
    {
        $this->_createTestRecords();
        $this->_createFolderRecords();
        $childCtrl = Tinebase_Controller_Filter_DelegatedAclDynamicTestChild::getInstance();
        $children = [];
        foreach ($this->_records as $name => $record) {
            $children[$name] = $childCtrl->create(new TestChild([
                TestChild::FLD_RECORD_ID => $record->getId(),
                TestChild::FLD_NAME => $name,
            ]));
        }
        $childNames = function (array $ids) use ($children): array {
            $names = array_keys(array_filter($children, fn($child) => in_array($child->getId(), $ids)));
            sort($names);
            return $names;
        };

        $this->assertCount(9, $childCtrl->search(null, null, false, true), 'test user should see all children');

        Tinebase_Core::setUser($this->_personas['sclever']);

        $this->assertSame(
            ['contactEdit', 'contactRead', 'employeeOwn', 'employeeRead', 'folderEdit', 'folderRead'],
            $childNames($childCtrl->search(null, null, false, true))
        );
        $this->assertSame(
            ['contactEdit', 'folderEdit'],
            $childNames($childCtrl->search(null, null, false, true, RecordController::ACTION_UPDATE))
        );

        $id = $children['folderRead']->getId();
        $this->assertSame($id, $childCtrl->get($id)->getId());
        foreach (['contactNone', 'folderNone'] as $name) {
            try {
                $childCtrl->get($children[$name]->getId());
                $this->fail('sclever must not get the child of ' . $name);
            } catch (Tinebase_Exception_AccessDenied) {
            }
        }
    }

    /**
     * getMultiple applies the delegated acl - of the holders, of the folders (container fallback) and of the records
     * of the children (nested delegation), not only the container ids of the user
     */
    public function testGetMultipleAppliesDelegatedAcl()
    {
        $this->_createTestRecords();
        $this->_createFolderRecords();
        $childCtrl = Tinebase_Controller_Filter_DelegatedAclDynamicTestChild::getInstance();
        $childIds = [];
        foreach ($this->_records as $name => $record) {
            $childIds[$name] = $childCtrl->create(new TestChild([
                TestChild::FLD_RECORD_ID => $record->getId(),
                TestChild::FLD_NAME => $name,
            ]))->getId();
        }
        $ids = array_map(fn($record) => $record->getId(), $this->_records);

        Tinebase_Core::setUser($this->_personas['sclever']);

        $visible = ['contactEdit', 'contactRead', 'employeeOwn', 'employeeRead', 'folderEdit', 'folderRead'];
        $this->assertSame($visible, $this->_getNames($this->_ctrl->getMultiple(array_values($ids))->getArrayOfIds()));
        $children = array_keys(array_intersect(
            $childIds,
            $childCtrl->getMultiple(array_values($childIds))->getArrayOfIds()
        ));
        sort($children);
        $this->assertSame($visible, $children);
        $this->assertCount(9, $this->_ctrl->getMultiple(array_values($ids), true), 'ignoreACL: all records');
        $this->assertCount(0, $this->_ctrl->getMultiple([$ids['contactNone'], $ids['folderNone']]));
    }

    public function testDelegateModelNotAvailable()
    {
        $record = new TestRecord([
            TestRecord::FLD_HOLDER_MODEL => Tinebase_Model_FullUser::class,
            TestRecord::FLD_HOLDER_ID => Tinebase_Core::getUser()->getId(),
        ], true);

        $this->assertFalse($this->_ctrl->checkGrant($record, RecordController::ACTION_GET, false));
        $this->expectException(Tinebase_Exception_AccessDenied::class);
        $this->_ctrl->checkGrant($record, RecordController::ACTION_GET);
    }

    public function testUpdateToOtherDelegateModelChecksCreateGrant()
    {
        $this->_createTestRecords();
        $record = $this->_records['contactEdit'];
        $employeeRecord = $this->_records['employeeRead'];

        Tinebase_Core::setUser($this->_personas['sclever']);

        // sclever may edit the contact, but not add to the division of the employee
        $record->{TestRecord::FLD_HOLDER_MODEL} = HumanResources_Model_Employee::class;
        $record->{TestRecord::FLD_HOLDER_ID} = $employeeRecord->getIdFromProperty(TestRecord::FLD_HOLDER_ID);
        $this->expectException(Tinebase_Exception_AccessDenied::class);
        $this->_ctrl->update($record);
    }
}
