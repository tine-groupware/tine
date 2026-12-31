<?php
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Felamimail
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2010-2013 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 */

/**
 * Test helper
 */
require_once dirname(dirname(dirname(dirname(__FILE__)))) . DIRECTORY_SEPARATOR . 'TestHelper.php';
use phpmock\phpunit\PHPMock;
use PHPMailer\DKIMValidator\Validator;

/**
 * Test class for Felamimail_Controller_Cache_*
 */
class Felamimail_Controller_Cache_MessageTest extends TestCase
{
    use PHPMock;
    /**
     * @var Felamimail_Controller_Cache_Message
     */
    protected $_controller = NULL;
    
    /**
     * @var Felamimail_Backend_Imap
     */
    protected $_imap = NULL;
    
    /**
     * @var Felamimail_Model_Account
     */
    protected $_account = NULL;
    
    /**
     * @var Felamimail_Model_Folder
     */
    protected $_folder = NULL;
    
    /**
     * 
     * @var Felamimail_Controller_MessageTest
     */
    protected $_emailTestClass;
    
    /**
     * name of the folder to use for tests
     * @var string
     */
    protected $_testFolderName = 'Junk';
    
    /**
     * delete messages with this header in tearDown
     * 
     * @var string
     */
    protected $_headerValueToDelete = NULL;
    
    /**
     * test user
     * 
     * @var Tinebase_Model_FullUser
     */
    protected $_testUser = null;
    protected $_instances = null;

    /**
     * Sets up the fixture.
     * This method is called before a test is executed.
     *
     * @access protected
     */
    protected function setUp(): void
    {
        // get (or create) test account
        $this->_account = TestServer::getInstance()->getTestEmailAccount();
        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(
            __METHOD__ . '::' . __LINE__ . ' Use account ' . $this->_account->getId() . ' for testing');
        
        // init controller and imap backend
        $this->_controller = Felamimail_Controller_Cache_Message::getInstance();
        $this->_imap = Felamimail_Backend_ImapFactory::factory($this->_account);
        try {
            $this->_imap->createFolder($this->_testFolderName, '', $this->_account->delimiter);
        } catch (Zend_Mail_Storage_Exception $zmse) {
            // exists
        }
        $this->_imap->selectFolder($this->_testFolderName);
        
        // init folder cache and get INBOX
        Felamimail_Controller_Cache_Folder::getInstance()->update($this->_account->getId());
        
        $this->_folder = $this->_getFolder($this->_testFolderName);
        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(
            __METHOD__ . '::' . __LINE__ . ' Use folder ' . $this->_folder->getId() . ' for testing');

        $this->_emailTestClass = new Felamimail_Controller_MessageTest('setUp');
        $this->_emailTestClass->setup();
        
        $this->_testUser = Tinebase_Core::getUser();
    }

    /**
     * Tears down the fixture
     * This method is called after a test is executed.
     *
     * @access protected
     */
    protected function tearDown(): void
{
        if ($this->_emailTestClass instanceof Felamimail_Controller_MessageTest) {
            $this->_emailTestClass->tearDown();
        }
        
        if ($this->_headerValueToDelete !== NULL) {
            $result = $this->_imap->search(array(
                $this->_headerValueToDelete
            ));
            foreach($result as $messageUid) {
                $this->_imap->removeMessage($messageUid);
            }
        }
        
        // reset user if changed
        if (is_object($this->_testUser) && Tinebase_Core::getUser()->getId() !== $this->_testUser->getId()) {
            Tinebase_Core::setUser($this->_testUser);
        }

        if ($this->_instances !== NULL) {
            Tinebase_Controller_Instance::getInstance()->delete($this->_instances);
        }

        Tinebase_Core::getCache()->clean('matchingTag', tags: ['dkim']);
    }
    
    /**
     *  test if there is a user logged in
     */
    public function testUser()
    {
        $this->assertTrue(is_object($this->_testUser), 'attribute user is of type ' . gettype($this->_testUser));
        $this->assertTrue(is_object(Tinebase_Core::get(Tinebase_Core::USER)), 'core user is of type ' . gettype($this->_testUser));
    }
    
    /**
     * test clear message cache
     *
     */
    public function testClear()
    {
        $this->_controller->clear($this->_folder);
        
        $messageCacheBackend = new Felamimail_Backend_Cache_Sql_Message();
        $count = $messageCacheBackend->searchCountByFolderId($this->_folder->getId());
        
        // check if empty
        $this->assertEquals(0, $count);
        $this->assertEquals(Felamimail_Model_Folder::CACHE_STATUS_EMPTY, $this->_folder->cache_status);
        $this->assertEquals(0, $this->_folder->cache_job_actions_est);
    }

