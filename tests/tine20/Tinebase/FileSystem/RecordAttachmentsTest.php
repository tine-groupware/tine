<?php
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Addressbook
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2014-2020 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Lars Kneschke <l.kneschke@metaways.de>
 */

/**
 * Test class for Tinebase_FileSystem_RecordAttachments
 */
class Tinebase_FileSystem_RecordAttachmentsTest extends TestCase
{
    use GetProtectedMethodTrait;

    /**
     * @var array test objects
     */
    protected $objects = array();

    /**
     * Sets up the fixture.
     * This method is called before a test is executed.
     *
     * @access protected
     */
    protected function setUp(): void
{
        if (empty(Tinebase_Core::getConfig()->filesdir)) {
            self::markTestSkipped('filesystem base path not found');
        }
        
        parent::setUp();
        
        Tinebase_FileSystem::getInstance()->initializeApplication(Tinebase_Application::getInstance()->getApplicationByName('Addressbook'));
        
        clearstatcache();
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
        Tinebase_FileSystem::getInstance()->clearStatCache();
        Tinebase_FileSystem::getInstance()->clearDeletedFilesFromFilesystem(false);
    }

    public function testRenameRecordAttachment(): void
    {
        $stream = fopen('php://memory', 'w');
        $record = new Addressbook_Model_Contact([
            'n_family' => Tinebase_Record_Abstract::generateUID(),
            'container_id' => Addressbook_Controller::getDefaultInternalAddressbook(),
            'attachments' => [[
                'name' => 'a',
                'tempFile' => Tinebase_TempFile::getInstance()->createTempFileFromStream($stream),
            ]],
        ]);
        $record = Addressbook_Controller_Contact::getInstance()->create($record);
        $this->assertSame(1, $record->attachments->count());
        $this->assertSame('a', $record->attachments->getFirstRecord()->name);

        $record->attachments->getFirstRecord()->name = 'b';
        $record = Addressbook_Controller_Contact::getInstance()->update($record);
        $this->assertSame(1, $record->attachments->count());
        $this->assertSame('b', $record->attachments->getFirstRecord()->name);
    }

    /**
     * an attachment removed and added again with the same name in one save is a new revision of the same node,
     * removed in one save and added in a later one it is a new node
     */
    public function testReplaceRecordAttachment(): void
    {
        $tempFile = function (string $content): string {
            $stream = fopen('php://memory', 'w+');
            fwrite($stream, $content);
            rewind($stream);
            return Tinebase_TempFile::getInstance()->createTempFileFromStream($stream)->getId();
        };
        $contactCtrl = Addressbook_Controller_Contact::getInstance();
        $record = $contactCtrl->create(new Addressbook_Model_Contact([
            'n_family' => Tinebase_Record_Abstract::generateUID(),
            'container_id' => Addressbook_Controller::getDefaultInternalAddressbook(),
            'attachments' => [['name' => 'a.txt', 'tempFile' => $tempFile('one')]],
        ]));
        $node = $record->attachments->getFirstRecord();

        $record->attachments->removeRecord($node);
        $record->attachments->addRecord(new Tinebase_Model_Tree_Node(['name' => 'a.txt', 'tempFile' => $tempFile('two')], true));
        $record = $contactCtrl->update($record);
        $this->assertSame(1, $record->attachments->count());
        $replaced = $record->attachments->getFirstRecord();
        $this->assertSame($node->getId(), $replaced->getId());
        $this->assertGreaterThan((int)$node->revision, (int)$replaced->revision);
        $path = Tinebase_FileSystem::getInstance()->getPathOfNode($replaced, true);
        $this->assertSame('two', file_get_contents('tine20://' . $path));

        $record->attachments->removeRecord($replaced);
        $record = $contactCtrl->update($record);
        $this->assertSame(0, $record->attachments->count());
        $record->attachments->addRecord(new Tinebase_Model_Tree_Node(['name' => 'a.txt', 'tempFile' => $tempFile('three')], true));
        $record = $contactCtrl->update($record);
        $this->assertSame(1, $record->attachments->count());
        $this->assertNotSame($node->getId(), $record->attachments->getFirstRecord()->getId());
    }

