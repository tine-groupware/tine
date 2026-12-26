<?php
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Addressbook
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2008-2021 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Lars Kneschke <l.kneschke@metaways.de>
 * 
 */

use Tinebase_ModelConfiguration_Const as TMCC;

/**
 * Test helper
 */
require_once dirname(dirname(__FILE__)) . DIRECTORY_SEPARATOR . 'TestHelper.php';

/**
 * Test class for Addressbook_Controller
 */
class Addressbook_ControllerTest extends TestCase
{
    /**
     * @var array test objects
     */
    protected $objects = [];

    /**
     * @var Addressbook_Controller_Contact
     */
    protected $_instance = null;

    protected $_oldFileSystemConfig = null;

    protected $_container;
    
    /**
     * Sets up the fixture.
     * This method is called before a test is executed.
     *
     * @access protected
     */
    protected function setUp(): void
{
        parent::setUp();
        $this->_instance = Addressbook_Controller_Contact::getInstance();

        $this->_oldFileSystemConfig = clone Tinebase_Config::getInstance()->{Tinebase_Config::FILESYSTEM};

        $this->_container = $this->_getTestContainer('Addressbook', 'Addressbook_Model_Contact');
        
        $this->objects['initialContact'] = new Addressbook_Model_Contact(array(
            'adr_one_countryname'   => 'DE',
            'adr_one_locality'      => 'Hamburg',
            'adr_one_postalcode'    => '24xxx',
            'adr_one_region'        => 'Hamburg',
            'adr_one_street'        => 'Pickhuben 4',
            'adr_one_street2'       => 'no second street',
            'adr_two_countryname'   => 'DE',
            'adr_two_locality'      => 'Hamburg',
            'adr_two_postalcode'    => '24xxx',
            'adr_two_region'        => 'Hamburg',
            'adr_two_street'        => 'Pickhuben 4',
            'adr_two_street2'       => 'no second street2',
            'assistent'             => 'Cornelius Weiß',
            'bday'                  => '1975-01-02 03:04:05', // new Tinebase_DateTime???
            'email'                 => 'unittests@tine20.org',
            'email_home'            => 'unittests@tine20.org',
            'jpegphoto'             => file_get_contents(dirname(__FILE__) . '/../Tinebase/ImageHelper/phpunit-logo.gif'),
            'note'                  => 'Bla Bla Bla',
            'container_id'          => $this->_container->id,
            'role'                  => 'Role',
            'title'                 => 'Title',
            'url'                   => 'http://www.tine20.org',
            'url_home'              => 'http://www.mundundzähne.de',
            'n_family'              => 'Kneschke',
            'n_fileas'              => 'Kneschke, Lars',
            'n_given'               => 'Laars',
            'n_middle'              => 'no middle name',
            'n_prefix'              => 'no prefix',
            'n_suffix'              => 'no suffix',
            'org_name'              => 'Metaways Infosystems GmbH',
            'org_unit'              => 'Tine 2.0',
            'tel_assistent'         => '+49TELASSISTENT',
            'tel_car'               => '+49TELCAR',
            'tel_cell'              => '+49TELCELL',
            'tel_cell_private'      => '+49TELCELLPRIVATE',
            'tel_fax'               => '+49TELFAX',
            'tel_fax_home'          => '+49TELFAXHOME',
            'tel_home'              => '+49TELHOME',
            'tel_pager'             => '+49TELPAGER',
            'tel_work'              => '+49TELWORK',
        ));
        
        $this->objects['updatedContact'] = new Addressbook_Model_Contact(array(
            'adr_one_countryname'   => 'DE',
            'adr_one_locality'      => 'Hamburg',
            'adr_one_postalcode'    => '24xxx',
            'adr_one_region'        => 'Hamburg',
            'adr_one_street'        => 'Pickhuben 4',
            'adr_one_street2'       => 'no second street',
            'adr_two_countryname'   => 'DE',
            'adr_two_locality'      => 'Hamburg',
            'adr_two_postalcode'    => '24xxx',
            'adr_two_region'        => 'Hamburg',
            'adr_two_street'        => 'Pickhuben 4',
            'adr_two_street2'       => 'no second street2',
            'assistent'             => 'Cornelius Weiß',
            'bday'                  => '1975-01-02 03:04:05', // new Tinebase_DateTime???
            'email'                 => 'unittests@tine20.org',
            'email_home'            => 'unittests@tine20.org',
            'jpegphoto'             => '',
            'note'                  => 'Bla Bla Bla',
            'container_id'          => $this->_container->id,
            'role'                  => 'Role',
            'title'                 => 'Title',
            'url'                   => 'http://www.tine20.org',
            'url_home'              => 'http://www.tine20.com',
            'n_family'              => 'Kneschke',
            'n_fileas'              => 'Kneschke, Lars',
            'n_given'               => 'Lars',
            'n_middle'              => 'no middle name',
            'n_prefix'              => 'no prefix',
            'n_suffix'              => 'no suffix',
            'org_name'              => 'Metaways Infosystems GmbH',
            'org_unit'              => 'Tine 2.0',
            'tel_assistent'         => '+49TELASSISTENT',
            'tel_car'               => '+49TELCAR',
            'tel_cell'              => '+49TELCELL',
            'tel_cell_private'      => '+49TELCELLPRIVATE',
            'tel_fax'               => '+49TELFAX',
            'tel_fax_home'          => '+49TELFAXHOME',
            'tel_home'              => '+49TELHOME',
            'tel_pager'             => '+49TELPAGER',
            'tel_work'              => '+49TELWORK',
        ));
                
        $this->objects['note'] = new Tinebase_Model_Note(array(
            'note_type_id'      => Tinebase_Model_Note::SYSTEM_NOTE_NAME_NOTE,
            'note'              => 'phpunit test note',    
        ));
    }

    /**
     * Tears down the fixture
     * This method is called after a test is executed.
     *
     * @access protected
     */
    protected function tearDown(): void
    {
        if ($this->_instance) {
            $this->_instance->useNotes(true);
            if ((isset($this->objects['contact']) || array_key_exists('contact', $this->objects))) {
                $this->_instance->delete($this->objects['contact']);
            }
        }

        Tinebase_Config::getInstance()->{Tinebase_Config::FILESYSTEM} = $this->_oldFileSystemConfig;

        parent::tearDown();

        if ($this->_container) {
            Tinebase_Core::getDb()->delete(SQL_TABLE_PREFIX . 'container', 'id = "' . $this->_container->getId() . '"');
        }
    }
    
    /**
     * adds a contact
     *
     * @return Addressbook_Model_Contact
     */
    protected function _addContact()
    {
        $contact = $this->objects['initialContact'];
        $contact->notes = array($this->objects['note']);
        $contact = $this->_instance->create($contact);
        $this->objects['contact'] = $contact;
        
        $this->assertEquals($this->objects['initialContact']->adr_one_locality, $contact->adr_one_locality);
        
        return $contact;
    }
    
    /**
     * try to get a contact
     */
    public function testGetContact()
    {
        $contact = $this->_addContact();
        
        $this->assertEquals($this->objects['initialContact']->adr_one_locality, $contact->adr_one_locality);
    }
    
    /**
     * test getImage function
     *
     */
    public function testGetImage()
    {
        $contact = $this->_addContact();
        
        $image = Addressbook_Controller::getInstance()->getImage($contact->getId());
        $this->assertEquals('Tinebase_Model_Image', get_class($image));
        $this->assertEquals($image->width, 94);
    }
    
    /**
     * try to get count of contacts
     *
     */
    public function testGetCountByAddressbookId()
    {
        $this->_addContact();
        
        $filter = new Addressbook_Model_ContactFilter(array(
            array('field' => 'container_id', 'operator' => 'equals',   'value' => '/all'),
        ));
        $count = $this->_instance->searchCount($filter);
        
        $this->assertGreaterThan(0, $count);
    }
    
    /**
     * try to get count of contacts
     */
    public function testGetCountOfAllContacts()
    {
        $this->objects['initialContact']['n_family'] = 'testUser';
        $contact = $this->_addContact();
        
        $filter = new Addressbook_Model_ContactFilter(array(
            array('field' => 'query',         'operator' => 'contains', 'value' => $contact->n_family),
            array('field' => 'container_id', 'operator' => 'equals',   'value' => '/all'),
        ));
        $count = $this->_instance->searchCount($filter);
        
        self::assertGreaterThanOrEqual(1, $count);
    }
    
