<?php
/**
 * tine Groupware - https://www.tine-groupware.de/
 * 
 * @package     Addressbook
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2009-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

/**
 * Test class for Addressbook_Frontend_ActiveSync
 * 
 * @package     Addressbook
 */
class Addressbook_Frontend_ActiveSyncTest extends ActiveSync_Controller_ControllerTest
{
    /**
     * name of the application
     *
     * @var string
     */
    protected $_applicationName = 'Addressbook';
    
    protected $_controllerName = 'Addressbook_Frontend_ActiveSync';
    
    protected $_class = Syncroton_Data_Factory::CLASS_CONTACTS;
    
    protected $_testXMLInput = '<?xml version="1.0" encoding="utf-8"?>
<!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
<Sync xmlns="uri:AirSync" xmlns:Contacts="uri:Contacts">
    <Collections>
        <Collection>
            <Class>Contacts</Class>
            <SyncKey>1</SyncKey>
            <CollectionId>addressbook-root</CollectionId>
            <DeletesAsMoves/>
            <GetChanges/>
            <WindowSize>50</WindowSize>
            <Options>
                <FilterType>0</FilterType>
                <Truncation>2</Truncation>
                <Conflict>0</Conflict>
            </Options>
            <Commands>
                <Add>
                    <ClientId>1</ClientId>
                    <ApplicationData>
                        <Contacts:FileAs>ads2f, asdfadsf</Contacts:FileAs>
                        <Contacts:FirstName>asdf</Contacts:FirstName>
                        <Contacts:LastName>asdfasdfaasd</Contacts:LastName>
                        <Contacts:Birthday>2000-12-25T23:00:00.000Z</Contacts:Birthday>
                        <Contacts:WebPage>fb://some.dumb.fb.url</Contacts:WebPage>
                        <Contacts:MobilePhoneNumber>+4312341234124</Contacts:MobilePhoneNumber>
                        <Contacts:homePhoneNumber>+43123412341241212234432223452352352345234554</Contacts:homePhoneNumber>
                        <Contacts:BusinessAddressStreet>Pickhuben 2</Contacts:BusinessAddressStreet>
                        <Body xmlns="uri:AirSyncBase"><Type>1</Type><Data>Hello</Data></Body>
                        <Contacts:Email1Address>l.kneschke@example.com</Contacts:Email1Address>
                        <Contacts:Email2Address>Cornelius Weiß &lt;c.weiss@example.de&gt;</Contacts:Email2Address>
                        <Contacts:Categories>
                            <Contacts:Category>1234</Contacts:Category>
                            <Contacts:Category>5678</Contacts:Category>
                        </Contacts:Categories>
                    </ApplicationData>
                </Add>
            </Commands>
        </Collection>
    </Collections>
</Sync>';
    
    protected $_exampleXMLExisting = '<?xml version="1.0" encoding="utf-8"?>
<!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
<Sync xmlns="uri:AirSync" xmlns:Contacts="uri:Contacts"><Collections><Collection><Class>Contacts</Class><SyncKey>1</SyncKey><CollectionId>addressbook-root</CollectionId><DeletesAsMoves/><GetChanges/><WindowSize>50</WindowSize><Options><FilterType>0</FilterType><Truncation>2</Truncation><Conflict>0</Conflict></Options><Commands><Add><ClientId>1</ClientId><ApplicationData><Contacts:FileAs>Kneschke, Lars</Contacts:FileAs><Contacts:FirstName>Lars</Contacts:FirstName><Contacts:LastName>Kneschke</Contacts:LastName></ApplicationData></Add></Commands></Collection></Collections></Sync>';
    
    protected $_xmlContactBirthdayWithoutTimeAndroid = '<?xml version="1.0" encoding="utf-8"?>
<!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
<Sync xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase" xmlns:Contacts="uri:Contacts"><Collections><Collection><Class>Contacts</Class><SyncKey>3</SyncKey><CollectionId>addressbook-root</CollectionId><DeletesAsMoves/><WindowSize>100</WindowSize><Options><AirSyncBase:BodyPreference><AirSyncBase:Type>1</AirSyncBase:Type><AirSyncBase:TruncationSize>5120</AirSyncBase:TruncationSize></AirSyncBase:BodyPreference><Conflict>1</Conflict></Options><Commands><Add><ClientId>4600</ClientId><ApplicationData><Contacts:FileAs>Fritzchen</Contacts:FileAs><Contacts:FirstName>Fritzchen</Contacts:FirstName><Contacts:LastName>Meinen</Contacts:LastName><Contacts:Birthday>1969-12-31</Contacts:Birthday><AirSyncBase:Body><AirSyncBase:Type>1</AirSyncBase:Type><AirSyncBase:EstimatedDataSize>0</AirSyncBase:EstimatedDataSize><AirSyncBase:Data></AirSyncBase:Data></AirSyncBase:Body><Contacts:Categories/><Contacts:Picture/></ApplicationData></Add></Commands></Collection></Collections></Sync>';
    
