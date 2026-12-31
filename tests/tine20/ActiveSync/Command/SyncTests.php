<?php
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     ActiveSync
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2011-2014 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Lars Kneschke <l.kneschke@metaways.de>
 */

/**
 * Test class for Syncroton_Command_Sync
 * 
 * @package     ActiveSync
 */
class ActiveSync_Command_SyncTests extends TestCase
{
    /**
     * @var ActiveSync_Model_Device
     */
    protected $_device;
    
    /**
     * @var ActiveSync_Backend_Device
     */
    protected $_deviceBackend;
    
    /**
     * @var Syncroton_Backend_Folder
     */
    protected $_folderBackend;

    /**
     * @var Syncroton_Backend_SyncState
     */
    protected $_syncStateBackend;
    
    /**
     * @var Syncroton_Backend_IContent
     */
    protected $_contentStateBackend;
    
    /**
     * (non-PHPdoc)
     * @see ActiveSync/ActiveSync_TestCase::setUp()
     */
    protected function setUp(): void
{
        parent::setUp();

        Syncroton_Registry::set(Syncroton_Registry::IS_UNITTEST, true);

        Syncroton_Registry::setDatabase(Tinebase_Core::getDb());
        Syncroton_Registry::setTransactionManager(Tinebase_TransactionManager::getInstance());
        
        Syncroton_Registry::set(Syncroton_Registry::DEVICEBACKEND,       new Syncroton_Backend_Device(Tinebase_Core::getDb(), SQL_TABLE_PREFIX . 'acsync_'));
        Syncroton_Registry::set(Syncroton_Registry::FOLDERBACKEND,       new Syncroton_Backend_Folder(Tinebase_Core::getDb(), SQL_TABLE_PREFIX . 'acsync_'));
        Syncroton_Registry::set(Syncroton_Registry::SYNCSTATEBACKEND,    new Syncroton_Backend_SyncState(Tinebase_Core::getDb(), SQL_TABLE_PREFIX . 'acsync_'));
        Syncroton_Registry::set(Syncroton_Registry::CONTENTSTATEBACKEND, new Syncroton_Backend_Content(Tinebase_Core::getDb(), SQL_TABLE_PREFIX . 'acsync_'));
        Syncroton_Registry::set(Syncroton_Registry::POLICYBACKEND,       new Syncroton_Backend_Policy(Tinebase_Core::getDb(), SQL_TABLE_PREFIX . 'acsync_'));
        Syncroton_Registry::set('loggerBackend', Tinebase_Core::getLogger());
        
        Syncroton_Registry::setContactsDataClass('Addressbook_Frontend_ActiveSync');
        Syncroton_Registry::setCalendarDataClass('Calendar_Frontend_ActiveSync');
        Syncroton_Registry::setEmailDataClass('Felamimail_Frontend_ActiveSync');
        Syncroton_Registry::setTasksDataClass('Tasks_Frontend_ActiveSync');
        
        $this->_device = Syncroton_Registry::getDeviceBackend()->create(
            ActiveSync_TestCase::getTestDevice()
        );
    }

    /**
     * tear down tests
     */
    protected function tearDown(): void
{
        parent::tearDown();

        if (! $this->_transactionId) {
            Syncroton_Registry::getDeviceBackend()->delete($this->_device->id);
        }
    }