    /**
     * clearing the cache of a large folder (e.g. all its messages deleted on the server) ran out of memory: the record
     * iterator of setMessageTags() fetched the ids with search(..., false) - for a backend that means all columns of all
     * messages of the folder at once
     */
    public function testClearLargeFolderLoadsMessagesInChunks()
    {
        $backend = new class extends Felamimail_Backend_Cache_Sql_Message {
            public int $maxRecordsPerSearch = 0;

            public function search(
                ?Tinebase_Model_Filter_FilterGroup $_filter = null,
                ?Tinebase_Model_Pagination $_pagination = null,
                $_cols = self::ALLCOL
            ) {
                $result = parent::search($_filter, $_pagination, $_cols);
                if ($result instanceof Tinebase_Record_RecordSet) {
                    $this->maxRecordsPerSearch = max($this->maxRecordsPerSearch, $result->count());
                }
                return $result;
            }
        };

        // one message more than a chunk (1000) of setMessageTags()
        $count = 1001;
        for ($i = 1; $i <= $count; $i++) {
            $backend->create(new Felamimail_Model_Message([
                'account_id' => $this->_folder->account_id,
                'folder_id' => $this->_folder->getId(),
                'messageuid' => 900000 + $i,
                'subject' => 'large folder ' . $i,
                'from_email' => 'sender@example.org',
                'timestamp' => Tinebase_DateTime::now(),
                'received' => Tinebase_DateTime::now(),
                'sent' => Tinebase_DateTime::now(),
                'size' => 100,
            ]));
        }
        self::assertGreaterThanOrEqual($count, $backend->searchCountByFolderId($this->_folder->getId()));

        $backend->deleteByFolderId($this->_folder);

        self::assertSame(0, (int) $backend->searchCountByFolderId($this->_folder->getId()));
        self::assertLessThanOrEqual(1000, $backend->maxRecordsPerSearch,
            'the messages of the folder should be loaded in chunks');
    }

    /**
     * test update message cache
     *
     */
    public function testUpdateCache()
    {
        // update message cache
        $updatedFolder = $this->_controller->updateCache($this->_folder, 30, 1);
        
        // check folder status after update
        if ($updatedFolder->cache_status == Felamimail_Model_Folder::CACHE_STATUS_COMPLETE) {
            $this->assertEquals($updatedFolder->imap_totalcount, $updatedFolder->cache_totalcount, 'totalcounts should be equal');
            $this->assertGreaterThan(-1, Tinebase_DateTime::now()->compare($updatedFolder->cache_timestamp), 'timestamp incorrect'); // later or equals
            $this->assertEquals(0, $updatedFolder->cache_job_actions_done, 'done/estimate wrong');
            $this->assertEquals(0, $updatedFolder->cache_job_actions_est, 'done/estimate wrong');
        } else if ($updatedFolder->cache_status == Felamimail_Model_Folder::CACHE_STATUS_EMPTY) {
            $this->assertEquals(0, $updatedFolder->cache_totalcount, 'cache should be empty');
        } else {
            $this->assertNotEquals($updatedFolder->imap_totalcount, $updatedFolder->cache_totalcount, 'totalcounts should not be equal: ' . print_r($updatedFolder->toArray(), TRUE));
            $this->assertGreaterThan(-1, Tinebase_DateTime::now()->compare($updatedFolder->cache_timestamp), 'timestamp incorrect'); // later or equals
            $this->assertNotEquals(0, $updatedFolder->cache_job_actions_done, 'done wrong');
            $this->assertNotEquals(0, $updatedFolder->cache_job_actions_est, 'estimate wrong');
        }
    }

    /**
     * test update message cache, remove oldest mail on imap + add new
     */
    public function testUpdateCacheAgainRemoveOldest()
    {
        $this->_updateAgainHelper('oldest');
    }
    
    /**
     * test update message cache again, remove latest mail on imap + add new
     */
    public function testUpdateCacheAgainRemoveLatest()
    {
        $this->_updateAgainHelper('latest');
    }
    