    protected $_setGeoData = TRUE;
    
    /**
     * (non-PHPdoc)
     * @see ActiveSync_TestCase::setUp()
     */
    protected function setUp(): void
{
        parent::setUp();
        
        $this->_setGeoData = Addressbook_Controller_Contact::getInstance()->setGeoDataForContacts(FALSE);
    }

    /**
     * Tears down the fixture
     * This method is called after a test is executed.
     *
     * @access protected
     */
    protected function tearDown(): void
{
        parent::tearDown();
        
        Addressbook_Controller_Contact::getInstance()->setGeoDataForContacts($this->_setGeoData);
    }
    
    /**
     * (non-PHPdoc)
     * @see ActiveSync_TestCase::testCreateEntry()
     */
    public function testCreateEntry($syncrotonFolder = null)
    {
        if ($syncrotonFolder === null) {
            $syncrotonFolder = $this->testCreateFolder();
        }
        
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), new Tinebase_DateTime(null, null, 'de_DE'));
        
        $xml = new SimpleXMLElement($this->_testXMLInput);
        $syncrotonContact = new Syncroton_Model_Contact($xml->Collections->Collection->Commands->Add[0]->ApplicationData);
        
        $serverId = $controller->createEntry($syncrotonFolder->serverId, $syncrotonContact);
        
        $syncrotonContact = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder->serverId)), $serverId);
        
        $this->assertEquals('asdf',                   $syncrotonContact->firstName);
        $this->assertEquals('asdfasdfaasd',           $syncrotonContact->lastName);
        $this->assertEquals('l.kneschke@example.com', $syncrotonContact->email1Address);
        $this->assertEquals('c.weiss@example.de',     $syncrotonContact->email2Address);
        $this->assertEquals('20001224T230000Z',       $syncrotonContact->birthday->format('Ymd\THis\Z'));
        $this->assertEquals(NULL,                     $syncrotonContact->webPage, 'facebook url should be removed');
        
        return array($serverId, $syncrotonContact);
    }

    /**
     * test birthday handling for BB10
     * 
     * @param string $syncrotonFolder
     * @return array
     *
     * @deprecated can be removed - we no longer support TYPE_BLACKBERRY
     */
    public function testCreateEntryBB10($syncrotonFolder = null)
    {
        if ($syncrotonFolder === null) {
            $syncrotonFolder = $this->testCreateFolder();
        }
        
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_BLACKBERRY), new Tinebase_DateTime(null, null, 'de_DE'));
        
        $xml = new SimpleXMLElement($this->_testXMLInput);
        $syncrotonContact = new Syncroton_Model_Contact($xml->Collections->Collection->Commands->Add[0]->ApplicationData);
        
        $serverId = $controller->createEntry($syncrotonFolder->serverId, $syncrotonContact);
        
        $tine20Contact = Addressbook_Controller_Contact::getInstance()->get($serverId);
        $this->assertEquals('2000-12-25T11:00:00+00:00', $tine20Contact->bday->getIso());
        
        $syncrotonContact = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder->serverId)), $serverId);
        $this->assertEquals('2000-12-25T23:00:00+00:00', $syncrotonContact->birthday->getIso());
        
        return array($serverId, $syncrotonContact);
    }
    
    /**
     * testCreateEntryWithNoFamilyName
     * 
     * @param Syncroton_Model_Folder $syncrotonFolder
     * @return array
     */
    public function testCreateEntryWithNoFamilyName($syncrotonFolder = null)
    {
        if ($syncrotonFolder === null) {
            $syncrotonFolder = $this->testCreateFolder();
        }
        
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), new Tinebase_DateTime(null, null, 'de_DE'));
        
        $xml = new SimpleXMLElement($this->_testXMLInput);
        $syncrotonContact = new Syncroton_Model_Contact($xml->Collections->Collection->Commands->Add[0]->ApplicationData);
        unset($syncrotonContact->lastName);
        
        $serverId = $controller->createEntry($syncrotonFolder->serverId, $syncrotonContact);
        
        $syncrotonContact = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder->serverId)), $serverId);
        
        $this->assertEquals('asdf',                   $syncrotonContact->firstName);
        $this->assertEquals('l.kneschke@example.com', $syncrotonContact->email1Address);
        $this->assertEquals('c.weiss@example.de',     $syncrotonContact->email2Address);
        $this->assertEquals('20001224T230000Z',       $syncrotonContact->birthday->format('Ymd\THis\Z'));
        $this->assertEquals(NULL,                     $syncrotonContact->webPage, 'facebook url should be removed');
        
        return array($serverId, $syncrotonContact);
    }

    /**
     * (non-PHPdoc)
     * @see ActiveSync_TestCase::testUpdateEntry()
     */
    public function testUpdateEntry($syncrotonFolder = null)
    {
        if ($syncrotonFolder === null) {
            $syncrotonFolder = $this->testCreateFolder();
        }
        
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), new Tinebase_DateTime(null, null, 'de_DE'));
        
        list($serverId, $syncrotonContact) = $this->testCreateEntry($syncrotonFolder);
        
        $syncrotonContact->lastName = 'MiniMe';
        
        $serverId = $controller->updateEntry($syncrotonFolder->serverId, $serverId, $syncrotonContact);
        
        $syncrotonContact = $controller->getEntry(new Syncroton_Model_SyncCollection(array('collectionId' => $syncrotonFolder->serverId)), $serverId);
        
        $this->assertEquals('asdf',   $syncrotonContact->firstName);
        $this->assertEquals('MiniMe', $syncrotonContact->lastName);
        $this->assertEquals(NULL,     $syncrotonContact->webPage, 'facebook url should be removed');
        
        return array($serverId, $syncrotonContact);
    }

    /**
     * testGetFolderForOutlook
     * 
     * @see 0009184: Only Admin Contact Data is synced (Outlook 2013)
     */
    public function testGetFolderForOutlook()
    {
        $controller = Syncroton_Data_Factory::factory($this->_class, $this->_getDevice('windowsoutlook15'), Tinebase_DateTime::now());
        $folders = $controller->getAllFolders();
        
        $this->assertEquals(1, count($folders));
        $this->assertTrue(array_key_exists('addressbook-root', $folders));
    }
    
    /**
     * test if only default addressbook is default AS folder 
     */
    public function testGetAllFoldersIPhone()
    {
        $controller = Syncroton_Data_Factory::factory(
            $this->_class,
            $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE),
            Tinebase_DateTime::now()
        );
        $allSyncrotonFolders = $controller->getAllFolders();
        
        $defaultFolderId = Tinebase_Core::getPreference('Addressbook')->{Addressbook_Preference::DEFAULTADDRESSBOOK};
        
        foreach ($allSyncrotonFolders as $syncrotonFolder) {
            $this->assertTrue($syncrotonFolder->serverId == $defaultFolderId 
                ? $syncrotonFolder->type === Syncroton_Command_FolderSync::FOLDERTYPE_CONTACT
                : $syncrotonFolder->type === Syncroton_Command_FolderSync::FOLDERTYPE_CONTACT_USER_CREATED
            );
        }
    }

    public function testUpdateContactClearEmailOfSystemUser(): void
    {
        $syncrotonFolder = $this->testCreateFolder();
        $user = $this->_createTestUser();
        $controller = Syncroton_Data_Factory::factory(
            $this->_class,
            $this->_getDevice(Syncroton_Model_Device::TYPE_ANDROID),
            Tinebase_DateTime::now()
        );
        // switch to jsmith - does not have MANAGE_ACCOUNT
        $this->_setUser($this->_personas['jsmith']);
        $syncrotonContact = $controller->getEntry(new Syncroton_Model_SyncCollection([
            'collectionId' => $syncrotonFolder->serverId
        ]), $user->contact_id);
        $syncrotonContact->email1Address = '';
        try {
            $controller->updateEntry($syncrotonFolder->serverId, $user->contact_id, $syncrotonContact);
            self::fail('should not be able to update record - see \Addressbook_Controller_Contact::_inspectBeforeUpdate');
        } catch (Syncroton_Exception_AccessDenied $sead) {
            self::assertEquals('No permission to update record.', $sead->getMessage());
        }
    }

    /**
     * the Supported element of the client ([MS-ASCMD] 2.2.3.179): the listed elements left out of a change are deleted,
     * the others keep their value; without Supported element no element is ghosted
     */
    public function testUpdateEntrySupported()
    {
        $syncrotonFolder = $this->testCreateFolder();
        [$serverId] = $this->testCreateEntry($syncrotonFolder);
        $controller = Syncroton_Data_Factory::factory($this->_class,
            $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), new Tinebase_DateTime(null, null, 'de_DE'));
        $collection = new Syncroton_Model_SyncCollection(['collectionId' => $syncrotonFolder->serverId]);
        $change = function () {
            return new Syncroton_Model_Contact(['firstName' => 'asdf', 'lastName' => 'MiniMe']);
        };

        $controller->setSupported($syncrotonFolder->serverId, ['firstName', 'lastName', 'email1Address']);
        $controller->updateEntry($syncrotonFolder->serverId, $serverId, $change());

        $syncrotonContact = $controller->getEntry($collection, $serverId);
        $this->assertSame('MiniMe', $syncrotonContact->lastName);
        $this->assertEmpty($syncrotonContact->email1Address, 'listed: deleted');
        $this->assertSame('c.weiss@example.de', $syncrotonContact->email2Address, 'not listed: ghosted');
        $this->assertSame('20001224T230000Z', $syncrotonContact->birthday->format('Ymd\THis\Z'), 'not listed: ghosted');

        // a new Sync, with a new sync time stamp: an update with the time stamp of before the first update is a
        // concurrency conflict, as soon as the first update ended in a later second
        $controller = Syncroton_Data_Factory::factory($this->_class,
            $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE), new Tinebase_DateTime(null, null, 'de_DE'));
        $controller->setSupported($syncrotonFolder->serverId, null);
        $controller->updateEntry($syncrotonFolder->serverId, $serverId, $change());

        $syncrotonContact = $controller->getEntry($collection, $serverId);
        $this->assertEmpty($syncrotonContact->email2Address, 'without Supported element: deleted');
        $this->assertEmpty($syncrotonContact->birthday, 'without Supported element: deleted');
    }

    /**
     * the GAL of the Search and Find commands: the accounts of the installation, not other contacts
     */
    public function testSearchGAL()
    {
        $controller = Syncroton_Data_Factory::factory(
            $this->_class,
            $this->_getDevice(Syncroton_Model_Device::TYPE_IPHONE),
            new Tinebase_DateTime(null, null, 'de_DE')
        );
        $userContact = Addressbook_Controller_Contact::getInstance()
            ->getContactByUserId(Tinebase_Core::getUser()->getId());
        Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
            'n_given'      => 'NotInTheGAL',
            'n_family'     => $userContact->n_family,
            'email'        => 'not.in.the.gal@example.org',
            'container_id' => $this->_getPersonalContainer(Addressbook_Model_Contact::class)->getId(),
        ]));
        $search = function (string $query, array $range = [0, 99]) use ($controller) {
            return $controller->search(new Syncroton_Model_StoreRequest([
                'name'    => Syncroton_Data_Factory::STORE_GAL,
                'query'   => $query,
                'options' => ['range' => $range],
            ]));
        };

        $result = $search($userContact->n_family);
        $entries = [];
        foreach ((array) $result->result as $storeResult) {
            $this->assertInstanceOf(Syncroton_Model_GAL::class, $storeResult->properties);
            $entries[$storeResult->properties->displayName] = $storeResult->properties;
        }
        $this->assertArrayHasKey($userContact->n_fn, $entries, 'the account');
        $this->assertSame($userContact->email, $entries[$userContact->n_fn]->emailAddress);
        $this->assertSame($userContact->n_family, $entries[$userContact->n_fn]->lastName);
        foreach ($entries as $entry) {
            $this->assertNotSame('not.in.the.gal@example.org', $entry->emailAddress ?? null, 'no other contacts');
        }
        $this->assertGreaterThanOrEqual(count($entries), $result->total);

        $result = $search($userContact->n_family, [0, 0]);
        $this->assertCount(1, $result->result, 'the range 0-0 is one entry');
        $this->assertSame([0, 0], $result->range);

        $this->assertSame(0, $search('')->total, 'an empty query finds nothing');
    }
}
