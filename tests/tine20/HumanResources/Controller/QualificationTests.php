<?php

/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     HumanResources
 * @subpackage  Test
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

declare(strict_types=1);

use HumanResources_Model_Qualification as Qualification;
use HumanResources_Model_QualificationAssignment as Assignment;
use HumanResources_Model_DivisionGrants as DivisionGrants;

/**
 * tests of the qualifications (catalog) and the qualifications of persons (employees, contacts)
 */
class HumanResources_Controller_QualificationTests extends HumanResources_TestCase
{
    protected HumanResources_Controller_Qualification $_qualificationCtrl;
    protected HumanResources_Controller_QualificationAssignment $_assignmentCtrl;

    /**
     * the features before the test (the config is not part of the test transaction)
     */
    protected $_originalFeatures = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->_qualificationCtrl = HumanResources_Controller_Qualification::getInstance();
        $this->_assignmentCtrl = HumanResources_Controller_QualificationAssignment::getInstance();
        $this->_originalFeatures = HumanResources_Config::getInstance()->get(HumanResources_Config::ENABLED_FEATURES)
            ->toArray();
        $this->_setFeatureForTest(HumanResources_Config::getInstance(), HumanResources_Config::FEATURE_QUALIFICATIONS);
        $this->_setFeatureForTest(
            HumanResources_Config::getInstance(),
            HumanResources_Config::FEATURE_QUALIFICATIONS_CONTACTS,
            false
        );
    }

    protected function tearDown(): void
    {
        if (null !== $this->_originalFeatures) {
            HumanResources_Config::getInstance()->set(
                HumanResources_Config::ENABLED_FEATURES,
                $this->_originalFeatures
            );
        }

        parent::tearDown();
    }

    protected function _enableContacts(): void
    {
        $this->_setFeatureForTest(
            HumanResources_Config::getInstance(),
            HumanResources_Config::FEATURE_QUALIFICATIONS_CONTACTS
        );
    }

    /**
     * a catalog (container) with all grants for the test user and $scleverGrants for sclever
     */
    protected function _createCatalog(array $scleverGrants = []): Tinebase_Model_Container
    {
        $catalog = $this->_getTestContainer(
            HumanResources_Config::APP_NAME,
            Qualification::class,
            true,
            'catalog ' . Tinebase_Record_Abstract::generateUID(8)
        );
        $this->_setGrants($catalog, $scleverGrants);
        return $catalog;
    }

    /**
     * all grants for the test user, only $scleverGrants for sclever, nothing for anyone else
     */
    protected function _setGrants($container, array $scleverGrants): void
    {
        $container = Tinebase_Container::getInstance()->getContainerById($container);
        $grantClass = $container->getGrantClass();
        $adminGrants = ['account_id' => Tinebase_Core::getUser()->getId(), 'account_type' => 'user'];
        foreach ($grantClass::getAllGrants() as $grant) {
            $adminGrants[$grant] = true;
        }
        $grants = [$adminGrants];
        if ($scleverGrants) {
            $grants[] = array_merge(
                ['account_id' => $this->_personas['sclever']->getId(), 'account_type' => 'user'],
                array_fill_keys($scleverGrants, true)
            );
        }
        Tinebase_Container::getInstance()->setGrants(
            $container,
            new Tinebase_Record_RecordSet($grantClass, $grants),
            true
        );
    }

    protected function _createQualification(
        ?Tinebase_Model_Container $catalog = null,
        array $data = []
    ): Qualification {
        return $this->_qualificationCtrl->create(new Qualification(array_merge([
            Qualification::FLD_CONTAINER_ID => ($catalog ?? $this->_createCatalog())->getId(),
            Qualification::FLD_NAME => 'First aid ' . Tinebase_Record_Abstract::generateUID(8),
        ], $data)));
    }

    protected function _createEmployeeInDivision(
        array $scleverGrants = [],
        ?string $loginName = null
    ): HumanResources_Model_Employee {
        $division = HumanResources_Controller_Division::getInstance()->create(new HumanResources_Model_Division([
            'title' => 'division ' . Tinebase_Record_Abstract::generateUID(8),
        ]));
        $this->_setGrants($division->container_id, $scleverGrants);
        $employee = $this->_getEmployee($loginName);
        $employee->division_id = $division->getId();
        if (null === $loginName) {
            $employee->account_id = null;
        }
        return HumanResources_Controller_Employee::getInstance()->create($employee);
    }

    protected function _createContact(array $scleverGrants = []): Addressbook_Model_Contact
    {
        $addressbook = $this->_getTestContainer(
            Addressbook_Config::APP_NAME,
            Addressbook_Model_Contact::class,
            true,
            'addressbook ' . Tinebase_Record_Abstract::generateUID(8)
        );
        $this->_setGrants($addressbook, $scleverGrants);
        return Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
            'n_family' => 'volunteer',
            'container_id' => $addressbook->getId(),
        ]));
    }

    protected function _createAssignment(
        Qualification $qualification,
        Tinebase_Record_Interface $holder,
        array $data = []
    ): Assignment {
        return $this->_assignmentCtrl->create(new Assignment(array_merge([
            Assignment::FLD_QUALIFICATION_ID => $qualification->getId(),
            Assignment::FLD_HOLDER_MODEL => $holder::class,
            Assignment::FLD_HOLDER_ID => $holder->getId(),
        ], $data)));
    }

    public function testValidUntilFromValidityOfQualification()
    {
        $qualification = $this->_createQualification(null, [Qualification::FLD_VALIDITY_MONTHS => 24]);
        $employee = $this->_createEmployeeInDivision();

        $assignment = $this->_createAssignment($qualification, $employee, [
            Assignment::FLD_ACQUIRED_DATE => '2026-01-15',
        ]);
        $this->assertSame('2028-01-15', $assignment->{Assignment::FLD_VALID_UNTIL}->format('Y-m-d'));
        $this->assertSame(
            HumanResources_Config::QUALIFICATION_ASSIGNMENT_STATUS_ACQUIRED,
            $assignment->{Assignment::FLD_STATUS}
        );

        // a given valid until is kept
        $assignment = $this->_createAssignment($qualification, $employee, [
            Assignment::FLD_ACQUIRED_DATE => '2026-01-15',
            Assignment::FLD_VALID_UNTIL => '2027-06-30',
        ]);
        $this->assertSame('2027-06-30', $assignment->{Assignment::FLD_VALID_UNTIL}->format('Y-m-d'));

        // unlimited
        $assignment = $this->_createAssignment($this->_createQualification(), $employee, [
            Assignment::FLD_ACQUIRED_DATE => '2026-01-15',
        ]);
        $this->assertNull($assignment->{Assignment::FLD_VALID_UNTIL});
    }

    public function testContactHolder()
    {
        $this->_enableContacts();
        $contact = $this->_createContact();
        $qualification = $this->_createQualification(null, [Qualification::FLD_ALLOW_CONTACTS => true]);

        $assignment = $this->_createAssignment($qualification, $contact);
        $this->assertSame($contact->getId(), $assignment->getIdFromProperty(Assignment::FLD_HOLDER_ID));
    }

    // NOTE: a failing create rolls back the test transaction - the expected exception has to be the last step

    public function testContactHolderRequiresFeature()
    {
        $contact = $this->_createContact();
        $qualification = $this->_createQualification(null, [Qualification::FLD_ALLOW_CONTACTS => true]);

        $this->expectException(Tinebase_Exception_SystemGeneric::class);
        $this->expectExceptionMessage(Tinebase_Translation::getTranslation(HumanResources_Config::APP_NAME)
            ->_('Qualifications can not be assigned to contacts.'));
        $this->_createAssignment($qualification, $contact);
    }

    public function testContactHolderRequiresQualificationSwitch()
    {
        $this->_enableContacts();
        $contact = $this->_createContact();
        $qualification = $this->_createQualification();

        $this->expectException(Tinebase_Exception_SystemGeneric::class);
        $this->expectExceptionMessage($qualification->getTitle());
        $this->_createAssignment($qualification, $contact);
    }

    public function testContactOfEmployeeIsRejected()
    {
        $this->_enableContacts();
        $qualification = $this->_createQualification(null, [Qualification::FLD_ALLOW_CONTACTS => true]);
        $this->_createEmployeeInDivision([], 'sclever');
        $contactOfEmployee = Addressbook_Controller_Contact::getInstance()->get(
            $this->_personas['sclever']->contact_id
        );

        $this->expectException(Tinebase_Exception_SystemGeneric::class);
        $this->_createAssignment($qualification, $contactOfEmployee);
    }

    public function testAclOfHolderAndCatalog()
    {
        $this->_enableContacts();
        $readCatalog = $this->_createCatalog([Tinebase_Model_Grants::GRANT_READ]);
        $editCatalog = $this->_createCatalog([Tinebase_Model_Grants::GRANT_READ, Tinebase_Model_Grants::GRANT_EDIT]);
        $noCatalog = $this->_createCatalog();
        $readQualification = $this->_createQualification($readCatalog, [Qualification::FLD_ALLOW_CONTACTS => true]);
        $editQualification = $this->_createQualification($editCatalog, [Qualification::FLD_ALLOW_CONTACTS => true]);
        $hiddenQualification = $this->_createQualification($noCatalog, [Qualification::FLD_ALLOW_CONTACTS => true]);

        $ownEmployee = $this->_createEmployeeInDivision([DivisionGrants::READ_OWN_DATA], 'sclever');
        $otherEmployee = $this->_createEmployeeInDivision();
        $editContact = $this->_createContact([Tinebase_Model_Grants::GRANT_READ, Tinebase_Model_Grants::GRANT_EDIT]);

        $visible = [
            'ownRead' => $this->_createAssignment($readQualification, $ownEmployee),
            'contactEdit' => $this->_createAssignment($editQualification, $editContact),
        ];
        $hidden = [
            'ownHidden' => $this->_createAssignment($hiddenQualification, $ownEmployee),
            'otherRead' => $this->_createAssignment($readQualification, $otherEmployee),
        ];

        Tinebase_Core::setUser($this->_personas['sclever']);

        $ids = $this->_assignmentCtrl->search(null, null, false, true);
        foreach ($visible as $name => $assignment) {
            $this->assertContains($assignment->getId(), $ids, $name . ' should be visible');
            $this->assertSame($assignment->getId(), $this->_assignmentCtrl->get($assignment->getId())->getId());
        }
        foreach ($hidden as $name => $assignment) {
            $this->assertNotContains($assignment->getId(), $ids, $name . ' should not be visible');
        }

        // writing needs edit grants on the catalog and on the holder
        $update = Tinebase_Controller_Record_Abstract::ACTION_UPDATE;
        $this->assertSame(
            [$visible['contactEdit']->getId()],
            $this->_assignmentCtrl->search(null, null, false, true, $update)
        );
        $this->assertTrue($this->_assignmentCtrl->checkGrant($visible['contactEdit'], $update, false));
        $this->assertFalse($this->_assignmentCtrl->checkGrant($visible['ownRead'], $update, false));

        $created = $this->_createAssignment($editQualification, $editContact, [
            Assignment::FLD_DESCRIPTION => 'created by sclever',
        ]);
        $this->assertNotEmpty($created->getId());

        $this->expectException(Tinebase_Exception_AccessDenied::class);
        $this->_createAssignment($editQualification, $ownEmployee);
    }

    public function testQualificationWithAssignmentsCanNotBeDeleted()
    {
        $qualification = $this->_createQualification();
        $this->_createAssignment($qualification, $this->_createEmployeeInDivision());

        $this->expectException(Tinebase_Exception_SystemGeneric::class);
        $this->_qualificationCtrl->delete([$qualification->getId()]);
    }

    public function testAssignmentsAreDeletedWithTheHolder()
    {
        $this->_enableContacts();
        $qualification = $this->_createQualification(null, [Qualification::FLD_ALLOW_CONTACTS => true]);
        $contact = $this->_createContact();
        $employee = $this->_createEmployeeInDivision();
        $contactAssignment = $this->_createAssignment($qualification, $contact);
        $employeeAssignment = $this->_createAssignment($qualification, $employee);

        Addressbook_Controller_Contact::getInstance()->delete([$contact->getId()]);
        HumanResources_Controller_Employee::getInstance()->delete([$employee->getId()]);

        foreach ([$contactAssignment, $employeeAssignment] as $assignment) {
            try {
                $this->_assignmentCtrl->get($assignment->getId());
                $this->fail('assignment should be deleted with its holder');
            } catch (Tinebase_Exception_NotFound) {
            }
        }
    }

    public function testJsonApi()
    {
        $json = new HumanResources_Frontend_Json();
        $qualification = $json->saveQualification([
            Qualification::FLD_CONTAINER_ID => $this->_createCatalog()->getId(),
            Qualification::FLD_NAME => 'Forklift license',
            Qualification::FLD_VALIDITY_MONTHS => 12,
        ]);
        $employee = $this->_createEmployeeInDivision();

        $assignment = $json->saveQualificationAssignment([
            Assignment::FLD_QUALIFICATION_ID => $qualification['id'],
            Assignment::FLD_HOLDER_MODEL => HumanResources_Model_Employee::class,
            Assignment::FLD_HOLDER_ID => $employee->getId(),
            Assignment::FLD_ACQUIRED_DATE => '2026-03-01 00:00:00',
        ]);
        $this->assertSame('Forklift license', $assignment[Assignment::FLD_QUALIFICATION_ID]['name']);
        $this->assertSame($employee->getId(), $assignment[Assignment::FLD_HOLDER_ID]['id']);
        $this->assertStringStartsWith('2027-03-01', $assignment[Assignment::FLD_VALID_UNTIL]);

        $result = $json->searchQualificationAssignments([
            ['field' => Assignment::FLD_HOLDER_MODEL, 'operator' => 'equals',
                'value' => HumanResources_Model_Employee::class],
            ['field' => Assignment::FLD_HOLDER_ID, 'operator' => 'equals', 'value' => $employee->getId()],
        ], []);
        $this->assertSame(1, $result['totalcount']);
        $this->assertSame($employee->getId(), $result['results'][0][Assignment::FLD_HOLDER_ID]['id']);

        // filter of the client for the holder of a model (subfilter of the employee)
        $result = $json->searchQualificationAssignments([
            ['field' => Assignment::FLD_HOLDER_ID . '~' . HumanResources_Model_Employee::class,
                'operator' => 'definedBy', 'value' => [
                    ['field' => 'division_id', 'operator' => 'equals', 'value' => $employee->division_id],
                ]],
        ], []);
        $this->assertSame(1, $result['totalcount']);
    }

    public function testValidityFilter()
    {
        $qualification = $this->_createQualification(null, [Qualification::FLD_REMINDER_DAYS => 30]);
        $employee = $this->_createEmployeeInDivision();
        $today = Tinebase_DateTime::now()->setTimezone(Tinebase_Core::getUserTimezone())->setTime(0, 0);
        $assignments = [
            'expired' => [Assignment::FLD_VALID_UNTIL => $today->getClone()->subDay(1)],
            'expiring' => [Assignment::FLD_VALID_UNTIL => $today->getClone()->addDay(10)],
            'valid' => [Assignment::FLD_VALID_UNTIL => $today->getClone()->addDay(31)],
            'unlimited' => [],
            'revoked' => [
                Assignment::FLD_VALID_UNTIL => $today->getClone()->subDay(1),
                Assignment::FLD_STATUS => HumanResources_Config::QUALIFICATION_ASSIGNMENT_STATUS_REVOKED,
            ],
        ];
        $ids = [];
        foreach ($assignments as $name => $data) {
            $ids[$name] = $this->_createAssignment($qualification, $employee, $data)->getId();
        }

        $search = function (array $validity) use ($qualification, $ids): array {
            $found = $this->_assignmentCtrl->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
                Assignment::class,
                [
                    ['field' => 'validity', 'operator' => 'in', 'value' => $validity],
                    [
                        'field' => Assignment::FLD_QUALIFICATION_ID,
                        'operator' => 'equals',
                        'value' => $qualification->getId(),
                    ],
                ]
            ), null, false, true);
            $names = array_keys(array_intersect($ids, $found));
            sort($names);
            return $names;
        };

        $this->assertSame(['expired'], $search([HumanResources_Config::QUALIFICATION_VALIDITY_EXPIRED]));
        $this->assertSame(['expiring'], $search([HumanResources_Config::QUALIFICATION_VALIDITY_EXPIRING]));
        $this->assertSame(['unlimited', 'valid'], $search([HumanResources_Config::QUALIFICATION_VALIDITY_VALID]));
        $this->assertSame(['expired', 'expiring'], $search([
            HumanResources_Config::QUALIFICATION_VALIDITY_EXPIRED,
            HumanResources_Config::QUALIFICATION_VALIDITY_EXPIRING,
        ]));
    }

    public function testReminderRecipients()
    {
        $this->_enableContacts();
        $jsmith = $this->_personas['jsmith'];
        $sclever = $this->_personas['sclever'];
        $pwulf = $this->_personas['pwulf'];

        $supervisor = $this->_createEmployeeInDivision([], 'pwulf');
        $employee = $this->_createEmployeeInDivision([], 'jsmith');
        $employee->supervisor_id = $supervisor->getId();
        $employee = HumanResources_Controller_Employee::getInstance()->update($employee);

        $withResponsible = $this->_createQualification(null, [
            Qualification::FLD_ALLOW_CONTACTS => true,
            Qualification::FLD_RESPONSIBLES => [[
                HumanResources_Model_QualificationResponsible::FLD_ACCOUNT_TYPE => 'user',
                HumanResources_Model_QualificationResponsible::FLD_ACCOUNT_ID => $sclever->getId(),
            ]],
        ]);
        $withoutResponsible = $this->_createQualification(null, [
            Qualification::FLD_ALLOW_CONTACTS => true,
            Qualification::FLD_NOTIFY_HOLDER => false,
        ]);

        // holder + responsible
        $ids = $this->_assignmentCtrl->getReminderAccountIds($this->_createAssignment($withResponsible, $employee));
        sort($ids);
        $expected = [$jsmith->getId(), $sclever->getId()];
        sort($expected);
        $this->assertSame($expected, $ids);

        // no responsibles: supervisor of the employee, holder not reminded
        $this->assertSame(
            [$pwulf->getId()],
            $this->_assignmentCtrl->getReminderAccountIds($this->_createAssignment($withoutResponsible, $employee))
        );

        // no responsibles: reminder group for contacts
        $group = Tinebase_Group::getInstance()->getDefaultAdminGroup();
        $oldGroup = HumanResources_Config::getInstance()->get(HumanResources_Config::QUALIFICATION_REMINDER_GROUP);
        HumanResources_Config::getInstance()->set(HumanResources_Config::QUALIFICATION_REMINDER_GROUP, $group->getId());
        try {
            $ids = $this->_assignmentCtrl->getReminderAccountIds(
                $this->_createAssignment($withoutResponsible, $this->_createContact())
            );
        } finally {
            HumanResources_Config::getInstance()->set(HumanResources_Config::QUALIFICATION_REMINDER_GROUP, $oldGroup);
        }
        $this->assertContains(Tinebase_Core::getUser()->getId(), $ids, 'admin is member of the admin group');
    }

    /**
     * the reminder group is a record config: the admin module shows / saves the group, the config is its id
     */
    public function testReminderGroupConfigInAdminModule()
    {
        $group = Tinebase_Group::getInstance()->getDefaultAdminGroup();
        $adminJson = new Admin_Frontend_Json();
        $findConfig = function () use ($adminJson): array {
            $result = $adminJson->searchConfigs([
                'application_id' => Tinebase_Application::getInstance()
                    ->getApplicationByName(HumanResources_Config::APP_NAME)->getId(),
            ], []);
            foreach ($result['results'] as $config) {
                if ($config['name'] === HumanResources_Config::QUALIFICATION_REMINDER_GROUP) {
                    return $config;
                }
            }
            $this->fail('config ' . HumanResources_Config::QUALIFICATION_REMINDER_GROUP . ' not found');
        };

        $oldGroup = HumanResources_Config::getInstance()->get(HumanResources_Config::QUALIFICATION_REMINDER_GROUP);
        try {
            $config = $findConfig();
            $this->assertSame(Tinebase_Config::TYPE_RECORD, $config['type']);
            $this->assertSame('Group', $config['options']['modelName'] ?? null);

            // the client sends the group record
            $config['value'] = json_encode($group->toArray());
            $adminJson->saveConfig($config);
            $this->assertSame($group->getId(), HumanResources_Config::getInstance()
                ->get(HumanResources_Config::QUALIFICATION_REMINDER_GROUP));

            // and gets it resolved
            $value = json_decode($findConfig()['value'], true);
            $this->assertSame($group->getId(), $value['id'] ?? null);
            $this->assertSame($group->name, $value['name'] ?? null);
        } finally {
            HumanResources_Config::getInstance()->set(HumanResources_Config::QUALIFICATION_REMINDER_GROUP, $oldGroup);
        }
    }

    public function testSendRemindersOncePerExpiry()
    {
        $qualification = $this->_createQualification(null, [
            Qualification::FLD_REMINDER_DAYS => 30,
            Qualification::FLD_RESPONSIBLES => [[
                HumanResources_Model_QualificationResponsible::FLD_ACCOUNT_TYPE => 'user',
                HumanResources_Model_QualificationResponsible::FLD_ACCOUNT_ID => $this->_personas['sclever']->getId(),
            ]],
        ]);
        $today = Tinebase_DateTime::now()->setTimezone(Tinebase_Core::getUserTimezone())->setTime(0, 0);
        $expiring = $this->_createAssignment($qualification, $this->_createEmployeeInDivision(), [
            Assignment::FLD_VALID_UNTIL => $today->getClone()->addDay(10),
        ]);
        $valid = $this->_createAssignment($qualification, $this->_createEmployeeInDivision(), [
            Assignment::FLD_VALID_UNTIL => $today->getClone()->addDay(100),
        ]);

        $this->assertTrue($this->_assignmentCtrl->sendReminders());
        $expiring = $this->_assignmentCtrl->get($expiring->getId());
        $this->assertNotNull($expiring->{Assignment::FLD_REMINDER_SENT_TIME}, 'reminder should be sent');
        $this->assertNull($this->_assignmentCtrl->get($valid->getId())->{Assignment::FLD_REMINDER_SENT_TIME});

        // renewed: remind again before the new expiry
        $expiring->{Assignment::FLD_VALID_UNTIL} = $today->getClone()->addDay(20);
        $expiring = $this->_assignmentCtrl->update($expiring);
        $this->assertNull($expiring->{Assignment::FLD_REMINDER_SENT_TIME});
    }

    public function testResponsibles()
    {
        $qualification = $this->_createQualification(null, [
            Qualification::FLD_RESPONSIBLES => [
                [
                    HumanResources_Model_QualificationResponsible::FLD_ACCOUNT_TYPE => 'user',
                    HumanResources_Model_QualificationResponsible::FLD_ACCOUNT_ID =>
                        $this->_personas['sclever']->getId(),
                ],
                [
                    HumanResources_Model_QualificationResponsible::FLD_ACCOUNT_TYPE => 'group',
                    HumanResources_Model_QualificationResponsible::FLD_ACCOUNT_ID =>
                        Tinebase_Group::getInstance()->getDefaultAdminGroup()->getId(),
                ],
            ],
        ]);

        $qualification = $this->_qualificationCtrl->get($qualification->getId());
        (new Tinebase_Record_Expander(Qualification::class, Qualification::getConfiguration()->jsonExpander))
            ->expand(new Tinebase_Record_RecordSet(Qualification::class, [$qualification]));
        $this->assertCount(2, $qualification->{Qualification::FLD_RESPONSIBLES});
        $accountIds = [];
        foreach ($qualification->{Qualification::FLD_RESPONSIBLES} as $responsible) {
            $accountIds = array_merge($accountIds, $responsible->getAccountIds());
        }
        $this->assertContains($this->_personas['sclever']->getId(), $accountIds);
        $this->assertContains(Tinebase_Core::getUser()->getId(), $accountIds, 'admin is member of admin group');
    }
}