    /**
     * helper function for update again tests
     */
    protected function _updateAgainHelper($_mode)
    {
        // add three messages to folder
        for($i = 0; $i < 3; $i++) {
            $this->_appendMessage('multipart_alternative.eml', $this->_testFolderName);
        }
        $this->_headerValueToDelete = 'HEADER X-Tine20TestMessage multipart_alternative.eml';
        
        // update message cache
        $loopCount = 1;
        do {
            $updatedFolder = $this->_controller->updateCache($this->_folder, 10, 1);
            $loopCount++;
        } while ($updatedFolder->cache_status != Felamimail_Model_Folder::CACHE_STATUS_COMPLETE && $loopCount < 10);
        
        $this->assertGreaterThan(0, $updatedFolder->cache_totalcount);
        $this->assertNotEquals(10, $loopCount, 'should complete cache update with < 10 iterations.');
        
        $result = $this->_imap->search(array(
            $this->_headerValueToDelete
        ));
        self::assertGreaterThan(0, count($result), 'did not find message on imap (header value: ' . $this->_headerValueToDelete .')');
        
        $this->_imap->selectFolder($this->_folder->globalname);
        
        if ($_mode == 'oldest') {
            // now lets delete one message from folder and add another one
            $this->_imap->removeMessage($result[0]);
            $this->_appendMessage('multipart_alternative.eml', $this->_testFolderName);
            $expected = $updatedFolder->cache_totalcount;
        } else {
            // just delete the newest message
            $this->_imap->removeMessage($result[count($result) - 1]);
            $expected = $updatedFolder->cache_totalcount - 1;
        }
        
        $updatedFolderAgain = $this->_controller->updateCache($this->_folder, 30, 1);
        $this->assertEquals($expected, $updatedFolderAgain->cache_totalcount);
    }

    /**
     * test update of message cache counters only
     */
    public function testUpdateCountersOnly()
    {
        // update message cache
        $this->_controller->updateCache($this->_folder, 30, 1);
        
        $this->_appendMessage('multipart_alternative.eml', $this->_testFolderName);
        $this->_headerValueToDelete = 'HEADER X-Tine20TestMessage multipart_alternative.eml';
        
        // update message cache + check folder status after update
        $updatedFolder = $this->_controller->updateCache($this->_folder, 0);
        $this->assertEquals(Felamimail_Model_Folder::CACHE_STATUS_INCOMPLETE, $updatedFolder->cache_status);
        $this->assertNotEquals($updatedFolder->imap_totalcount, $updatedFolder->cache_totalcount, 'totalcounts should not be equal');
        $this->assertGreaterThan(-1, Tinebase_DateTime::now()->compare($updatedFolder->cache_timestamp), 'timestamp incorrect'); // later or equals
        $this->assertEquals(0, $updatedFolder->cache_job_actions_done, 'done wrong');
        $this->assertNotEquals(0, $updatedFolder->cache_job_actions_est, 'estimate wrong');
    }

    /**
     * test message cache unread counter sanitizing
     */
    public function testFolderCounterSanitizing()
    {
        $updatedFolder = $this->_controller->updateCache($this->_folder, 30, 1);
        $unreadcount = $updatedFolder->cache_unreadcount;
        
        // change unreadcount of folder
        Felamimail_Controller_Folder::getInstance()->updateFolderCounter($updatedFolder, array('cache_unreadcount' => '+1'));
        $updatedFolder = $this->_controller->updateCache($this->_folder, 30, 1);
        $this->assertEquals($unreadcount, $updatedFolder->cache_unreadcount, 'unreadcount should have been sanitized');
        
        // add new unread message
        $this->_imap->selectFolder($this->_folder->globalname);
        $message = $this->_emailTestClass->messageTestHelper('multipart_mixed.eml', 'multipart/mixed');
        $this->_imap->clearFlags($message->messageuid, array(Zend_Mail_Storage::FLAG_SEEN));
        $updatedFolder = $this->_controller->updateCache($this->_folder, 30, 1);
        $this->assertEquals($unreadcount+1, $updatedFolder->cache_unreadcount, 'unreadcount should have been increased by 1');
        
        // mark message as seen twice
        $this->_imap->selectFolder($this->_folder->globalname);
        Felamimail_Controller_Message_Flags::getInstance()->addFlags($message, array(Zend_Mail_Storage::FLAG_SEEN));
        Felamimail_Controller_Message_Flags::getInstance()->addFlags($message, array(Zend_Mail_Storage::FLAG_SEEN));
        $updatedFolder = $this->_controller->updateCache($this->_folder, 30, 1);
        $this->assertEquals($unreadcount, $updatedFolder->cache_unreadcount, 'unreadcount should be the same as before');
    }    
    
    /**
     * get folder
     *
     * @return Felamimail_Model_Folder
     */
    protected function _getFolder($_folderName = null)
    {
        $folderName = ($_folderName !== null) ? $_folderName : $this->_testFolderName;
        
        $filter = new Felamimail_Model_FolderFilter(array(
            array('field' => 'globalname', 'operator' => 'equals', 'value' => '',),
            array('field' => 'account_id', 'operator' => 'equals', 'value' => $this->_account->getId())
        ));
        $result = Felamimail_Controller_Folder::getInstance()->search($filter);
        $folder = $result->filter('localname', $folderName)->getFirstRecord();
        if (empty($folder)) {
            print_r($result->toArray());
            throw new Exception('folder not found');
        }

        return $folder;
    }