    /**
     * test adding attachments to record
     * 
     * @return Addressbook_Model_Contact
     */
    public function testAddRecordAttachments($assert = true)
    {
        $recordAttachments = Tinebase_FileSystem_RecordAttachments::getInstance();
        
        $record = new Addressbook_Model_Contact(array(
            'n_family' => Tinebase_Record_Abstract::generateUID(),
            'container_id' => Addressbook_Controller::getDefaultInternalAddressbook()
        ));
        $record = Addressbook_Controller_Contact::getInstance()->create($record);
        
        $recordAttachments->addRecordAttachment($record, 'Test.txt', fopen(__FILE__, 'r'));
        $recordAttachments->addRecordAttachment($record, 'Test_xyz.txt', fopen(__FILE__, 'r'));

        $attachments = $this->testGetRecordAttachments($record);
        if (!$assert) {
            return $record;
        }
        self::assertEquals(2, count($attachments));

        $adbJson = new Addressbook_Frontend_Json();
        $contactJson = $adbJson->getContact($record->getId());
        self::assertEquals(2, count($contactJson['attachments']));
        self::assertEquals('Test.txt', $contactJson['attachments'][0]['name']);
        self::assertEquals('Test_xyz.txt', $contactJson['attachments'][1]['name']);
        static::assertTrue(isset($contactJson['attachments']) && isset($contactJson['attachments'][0]) &&
            isset($contactJson['attachments'][0]['path']));
        Tinebase_FileSystem::getInstance()->stat(Tinebase_FileSystem::getInstance()->
            getApplicationBasePath('Addressbook') . '/folders' . $contactJson['attachments'][0]['path']);

        return $record;
    }

    public function testRecordAttachmentNodeAcl()
    {
        $record = $this->testAddRecordAttachments();
        $sclever = $this->_personas['sclever'];
        Tinebase_Core::setUser($sclever);
        $nodeId = $record->attachments->getFirstRecord()->getId();
        $node = Tinebase_FileSystem::getInstance()->get($nodeId);
        $nodePath = Tinebase_FileSystem::getInstance()->getPathOfNode($node, true);
        $path = Tinebase_Model_Tree_Node_Path::createFromStatPath($nodePath);
        $result = Tinebase_FileSystem::getInstance()->checkPathACL($path);
        self::assertTrue($result);
    }

    public function testRecordAttachmentFilter()
    {
        $result = Addressbook_Controller_Contact::getInstance()->search(new Addressbook_Model_ContactFilter([
            ['field' => 'attachments', 'operator' => 'in', 'value' => [
                ['field' => 'size', 'operator' => 'less', 'value' => 100]
            ]]
        ]), null, true);
        $oldCount = count($result);

        $this->testAddRecordAttachments();

        $result = Addressbook_Controller_Contact::getInstance()->search(new Addressbook_Model_ContactFilter([
            ['field' => 'attachments', 'operator' => 'in', 'value' => [
                ['field' => 'size', 'operator' => 'greater', 'value' => 100]
            ]]
        ]), null, true);

        static::assertGreaterThan(0, count($result), 'no records with attachments size > 100 found');

        $result = Addressbook_Controller_Contact::getInstance()->search(new Addressbook_Model_ContactFilter([
            ['field' => 'attachments', 'operator' => 'wordstartswith', 'value' => 'Test.txt']
        ]), null, true);

        static::assertGreaterThan(0, count($result), 'no records with attachments query =>s Test.txt found');

        $result = Addressbook_Controller_Contact::getInstance()->search(new Addressbook_Model_ContactFilter([
            ['field' => 'attachments', 'operator' => 'in', 'value' => [
                ['field' => 'size', 'operator' => 'less', 'value' => 100]
            ]]
        ]), null, true);
        static::assertEquals($oldCount, count($result));
    }
    
    /**
     * test getting record attachments
     */
    public function testGetRecordAttachments($record = null)
    {
        $recordAttachments = Tinebase_FileSystem_RecordAttachments::getInstance();

        $assert = false;
        if (!$record) {
            $record = new Addressbook_Model_Contact(array('n_family' => Tinebase_Record_Abstract::generateUID()));
            $record->setId(Tinebase_Record_Abstract::generateUID());
            $assert = true;
        }
        
        $attachments = $recordAttachments->getRecordAttachments($record);

        if ($assert) {
            $this->assertSame(0, $attachments->count());
        }

        return $attachments;
    }
    