    /**
     * test sync of existing contacts folder
     */
    public function testSyncOfContacts()
    {
        $container = $this->_getPersonalContainer(Addressbook_Model_Contact::class);
        
        $this->_syncFolder();
        $this->_requestInitialSynckey($container);
        
        // now do the first sync
        $sync = $this->_sync($container);
        $syncDoc = $sync->getResponse();
        
        // we make sure that there are always > 0 contacts in this container
        if ($syncDoc === null) {
            $contact = new Addressbook_Model_Contact(array(
                'n_family'     => 'lala',
                'container_id' => $container->getId()
            ));
            Addressbook_Controller_Contact::getInstance()->create($contact);
            $sync = $this->_sync($container);
            $syncDoc = $sync->getResponse();
        }

        self::assertNotNull($syncDoc);
        #$syncDoc->formatOutput = true; echo $syncDoc->saveXML();
        
        $xpath = new DomXPath($syncDoc);
        $xpath->registerNamespace('AirSync', 'uri:AirSync');
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:Class');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        $this->assertEquals('Contacts', $nodes->item(0)->nodeValue, $syncDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:SyncKey');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        $this->assertEquals(2, $nodes->item(0)->nodeValue, $syncDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:Status');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        $this->assertEquals(Syncroton_Command_Sync::STATUS_SUCCESS, $nodes->item(0)->nodeValue, $syncDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:Commands');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        
        $this->assertEquals("uri:Contacts", $syncDoc->lookupNamespaceURI('Contacts'), $syncDoc->saveXML());
    }
    
    /**
     * sync folder
     */
    protected function _syncFolder()
    {
        $doc = new DOMDocument();
        $doc->loadXML('<?xml version="1.0" encoding="utf-8"?>
            <!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
            <FolderSync xmlns="uri:FolderHierarchy"><SyncKey>0</SyncKey></FolderSync>'
        );
        $folderSync = new Syncroton_Command_FolderSync($doc, $this->_device, $this->_device->policykey);
        $folderSync->handle();
        return $folderSync->getResponse();
    }
    
    /**
     * request inital synckey
     * 
     * @param Tinebase_Model_Container $container
     */
    protected function _requestInitialSynckey($container)
    {
        $doc = new DOMDocument();
        $doc->loadXML('<?xml version="1.0" encoding="utf-8"?>
            <!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
            <Sync xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase"><Collections><Collection><Class>Contacts</Class><SyncKey>0</SyncKey><CollectionId>'
                . $container->getId() . '</CollectionId><DeletesAsMoves/><GetChanges/><WindowSize>100</WindowSize><Options>'
                . '<AirSyncBase:BodyPreference><AirSyncBase:Type>1</AirSyncBase:Type><AirSyncBase:TruncationSize>5120</AirSyncBase:TruncationSize>'
                . '</AirSyncBase:BodyPreference><Conflict>1</Conflict></Options></Collection></Collections></Sync>'
        );
        
        $sync = new Syncroton_Command_Sync($doc, $this->_device, $this->_device->policykey);
        $sync->handle();
        $syncDoc = $sync->getResponse();
        #$syncDoc->formatOutput = true; echo $syncDoc->saveXML();
        
        $xpath = new DomXPath($syncDoc);
        $xpath->registerNamespace('AirSync', 'uri:AirSync');
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:Class');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        $this->assertEquals('Contacts', $nodes->item(0)->nodeValue, $syncDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:SyncKey');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        $this->assertEquals(1, $nodes->item(0)->nodeValue, $syncDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:Status');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        $this->assertEquals(Syncroton_Command_Sync::STATUS_SUCCESS, $nodes->item(0)->nodeValue, $syncDoc->saveXML());
    }
    
    /**
     * do sync request
     * 
     * @param Tinebase_Model_Container
     * @return Syncroton_Command_Sync
     */
    protected function _sync($container)
    {
        $doc = new DOMDocument();
        $doc->loadXML('<?xml version="1.0" encoding="utf-8"?>
            <!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
            <Sync xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase"><Collections><Collection><Class>Contacts</Class><SyncKey>1</SyncKey><CollectionId>'
                . $container->getId() . '</CollectionId><DeletesAsMoves/><GetChanges/><WindowSize>100</WindowSize><Options><AirSyncBase:BodyPreference><AirSyncBase:Type>1</AirSyncBase:Type><AirSyncBase:TruncationSize>5120</AirSyncBase:TruncationSize></AirSyncBase:BodyPreference><Conflict>1</Conflict></Options></Collection></Collections></Sync>'
        );
        
        $sync = new Syncroton_Command_Sync($doc, $this->_device, $this->_device->policykey);
        
        $sync->handle();
        
        return $sync;
    }
    
    /**
     * test create contact
     */
    public function testCreateContact()
    {
        $personalContainer = $this->_getPersonalContainer(Addressbook_Model_Contact::class);
        
        $this->testSyncOfContacts();
        
        // lets add one contact
        $doc = new DOMDocument();
        $doc->preserveWhiteSpace = false;
        $doc->loadXML('<?xml version="1.0" encoding="utf-8"?>
            <!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
            <Sync xmlns="uri:AirSync" xmlns:Contacts="uri:Contacts" xmlns:AirSyncBase="uri:AirSyncBase"><Collections>
                <Collection>
                    <Class>Contacts</Class><SyncKey>2</SyncKey><CollectionId>' . $personalContainer->getId() . '</CollectionId><DeletesAsMoves/><GetChanges/><WindowSize>100</WindowSize>
                    <Options><AirSyncBase:BodyPreference><AirSyncBase:Type>1</AirSyncBase:Type><AirSyncBase:TruncationSize>5120</AirSyncBase:TruncationSize></AirSyncBase:BodyPreference><Conflict>1</Conflict></Options>
                    <Commands><Add><ClientId>42</ClientId><ApplicationData><Contacts:FirstName>aaaadde</Contacts:FirstName><Contacts:LastName>aaaaade</Contacts:LastName></ApplicationData></Add></Commands>
                </Collection>
            </Collections></Sync>'
        );
        
        // decode to wbxml and back again to test the wbxml en-/decoder
        $xmlStream = fopen("php://temp", 'r+');
        
        $encoder = new Syncroton_Wbxml_Encoder($xmlStream, 'UTF-8', 3);
        $encoder->encode($doc);
        
        rewind($xmlStream);
        
        $decoder = new Syncroton_Wbxml_Decoder($xmlStream);
        $doc = $decoder->decode();
        #$doc->formatOutput = true; echo $doc->saveXML();
        $sync = new Syncroton_Command_Sync($doc, $this->_device, $this->_device->policykey);
        
        $sync->handle();
        
        $syncDoc = $sync->getResponse();
        #$syncDoc->formatOutput = true; echo $syncDoc->saveXML();
        
        $xpath = new DomXPath($syncDoc);
        $xpath->registerNamespace('AirSync', 'uri:AirSync');
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:Class');
        $this->assertEquals(1, $nodes->length, 'one contact should be in here: ' . $syncDoc->saveXML());
        $this->assertEquals('Contacts', $nodes->item(0)->nodeValue, $syncDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:SyncKey');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        $this->assertEquals(3, $nodes->item(0)->nodeValue, $syncDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:Status');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        $this->assertEquals(Syncroton_Command_Sync::STATUS_SUCCESS, $nodes->item(0)->nodeValue, $syncDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:Responses/AirSync:Add/AirSync:ServerId');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        $this->assertFalse(empty($nodes->item(0)->nodeValue), $syncDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:Responses/AirSync:Add/AirSync:Status');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        $this->assertEquals(Syncroton_Command_Sync::STATUS_SUCCESS, $nodes->item(0)->nodeValue, $syncDoc->saveXML());
    }

    /**
     * tests xml encoding/decoding
     */
    public function testWbXmlEncodeDecode()
    {
        $xmlFile = file_get_contents(dirname(__FILE__) . '/ibernard.xml');
        $doc = new DOMDocument();
        $doc->preserveWhiteSpace = false;
        $doc->loadXML($xmlFile, LIBXML_NOWARNING);

        $output = Felamimail_Frontend_ActiveSyncTest::encodeXml($doc);
        $this->assertStringContainsString(' Mein Kopf ist gerade zu voll... 😃', $output);
    }
    
    /**
     * test sync of existing events folder
     */
    public function testSyncOfEvents()
    {
        $personalContainer = $this->_getPersonalContainer(Calendar_Model_Event::class);
        
        // add a test event
        $event = new Calendar_Model_Event(array(
            'uid'           => Tinebase_Record_Abstract::generateUID(),
            'summary'       => 'SyncTest',
            'dtstart'       => Tinebase_DateTime::now()->addMonth(1)->toString(Tinebase_Record_Abstract::ISO8601LONG), //'2009-04-25 18:00:00',
            'dtend'         => Tinebase_DateTime::now()->addMonth(1)->addHour(1)->toString(Tinebase_Record_Abstract::ISO8601LONG), //'2009-04-25 18:30:00',
            'originator_tz' => 'Europe/Berlin',
            'container_id'  => $personalContainer->getId(),
            Tinebase_Model_Grants::GRANT_EDIT     => true,
            'attendee'      => new Tinebase_Record_RecordSet('Calendar_Model_Attender', array(
                array(
                    'user_id' => Tinebase_Core::getUser()->contact_id,
                    'user_type' => Calendar_Model_Attender::USERTYPE_USER,
                    'status' => Calendar_Model_Attender::STATUS_ACCEPTED
                )
            ))
        ));
        
        Calendar_Controller_Event::getInstance()->create($event);

        // first do a foldersync
        $doc = new DOMDocument();
        $doc->loadXML('<?xml version="1.0" encoding="utf-8"?>
            <!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
            <FolderSync xmlns="uri:FolderHierarchy"><SyncKey>0</SyncKey></FolderSync>'
        );
        $folderSync = new Syncroton_Command_FolderSync($doc, $this->_device, $this->_device->policykey);
        $folderSync->handle();
        $folderSync->getResponse();
        
        
        // request initial synckey
        $doc = new DOMDocument();
        $doc->loadXML('<?xml version="1.0" encoding="utf-8"?>
            <!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
            <Sync xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase"><Collections><Collection><Class>Calendar</Class><SyncKey>0</SyncKey><CollectionId>' . $personalContainer->getId() . '</CollectionId><DeletesAsMoves/><GetChanges/><WindowSize>100</WindowSize><Options><FilterType>4</FilterType><AirSyncBase:BodyPreference><AirSyncBase:Type>1</AirSyncBase:Type><AirSyncBase:TruncationSize>5120</AirSyncBase:TruncationSize></AirSyncBase:BodyPreference><Conflict>1</Conflict></Options></Collection></Collections></Sync>'
        );
        
        $sync = new Syncroton_Command_Sync($doc, $this->_device, $this->_device->policykey);
        
        $sync->handle();
        
        $syncDoc = $sync->getResponse();
        #$syncDoc->formatOutput = true; echo $syncDoc->saveXML();
        
        $xpath = new DomXPath($syncDoc);
        $xpath->registerNamespace('AirSync', 'uri:AirSync');
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:Class');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        $this->assertEquals('Calendar', $nodes->item(0)->nodeValue, $syncDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:SyncKey');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        $this->assertEquals(1, $nodes->item(0)->nodeValue, $syncDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:Status');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        $this->assertEquals(Syncroton_Command_Sync::STATUS_SUCCESS, $nodes->item(0)->nodeValue, $syncDoc->saveXML());
        
        
        // now do the first sync
        $doc = new DOMDocument();
        $doc->loadXML('<?xml version="1.0" encoding="utf-8"?>
            <!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
            <Sync xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase"><Collections><Collection><Class>Calendar</Class><SyncKey>1</SyncKey><CollectionId>' . $personalContainer->getId() . '</CollectionId><DeletesAsMoves/><GetChanges/><WindowSize>100</WindowSize><Options><FilterType>4</FilterType><AirSyncBase:BodyPreference><AirSyncBase:Type>1</AirSyncBase:Type><AirSyncBase:TruncationSize>5120</AirSyncBase:TruncationSize></AirSyncBase:BodyPreference><Conflict>1</Conflict></Options></Collection></Collections></Sync>'
        );
        
        $sync = new Syncroton_Command_Sync($doc, $this->_device, $this->_device->policykey);
        
        $sync->handle();
        
        $syncDoc = $sync->getResponse();

        self::assertNotNull($syncDoc);
        #$syncDoc->formatOutput = true; echo $syncDoc->saveXML();
        
        $xpath = new DomXPath($syncDoc);
        $xpath->registerNamespace('AirSync', 'uri:AirSync');
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:Class');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        $this->assertEquals('Calendar', $nodes->item(0)->nodeValue, $syncDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:SyncKey');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        $this->assertEquals(2, $nodes->item(0)->nodeValue, $syncDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:Status');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        $this->assertEquals(Syncroton_Command_Sync::STATUS_SUCCESS, $nodes->item(0)->nodeValue, $syncDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:Commands');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        
        $this->assertEquals("uri:Calendar", $syncDoc->lookupNamespaceURI('Calendar'), $syncDoc->saveXML());
    }
    
    /**
     * test sync of existing imap folder
     *
     * @param string $filename
     * @param string $testHeaderValue
     * @return string output
     */
    public function testSyncOfEmails($filename = 'multipart_mixed.eml', $testHeaderValue = 'multipart/mixed')
    {
        $imapConfig = Tinebase_Config::getInstance()->get(Tinebase_Config::IMAP);
        if (! $imapConfig || ! isset($imapConfig->useSystemAccount) || $imapConfig->useSystemAccount != TRUE) {
            $this->markTestSkipped('IMAP backend not configured');
        }
        
        // this test needs at least one email in the INBOX
        $emailTest = new Felamimail_Controller_MessageTest('setUp');
        $emailTest->setUp();
        $inbox = $emailTest->getFolder('INBOX');
        $emailTest->messageTestHelper($filename, $testHeaderValue, $inbox);
        
        $emailController = new Felamimail_Frontend_ActiveSync($this->_device, new Tinebase_DateTime(null, null, 'de_DE'));

        $folders = $emailController->getAllFolders();

        foreach ($folders as $folder) {
            if (strtoupper($folder->displayName) == 'INBOX') {
                break;
            }
        }

        if (! isset($folder)) {
            $this->fail('should have an INBOX');
        }

        // first do a foldersync
        $doc = new DOMDocument();
        $doc->loadXML('<?xml version="1.0" encoding="utf-8"?>
            <!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
            <FolderSync xmlns="uri:FolderHierarchy"><SyncKey>0</SyncKey></FolderSync>'
        );
        $folderSync = new Syncroton_Command_FolderSync($doc, $this->_device, $this->_device->policykey);
        $folderSync->handle();
        $syncDoc = $folderSync->getResponse();
        #$syncDoc->formatOutput = true; echo $syncDoc->saveXML();
        
        // request initial synckey
        $doc = new DOMDocument();
        $doc->loadXML('<?xml version="1.0" encoding="utf-8"?>
            <!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
            <Sync xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase"><Collections><Collection><Class>Email</Class><SyncKey>0</SyncKey><CollectionId>' . $folder->serverId . '</CollectionId><DeletesAsMoves/><GetChanges/><WindowSize>100</WindowSize><Options><FilterType>4</FilterType><AirSyncBase:BodyPreference><AirSyncBase:Type>1</AirSyncBase:Type><AirSyncBase:TruncationSize>5120</AirSyncBase:TruncationSize></AirSyncBase:BodyPreference><Conflict>1</Conflict></Options></Collection></Collections></Sync>'
        );
        
        $sync = new Syncroton_Command_Sync($doc, $this->_device, $this->_device->policykey);
        
        $sync->handle();
        
        $syncDoc = $sync->getResponse();
        #$syncDoc->formatOutput = true; echo $syncDoc->saveXML();
        
        $xpath = new DomXPath($syncDoc);
        $xpath->registerNamespace('AirSync', 'uri:AirSync');
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:Class');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        $this->assertEquals('Email', $nodes->item(0)->nodeValue, $syncDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:SyncKey');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        $this->assertEquals(1, $nodes->item(0)->nodeValue, $syncDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:Status');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        $this->assertEquals(Syncroton_Command_Sync::STATUS_SUCCESS, $nodes->item(0)->nodeValue, $syncDoc->saveXML());
        
        
        // now do the first sync
        $doc = new DOMDocument();
        $doc->loadXML('<?xml version="1.0" encoding="utf-8"?>
            <!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
            <Sync xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase">
                <Collections>
                    <Collection>
                        <Class>Email</Class>
                        <SyncKey>1</SyncKey>
                        <CollectionId>' . $folder->serverId . '</CollectionId>
                        <DeletesAsMoves/>
                        <GetChanges/>
                        <WindowSize>100</WindowSize>
                        <Options>
                            <AirSyncBase:BodyPreference><AirSyncBase:Type>1</AirSyncBase:Type><AirSyncBase:TruncationSize>5120</AirSyncBase:TruncationSize></AirSyncBase:BodyPreference><Conflict>1</Conflict>
                        </Options>
                    </Collection>
                </Collections>
            </Sync>'
        );
        
        $sync = new Syncroton_Command_Sync($doc, $this->_device, $this->_device->policykey);
        
        $sync->handle();
        
        $syncDoc = $sync->getResponse();

        if ($syncDoc === null) {
            self::markTestSkipped('cannot continue, sync doc is null - maybe something went wrong with the email account setup');
        }

        $xpath = new DomXPath($syncDoc);
        $xpath->registerNamespace('AirSync', 'uri:AirSync');
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:Class');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        $this->assertEquals('Email', $nodes->item(0)->nodeValue, $syncDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:SyncKey');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        $this->assertEquals(2, $nodes->item(0)->nodeValue, $syncDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:Status');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        $this->assertEquals(Syncroton_Command_Sync::STATUS_SUCCESS, $nodes->item(0)->nodeValue, $syncDoc->saveXML());
        
        $nodes = $xpath->query('//AirSync:Sync/AirSync:Collections/AirSync:Collection/AirSync:Commands');
        $this->assertEquals(1, $nodes->length, $syncDoc->saveXML());
        
        $this->assertEquals("uri:Email", $syncDoc->lookupNamespaceURI('Email'), $syncDoc->saveXML());

        $output = Felamimail_Frontend_ActiveSyncTest::encodeXml($syncDoc);

        $emailTest->tearDown();

        return $output;
    }

    public function testSyncOfGarbledEmail()
    {
        $this->_testNeedsTransaction();

        $output = $this->testSyncOfEmails('emoji.eml', 'emoji.eml');

        $this->assertStringContainsString(Tinebase_Core::filterInputForDatabase('Mein Kopf ist gerade zu voll...😃?'), $output,
            'handling of utf8mb4 failed');
    }
    
    /**
     * testResetSync
     * 
     * @see 0010584: CLI function for resetting sync on devices
     */
    public function testResetSync()
    {
        $class = 'Calendar';
        $this->testSyncOfEvents();
        
        $result = ActiveSync_Controller::getInstance()->resetSyncForUser(Tinebase_Core::getUser()->accountLoginName, array($class));
        
        $this->assertTrue($result);
        
        // check if synckey = 0
        $folderState = Syncroton_Registry::getFolderBackend()->getFolderState($this->_device->id, $class);
        
        $this->assertTrue(count($folderState) > 0);
        
        foreach ($folderState as $folder) {
            try {
                Syncroton_Registry::getSyncStateBackend()->getSyncState($this->_device->id, $folder->id);
                $this->fail('should not find sync state for folder');
            } catch (Exception $e) {
                $this->assertEquals('id not found', $e->getMessage());
            }
        }
    }

    public function testDeniedModel()
    {
        $denyList = ActiveSync_Config::getInstance()->{ActiveSync_Config::DEVICE_MODEL_DENY_LIST};

        ActiveSync_Config::getInstance()->{ActiveSync_Config::DEVICE_MODEL_DENY_LIST} = [
            '/^Redmi 4X$/',
        ];

        $this->_device->model = 'Redmi 4X';

        try {
            $this->assertStringContainsString('<SyncKey>0</SyncKey>', $this->_syncFolder()->saveXML());
        } finally {
            ActiveSync_Config::getInstance()->{ActiveSync_Config::DEVICE_MODEL_DENY_LIST} = $denyList;
        }

    }

    /**
     * Sync request of protocol version 16.1 with the calendar folder
     */
    protected function _syncCalendar161(Tinebase_Model_Container $container, int $syncKey, string $commands = ''): DOMDocument
    {
        $doc = new DOMDocument();
        $doc->loadXML('<?xml version="1.0" encoding="utf-8"?>
            <!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
            <Sync xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase" xmlns:Calendar="uri:Calendar">'
            . '<Collections><Collection><SyncKey>' . $syncKey . '</SyncKey><CollectionId>' . $container->getId()
            . '</CollectionId><DeletesAsMoves/><GetChanges/><WindowSize>100</WindowSize><Options>'
            . '<FilterType>4</FilterType><AirSyncBase:BodyPreference><AirSyncBase:Type>1</AirSyncBase:Type>'
            . '</AirSyncBase:BodyPreference></Options>' . $commands . '</Collection></Collections></Sync>');

        $sync = new Syncroton_Command_Sync($doc, $this->_device, $this->_device->policykey);
        $sync->handle();

        return $sync->getResponse();
    }

    /**
     * 16.1: a Sync request changes and deletes single occurrences of a series (Change / Delete with InstanceId) - the
     * series itself stays
     */
    public function testSyncOfEventInstances161()
    {
        $this->_device->acsversion = '16.1';
        $this->_device = Syncroton_Registry::getDeviceBackend()->update($this->_device);

        $personalContainer = $this->_getPersonalContainer(Calendar_Model_Event::class);
        $dtstart = Tinebase_DateTime::now()->addWeek(1)->setTime(9, 0);
        $event = ActiveSync_TestCase::getTestEvent($personalContainer);
        $event->summary = 'daily';
        $event->dtstart = clone $dtstart;
        $event->dtend = $dtstart->getClone()->addHour(1);
        $event->rrule = 'FREQ=DAILY;INTERVAL=1;COUNT=5';
        $event = Calendar_Controller_Event::getInstance()->create($event);

        $this->_syncFolder();
        $this->_syncCalendar161($personalContainer, 0);
        $syncDoc = $this->_syncCalendar161($personalContainer, 1);
        $xpath = new DomXPath($syncDoc);
        $xpath->registerNamespace('AirSync', 'uri:AirSync');
        $this->assertSame(1, $xpath->query('//AirSync:Commands/AirSync:Add/AirSync:ServerId[.="' . $event->getId()
            . '"]')->length, $syncDoc->saveXML());

        $instanceId = function (Tinebase_DateTime $start) {
            return $start->getClone()->setTimezone('UTC')->format('Ymd\THis\Z');
        };
        $noOccurrence = $instanceId($dtstart->getClone()->addMinute(30));
        $syncDoc = $this->_syncCalendar161($personalContainer, 2, '<Commands>'
            . '<Change><ServerId>' . $event->getId() . '</ServerId><AirSyncBase:InstanceId>'
            . $instanceId($dtstart->getClone()->addDay(1)) . '</AirSyncBase:InstanceId><ApplicationData>'
            . '<Calendar:Subject>changed occurrence</Calendar:Subject></ApplicationData></Change>'
            . '<Change><ServerId>' . $event->getId() . '</ServerId><AirSyncBase:InstanceId>' . $noOccurrence
            . '</AirSyncBase:InstanceId><ApplicationData><Calendar:Subject>no occurrence</Calendar:Subject>'
            . '</ApplicationData></Change>'
            . '<Delete><ServerId>' . $event->getId() . '</ServerId><AirSyncBase:InstanceId>'
            . $instanceId($dtstart->getClone()->addDay(2)) . '</AirSyncBase:InstanceId></Delete>'
            . '</Commands>');

        $xpath = new DomXPath($syncDoc);
        $xpath->registerNamespace('AirSync', 'uri:AirSync');
        $xpath->registerNamespace('AirSyncBase', 'uri:AirSyncBase');
        $this->assertSame(Syncroton_Command_Sync::STATUS_SUCCESS, (int) $xpath->query(
            '//AirSync:Collection/AirSync:Status')->item(0)->nodeValue, $syncDoc->saveXML());
        $failed = $xpath->query('//AirSync:Responses/AirSync:Change');
        $this->assertSame(1, $failed->length, 'only the change without occurrence fails: ' . $syncDoc->saveXML());
        $this->assertSame($noOccurrence, $xpath->query('AirSyncBase:InstanceId', $failed->item(0))->item(0)->nodeValue);
        $this->assertSame((string) Syncroton_Command_Sync::STATUS_OBJECT_NOT_FOUND,
            $xpath->query('AirSync:Status', $failed->item(0))->item(0)->nodeValue);

        $series = Calendar_Controller_Event::getInstance()->get($event->getId());
        $this->assertSame('daily', $series->summary);
        $this->assertEquals([$dtstart->getClone()->addDay(2)], array_values(array_filter((array) $series->exdate,
            function ($exdate) use ($dtstart) {
                return $exdate != $dtstart->getClone()->addDay(1);
            })), 'the deleted occurrence');
        $exceptions = Calendar_Controller_Event::getInstance()->getRecurExceptions($series);
        $this->assertCount(1, $exceptions);
        $this->assertSame('changed occurrence', $exceptions->getFirstRecord()->summary);
        $this->assertEquals($dtstart->getClone()->addDay(1), $exceptions->getFirstRecord()->getOriginalDtStart());
    }

    /**
     * 16.1: the response to an Add returns the UID of the new event ([MS-ASCAL] 2.2.2.46) - the ClientUid, or a UID of
     * the server if another event has this UID already; also when the client sends the Add again
     */
    public function testAddEvent161Uid()
    {
        $this->_device->acsversion = '16.1';
        $this->_device = Syncroton_Registry::getDeviceBackend()->update($this->_device);

        $personalContainer = $this->_getPersonalContainer(Calendar_Model_Event::class);
        $takenUid = Calendar_Controller_Event::getInstance()->create(ActiveSync_TestCase::getTestEvent(
            $this->_getTestContainer('Calendar', Calendar_Model_Event::class)))->uid;
        $clientUid = Tinebase_Record_Abstract::generateUID();
        $dtstart = Tinebase_DateTime::now()->addWeek(1)->setTime(9, 0)->setTimezone('UTC');
        $add = function (string $clientId, string $uid) use ($dtstart) {
            return '<Add><ClientId>' . $clientId . '</ClientId><ApplicationData>'
                . '<Calendar:ClientUid>' . $uid . '</Calendar:ClientUid>'
                . '<Calendar:Subject>add ' . $clientId . '</Calendar:Subject>'
                . '<Calendar:StartTime>' . $dtstart->format('Ymd\THis\Z') . '</Calendar:StartTime>'
                . '<Calendar:EndTime>' . $dtstart->getClone()->addHour(1)->format('Ymd\THis\Z') . '</Calendar:EndTime>'
                . '</ApplicationData></Add>';
        };
        $commands = '<Commands>' . $add('new-uid', $clientUid) . $add('taken-uid', $takenUid) . '</Commands>';

        $this->_syncFolder();
        $this->_syncCalendar161($personalContainer, 0);
        $responses = $this->_getAddResponses($this->_syncCalendar161($personalContainer, 1, $commands));

        $this->assertSame(['new-uid', 'taken-uid'], array_keys($responses));
        $this->assertSame($clientUid, $responses['new-uid']['uid'], 'the ClientUid is the UID of the new event');
        $this->assertNotSame($takenUid, $responses['taken-uid']['uid'], 'the server generated a UID');
        foreach ($responses as $response) {
            $this->assertSame((string) Syncroton_Command_Sync::STATUS_SUCCESS, $response['status']);
            $this->assertSame(Calendar_Controller_Event::getInstance()->get($response['serverId'])->uid,
                $response['uid']);
        }

        // the client didn't get the response: syncroton dropped the previous sync key (the client added items), the
        // client starts over and sends the Add again - the event of the first Add with its UID, no duplicate
        $this->_syncCalendar161($personalContainer, 0);
        $again = $this->_getAddResponses($this->_syncCalendar161($personalContainer, 1,
            '<Commands>' . $add('new-uid', $clientUid) . '</Commands>'));
        $this->assertSame(['new-uid' => $responses['new-uid']], $again);
    }

    /**
     * the Add responses of a Sync response
     *
     * @return array clientId => [serverId, status, uid] (uid: Calendar:UID of the ApplicationData, null without)
     */
    protected function _getAddResponses(DOMDocument $syncDoc): array
    {
        $xpath = new DomXPath($syncDoc);
        $xpath->registerNamespace('AirSync', 'uri:AirSync');
        $xpath->registerNamespace('Calendar', 'uri:Calendar');

        $responses = [];
        foreach ($xpath->query('//AirSync:Collection/AirSync:Responses/AirSync:Add') as $add) {
            $uid = $xpath->query('AirSync:ApplicationData/Calendar:UID', $add);
            $responses[$xpath->query('AirSync:ClientId', $add)->item(0)->nodeValue] = [
                'serverId' => $xpath->query('AirSync:ServerId', $add)->item(0)?->nodeValue,
                'status'   => $xpath->query('AirSync:Status', $add)->item(0)?->nodeValue,
                'uid'      => $uid->length ? $uid->item(0)->nodeValue : null,
            ];
        }
        $this->assertNotEmpty($responses, $syncDoc->saveXML());

        return $responses;
    }

    /**
     * the Supported element of the initial Sync of a folder ([MS-ASCMD] 2.2.3.179, like its example 4.24.2): syncroton
     * keeps it for the later syncs; a listed element left out of a Change is deleted, the others keep their value. A new
     * initial Sync without Supported removes it: no element is ghosted
     */
    public function testSupportedContacts()
    {
        $container = $this->_getPersonalContainer(Addressbook_Model_Contact::class);
        $contact = Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
            'n_given'      => 'Ghost',
            'n_family'     => 'Supported',
            'org_name'     => 'Contoso',
            'title'        => 'Boss',
            'container_id' => $container->getId(),
        ]));
        $change = '<Commands><Change><ServerId>' . $contact->getId() . '</ServerId><ApplicationData>'
            . '<Contacts:FirstName>Ghost</Contacts:FirstName><Contacts:LastName>Changed</Contacts:LastName>'
            . '</ApplicationData></Change></Commands>';
        $supportedOfFolder = function () use ($container) {
            return Syncroton_Registry::getFolderBackend()->getFolder($this->_device, $container->getId())
                ->supportedfields;
        };

        $this->_syncFolder();
        $this->_syncContacts($container, 0, '<Supported><Contacts:JobTitle/><Contacts:OfficeLocation/></Supported>');
        $this->assertSame(['jobTitle', 'officeLocation'], $supportedOfFolder());
        $this->_syncContacts($container, 1);
        $this->_syncContacts($container, 2, '<Supported/>' . $change);

        $updated = Addressbook_Controller_Contact::getInstance()->get($contact->getId());
        $this->assertSame('Changed', $updated->n_family);
        $this->assertSame('Contoso', $updated->org_name, 'not listed: ghosted');
        $this->assertEmpty($updated->title, 'listed: deleted');
        $this->assertSame(['jobTitle', 'officeLocation'], $supportedOfFolder(), 'Supported after SyncKey 0 is ignored');

        $this->_syncContacts($container, 0);
        $this->assertNull($supportedOfFolder());
        $this->_syncContacts($container, 1);
        $this->_syncContacts($container, 2, $change);

        $this->assertEmpty(Addressbook_Controller_Contact::getInstance()->get($contact->getId())->org_name,
            'without Supported element: deleted');
    }

    /**
     * Sync of a contacts folder
     *
     * @param string $children e.g. Supported, Commands
     */
    protected function _syncContacts(Tinebase_Model_Container $container, int $syncKey, string $children = ''): ?DOMDocument
    {
        $doc = new DOMDocument();
        $doc->loadXML('<?xml version="1.0" encoding="utf-8"?>
            <!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
            <Sync xmlns="uri:AirSync" xmlns:AirSyncBase="uri:AirSyncBase" xmlns:Contacts="uri:Contacts">'
            . '<Collections><Collection><SyncKey>' . $syncKey . '</SyncKey><CollectionId>' . $container->getId()
            . '</CollectionId>' . $children . '<DeletesAsMoves/><GetChanges/><WindowSize>100</WindowSize>'
            . '</Collection></Collections></Sync>');

        $sync = new Syncroton_Command_Sync($doc, $this->_device, $this->_device->policykey);
        $sync->handle();

        return $sync->getResponse();
    }

    /**
     * 16.1: the Find command ([MS-ASCMD] 2.2.1.2) searches the GAL with the GAL backend of tine
     */
    public function testFindGAL()
    {
        Syncroton_Registry::setGALDataClass('Addressbook_Frontend_ActiveSync');
        $this->_device->acsversion = '16.1';
        $userContact = Addressbook_Controller_Contact::getInstance()
            ->getContactByUserId(Tinebase_Core::getUser()->getId());

        $doc = new DOMDocument();
        $doc->loadXML('<?xml version="1.0" encoding="utf-8"?>
            <!DOCTYPE AirSync PUBLIC "-//AIRSYNC//DTD AirSync//EN" "http://www.microsoft.com/">
            <Find xmlns="uri:Find"><SearchId>7dc6ffa0-2aa5-43f6-b441-bdda13785428</SearchId><ExecuteSearch>'
            . '<GALSearchCriterion><Query>' . htmlspecialchars($userContact->n_family) . '</Query>'
            . '<Options><Range>0-9</Range></Options></GALSearchCriterion></ExecuteSearch></Find>');

        $find = new Syncroton_Command_Find($doc, $this->_device, $this->_device->policykey);
        $find->handle();
        $response = $find->getResponse();

        $xpath = new DOMXPath($response);
        $xpath->registerNamespace('Find', 'uri:Find');
        $xpath->registerNamespace('GAL', 'uri:GAL');
        $this->assertSame('1', $xpath->query('/Find:Find/Find:Status')->item(0)?->nodeValue, $response->saveXML());
        $displayNames = [];
        foreach ($xpath->query('//Find:Result/Find:Properties/GAL:DisplayName') as $node) {
            $displayNames[] = $node->nodeValue;
        }
        $this->assertContains($userContact->n_fn, $displayNames, $response->saveXML());
    }
}