    /**
     * custom Instance Flags Helper
     *
     */
    protected function _customInstanceFlagsHelper()
    {
        try {
            $domains = ['metaways.de', 'metaways.net'];
            $domainRecords = array_map(fn($domain) => [
                Tinebase_Model_InstanceMailDomain::FLD_DOMAIN_NAME => $domain,
            ], $domains);
            $instance = new Tinebase_Model_Instance([
                Tinebase_Model_Instance::FLD_NAME  => 'testInstance',
                Tinebase_Model_Instance::FLD_URL  => 'metaways.de',
                Tinebase_Model_Instance::FLD_MAIL_DOMAINS  => $domainRecords,
                Tinebase_Model_Instance::FLD_FLAG_ICON_FILE => 'images/icon-set/icon_flag_mw.png'
            ]);
            $instance = Tinebase_Controller_Instance::getInstance()->create($instance);
            $this->_instances = $instance;
        } catch (Exception $e) {}
    }
    
    /**
     * append message (from given filename) to folder
     *
     * @param string $_filename
     * @param string $_folder
     */
    protected function _appendMessage($_filename, $_folder)
    {
        $mailAsString = file_get_contents(dirname(dirname(dirname(__FILE__))) . '/files/' . $_filename);
        Felamimail_Backend_ImapFactory::factory($this->_account->getId())
            ->appendMessage($mailAsString, $_folder);
    }
    
    /**
     * test flag update
     */
    public function testUpdateFlags() 
    {
        $message = $this->_emailTestClass->messageTestHelper('multipart_mixed.eml', 'multipart/mixed');
        // appended messages already have the SEEN flag
        $this->assertTrue(in_array(Zend_Mail_Storage::FLAG_SEEN, $message->flags), 'SEEN flag not found: ' . print_r($message->flags, TRUE));
        // add another flag
        Felamimail_Controller_Message_Flags::getInstance()->addFlags($message, Zend_Mail_Storage::FLAG_ANSWERED);
        
        while (! isset($updatedFolder) || $updatedFolder->cache_status === Felamimail_Model_Folder::CACHE_STATUS_INCOMPLETE) {
            $updatedFolder = $this->_controller->updateCache($this->_folder, 30, 1);
        }
        
        $this->_imap->selectFolder($this->_folder->globalname);
        
        // clear/add flag on imap
        $this->_imap->clearFlags($message->messageuid, array(Zend_Mail_Storage::FLAG_SEEN));
        $flagsToAdd = array(Zend_Mail_Storage::FLAG_FLAGGED, Zend_Mail_Storage::FLAG_DRAFT, Zend_Mail_Storage::FLAG_PASSED);
        try {
            $this->_imap->addFlags($message->messageuid, $flagsToAdd);
        } catch (Zend_Mail_Storage_Exception $zmse) {
            // some imap servers (dbmail, ...) do not support PASSED flag
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' ' . $zmse->getMessage());
            $this->_imap->addFlags($message->messageuid,  array(Zend_Mail_Storage::FLAG_FLAGGED, Zend_Mail_Storage::FLAG_DRAFT));
        }
        
        $updatedFolder = $this->_controller->updateFlags($updatedFolder);
        
        $this->_imap->selectFolder($updatedFolder->globalname);
        $cachedMessage = Felamimail_Controller_Message::getInstance()->get($message->getId());
        $this->assertTrue(! in_array(Zend_Mail_Storage::FLAG_SEEN, $cachedMessage->flags),  'SEEN flag found: ' . print_r($cachedMessage->flags, TRUE));
        
        $expectedFlags = array(Zend_Mail_Storage::FLAG_FLAGGED, Zend_Mail_Storage::FLAG_DRAFT, Zend_Mail_Storage::FLAG_ANSWERED, Zend_Mail_Storage::FLAG_PASSED);
        $this->assertEquals(4, count($cachedMessage->flags), 'found too many flags: ' . print_r($cachedMessage->flags, TRUE));
        foreach ($expectedFlags as $expectedFlag) {
            $this->assertTrue(in_array($expectedFlag, $cachedMessage->flags), $expectedFlag . ' flag not found: ' . print_r($cachedMessage->flags, TRUE));
        }
        