    /**
     * try to update a contact
     */
    public function testUpdateContact()
    {
        $contact = $this->_addContact();
        
        $this->objects['updatedContact']->setId($contact->getId());
        $date = Tinebase_DateTime::now()->subSecond(1);
        $contact = $this->_instance->update($this->objects['updatedContact']);

        $this->assertEquals($this->objects['updatedContact']->adr_one_locality, $contact->adr_one_locality);
        $this->assertEquals('no prefix Lars no middle name Kneschke no suffix', $contact->n_fn);
        
        $filter = new Addressbook_Model_ContactFilter(array(
            array('field' => 'last_modified_by', 'operator' => 'equals', 'value' => Zend_Registry::get('currentAccount')->getId())
        ));
        $count = $this->_instance->searchCount($filter);
        $this->assertTrue($count > 0);
        
        $date = Tinebase_DateTime::now()->subSecond(5);
        $filter = new Addressbook_Model_ContactFilter(array(
            array('field' => 'last_modified_time', 'operator' => 'after', 'value' => $date)
        ));
        $count = $this->_instance->searchCount($filter);
        $this->assertTrue($count > 0);
    }

    /**
     * try to update a contact with missing postalcode
     * 
     * @see 0009424: missing postalcode prevents saving of contact
     */
    public function testUpdateContactWithMissingPostalcode()
    {
        if (! Tinebase_Config::getInstance()->get(Tinebase_Config::USE_NOMINATIM_SERVICE, TRUE)) {
            $this->markTestSkipped('Nominatim disabled');
        }
        
        Addressbook_Controller_Contact::getInstance()->setGeoDataForContacts(true);
        $contact = $this->_addContact();
        $contact->adr_two_street = null;
        $contact->adr_two_postalcode = null;
        $contact->adr_two_locality = 'Münster';
        $contact->adr_two_region = 'Nordrhein-Westfalen';
        
        $updatedContact = $this->_instance->update($contact);
        $this->assertTrue(48143 == $updatedContact->adr_two_postalcode || is_null($updatedContact->adr_two_postalcode));
    }