    /**
     * test getting multiple attachments at once
     */
    public function testGetMultipleAttachmentsOfRecords()
    {
        $recordAttachments = Tinebase_FileSystem_RecordAttachments::getInstance();
        $records = new Tinebase_Record_RecordSet('Addressbook_Model_Contact');
        
        for ($i = 0; $i < 10; $i++) {
            $record = new Addressbook_Model_Contact(
                array('n_family' => Tinebase_Record_Abstract::generateUID())
            );
            $record->setId(Tinebase_Record_Abstract::generateUID());
            
            $recordAttachments->addRecordAttachment($record, $i . 'Test.txt', fopen(__FILE__, 'r'));
            $recordAttachments->addRecordAttachment($record, 'Test_xyz.txt', fopen(__FILE__, 'r'));
            
            $records->addRecord($record);
        }
        
        $recordAttachments->getMultipleAttachmentsOfRecords($records);
        
        foreach ($records as $record) {
            self::assertEquals(2, $record->attachments->count(), 'Attachments missing');
            self::assertStringContainsString('Test.txt', $record->attachments->getFirstRecord()->name);
        }
    }

    /**
     * @see 0013032: add GRANT_DOWNLOAD
     *
     * @throws Tinebase_Exception_InvalidArgument
     */
    public function testDownloadRecordAttachment()
    {
        $contactWithAttachment = $this->testAddRecordAttachments();
        $http = new Tinebase_Frontend_Http();

        $attachment = $contactWithAttachment->attachments->getFirstRecord();
        $path = Tinebase_Model_Tree_Node_Path::STREAMWRAPPERPREFIX
            . Tinebase_FileSystem_RecordAttachments::getInstance()->getRecordAttachmentPath($contactWithAttachment)
            . '/' . $attachment->name;

        ob_start();
        $reflectionMethod = $this->getProtectedMethod(Tinebase_Frontend_Http::class, '_downloadFileNode');
        $reflectionMethod->invokeArgs($http, [$attachment, $path, null, /* ignoreAcl */ true]);
        $output = ob_get_clean();

        self::assertStringContainsString('Tinebase_FileSystem_RecordAttachmentsTest', $output);
    }

    /**
     * a file node id sent by the client is only copied into a record attachment if the user may download the node
     */
    public function testAttachForeignFileNodeByIdIsRefused()
    {
        $node = $this->_createPersonalFileNode($this->_personas['sclever'], 'foreign file content');
        $contact = Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
            'n_family' => Tinebase_Record_Abstract::generateUID(),
        ]));

        $contactData = (new Addressbook_Frontend_Json())->getContact($contact->getId());
        $contactData['attachments'] = [['id' => $node->getId(), 'name' => 'attached.txt']];
        try {
            (new Addressbook_Frontend_Json())->saveContact($contactData);
        } catch (Tinebase_Exception_AccessDenied) {
        }

        $attachments = Tinebase_FileSystem_RecordAttachments::getInstance()->getRecordAttachments($contact);
        self::assertCount(0, $attachments, 'file of another user has been copied into the record attachment');
    }

    /**
     * attaching an own file by node id still works
     */
    public function testAttachOwnFileNodeById()
    {
        $node = $this->_createPersonalFileNode(Tinebase_Core::getUser(), 'own file content');
        $contact = Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
            'n_family' => Tinebase_Record_Abstract::generateUID(),
        ]));

        $contactData = (new Addressbook_Frontend_Json())->getContact($contact->getId());
        $contactData['attachments'] = [['id' => $node->getId(), 'name' => 'attached.txt']];
        $contactData = (new Addressbook_Frontend_Json())->saveContact($contactData);

        self::assertCount(1, $contactData['attachments']);
        self::assertEquals('attached.txt', $contactData['attachments'][0]['name']);
        self::assertEquals($node->hash, $contactData['attachments'][0]['hash']);
    }

    protected function _createPersonalFileNode(Tinebase_Model_User $owner, string $content): Tinebase_Model_Tree_Node
    {
        $fs = Tinebase_FileSystem::getInstance();
        $currentUser = Tinebase_Core::getUser();
        Tinebase_Core::setUser($owner);
        try {
            $path = $fs->getApplicationBasePath('Filemanager', Tinebase_FileSystem::FOLDER_TYPE_PERSONAL)
                . '/' . $owner->getId() . '/' . Tinebase_Record_Abstract::generateUID(8);
            $fs->createAclNode($path);
            file_put_contents(Tinebase_Model_Tree_Node_Path::STREAMWRAPPERPREFIX . $path . '/file.txt', $content);
            return $fs->stat($path . '/file.txt');
        } finally {
            Tinebase_Core::setUser($currentUser);
        }
    }
}