        $this->_controller->updateFlags($updatedFolder);
        $cachedMessageAgain = Felamimail_Controller_Message::getInstance()->get($message->getId());
        // cached message should not have been updated again
        $this->assertEquals($cachedMessage->timestamp->__toString(), $cachedMessageAgain->timestamp->__toString());
    }

    /**
     * the CONDSTORE flag sync handles all messages with the same modseq in one run - e.g. all messages of a folder
     * after one STORE command (mark all as read in another client, doveadm flags ...). It loaded all of them at once
     * as full records: out of memory in large folders
     */
    public function testCondstoreFlagSyncOfManyMessagesWithOneModseq()
    {
        $folderName = 'condstore' . substr(Tinebase_Record_Abstract::generateUID(), 0, 8);
        $this->_imap->createFolder($folderName, '', $this->_account->delimiter);
        $controller = new ReflectionClass($this->_controller);
        $originalValues = [];
        foreach (['_backend', '_flagSyncCountPerStep', '_availableUpdateTime', '_timeStart'] as $property) {
            $originalValues[$property] = $controller->getProperty($property)->getValue($this->_controller);
        }

        try {
            $messageCount = 7;
            for ($i = 1; $i <= $messageCount; $i++) {
                $this->_imap->appendMessage("From: sender@example.org\r\nTo: tine@example.org\r\n"
                    . "Subject: condstore $i\r\nMessage-ID: <condstore$i.$folderName@example.org>\r\n"
                    . "Content-Type: text/plain\r\n\r\nbody $i\r\n", $folderName);
            }
            Felamimail_Controller_Cache_Folder::getInstance()->update($this->_account->getId());
            $folder = Felamimail_Controller_Folder::getInstance()->getByBackendAndGlobalName(
                $this->_account->getId(), $folderName);
            if (! $folder->supports_condstore) {
                self::markTestSkipped('IMAP server does not support CONDSTORE');
            }
            $folder = $this->_controller->updateCache($folder, 60, 1000000);
            self::assertEquals(Felamimail_Model_Folder::CACHE_STATUS_COMPLETE, $folder->cache_status);
            // catch up with the modseqs of the appends
            $folder = $this->_controller->updateFlags($folder, 60);
            $lastModSeq = $folder->imap_lastmodseq;

            // one STORE command for all messages => all have the same modseq
            $this->_imap->selectFolder($folderName);
            $this->_imap->addFlags(array_values($this->_imap->resolveMessageSequence(1, $messageCount)),
                [Zend_Mail_Storage::FLAG_FLAGGED]);

            $backend = new class extends Felamimail_Backend_Cache_Sql_Message {
                public int $maxFullRecordsPerSearch = 0;
                public int $maxRecordsPerSearch = 0;

                public function search(
                    ?Tinebase_Model_Filter_FilterGroup $_filter = null,
                    ?Tinebase_Model_Pagination $_pagination = null,
                    $_cols = self::ALLCOL
                ) {
                    $result = parent::search($_filter, $_pagination, $_cols);
                    // the messages of the flag sync (setFlags() gets single messages by id)
                    if ($result instanceof Tinebase_Record_RecordSet && $_filter?->getFilter('messageuid')) {
                        $this->maxRecordsPerSearch = max($this->maxRecordsPerSearch, $result->count());
                        if (self::ALLCOL === $_cols) {
                            $this->maxFullRecordsPerSearch = max($this->maxFullRecordsPerSearch, $result->count());
                        }
                    }
                    return $result;
                }
            };
            $controller->getProperty('_backend')->setValue($this->_controller, $backend);
            $controller->getProperty('_flagSyncCountPerStep')->setValue($this->_controller, 3);
            // no time left: each run updates one chunk of messages, the next run goes on with the next chunk
            $controller->getProperty('_availableUpdateTime')->setValue($this->_controller, 1);
            $messageBackend = new Felamimail_Backend_Cache_Sql_Message();
            $flaggedFilter = new Felamimail_Model_MessageFilter([
                ['field' => 'folder_id', 'operator' => 'equals', 'value' => $folder->getId()],
                ['field' => 'flags', 'operator' => 'in', 'value' => [Zend_Mail_Storage::FLAG_FLAGGED]],
            ]);
            foreach ([3, 6, 7] as $run => $expectedFlagged) {
                $controller->getProperty('_timeStart')->setValue($this->_controller, microtime(true) - 100);
                $folder = $this->_controller->updateFlags($folder, 60);
                self::assertEquals($expectedFlagged, $messageBackend->searchCount($flaggedFilter),
                    'flagged messages in cache after run ' . ($run + 1));
                if ($expectedFlagged < $messageCount) {
                    self::assertEquals($lastModSeq, $folder->imap_lastmodseq,
                        'modseq must not advance before all its messages are in sync');
                }
            }
            self::assertGreaterThan($lastModSeq, $folder->imap_lastmodseq);
            self::assertLessThanOrEqual(3, $backend->maxRecordsPerSearch, 'messages should be loaded in chunks');
            self::assertSame(0, $backend->maxFullRecordsPerSearch, 'only uid + flags of the messages are needed');
        } finally {
            foreach ($originalValues as $property => $value) {
                $controller->getProperty($property)->setValue($this->_controller, $value);
            }
            $this->_imap->selectFolder('INBOX');
            $this->_imap->removeFolder(Felamimail_Model_Folder::encodeFolderName($folderName));
        }
    }

    /**
     * test update folder quota
     */
    public function testUpdateFolderQuota() 
    {
        $folderToTest = $this->_getFolder('INBOX');
        $folderToTest = $this->_controller->updateCache($folderToTest);
        
        $quota = $this->_imap->getQuota('INBOX');
        
        if (empty($quota)) {
            $this->assertEquals(0, $folderToTest->quota_usage);
            $this->assertEquals(0, $folderToTest->quota_limit);
        } else {
            $this->assertEquals($quota['STORAGE']['usage'], $folderToTest->quota_usage);

            // TODO fix this test
            // -> Failed asserting that 2147483648000 matches expected '2048000'.
            // $this->assertEquals($quota['STORAGE']['limit'], $folderToTest->quota_limit);
        }
    }

    /**
     * testGetFolderStatusOfOtherUser
     * 
     * @see 0009408: getFolderStatus must check user accounts
     */
    public function testGetFolderStatusOfOtherUser()
    {
        $filter = new Felamimail_Model_FolderFilter(array(
            array('field' => 'id', 'operator' => 'in', 'value' => array($this->_getFolder()->getId()))
        ));
        $sclever = Tinebase_User::getInstance()->getFullUserByLoginName('sclever');
        // fetch current folder status
        Tinebase_Core::setUser($sclever);
        $oldStatus = $this->_controller->getFolderStatus($filter);

        // switch back to test user and append new message
        Tinebase_Core::setUser($this->_testUser);
        $this->_appendMessage('multipart_alternative.eml', $this->_testFolderName);

        // fetch current folder status for sclever again
        Tinebase_Core::setUser($sclever);
        $status = $this->_controller->getFolderStatus($filter);
        $this->assertEquals(count($oldStatus), count($status), 'no folders should be found for update: '
            . print_r($status->toArray(), true));
    }

    public function testSinglePartPdfMail()
    {
        $message = $this->_emailTestClass->messageTestHelper('multipart_attachments.eml');
        $message->attachments = Felamimail_Controller_Cache_Message::getInstance()->getAttachments($message);
        $this->assertSame(0, Felamimail_Controller_AttachmentCache::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Felamimail_Model_AttachmentCache::class, [
                ['field' => 'id', 'operator' => 'equals', 'value' => Felamimail_Model_Message::class . ':' . $message->getId() . ':' . $message->attachments[0]['partId']]
            ]))->count());

        Felamimail_Controller_AttachmentCache::getInstance()->fillAttachmentCache([$this->_account->getId()]);
        $aCaches = Felamimail_Controller_AttachmentCache::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Felamimail_Model_AttachmentCache::class, [
                ['field' => 'id', 'operator' => 'equals', 'value' => Felamimail_Model_Message::class . ':' . $message->getId() . ':' . $message->attachments[0]['partId']]
            ]));
        $this->assertSame(1, $aCaches->count());

        $aCache = $aCaches->getFirstRecord();
        Tinebase_FileSystem_RecordAttachments::getInstance()->getRecordAttachments($aCache);
        $path = Tinebase_FileSystem_RecordAttachments::getInstance()->getRecordAttachmentPath($aCache) . '/';
        Tinebase_FileSystem::getInstance()->stat($path . $aCache->attachments->getFirstRecord()->name);

        $aCache->{Felamimail_Model_AttachmentCache::FLD_TTL} = Tinebase_DateTime::now()->subDay(1);
        Felamimail_Controller_AttachmentCache::getInstance()->getBackend()->update($aCache);
        Felamimail_Controller_AttachmentCache::getInstance()->checkTTL();

        $this->assertSame(0, Felamimail_Controller_AttachmentCache::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Felamimail_Model_AttachmentCache::class, [
                ['field' => 'id', 'operator' => 'equals', 'value' => Felamimail_Model_Message::class . ':' . $message->getId() . ':' . $message->attachments[0]['partId']]
            ]))->count());

        try {
            Tinebase_FileSystem::getInstance()->stat($path . $aCache->attachments->getFirstRecord()->name, null, true);
            $this->fail('attachement not hard deleted, only soft!');
        } catch (Tinebase_Exception_NotFound $tenf) {}
    }

    public function testAddMessageToCache()
    {
        $message = new Felamimail_Model_Message([
            'subject' => 'test',
            'account_id' => $this->_account->getId(),
            'folder_id' => $this->_folder->getId(),
            'to' => [
                ['email' => 'somemail@somedomain.com', 'name' => 'someone'],
                ['email' => 'somemail@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail' .
                    '@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail' .
                    '@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail' .
                    '@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail' .
                    '@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail' .
                    '@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail' .
                    '@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail' .
                    '@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail' .
                    '@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail' .
                    '@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail' .
                    '@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail' .
                    '@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail' .
                    '@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail' .
                    '@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail' .
                    '@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail' .
                    '@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail' .
                    '@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail@somedomain.comsomemail',
                'name' => 'someone'],
            ]
        ]);
        $result = $this->_controller->addMessageToCache($message);
        self::assertTrue($result !== false);
    }


    /**
     * @return void
     * @throws Felamimail_Exception
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_InvalidArgument
     * @throws Tinebase_Exception_Record_DefinitionFailure
     * @throws Tinebase_Exception_Record_Validation
     */
    #[\PHPUnit\Framework\Attributes\Group('noupdate')]
    #[\PHPUnit\Framework\Attributes\Group('nosequential')]
    public function testTagFlagCachePersistence(): void
    {
        $this->_testNeedsTransaction();
        // Get test message
        $folderToTest = $this->_getFolder('INBOX');
        $message = $this->_emailTestClass->messageTestHelper('multipart_alternative.eml', _folder: $folderToTest);
        $this->_headerValueToDelete = 'HEADER X-Tine20TestMessage multipart_alternative.eml';

        $filter = new Felamimail_Model_MessageFilter(array(
            array('field' => 'folder_id', 'operator' => 'equals', 'value' => $folderToTest->getId()),
            array('field' => 'messageuid', 'operator' => 'in', 'value' => array($message->messageuid))
        ));
        $json = new Felamimail_Frontend_Json();

        // Create and attach a test tag
        $tag = Tinebase_Tags::getInstance()->createTag(new Tinebase_Model_Tag(array(
            'name' => 'phpunit',
            'type' => Tinebase_Model_Tag::TYPE_SHARED,
            'description' => 'this is the shared tag',
            'color' => '#' . Tinebase_Helper::generateRandomColor(),
        )));

        $right = new Tinebase_Model_TagRight([
            'tag_id'        => $tag->getId(),
            'account_type'  => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            'account_id'    => Tinebase_Core::getUser()->getId(),
            'view_right'    => true,
            'use_right'     => true
        ]);
        Tinebase_Tags::getInstance()->setRights($right);
        Felamimail_Controller_Message_Flags::getInstance()->addFlags([$message], [$tag->getId()]);

        $updatedFolder = $folderToTest;
        while (! isset($updatedFolder) || $updatedFolder->cache_status === Felamimail_Model_Folder::CACHE_STATUS_INCOMPLETE) {
            $updatedFolder = $this->_controller->updateCache($updatedFolder, 30, 1);
        }

        $result = $json->searchMessages($filter, []);
        $this->assertEquals(1, count($result['results'][0]['tags']), 'Message should have tag');

        // Clear message from cache (simulates what happens during cache refresh)
        $updatedFolder = Felamimail_Controller_Cache_Message::getInstance()->clear($message->folder_id);

        while (! isset($updatedFolder) || $updatedFolder->cache_status === Felamimail_Model_Folder::CACHE_STATUS_INCOMPLETE || $updatedFolder->cache_status === Felamimail_Model_Folder::CACHE_STATUS_EMPTY) {
            $updatedFolder = $this->_controller->updateCache($message->folder_id, 30, 1);
        }

        $result = $json->searchMessages($filter, []);
        $updatedTags = Tinebase_Tags::getInstance()->searchTagsByForeignFilter(new Felamimail_Model_MessageFilter([
            ['field' => 'id', 'operator' => 'in', 'value' => [$result['results'][0]['id']]],
        ]));

        $this->assertEquals(1, count($result['results'][0]['tags']), 'Message should fetch the tags again');
        $this->assertEquals(1, count($updatedTags), 'tag should be recreated');
    }

    /**
     * @return void
     * @throws Felamimail_Exception
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_InvalidArgument
     * @throws Tinebase_Exception_Record_DefinitionFailure
     * @throws Tinebase_Exception_Record_Validation
     */
    #[\PHPUnit\Framework\Attributes\Group('noupdate')]
    public function testAddMessageCacheWithDefaultSenderFlag(): void
    {
        $message = $this->_emailTestClass->messageTestHelper('test_dkim.eml');
        $filter = array(array(
            'field' => 'messageuid', 'operator' => 'in', 'value' => array($message->messageuid)
        ));
        $json = new Felamimail_Frontend_Json();
        $result = $json->searchMessages($filter, []);

        $this->assertEquals('Metaways', $result['results'][0]['flags'][1], 'Message should have sender tag');
    }

    /**
     * @return void
     * @throws Felamimail_Exception
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_InvalidArgument
     * @throws Tinebase_Exception_Record_DefinitionFailure
     * @throws Tinebase_Exception_Record_Validation
     */
    #[\PHPUnit\Framework\Attributes\Group('noupdate')]
    public function testAddMessageCacheWithImportedSenderFlag(): void
    {
        $this->_testNeedsTransaction();
        $this->_customInstanceFlagsHelper();

        $message = $this->_emailTestClass->messageTestHelper('test_dkim.eml');
        $filter = array(array(
            'field' => 'messageuid', 'operator' => 'in', 'value' => array($message->messageuid)
        ));
        $json = new Felamimail_Frontend_Json();
        $result = $json->searchMessages($filter, []);
        $this->assertEquals('metaways.de', $result['results'][0]['flags'][1], 'Message should have the imported sender flag from url field');
    }

    /**
     * a DKIM sender flag is added, an old default (Tine20) flag is kept (the client shows only one sender icon)
     */
    public function testSenderFlagKeepsDefaultFlag(): void
    {
        $message = $this->_emailTestClass->messageTestHelper('test_dkim.eml');
        $flagsController = Felamimail_Controller_Message_Flags::getInstance();
        // default flag from an earlier caching, e.g. before the sender domain was trusted
        $flagsController->addFlags($message->getId(), ['Tine20']);
        $message = Felamimail_Controller_Message::getInstance()->get($message->getId());
        $this->assertContains('Tine20', $message->flags);

        $headers = Felamimail_Controller_Message::getInstance()->getMessageHeaders($message);
        $flagsController->setSenderFlag($message, $headers);

        $cachedFlags = Felamimail_Controller_Message::getInstance()->get($message->getId())->flags;
        $this->assertContains('Metaways', $cachedFlags);
        $this->assertContains('Tine20', $cachedFlags, 'Tine20 flag should be kept (e.g. if the DKIM config is removed)');
    }

    public function testAddMessageCacheWithSenderFlagInvalidCTag(): void
    {
        $mailAsString = file_get_contents(dirname(__FILE__) . '/../../files/test_dkim_invalid_c.eml');
        $validator = new Validator($mailAsString);
        $result = $validator->validateBoolean();

        $this->assertFalse($result);
    }

    public function testAddMessageCacheWithSenderFlagEmptyPTag(): void
    {
        $mailAsString = file_get_contents(dirname(__FILE__) . '/../../files/test_dkim.eml');
        $dnsGetRecord = $this->getFunctionMock('PHPMailer\\DKIMValidator', 'dns_get_record');
        $dnsGetRecord->expects($this->any())
            ->willReturn([[
                'type' => 'TXT',
                'txt' => 'v=DKIM1; h=sha256; k=rsa; p= ; s=email;'
            ]]);
        $validator = new Validator($mailAsString);
        $result = $validator->validateBoolean();
        $this->assertFalse($result);
    }

    public function testMoveMessageCacheWithImportedSenderFlag(): void
    {
        $this->_testNeedsTransaction();
        $this->_customInstanceFlagsHelper();

        // use fresh folders: INBOX may contain other messages (e.g. in update tests) and the search result order
        // is not defined, so looking at the first search result of a shared folder is random
        $suffix = Tinebase_Record_Abstract::generateUID(8);
        $source = $this->_emailTestClass->getFolder('moveSource' . $suffix);
        $target = $this->_emailTestClass->getFolder('moveTarget' . $suffix);

        try {
            $message = $this->_emailTestClass->messageTestHelper('test_dkim.eml', null, $source);
            $this->_assertImportedSenderFlag($message->message_id, $source);

            // move to target and back to source again
            foreach ([[$source, $target], [$target, $source]] as [$from, $to]) {
                $messageFilter = new Felamimail_Model_MessageFilter([
                    ['field' => 'folder_id', 'operator' => 'equals', 'value' => $from->getId()],
                    ['field' => 'message_id', 'operator' => 'equals', 'value' => $message->message_id],
                ]);
                Felamimail_Controller_Message_Move::getInstance()->moveMessages($messageFilter, $to);
                $json = new Felamimail_Frontend_Json();
                $json->updateMessageCache($from->getId(), 30);
                $json->updateMessageCache($to->getId(), 30);

                $this->_assertImportedSenderFlag($message->message_id, $to);
            }
        } finally {
            foreach ([$source, $target] as $folder) {
                Felamimail_Controller_Folder::getInstance()->delete($this->_account, $folder->globalname, true);
            }
        }
    }

    protected function _assertImportedSenderFlag(string $messageId, Felamimail_Model_Folder $folder): void
    {
        $json = new Felamimail_Frontend_Json();
        $result = $json->searchMessages([
            ['field' => 'folder_id', 'operator' => 'equals', 'value' => $folder->getId()],
            ['field' => 'message_id', 'operator' => 'equals', 'value' => $messageId],
        ], []);

        $this->assertEquals(1, $result['totalcount'], 'message not found in folder ' . $folder->globalname);
        $this->assertContains('metaways.de', $result['results'][0]['flags'],
            'Message should have the imported sender flag from url field in folder ' . $folder->globalname);
    }
}