    public function testCreatedByFilter()
    {
        $filterCUser = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Addressbook_Model_Contact::class, [
            ['field' => 'created_by', 'operator' => 'equals', 'value' => Tinebase_Core::getUser()->getId()]
        ]);
        $filterInCUserSC = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Addressbook_Model_Contact::class, [
            ['field' => 'created_by', 'operator' => 'in', 'value' => [Tinebase_Core::getUser()->getId(), $this->_personas['sclever']->getId()]]
        ]);
        $filterNotInScPw = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Addressbook_Model_Contact::class, [
            ['field' => 'created_by', 'operator' => 'notin', 'value' => [$this->_personas['sclever']->getId(), $this->_personas['pwulf']->getId()]]
        ]);
        $filterNotInCUser = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Addressbook_Model_Contact::class, [
            ['field' => 'created_by', 'operator' => 'notin', 'value' => [Tinebase_Core::getUser()->getId()]]
        ]);
        $oldSearchCountCUser = $this->_instance->searchCount($filterCUser);
        $oldSearchCountInCUserSC = $this->_instance->searchCount($filterInCUserSC);
        $oldSearchCountNotInScPw = $this->_instance->searchCount($filterNotInScPw);
        $oldSearchCountNotInCUser = $this->_instance->searchCount($filterNotInCUser);

        $this->_addContact();

        $this->assertSame(1 + $oldSearchCountCUser, $this->_instance->searchCount($filterCUser), 'search for created_by with equals did not work');
        $this->assertSame(1 + $oldSearchCountInCUserSC, $this->_instance->searchCount($filterInCUserSC), 'search for created_by with in did not work');
        $this->assertSame(1 + $oldSearchCountNotInScPw, $this->_instance->searchCount($filterNotInScPw), 'search for created_by with not in did not work');
        $this->assertSame($oldSearchCountNotInCUser, $this->_instance->searchCount($filterNotInCUser), 'search for created_by with not in did not work');
    }

    public function testCreatedByFilterWithRecordValues()
    {
        $filterCUser = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Addressbook_Model_Contact::class, [
            ['field' => 'created_by', 'operator' => 'equals', 'value' => Tinebase_Core::getUser()]
        ]);
        $filterInCUserSC = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Addressbook_Model_Contact::class, [
            ['field' => 'created_by', 'operator' => 'in', 'value' => [Tinebase_Core::getUser(), $this->_personas['sclever']]]
        ]);
        $filterNotInScPw = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Addressbook_Model_Contact::class, [
            ['field' => 'created_by', 'operator' => 'notin', 'value' => [$this->_personas['sclever'], $this->_personas['pwulf']]]
        ]);
        $filterNotInCUser = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Addressbook_Model_Contact::class, [
            ['field' => 'created_by', 'operator' => 'notin', 'value' => [Tinebase_Core::getUser()]]
        ]);
        $oldSearchCountCUser = $this->_instance->searchCount($filterCUser);
        $oldSearchCountInCUserSC = $this->_instance->searchCount($filterInCUserSC);
        $oldSearchCountNotInScPw = $this->_instance->searchCount($filterNotInScPw);
        $oldSearchCountNotInCUser = $this->_instance->searchCount($filterNotInCUser);

        $this->_addContact();

        $this->assertSame(1 + $oldSearchCountCUser, $this->_instance->searchCount($filterCUser), 'search for created_by with equals did not work');
        $this->assertSame(1 + $oldSearchCountInCUserSC, $this->_instance->searchCount($filterInCUserSC), 'search for created_by with in did not work');
        $this->assertSame(1 + $oldSearchCountNotInScPw, $this->_instance->searchCount($filterNotInScPw), 'search for created_by with not in did not work');
        $this->assertSame($oldSearchCountNotInCUser, $this->_instance->searchCount($filterNotInCUser), 'search for created_by with not in did not work');
    }

    public function testSearchContactCS()
    {
        $this->objects['initialContact']->adr_one_street = 'caseSensitivityIsVerySensitive';
        $contact = $this->_addContact();
        $this->assertEquals($this->objects['initialContact']->adr_one_street, $contact->adr_one_street);

        $this->assertSame(1, $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
            ['field' => 'adr_one_street', 'operator' => 'contains', 'value' => 'isverys']
        ]))->count(), 'ci search did not work');
        $this->assertSame(0, $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
                ['field' => 'adr_one_street', 'operator' => 'contains', 'value' => 'isverys']
            ], '', [Tinebase_Model_Filter_Text::CASE_SENSITIVE => true]))->count(), 'cs search did not work');
        $this->assertSame(1, $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
            ['field' => 'adr_one_street', 'operator' => 'contains', 'value' => 'IsVeryS']
        ], '', [Tinebase_Model_Filter_Text::CASE_SENSITIVE => true]))->count(), 'cs search did not work');
    }

    public function testAddRemoveGroups()
    {
        $listCtrl = Addressbook_Controller_List::getInstance();
        $sharedContainer = $this->_getTestContainer(Addressbook_Config::APP_NAME, Addressbook_Model_List::class, true);
        $grants = Tinebase_Container::getInstance()->getGrantsOfContainer($sharedContainer->getId());
        $grants->find('account_type', 'anyone')->adminGrant = true;
        Tinebase_Container::getInstance()->setGrants($sharedContainer->getId(), $grants);
        $publicList = $listCtrl->create(new Addressbook_Model_List([
            'name' => 'unittest list public',
            'container_id' => $sharedContainer->getId(),]));
        $publicList2 = $listCtrl->create(new Addressbook_Model_List([
            'name' => 'unittest list public2',
            'container_id' => $sharedContainer->getId(),]));

        $privateContainer = $this->_getTestContainer(Addressbook_Config::APP_NAME, Addressbook_Model_List::class);
        $privateList = $listCtrl->create(new Addressbook_Model_List([
            'name' => 'unittest list private',
            'container_id' => $privateContainer->getId(),
        ]));

        $container = $this->_getTestContainer(Addressbook_Config::APP_NAME, Addressbook_Model_Contact::class, true);
        $grants = Tinebase_Container::getInstance()->getGrantsOfContainer($container->getId());
        $grants->find('account_type', 'anyone')->adminGrant = true;
        Tinebase_Container::getInstance()->setGrants($container->getId(), $grants);
        $contact = $this->_instance->create(new Addressbook_Model_Contact([
            'container_id' => $container->getId(),
            'n_family' => 'unittest',
        ]));

        $listCtrl->addListMember($publicList->getId(), $contact->getId());
        $listCtrl->addListMember($privateList->getId(), $contact->getId());

        Tinebase_Core::setUser($this->_personas['sclever']);

        $contact = $this->_instance->get($contact->getId());

        $groups = $contact->groups->getArrayOfIds();
        $this->assertContains($publicList->getId(), $groups);
        $this->assertNotContains($privateList->getId(), $groups);

        $contact->groups_diff = [
            'model' => Addressbook_Model_List::class,
            'added' => [
                ['id' => $publicList2->getId()],
            ],
            'removed' => [
                ['id' => $publicList->getId()],
            ],
        ];

        $contact = $this->_instance->update($contact);
        $groups = $contact->groups->getArrayOfIds();
        $this->assertContains($publicList2->getId(), $groups);
        $this->assertNotContains($publicList->getId(), $groups);
        $this->assertNotContains($privateList->getId(), $groups);

        Tinebase_Core::setUser($this->_originalTestUser);
        $contact = $this->_instance->get($contact->getId());
        $groups = $contact->groups->getArrayOfIds();
        $this->assertContains($publicList2->getId(), $groups);
        $this->assertNotContains($publicList->getId(), $groups);
        $this->assertContains($privateList->getId(), $groups);
    }

    /**
     * test remove image
     */
    public function testRemoveContactImage()
    {
        $contact = $this->_addContact();
        
        $contact->jpegphoto = '';
        $contact = $this->_instance->update($contact);
        
        $this->expectException('Addressbook_Exception_NotFound');
        $image = Addressbook_Controller::getInstance()->getImage($contact->id);
    }
    
    /**
     * try to delete a contact
     *
     */
    public function testDeleteContact()
    {
        $contact = $this->_addContact();
        
        $this->_instance->delete($contact->getId());
        unset($this->objects['contact']);

        $this->expectException('Tinebase_Exception_NotFound');
        $contact = $this->_instance->get($contact->getId());
    }

    /**
     * try to delete a contact
     *
     */
    public function testDeleteUserAccountContact()
    {
        $this->expectException('Addressbook_Exception_AccessDenied');
        $userContact = $this->_instance->getContactByUserId(Tinebase_Core::getUser()->getId());
        $this->_instance->delete($userContact->getId());
    }
    
    /**
     * try to create a personal folder 
     *
     */
    public function testCreatePersonalFolder()
    {
        $account = Zend_Registry::get('currentAccount');
        $folder = Addressbook_Controller::getInstance()->createPersonalFolder($account);
        $this->assertEquals(1, count($folder));
        $folder = Addressbook_Controller::getInstance()->createPersonalFolder($account->getId());
        $this->assertEquals(1, count($folder));
    }
    
    /**
     * test in week operator of creation time filter
     */
    public function testCreationTimeWeekOperator()
    {
        $this->_skipSundayNight();

        $contact = $this->_addContact();
        
        $filter = new Addressbook_Model_ContactFilter(array(
            array('field' => 'container_id',  'operator' => 'equals',   'value' => $contact->getIdFromProperty('container_id')),
        ));
        $count1 = $this->_instance->searchCount($filter);
        
        $filter = new Addressbook_Model_ContactFilter(array(
            array('field' => 'creation_time', 'operator' => 'inweek',   'value' => 0),
            array('field' => 'container_id',  'operator' => 'equals',   'value' => $contact->getIdFromProperty('container_id')),
        ));
        $count2 = $this->_instance->searchCount($filter);
        $this->assertEquals($count1, $count2);
    }
    
    /**
     * test useNotes
     */
    public function testUseNotes()
    {
        $contact = $this->objects['initialContact'];
        $contact1 = clone $contact;
    
        $contact1->notes = array(new Tinebase_Record_RecordSet('Tinebase_Model_Note', array($this->objects['note'])));
        $contact->notes = array(new Tinebase_Record_RecordSet('Tinebase_Model_Note', array($this->objects['note'])));
    
        $newcontact1 = $this->_instance->create($contact1);
        $this->_instance->delete($newcontact1);
    
        $this->_instance->useNotes(false);
        $this->objects['contact'] = $this->_instance->create($contact);
    
        $compStr = 'Array
(
    [0] => Array
        (
            [note_type_id] => note
            [note] => phpunit test note
            [record_backend] => Sql
            [id] => 
        )

)';
        
        $this->assertTrue($newcontact1->has('notes'));
        $this->assertEquals($compStr, $newcontact1->notes[0]->note);
    }

    /**
     * @see 0012744: allow to configure when user contacts are hidden
     */
    public function testContactHiddenFilter()
    {
        $user = Tinebase_Core::getUser();

        $filter = new Addressbook_Model_ContactFilter(array(
            array('field' => 'n_fileas',      'operator' => 'equals', 'value' => $user->accountDisplayName),
            array('field' => 'showDisabled',  'operator' => 'equals', 'value' => 0),
        ));

        $count = $this->_instance->searchCount($filter);
        $this->assertEquals(1, $count, 'contact should be found');

        Tinebase_User::getInstance()->setStatus($user, Tinebase_Model_User::ACCOUNT_STATUS_DISABLED);

        // test case: disabled
        $count = $this->_instance->searchCount($filter);
        $this->assertEquals(0, $count, 'disabled contact should not be found');

        Tinebase_User::getInstance()->setStatus($user, Tinebase_Model_User::ACCOUNT_STATUS_ENABLED);
        Tinebase_User::getInstance()->setStatus($user, Tinebase_Model_User::ACCOUNT_STATUS_EXPIRED);
        $count = $this->_instance->searchCount($filter);
        $this->assertEquals(1, $count, 'expired contact should be found');

        // test case: expired
        Addressbook_Config::getInstance()->set(Addressbook_Config::CONTACT_HIDDEN_CRITERIA, 'expired');
        $count = $this->_instance->searchCount($filter);
        $this->assertEquals(0, $count, 'expired contact should not be found');

        Tinebase_User::getInstance()->setStatus($user, Tinebase_Model_User::ACCOUNT_STATUS_ENABLED);
        Tinebase_User::getInstance()->setStatus($user, Tinebase_Model_User::ACCOUNT_STATUS_DISABLED);
        $count = $this->_instance->searchCount($filter);
        $this->assertEquals(1, $count, 'disabled contact be found');

        // test case: never
        Addressbook_Config::getInstance()->set(Addressbook_Config::CONTACT_HIDDEN_CRITERIA, 'never');
        $count = $this->_instance->searchCount($filter);
        $this->assertEquals(1, $count);

        Tinebase_User::getInstance()->setStatus($user, Tinebase_Model_User::ACCOUNT_STATUS_EXPIRED);
        $count = $this->_instance->searchCount($filter);
        $this->assertEquals(1, $count);
    }

    public function testContactPropertyDefinitionReplication()
    {
        $raii = $this->_addCleanup(function () {
            Addressbook_Model_ContactProperties_Definition::$doNotApplyToContactModel = false;
        });

        $name = 'unittest_adr';
        $appId = Tinebase_Application::getInstance()->getApplicationByName(Addressbook_Config::APP_NAME)->getId();
        $cfCtrl = Tinebase_CustomField::getInstance();
        $cfc = $cfCtrl->getCustomFieldByNameAndApplication($appId, $name, Addressbook_Model_Contact::class, true);
        $this->assertNull($cfc);

        $instance_seq = Tinebase_Timemachine_ModificationLog::getInstance()->getMaxInstanceSeq();

        /** @var Addressbook_Model_ContactProperties_Definition $cpDef */
        $cpDef = Addressbook_Controller_ContactProperties_Definition::getInstance()->create(
            new Addressbook_Model_ContactProperties_Definition([
                Addressbook_Model_ContactProperties_Definition::FLD_NAME => $name,
                Addressbook_Model_ContactProperties_Definition::FLD_MODEL => Addressbook_Model_ContactProperties_Address::class,
                Addressbook_Model_ContactProperties_Definition::FLD_LINK_TYPE => Addressbook_Model_ContactProperties_Definition::LINK_TYPE_RECORD,
            ])
        );

        $modifications = Tinebase_Timemachine_ModificationLog::getInstance()->getReplicationModificationsByInstanceSeq($instance_seq);
        $this->assertSame(1, $modifications->count());

        Tinebase_TransactionManager::getInstance()->rollBack();
        $this->_transactionId = Tinebase_TransactionManager::getInstance()->startTransaction(Tinebase_Core::getDb());

        $cfc = $cfCtrl->getCustomFieldByNameAndApplication($appId, $name, Addressbook_Model_Contact::class, true);
        $this->assertNull($cfc);

        $result = Tinebase_Timemachine_ModificationLog::getInstance()->applyReplicationModLogs($modifications);
        $this->assertTrue($result, 'applyReplicationModLogs failed');

        /** @var Addressbook_Model_ContactProperties_Definition $cpDef */
        $cpDef = Addressbook_Controller_ContactProperties_Definition::getInstance()->get($cpDef->getId());
        $cpDef->applyToContactModel();

        $cfc = $cfCtrl->getCustomFieldByNameAndApplication($appId, $name, Addressbook_Model_Contact::class, true);
        $this->assertNull($cfc);
        $raii();
        Tinebase_TransactionManager::getInstance()->rollBack();
        Addressbook_Model_Contact::resetConfiguration();
    }

    /**
     * only the admins of the Addressbook may create, update and delete contact property definitions, everybody may
     * get them
     */
    public function testContactPropertyDefinitionGrants(): void
    {
        $ctrl = Addressbook_Controller_ContactProperties_Definition::getInstance();
        $aclChecks = $ctrl->doContainerACLChecks(true);
        $this->_addCleanup(fn () => $ctrl->doContainerACLChecks($aclChecks));
        $definition = new Addressbook_Model_ContactProperties_Definition([
            Addressbook_Model_ContactProperties_Definition::FLD_NAME => 'unittest_adr',
            Addressbook_Model_ContactProperties_Definition::FLD_MODEL =>
                Addressbook_Model_ContactProperties_Address::class,
            Addressbook_Model_ContactProperties_Definition::FLD_LINK_TYPE =>
                Addressbook_Model_ContactProperties_Definition::LINK_TYPE_RECORD,
        ]);
        $actions = [
            Tinebase_Controller_Record_Abstract::ACTION_CREATE,
            Tinebase_Controller_Record_Abstract::ACTION_UPDATE,
            Tinebase_Controller_Record_Abstract::ACTION_DELETE,
        ];
        // NOTE: checkGrant() instead of create() etc. - their AccessDenied would roll back all transactions, also the
        //       one of the test
        foreach ($actions as $action) {
            $this->assertTrue($ctrl->checkGrant($definition, $action, false), 'admin: ' . $action);
        }

        $this->_removeRoleRight(Addressbook_Config::APP_NAME, Tinebase_Acl_Rights::ADMIN);
        $user = Tinebase_Core::getUser();
        $this->assertFalse($user->hasRight(Addressbook_Config::APP_NAME, Tinebase_Acl_Rights::ADMIN));
        foreach ($actions as $action) {
            $this->assertFalse($ctrl->checkGrant($definition, $action, false), 'no admin: ' . $action);
        }
        $this->assertTrue($ctrl->checkGrant($definition, Tinebase_Controller_Record_Abstract::ACTION_GET, false));
    }

    /**
     * a phone property has two system custom fields in the contact: the number and the normalized number. A change of
     * the property is applied to both of them, and both are removed with it.
     */
    public function testChangeAndDeletePhonePropertyDefinition(): void
    {
        // NOTE: the definitions are applied after the commit, with an ALTER TABLE: no transaction
        Tinebase_TransactionManager::getInstance()->rollBack();
        $this->_transactionId = null;

        $name = 'unittest_phone';
        $names = [$name, $name . '_normalized'];
        $ctrl = Addressbook_Controller_ContactProperties_Definition::getInstance();
        $telFields = Addressbook_Model_Contact::getTelefoneFields();
        $definition = $this->_createPhoneProperty($name);

        try {
            $this->assertSame('before', $this->_getContactPropertyField($name)[TMCC::LABEL] ?? null);
            $this->assertSame($names, $this->_getContactColumns($names));

            $definition = $ctrl->get($definition->getId());
            $definition->{Addressbook_Model_ContactProperties_Definition::FLD_LABEL} = 'after';
            $definition->{Addressbook_Model_ContactProperties_Definition::FLD_SORTING} = 110;
            $definition->{Addressbook_Model_ContactProperties_Definition::FLD_GRANT_MATRIX} =
                [Addressbook_Model_ContactGrants::GRANT_PRIVATE_DATA];
            $ctrl->update($definition);

            $this->assertTrue($this->_isPropertyApplied($definition), 'the change is applied');
            $this->assertSame('after', $this->_getContactPropertyField($name)[TMCC::LABEL] ?? null);
            $this->assertSame(110, (int)$this->_getContactPropertyField($name)[TMCC::UI_CONFIG]['order']);
            $modelFields = Addressbook_Model_Contact::getConfiguration()->getFields();
            foreach ($names as $fieldName) {
                $this->assertSame(
                    [Addressbook_Model_ContactGrants::GRANT_PRIVATE_DATA],
                    $modelFields[$fieldName][TMCC::REQUIRED_GRANTS] ?? null,
                    $fieldName
                );
            }

            $ctrl->delete($definition->getId());
            $this->assertNull($this->_getContactPropertyField($name));
            $this->assertNull($this->_getContactPropertyField($name . '_normalized'));
            $this->assertSame([], $this->_getContactColumns($names), 'no column is left');

            $definition = $this->_createPhoneProperty($name);
            $this->assertTrue($this->_isPropertyApplied($definition), 'the name can be used again');
        } finally {
            $ctrl->delete($definition->getId());
            $this->_resetContactModels($telFields);
        }
    }

    /**
     * update 18.5: applies the changes of phone properties that had no effect, and removes what deleted ones left
     * behind - without touching the numbers of the contacts
     */
    public function testUpdateRepairsPhoneProperties(): void
    {
        Tinebase_TransactionManager::getInstance()->rollBack();
        $this->_transactionId = null;

        $changed = 'unittest_phone_changed';
        $deleted = 'unittest_phone_deleted';
        $reused = 'unittest_phone_reused';
        $columnsOf = fn(string $name): array => [$name, $name . '_normalized'];
        $db = Tinebase_Core::getDb();
        $contactTable = SQL_TABLE_PREFIX . Addressbook_Model_Contact::TABLE_NAME;
        $definitionTable = SQL_TABLE_PREFIX . Addressbook_Model_ContactProperties_Definition::TABLE_NAME;
        $ctrl = Addressbook_Controller_ContactProperties_Definition::getInstance();
        $telFields = Addressbook_Model_Contact::getTelefoneFields();
        $builtIn = $ctrl->getAll()->find(Addressbook_Model_ContactProperties_Definition::FLD_NAME, 'tel_car');
        $builtInLabel = $builtIn->{Addressbook_Model_ContactProperties_Definition::FLD_LABEL};
        $definitions = [];
        $contact = null;

        try {
            foreach ([$changed, $deleted, $reused] as $name) {
                $definitions[$name] = $this->_createPhoneProperty($name);
            }
            $contact = $this->_instance->create(new Addressbook_Model_Contact([
                'n_family' => 'phone properties ' . Tinebase_Record_Abstract::generateUID(8),
                'tel_work' => '+49 40 1111',
                'tel_car' => '+49 171 2222',
            ]));
            $whereContact = $db->quoteInto('id = ?', $contact->getId());
            $getRow = fn(): array => $db->fetchRow('SELECT * FROM ' . $contactTable . ' WHERE ' . $whereContact);
            foreach ([$changed, $deleted, $reused] as $name) {
                $db->update($contactTable, [$name => '040 3333', $name . '_normalized' => '+49403333'], $whereContact);
            }

            // a change, as it was left behind: in the definition only
            foreach ([$definitions[$changed], $builtIn] as $definition) {
                $db->update(
                    $definitionTable,
                    ['label' => 'after', 'is_applied' => 0],
                    $db->quoteInto('id = ?', $definition->getId())
                );
            }
            // deleted, as it was left behind: without the custom field of the number only
            foreach ([$deleted, $reused] as $name) {
                $db->update(
                    $definitionTable,
                    ['is_deleted' => 1],
                    $db->quoteInto('id = ?', $definitions[$name]->getId())
                );
                Tinebase_CustomField::getInstance()->deleteCustomField($this->_getContactPropertyCustomField($name));
            }
            // a new property with the name of a deleted one could not be applied
            Addressbook_Model_ContactProperties_Definition::$doNotApplyToContactModel = true;
            $definitions[$reused] = $this->_createPhoneProperty($reused);
            Addressbook_Model_ContactProperties_Definition::$doNotApplyToContactModel = false;
            $this->assertFalse($this->_isPropertyApplied($definitions[$reused]));
            $this->assertSame([$deleted . '_normalized'], $this->_getContactColumns($columnsOf($deleted)));
            $this->assertSame([$reused . '_normalized'], $this->_getContactColumns($columnsOf($reused)));
            $row = $getRow();

            Addressbook_Setup_Update_18::repairPhoneProperties();

            foreach ([$changed, 'tel_car'] as $name) {
                $this->assertSame('after', $this->_getContactPropertyField($name)[TMCC::LABEL] ?? null, $name);
            }
            foreach ([$definitions[$changed], $builtIn, $definitions[$reused]] as $definition) {
                $this->assertTrue($this->_isPropertyApplied($definition));
            }
            $this->assertSame([], $this->_getContactColumns($columnsOf($deleted)));
            $this->assertNull($this->_getContactPropertyField($deleted . '_normalized'));
            $this->assertSame($columnsOf($reused), $this->_getContactColumns($columnsOf($reused)));

            unset($row[$deleted . '_normalized']);
            $this->assertSame('040 3333', $row[$changed]);
            // the number of the deleted property is not the one of the new property
            $expected = [$reused => null, $reused . '_normalized' => null] + $row;
            $this->assertEquals($expected, $getRow(), 'all other data of the contact is the same');

            Addressbook_Setup_Update_18::repairPhoneProperties();
            $this->assertEquals($expected, $getRow(), 'nothing to do the second time');
        } finally {
            Addressbook_Model_ContactProperties_Definition::$doNotApplyToContactModel = false;
            $builtIn = $ctrl->get($builtIn->getId());
            $builtIn->{Addressbook_Model_ContactProperties_Definition::FLD_LABEL} = $builtInLabel;
            $ctrl->update($builtIn);
            if ($contact) {
                $this->_instance->delete($contact->getId());
            }
            foreach ($definitions as $definition) {
                $db->update($definitionTable, ['is_deleted' => 0], $db->quoteInto('id = ?', $definition->getId()));
                $ctrl->delete($definition->getId());
            }
            $this->_resetContactModels($telFields);
        }
    }

    protected function _createPhoneProperty(string $name): Addressbook_Model_ContactProperties_Definition
    {
        /** @var Addressbook_Model_ContactProperties_Definition $definition */
        $definition = Addressbook_Controller_ContactProperties_Definition::getInstance()->create(
            new Addressbook_Model_ContactProperties_Definition([
                Addressbook_Model_ContactProperties_Definition::FLD_NAME => $name,
                Addressbook_Model_ContactProperties_Definition::FLD_LABEL => 'before',
                Addressbook_Model_ContactProperties_Definition::FLD_MODEL =>
                    Addressbook_Model_ContactProperties_Phone::class,
                Addressbook_Model_ContactProperties_Definition::FLD_LINK_TYPE =>
                    Addressbook_Model_ContactProperties_Definition::LINK_TYPE_INLINE,
            ])
        );

        return $definition;
    }

    protected function _isPropertyApplied(Addressbook_Model_ContactProperties_Definition $definition): bool
    {
        return (bool)Addressbook_Controller_ContactProperties_Definition::getInstance()
            ->get($definition->getId())->{Addressbook_Model_ContactProperties_Definition::FLD_IS_APPLIED};
    }

    /**
     * the system custom field a property has in the contact
     */
    protected function _getContactPropertyCustomField(string $name): ?Tinebase_Model_CustomField_Config
    {
        return Tinebase_CustomField::getInstance()->getCustomFieldByNameAndApplication(
            Tinebase_Application::getInstance()->getApplicationByName(Addressbook_Config::APP_NAME)->getId(),
            $name,
            Addressbook_Model_Contact::class,
            true
        );
    }

    protected function _getContactPropertyField(string $name): ?array
    {
        return $this->_getContactPropertyCustomField($name)
            ?->definition[Tinebase_Model_CustomField_Config::DEF_FIELD];
    }

    /**
     * @param array<string> $names
     * @return array<string> those that are columns of the contacts
     */
    protected function _getContactColumns(array $names): array
    {
        return array_values(array_intersect($names, array_keys(
            Tinebase_Core::getDb()->describeTable(SQL_TABLE_PREFIX . Addressbook_Model_Contact::TABLE_NAME)
        )));
    }

    /**
     * after properties were deleted: the phone fields of the contact, and the tables of the models that inherit from
     * it. NOTE: deleteCustomField() only updates the table of the contacts (the next update of the installation does
     * the others)
     */
    protected function _resetContactModels(array $telFields): void
    {
        Addressbook_Model_Contact::setTelefoneFields($telFields);
        Addressbook_Model_Contact::resetConfiguration();
        $driver = new Tinebase_Record_DoctrineMappingDriver();
        $subModels = array_filter(
            Tinebase_Application::getInstance()->getInheritedModels([Addressbook_Model_Contact::class]),
            fn(string $model): bool => $driver->isTransient($model)
        );
        foreach ($subModels as $model) {
            $model::resetConfiguration();
        }
        if ($subModels) {
            Setup_SchemaTool::updateSchema($subModels);
        }
    }

    public function testCustomFieldRelationLoop()
    {
        $contact = $this->_addContact();

        $cField1 = Tinebase_CustomField::getInstance()->addCustomField(new Tinebase_Model_CustomField_Config([
            'application_id'    => Tinebase_Application::getInstance()->getApplicationByName('Addressbook')->getId(),
            'name'              => Tinebase_Record_Abstract::generateUID(),
            'model'             => 'Addressbook_Model_Contact',
            'definition'        => [
                'label' => Tinebase_Record_Abstract::generateUID(),
                'type'  => 'record',
                'recordConfig' => ['value' => ['records' => 'Tine.Crm.Model.Lead']],
                'uiconfig' => [
                    'xtype'  => Tinebase_Record_Abstract::generateUID(),
                    'length' => 10,
                    'group'  => 'unittest',
                    'order'  => 100,
                ]
            ]
        ]));

        $personalContainer = Tinebase_Container::getInstance()->getPersonalContainer(
            Zend_Registry::get('currentAccount'),
            Crm_Model_Lead::class,
            Zend_Registry::get('currentAccount'),
            Tinebase_Model_Grants::GRANT_EDIT
        );
        if($personalContainer->count() === 0) {
            $personalContainer = Tinebase_Container::getInstance()->addPersonalContainer(Zend_Registry::get('currentAccount')->accountId, 'Crm', 'PHPUNIT');
        } else {
            $personalContainer = $personalContainer[0];
        }

        $lead = Crm_Controller_Lead::getInstance()->create(new Crm_Model_Lead(array(
            'lead_name'     => 'PHPUnit',
            'leadstate_id'  => 1,
            'leadtype_id'   => 1,
            'leadsource_id' => 1,
            'container_id'  => $personalContainer->id,
            'start'         => Tinebase_DateTime::now(),
            'description'   => 'Description',
            'end'           => Tinebase_DateTime::now(),
            'turnover'      => '200000',
            'probability'   => 70,
            'end_scheduled' => Tinebase_DateTime::now(),
            'relations'     => [[
                'related_model' => Addressbook_Model_Contact::class,
                'related_backend' => 'sql',
                'related_id' => $contact->getId(),
                'related_degree' => Tinebase_Model_Relation::DEGREE_SIBLING,
                'type' => 'y'
            ]]
        )));

        // this lead to an infinite loop before it was fixed
        $contact->customfields = [
            $cField1->name => $lead->getId()
        ];
        $contact->relations = null;
        $contact = $this->_instance->update($contact);
        static::assertEquals(1, count($contact->customfields));
    }

    /**
     * 0013014: Allow to manage resources in addressbook module
     */
    public function testEnableResourcesFeature()
    {
        $this->_setFeatureForTest(Addressbook_Config::getInstance(), Addressbook_Config::FEATURE_LIST_VIEW);
        $this->assertTrue(Addressbook_Config::getInstance()->featureEnabled(Addressbook_Config::FEATURE_LIST_VIEW));
    }

    public function testModLogUndo()
    {
        // activate ModLog in FileSystem!
        Tinebase_Config::getInstance()->{Tinebase_Config::FILESYSTEM}
            ->{Tinebase_Config::FILESYSTEM_MODLOGACTIVE} = true;
        $filesystem = Tinebase_FileSystem::getInstance();
        $filesystem->resetBackends();
        Tinebase_Core::clearAppInstanceCache();

        $cField1 = Tinebase_CustomField::getInstance()->addCustomField(new Tinebase_Model_CustomField_Config(array(
            'application_id'    => Tinebase_Application::getInstance()->getApplicationByName('Addressbook')->getId(),
            'name'              => Tinebase_Record_Abstract::generateUID(),
            'model'             => 'Addressbook_Model_Contact',
            'definition'        => array(
                'label' => Tinebase_Record_Abstract::generateUID(),
                'type'  => 'string',
                'uiconfig' => array(
                    'xtype'  => Tinebase_Record_Abstract::generateUID(),
                    'length' => 10,
                    'group'  => 'unittest',
                    'order'  => 100,
                )
            )
        )));
        $cField2 = Tinebase_CustomField::getInstance()->addCustomField(new Tinebase_Model_CustomField_Config(array(
            'application_id'    => Tinebase_Application::getInstance()->getApplicationByName('Addressbook')->getId(),
            'name'              => Tinebase_Record_Abstract::generateUID(),
            'model'             => 'Addressbook_Model_Contact',
            'definition'        => array(
                'label' => Tinebase_Record_Abstract::generateUID(),
                'type'  => 'string',
                'uiconfig' => array(
                    'xtype'  => Tinebase_Record_Abstract::generateUID(),
                    'length' => 10,
                    'group'  => 'unittest',
                    'order'  => 100,
                )
            )
        )));
        $user = Tinebase_Core::getUser();
        /** @var Addressbook_Model_Contact $contact */
        $contact = $this->objects['initialContact'];

        // create contact with notes, relations, tags, attachments, customfield
        $contact->notes = array($this->objects['note']);
        $contact->relations = array(array(
            'related_id'        => $user->contact_id,
            'related_model'     => 'Addressbook_Model_Contact',
            'related_degree'    => Tinebase_Model_Relation::DEGREE_SIBLING,
            'related_backend'   => Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
            'type'              => 'foo'
        ));
        $contact->tags = array(array('name' => 'testtag1'));
        $this->_addRecordAttachment($contact);
        $contact->customfields = array(
            $cField1->name => 'test field1'
        );

        $createdContact = $this->_instance->create($contact);

        // update contact, add more notes, relations, tags, attachments, customfields
        /** @var Addressbook_Model_Contact $updateContact */
        $updateContact = $this->objects['updatedContact'];
        $updateContact->setId($createdContact->getId());
        $notes = $createdContact->notes->toArray();
        $notes[] = array(
            'note_type_id'      => Tinebase_Model_Note::SYSTEM_NOTE_NAME_NOTE,
            'note'              => 'phpunit test note 2',
        );
        $updateContact->notes = $notes;
        $relations = $createdContact->relations->toArray();
        $relations[] = array(
            'related_id'        => $user->contact_id,
            'related_model'     => 'Addressbook_Model_Contact',
            'related_degree'    => Tinebase_Model_Relation::DEGREE_CHILD,
            'related_backend'   => Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
            'type'              => 'bar'
        );
        $updateContact->relations = $relations;
        $updateContact->tags = clone $createdContact->tags;
        $updateContact->tags->addRecord(new Tinebase_Model_Tag(array('name' => 'testtag2'), true));
        $updateContact->attachments = clone $createdContact->attachments;
        $path = Tinebase_TempFile::getTempPath();
        file_put_contents($path, 'moreTestAttachmentData');
        $updateContact->attachments->addRecord(new Tinebase_Model_Tree_Node(array(
                'name'      => 'moreTestAttachmentData.txt',
                'tempFile'  => Tinebase_TempFile::getInstance()->createTempFile($path)
        ), true));
        $updateContact->xprops('customfields')[$cField2->name] = 'test field2';

        $contact = $this->_instance->update($updateContact);

        // delete it
        $this->_instance->delete($contact->getId());

        $oldSequence = $contact->seq;
        $contact->seq = 0;
        $modifications = Tinebase_Timemachine_ModificationLog::getInstance()->getModificationsBySeq(
            Tinebase_Application::getInstance()->getApplicationById('Addressbook')->getId(), $contact, 10000);

        // undelete it
        $oldContentSequence = Tinebase_Container::getInstance()->getContentSequence($contact->container_id);
        $mod = $modifications->getLastRecord();
        $modifications->removeRecord($mod);
        Tinebase_Timemachine_ModificationLog::getInstance()->undo(new Tinebase_Model_ModificationLogFilter(array(
            array('field' => 'id', 'operator' => 'in', 'value' => array($mod->getId()))
        )));
        $undeletedContact = $this->_instance->get($contact->getId());
        static::assertEquals(2, $undeletedContact->notes->count());
        static::assertEquals(2, $undeletedContact->relations->count());
        static::assertEquals(2, $undeletedContact->tags->count());
        static::assertEquals(2, $undeletedContact->attachments->count());
        static::assertEquals(2, count($undeletedContact->customfields));
        static::assertGreaterThan($oldSequence, $undeletedContact->seq);
        $undeletedContentSequence = Tinebase_Container::getInstance()->getContentSequence($contact->container_id);
        static::assertGreaterThan($oldContentSequence, $undeletedContentSequence);

        // undo update
        $mod = $modifications->getLastRecord();
        $modifications->removeRecord($mod);
        Tinebase_Timemachine_ModificationLog::getInstance()->undo(new Tinebase_Model_ModificationLogFilter(array(
            array('field' => 'id', 'operator' => 'in', 'value' => array($mod->getId()))
        )));
        $undidContact = $this->_instance->get($contact->getId());
        static::assertEquals(1, $undidContact->notes->count());
        static::assertEquals(1, $undidContact->relations->count());
        static::assertEquals(1, $undidContact->tags->count());
        static::assertEquals(1, $undidContact->attachments->count());
        static::assertEquals(1, count($undidContact->customfields));
        static::assertGreaterThan($undeletedContact->seq, $undidContact->seq);
        $undidContentSequence = Tinebase_Container::getInstance()->getContentSequence($contact->container_id);
        static::assertGreaterThan($undeletedContentSequence, $undidContentSequence);

        // undo create
        $mod = $modifications->getLastRecord();
        $modifications->removeRecord($mod);
        Tinebase_Timemachine_ModificationLog::getInstance()->undo(new Tinebase_Model_ModificationLogFilter(array(
            array('field' => 'id', 'operator' => 'in', 'value' => array($mod->getId()))
        )));
        try {
            $this->_instance->get($contact->getId());
            static::fail('undo create did not work');
        } catch (Tinebase_Exception_NotFound $tenf) {}
        $uncreateContentSequence = Tinebase_Container::getInstance()->getContentSequence($contact->container_id);
        static::assertGreaterThan($undidContentSequence, $uncreateContentSequence);
    }

    public function testListPathWithRelation(): void
    {
        $contact = $this->_instance->get($this->_personas['sclever']->contact_id);
        $lists = Addressbook_Controller_List::getInstance()->getMemberships($contact);
        $this->assertSame(count($lists), count($contact->getPathNeighbours()['parents']));

        $contact->relations[] = new Tinebase_Model_Relation([
            'related_model' => Addressbook_Model_List::class,
            'related_id' => $lists[0],
            'related_backend' => Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
            'related_degree' => Tinebase_Model_Relation::DEGREE_PARENT,
            'type' => 'unittest',
        ], true);
        $contact = $this->_instance->update($contact);
        $this->assertSame(count($lists), count($contact->getPathNeighbours()['parents']));
    }

    public function testUpdateInternalContactHiddenListMembership()
    {
        $defaultGroup = Tinebase_Group::getInstance()->getDefaultGroup();
        $defaultGroup->visibility = Tinebase_Model_Group::VISIBILITY_HIDDEN;
        Tinebase_Group::getInstance()->updateGroup($defaultGroup);

        $adminContact = $this->_instance->get(Tinebase_Core::getUser()->contact_id);

        $adminContact->tel_car = '0132451566';

        $result = $this->_instance->update($adminContact);

        static::assertEquals($adminContact->tel_car, $result->tel_car);
    }

    public function testContactWithBackslashAndWildcardsAndPipes()
    {
        foreach (['|', '_', '%', '*', '\\'] as $char) {
            $created = $this->_instance->create(new Addressbook_Model_Contact(['org_name' => 'my org with ' . $char . 'fun'], true));
            $result = $this->_instance->search(
                Tinebase_Model_Filter_FilterGroup::getFilterForModel(Addressbook_Model_Contact::class, [
                    ['field' => 'org_name', 'operator' => 'equals', 'value' => 'my org with ' . $char . 'fun'],
                ]));
            $this->assertSame(1, $result->count(), $char);
            $this->assertSame($created->getId(), $result->getFirstRecord()->getId(), $char);
        }
    }

    public function testContactModelPerformance()
    {
        self::markTestSkipped('this test has no assertions - just for performance measurement');

        $container = $this->_getTestContainer('Addressbook', 'Addressbook_Model_Contact');

        $memory = memory_get_usage();
        $timeStarted = microtime(true);
        $recordData = array(
            'adr_one_countryname' => 'DE',
            'adr_one_locality' => 'Hamburg',
            'adr_one_postalcode' => '24xxx',
            'adr_one_region' => 'Hamburg',
            'adr_one_street' => 'Pickhuben 4',
            'adr_one_street2' => 'no second street',
            'adr_two_countryname' => 'DE',
            'adr_two_locality' => 'Hamburg',
            'adr_two_postalcode' => '24xxx',
            'adr_two_region' => 'Hamburg',
            'adr_two_street' => 'Pickhuben 4',
            'adr_two_street2' => 'no second street2',
            'assistent' => 'Cornelius Weiß',
            'bday' => '1975-01-02 03:04:05', // new Tinebase_DateTime???
            'email' => 'unittests@tine20.org',
            'email_home' => 'unittests@tine20.org',
            'note' => 'Bla Bla Bla',
            'container_id' => $container->id,
            'role' => 'Role',
            'title' => 'Title',
            'url' => 'http://www.tine20.org',
            'url_home' => 'http://www.mundundzähne.de',
            'n_family' => 'Kneschke',
            'n_fileas' => 'Kneschke, Lars',
            'n_given' => 'Laars',
            'n_middle' => 'no middle name',
            'n_prefix' => 'no prefix',
            'n_suffix' => 'no suffix',
            'org_name' => 'Metaways Infosystems GmbH',
            'org_unit' => 'Tine 2.0',
            'tel_assistent' => '+49TELASSISTENT',
            'tel_car' => '+49TELCAR',
            'tel_cell' => '+49TELCELL',
            'tel_cell_private' => '+49TELCELLPRIVATE',
            'tel_fax' => '+49TELFAX',
            'tel_fax_home' => '+49TELFAXHOME',
            'tel_home' => '+49TELHOME',
            'tel_pager' => '+49TELPAGER',
            'tel_work' => '+49TELWORK',
        );

        for($i =0; $i < 100; ++$i) {
            $contact = new Addressbook_Model_Contact(null, true);
            $data = $recordData;
            unset($data['tel_work']);
            $contact->hydrateFromBackend($data);
        }

        $timeEnd = microtime(true);
        $memoryEnd = memory_get_usage();

        echo PHP_EOL . 'time: ' . (($timeEnd - $timeStarted) * 1000) . 'ms, memory: ' . ($memoryEnd - $memory) .
            PHP_EOL;
    }

    public function testAccountEmailUpdate2ContactUpdate2EmailListSieveUpdate()
    {
        if (empty(Tinebase_Config::getInstance()->{Tinebase_Config::IMAP})) {
            self::markTestSkipped('no imap config found');
        }

        $this->_testNeedsTransaction();

        $newUser = $this->_createTestUser();

        $newContact = $this->_instance->get($newUser->contact_id);

        $list = $this->_createMailinglist();
        Addressbook_Controller_List::getInstance()->addListMember($list->getId(), [$newContact->getId()]);

        $newUser->accountEmailAddress = $newUser->accountLoginName . '@' . TestServer::getPrimaryMailDomain();
        $newUser = Admin_Controller_User::getInstance()->update($newUser, 'pwd', 'pwd');

        $updatedContact = $this->_instance->get($newUser->contact_id);
        static::assertSame($newUser->accountLoginName . '@' . TestServer::getPrimaryMailDomain(),
            $newUser->accountEmailAddress);
        static::assertSame($newUser->accountEmailAddress, $updatedContact->email);

        /** TODO add sieve asserts! */
    }

    public function testListMemberFilterEquals()
    {
        $listContainer = $this->_getTestContainer('Addressbook', 'Addressbook_Model_List');
        $list1 = Addressbook_Controller_List::getInstance()->create(new Addressbook_Model_List([
            'name' => Tinebase_Record_Abstract::generateUID(),
            'container_id' => $listContainer->getId(),
        ]));
        $list2 = Addressbook_Controller_List::getInstance()->create(new Addressbook_Model_List([
            'name' => Tinebase_Record_Abstract::generateUID(),
            'container_id' => $listContainer->getId(),
        ]));

        $contact1 = $this->_instance->get($this->_personas['sclever']->contact_id);
        $contact2 = $this->_instance->get($this->_personas['pwulf']->contact_id);

        Addressbook_Controller_List::getInstance()->addListMember($list1->getId(), [$contact1->getId()]);
        Addressbook_Controller_List::getInstance()->addListMember($list2->getId(), [$contact2->getId()]);

        $result = $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
                ['field' => 'list', 'operator' => 'equals', 'value' => $list1->getId()]
        ]));
        static::assertSame(1, $result->count(), 'search result count mismatch');
        static::assertSame($contact1->getId(), $result->getFirstRecord()->getId(), 'search result id mismatch');

        $result = $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
            ['field' => 'list', 'operator' => 'equals', 'value' => [$list1->getId()]]
        ]));
        static::assertSame(1, $result->count(), 'search result count mismatch');
        static::assertSame($contact1->getId(), $result->getFirstRecord()->getId(), 'search result id mismatch');

        $result = $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
            ['field' => 'list', 'operator' => 'equals', 'value' => $list2->getId()]
        ]));
        static::assertSame(1, $result->count(), 'search result count mismatch');
        static::assertSame($contact2->getId(), $result->getFirstRecord()->getId(), 'search result id mismatch');

        $result = $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
            ['field' => 'list', 'operator' => 'equals', 'value' => [$list1->getId(), $list2->getId()]]
        ]));
        static::assertSame(2, $result->count(), 'search result count mismatch');


        $contact = $this->_instance->create($this->objects['initialContact']);
        $result = $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
            ['field' => 'list', 'operator' => 'equals', 'value' => null]
        ]));
        static::assertNotNull($result->find('id', $contact->getId()), 'search did not find unlisted contact');
        static::assertNull($result->find('id', $contact1->getId()), 'search did find listed contact');
        static::assertNull($result->find('id', $contact2->getId()), 'search did find listed contact');


        $result = $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
            ['field' => 'list', 'operator' => 'equals', 'value' => [null]]
        ]));
        static::assertSame(0, $result->count(), 'broken search should never find anything');
    }

    public function testListMemberFilterIn()
    {
        $listContainer = $this->_getTestContainer('Addressbook', 'Addressbook_Model_List');
        $list1 = Addressbook_Controller_List::getInstance()->create(new Addressbook_Model_List([
            'name' => Tinebase_Record_Abstract::generateUID(),
            'container_id' => $listContainer->getId(),
        ]));
        $list2 = Addressbook_Controller_List::getInstance()->create(new Addressbook_Model_List([
            'name' => Tinebase_Record_Abstract::generateUID(),
            'container_id' => $listContainer->getId(),
        ]));

        $contact1 = $this->_instance->get($this->_personas['sclever']->contact_id);
        $contact2 = $this->_instance->get($this->_personas['pwulf']->contact_id);

        Addressbook_Controller_List::getInstance()->addListMember($list1->getId(), [$contact1->getId()]);
        Addressbook_Controller_List::getInstance()->addListMember($list2->getId(), [$contact2->getId()]);

        $result = $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
            ['field' => 'list', 'operator' => 'in', 'value' => $list1->getId()]
        ]));
        static::assertSame(1, $result->count(), 'search result count mismatch');
        static::assertSame($contact1->getId(), $result->getFirstRecord()->getId(), 'search result id mismatch');

        $result = $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
            ['field' => 'list', 'operator' => 'in', 'value' => [$list1->getId()]]
        ]));
        static::assertSame(1, $result->count(), 'search result count mismatch');
        static::assertSame($contact1->getId(), $result->getFirstRecord()->getId(), 'search result id mismatch');

        $result = $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
            ['field' => 'list', 'operator' => 'in', 'value' => $list2->getId()]
        ]));
        static::assertSame(1, $result->count(), 'search result count mismatch');
        static::assertSame($contact2->getId(), $result->getFirstRecord()->getId(), 'search result id mismatch');

        $result = $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
            ['field' => 'list', 'operator' => 'in', 'value' => [$list1->getId(), $list2->getId()]]
        ]));
        static::assertSame(2, $result->count(), 'search result count mismatch');


        $contact = $this->_instance->create($this->objects['initialContact']);
        $result = $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
            ['field' => 'list', 'operator' => 'in', 'value' => null]
        ]));
        static::assertNotNull($result->find('id', $contact->getId()), 'search did not find unlisted contact');
        static::assertNull($result->find('id', $contact1->getId()), 'search did find listed contact');
        static::assertNull($result->find('id', $contact2->getId()), 'search did find listed contact');


        $result = $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
            ['field' => 'list', 'operator' => 'in', 'value' => [null]]
        ]));
        static::assertSame(0, $result->count(), 'broken search should never find anything');
    }

    public function testListMemberFilterAnd()
    {
        $listContainer = $this->_getTestContainer('Addressbook', 'Addressbook_Model_List');
        $list1 = Addressbook_Controller_List::getInstance()->create(new Addressbook_Model_List([
            'name' => Tinebase_Record_Abstract::generateUID(),
            'container_id' => $listContainer->getId(),
        ]));
        $list2 = Addressbook_Controller_List::getInstance()->create(new Addressbook_Model_List([
            'name' => Tinebase_Record_Abstract::generateUID(),
            'container_id' => $listContainer->getId(),
        ]));

        $contact1 = $this->_instance->get($this->_personas['sclever']->contact_id);
        $contact2 = $this->_instance->get($this->_personas['pwulf']->contact_id);

        Addressbook_Controller_List::getInstance()->addListMember($list1->getId(), [$contact1->getId()]);
        Addressbook_Controller_List::getInstance()->addListMember($list2->getId(), [$contact2->getId()]);

        $result = $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
            ['field' => 'list', 'operator' => 'AND', 'value' => [
                ['field' => 'id', 'operator' => 'equals', 'value' => $list1->getId()]
            ]]
        ]));
        static::assertSame(1, $result->count(), 'search result count mismatch');
        static::assertSame($contact1->getId(), $result->getFirstRecord()->getId(), 'search result id mismatch');

        $result = $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
            ['field' => 'list', 'operator' => 'definedBy', 'value' => [
                ['field' => 'id', 'operator' => 'equals', 'value' => $list1->getId()]
            ]]
        ]));
        static::assertSame(1, $result->count(), 'search result count mismatch');
        static::assertSame($contact1->getId(), $result->getFirstRecord()->getId(), 'search result id mismatch');
        $result = $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
            ['field' => 'list', 'operator' => 'definedBy?condition=and&setOperator=allOf', 'value' => [
                ['field' => 'id', 'operator' => 'equals', 'value' => $list1->getId()]
            ]]
        ]));
        static::assertSame(1, $result->count(), 'search result count mismatch');
        static::assertSame($contact1->getId(), $result->getFirstRecord()->getId(), 'search result id mismatch');

        $result = $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
            ['field' => 'list', 'operator' => 'AND', 'value' => [
                ['field' => 'id', 'operator' => 'equals', 'value' => $list2->getId()]
            ]]
        ]));
        static::assertSame(1, $result->count(), 'search result count mismatch');
        static::assertSame($contact2->getId(), $result->getFirstRecord()->getId(), 'search result id mismatch');

        $result = $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
            ['field' => 'list', 'operator' => 'AND', 'value' => [
                ['field' => 'id', 'operator' => 'in', 'value' => [$list1->getId(), $list2->getId()]]
            ]]
        ]));
        static::assertSame(2, $result->count(), 'search result count mismatch');

        $result = $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
            ['field' => 'list', 'operator' => 'definedBy?condition=and&setOperator=allOf', 'value' => [
                ['field' => 'id', 'operator' => 'in', 'value' => [$list1->getId(), $list2->getId()]]
            ]]
        ]));
        static::assertSame(0, $result->count(), 'search result count mismatch');

        $result = $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
            ['field' => 'list', 'operator' => 'definedBy?condition=or&setOperator=allOf', 'value' => [
                ['field' => 'id', 'operator' => 'equals', 'value' => $list1->getId()],
                ['field' => 'id', 'operator' => 'equals', 'value' => $list2->getId()]
            ]]
        ]));
        static::assertSame(0, $result->count(), 'search result count mismatch');

        $result = $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
            ['field' => 'list', 'operator' => 'definedBy?condition=or', 'value' => [
                ['field' => 'id', 'operator' => 'equals', 'value' => $list1->getId()],
                ['field' => 'id', 'operator' => 'equals', 'value' => $list2->getId()]
            ]]
        ]));
        static::assertSame(2, $result->count(), 'search result count mismatch');

        // create contact without any lists
        $this->_instance->create($this->objects['initialContact']);
        $result = $this->_instance->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Addressbook_Model_Contact::class, [
            ['field' => 'list', 'operator' => 'in', 'value' => [
                ['field' => 'id', 'operator' => 'in', 'value' => ['asdfadfa']]
            ]]
        ]));
        static::assertSame(0, $result->count(), 'broken search should never find anything');
    }

    /**
     * the preferred phone number names a phone field with a number: with its number removed it moves to the next phone
     * field with a number, without numbers there is none - and none by default
     */
    public function testPreferredPhone(): void
    {
        $contact = $this->_instance->create(new Addressbook_Model_Contact([
            'n_family'          => 'preferred phone ' . Tinebase_Record_Abstract::generateUID(8),
            'container_id'      => $this->_container->getId(),
            'tel_work'          => '+49 40 1111',
            'tel_cell'          => '+49 171 2222',
            'preferred_phone'   => 'tel_cell',
        ]));
        $this->assertSame('tel_cell', $contact->preferred_phone);

        $contact->tel_cell = '';
        $contact = $this->_instance->update($contact);
        $this->assertSame('tel_work', $contact->preferred_phone, 'the next phone field with a number');

        $contact->tel_work = '';
        $contact = $this->_instance->update($contact);
        $this->assertEmpty($contact->preferred_phone, 'no phone field with a number');

        $contact = $this->_instance->create(new Addressbook_Model_Contact([
            'n_family'          => 'no preferred phone ' . Tinebase_Record_Abstract::generateUID(8),
            'container_id'      => $this->_container->getId(),
            'tel_work'          => '+49 40 1111',
        ]));
        $this->assertEmpty($contact->preferred_phone, 'none by default');
    }

    /**
     * update 20.2: the number of the phone field "Prefer" (tel_prefer) becomes the preferred phone number - the phone
     * field with the same number, else the field "Other" if it is empty. The field "Prefer" is removed once no contact
     * has a number there.
     */
    public function testUpdateTelPreferToPreferredPhone(): void
    {
        $db = Tinebase_Core::getDb();
        $table = SQL_TABLE_PREFIX . Addressbook_Model_Contact::TABLE_NAME;
        $definitionTable = SQL_TABLE_PREFIX . Addressbook_Model_ContactProperties_Definition::TABLE_NAME;
        $definitionId = fn() => $db->fetchOne($db->select()->from($definitionTable, ['id'])
            ->where('name = ?', 'tel_prefer'));
        // the phone field "Prefer" of the installations since 2024.11 (not created anymore)
        if (!$definitionId()) {
            $db->insert($definitionTable, [
                'id'            => Tinebase_Record_Abstract::generateUID(),
                'name'          => 'tel_prefer',
                'label'         => 'Prefer',
                'grouping'      => 'Contact Information',
                'sorting'       => 80,
                'is_system'     => 1,
                'is_applied'    => 1,
                'model'         => Addressbook_Model_ContactProperties_Phone::class,
                'link_type'     => Addressbook_Model_ContactProperties_Definition::LINK_TYPE_INLINE,
                'vcard_map'     => '{"TYPE":["PREF"]}',
                'creation_time' => Tinebase_DateTime::now()->toString(),
                'seq'           => 1,
                'is_deleted'    => 0,
            ]);
        }

        $create = fn(array $data) => $this->_instance->create(new Addressbook_Model_Contact(array_merge([
            'n_family'      => 'tel prefer ' . Tinebase_Record_Abstract::generateUID(8),
            'container_id'  => $this->_container->getId(),
        ], $data)));
        $sameNumber = $create(['tel_work' => '+49 40 1111', 'tel_cell' => '+49 171 2222']);
        $ownNumber = $create(['tel_work' => '+49 40 3333']);
        $otherTaken = $create(['tel_work' => '+49 40 5555', 'tel_other' => '+49 40 6666']);
        // the numbers of the field "Prefer" (written by the backend, like before the update)
        foreach ([[$sameNumber, '+49 171 2222'], [$ownNumber, '+49 40 4444'], [$otherTaken, '+49 40 7777']] as
                 [$contact, $number]) {
            $db->update($table, ['tel_prefer' => $number], $db->quoteInto('id = ?', $contact->getId()));
        }

        // NOTE: the migration of update002 - the update itself leaves the transaction (of the test)
        $update = fn() => Addressbook_Setup_Update_20::migrateTelPreferToPreferredPhone($db);
        $row = fn(Addressbook_Model_Contact $contact) => $db->fetchRow($db->select()
            ->from($table, ['tel_prefer', 'tel_other', 'preferred_phone'])->where('id = ?', $contact->getId()));

        $this->assertFalse($update(), 'a number is left in "Prefer"');
        $this->assertEquals(['tel_prefer' => null, 'tel_other' => null, 'preferred_phone' => 'tel_cell'],
            $row($sameNumber), 'the phone field with the same number');
        $this->assertEquals(['tel_prefer' => null, 'tel_other' => '+49 40 4444', 'preferred_phone' => 'tel_other'],
            $row($ownNumber), 'moved to the empty field "Other"');
        $this->assertEquals(['tel_prefer' => '+49 40 7777', 'tel_other' => '+49 40 6666', 'preferred_phone' => null],
            $row($otherTaken), '"Other" has a number already: stays');
        $this->assertNotEmpty($definitionId(), 'the field "Prefer" stays while a contact has a number there');

        $db->update($table, ['tel_prefer' => null], $db->quoteInto('id = ?', $otherTaken->getId()));
        $this->assertTrue($update(), 'no number left in "Prefer"');
        $this->assertEmpty($definitionId(), 'the field "Prefer" is removed');
    }
}
