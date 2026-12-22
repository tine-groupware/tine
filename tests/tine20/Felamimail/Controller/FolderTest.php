<?php
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Felamimail
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2009-2013 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 */

/**
 * Test helper
 */
require_once dirname(dirname(dirname(__FILE__))) . DIRECTORY_SEPARATOR . 'TestHelper.php';

/**
 * Test class for Felamimail_Controller_Folder
 */
class Felamimail_Controller_FolderTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var Felamimail_Controller_Folder
     */
    protected $_controller = array();
    
    /**
     * @var Felamimail_Model_Account
     */
    protected $_account = NULL;
    
    /**
     * @var Felamimail_Backend_Imap
     */
    protected $_imap = NULL;
    
    /**
     * folders to delete in tearDown()
     * 
     * @var array
     */
    protected $_createdFolders = array();
    
    /**
     * Sets up the fixture.
     * This method is called before a test is executed.
     *
     * @access protected
     */
    protected function setUp(): void
{
        $this->_account    = Felamimail_Controller_Account::getInstance()->search()->getFirstRecord();
        $this->_controller = Felamimail_Controller_Folder::getInstance();
        $this->_imap       = Felamimail_Backend_ImapFactory::factory($this->_account);
        
        // fill folder cache first
        $this->_controller->search($this->_getFolderFilter(''));
    }

    /**
     * Tears down the fixture
     * This method is called after a test is executed.
     *
     * @access protected
     */
    protected function tearDown(): void
{
        foreach ($this->_createdFolders as $foldername) {
            $this->_controller->delete($this->_account->getId(), $foldername);
        }

        // delete all remaining folders from cache of account
        if ($this->_account) {
            $folderBackend = new Felamimail_Backend_Folder();
            $folders = $folderBackend->getMultipleByProperty($this->_account->getId(), 'account_id');
            foreach ($folders as $folder) {
                $folderBackend->delete($folder);
            }
        }
    }

    /**
     * get folders from the server
     */
    public function testGetFolders()
    {
        $inboxFolder = $this->_getInbox();
        
        $this->assertFalse($inboxFolder === NULL, 'inbox not found');
        $this->assertTrue(($inboxFolder->is_selectable == 1), 'should be selectable');
        $this->assertTrue(($inboxFolder->has_children == 0), 'has children');
        
        // check if entry is created/exists in db
        $folder = $this->_controller->getByBackendAndGlobalName($this->_account->getId(), 'INBOX');
        //print_r($folder->toArray());
        $this->assertTrue(!empty($folder->id));
        $this->assertEquals('INBOX', $folder->localname);
    }
    
    /**
     * the cache update of a folder level waits while another process updates the same level - before, both created
     * the folders missing in the cache and removed the ones of the other process afterwards: the INBOX could be missing
     * in the cache then (e.g. after the first folder requests of two clients of the user at the same time)
     */
    public function testCacheUpdateWaitsForAnotherProcess()
    {
        Felamimail_Controller_Cache_Folder::getInstance()->clear($this->_account);

        $otherProcessLock = $this->_lockRootLevelByAnotherProcess();
        $cacheController = $this->_getCacheControllerWaitingForAnotherProcess(function () use ($otherProcessLock) {
            $otherProcessLock->release();
        });
        try {
            $result = $cacheController->update($this->_account);
        } finally {
            if ($otherProcessLock->isLocked()) {
                $otherProcessLock->release();
            }
        }

        $this->assertGreaterThan(0, $cacheController->waited, 'the update did not wait for the other process');
        $this->assertContains('INBOX', $result->globalname);
        $cachedFolders = $this->_getCachedRootFolders();
        $imapFolders = $result->globalname;
        sort($imapFolders);
        $this->assertSame($imapFolders, $cachedFolders, 'each folder of the root level once in the cache');

        // the update released its lock
        $this->assertTrue($otherProcessLock->tryAcquire(0), 'the update did not release its lock');
        $otherProcessLock->release();
    }

    /**
     * the folders of a level are read after the update of another process that fills the level at the moment - before,
     * the result missed the folders the other process didn't add yet (e.g. the INBOX) and the client never asked again
     */
    public function testGetFoldersWaitsForTheUpdateOfAnotherProcess()
    {
        // another process fills the root level at the moment: the INBOX is not in the cache yet
        Felamimail_Controller_Cache_Folder::getInstance()->clear($this->_account);
        Felamimail_Controller_Cache_Folder::getInstance()->update($this->_account);
        (new Felamimail_Backend_Folder())->delete(
            $this->_controller->getByBackendAndGlobalName($this->_account->getId(), 'INBOX')->getId()
        );
        $this->assertNotContains('INBOX', $this->_getCachedRootFolders());

        $otherProcessLock = $this->_lockRootLevelByAnotherProcess();
        $cacheController = $this->_getCacheControllerWaitingForAnotherProcess(function () use ($otherProcessLock) {
            // the other process adds the INBOX and finishes
            $otherProcessLock->release();
            Felamimail_Controller_Cache_Folder::getInstance()->update($this->_account);
        });
        try {
            $result = $cacheController->getFolders($this->_account->getId());
        } finally {
            if ($otherProcessLock->isLocked()) {
                $otherProcessLock->release();
            }
        }

        $this->assertGreaterThan(0, $cacheController->waited, 'the folders were read during the update');
        $this->assertContains('INBOX', $result->globalname);
    }

    /**
     * the lock of the cache update of the root level, held by "another process": a second lock object with its id
     *
     * @return Tinebase_Lock_Mysql
     */
    protected function _lockRootLevelByAnotherProcess(): Tinebase_Lock_Mysql
    {
        $lockId = Felamimail_Controller_Cache_Folder::getUpdateLockId($this->_account->getId(), '')
            . '::' . Tinebase_Core::getTinebaseId();
        $lock = new Tinebase_Lock_Mysql(Tinebase_Lock::preFixId($lockId));
        $this->assertTrue($lock->tryAcquire(0), 'could not acquire the lock of the root level');

        return $lock;
    }

    /**
     * a folder cache controller whose first wait for the lock of another process runs $otherProcess - it has to release
     * the lock of the other process (counts the waits in the property "waited")
     *
     * @param Closure $otherProcess
     * @return Felamimail_Controller_Cache_Folder
     */
    protected function _getCacheControllerWaitingForAnotherProcess(
        Closure $otherProcess
    ): Felamimail_Controller_Cache_Folder {
        return new class ($otherProcess) extends Felamimail_Controller_Cache_Folder {
            public int $waited = 0;

            public function __construct(protected Closure $_otherProcess)
            {
                $this->_backend = new Felamimail_Backend_Folder();
            }

            protected function _waitForUpdateLock(): void
            {
                if (0 === $this->waited++) {
                    ($this->_otherProcess)();
                }
            }
        };
    }

    /**
     * @return array the sorted global names of the cached folders of the root level
     */
    protected function _getCachedRootFolders(): array
    {
        $folders = (new Felamimail_Backend_Folder())->search(new Felamimail_Model_FolderFilter([
            ['field' => 'account_id', 'operator' => 'equals', 'value' => $this->_account->getId()],
            ['field' => 'parent', 'operator' => 'equals', 'value' => ''],
        ]))->globalname;
        sort($folders);

        return $folders;
    }

    /**
     * returns inbox
     * 
     * @return Felamimail_Model_Folder
     */
    protected function _getInbox()
    {
        $result = $this->_controller->search($this->_getFolderFilter(''));
        $this->assertGreaterThan(0, count($result));
        
        // get inbox folder and do more checks
        $inboxFolder = $result->filter('localname', 'INBOX')->getFirstRecord();
        return $inboxFolder;
    }
    
    /**
     * create a mail folder on the server
     */
    public function testCreateFolder()
    {
        $this->_createdFolders[] = 'INBOX' . $this->_account->delimiter . 'test';
        $newFolder = $this->_controller->create($this->_account->getId(), 'test', 'INBOX');

        // check returned data (id)
        $this->assertTrue(!empty($newFolder->id));
        $this->assertEquals('INBOX' . $this->_account->delimiter . 'test', $newFolder->globalname);
        
        // get inbox folder and do more checks -> inbox should have children now
        $result = $this->_controller->search($this->_getFolderFilter(''));
        $inboxFolder = $result->filter('localname', 'INBOX')->getFirstRecord();
        $this->assertTrue($inboxFolder->has_children == 1);
        
        // search for subfolders
        $resultInboxSub = $this->_controller->search($this->_getFolderFilter());
        
        $this->assertGreaterThan(0, count($resultInboxSub), 'No subfolders found.');
        $testFolder = $resultInboxSub->filter('localname', 'test')->getFirstRecord();
        
        $this->assertFalse($testFolder === NULL, 'No test folder created.');
        $this->assertTrue(($testFolder->is_selectable == 1));
    }

    /**
     * a folder created while the cache of its parent is empty (e.g. a system folder created before the folders were
     * listed the first time): the cache of the parent gets all folders of the server, not only the new one - else
     * search() returns the new folder only and the INBOX is missing
     */
    public function testCreateFolderFillsTheCacheOfTheParent()
    {
        $folderName = 'test' . Tinebase_Record_Abstract::generateUID(8);
        $this->_createdFolders[] = $folderName;
        Felamimail_Controller_Cache_Folder::getInstance()->clear($this->_account);

        $newFolder = $this->_controller->create($this->_account->getId(), $folderName, '');
        $this->assertSame($folderName, $newFolder->globalname);
        $this->assertNotEmpty($newFolder->getId());

        $globalNames = $this->_controller->search($this->_getFolderFilter(''))->globalname;
        $this->assertContains('INBOX', $globalNames);
        $this->assertContains($folderName, $globalNames);
    }

    /**
     * create a mail folder on the server
     */
    public function testCreateFolderUmlaut()
    {
        $this->_createdFolders[] = 'INBOX' . $this->_account->delimiter . 'Über.sub01';
        $this->_createdFolders[] = 'INBOX' . $this->_account->delimiter . 'Über';
        
        $newFolder = $this->_controller->create($this->_account->getId(), 'Über', 'INBOX');
        $folder = $this->_controller->search($this->_getFolderFilter('INBOX' ));

        // check returned data (id)
        $this->assertTrue(!empty($newFolder->id));
        $this->assertEquals('INBOX' . $this->_account->delimiter . 'Über', $newFolder->globalname);

        $this->_controller->create($this->_account->getId(), 'sub01', 'INBOX' . $this->_account->delimiter . 'Über');
        $resultTestSub = $this->_controller->search($this->_getFolderFilter('INBOX' . $this->_account->delimiter . 'Über'))->getFirstRecord();
        $this->assertEquals('INBOX' . $this->_account->delimiter . 'Über' . '.sub01', $resultTestSub->globalname);

    }

    public function testCreateDuplicateFolders()
    {
        $this->_createdFolders[] = 'INBOX' . $this->_account->delimiter . 'test';
        Felamimail_Controller_Folder::getInstance()->create($this->_account->getId(), 'test', 'INBOX');
        try {
            Felamimail_Controller_Folder::getInstance()->create($this->_account->getId(), 'test', 'INBOX');
            self::fail('exception expected for duplicate folders');
        } catch (Tinebase_Exception_SystemGeneric $tesg) {
            self::assertEquals('A folder named INBOX.test already exists!', $tesg->getMessage());
        }
    }

    /**
     * rename mail folder
     */
    public function testRenameFolder()
    {
        $this->_createdFolders[] = 'INBOX' . $this->_account->delimiter . 'test';
        $this->_controller->create($this->_account->getId(), 'test', 'INBOX');

        $this->_createdFolders = array('INBOX' . $this->_account->delimiter . 'test_renamed');
        $renamedFolder = $this->_controller->rename($this->_account->getId(), 'test_renamed', 'INBOX' . $this->_account->delimiter . 'test');
        
        $this->_checkFolder($renamedFolder);
    }
    
    /**
     * check folder
     * 
     * @param Felamimail_Model_Folder $_folder
     */
    protected function _checkFolder($_folder)
    {
        $this->assertEquals('test_renamed', $_folder->localname);
        
        $resultInboxSub = $this->_controller->search($this->_getFolderFilter());
        $this->assertGreaterThan(0, count($resultInboxSub), 'No subfolders found.');
        $testFolder = $resultInboxSub->filter('localname', $_folder->localname)->getFirstRecord();
        
        $this->assertFalse($testFolder === NULL, 'No folder found.');
        $this->assertTrue(($testFolder->is_selectable == 1));
    }

    /**
     * rename mail folder directly on the server (i.e. another client) and try to rename it with tine
     */
    public function testRenameFolderByAnotherClient()
    {
        $testFolderName = 'INBOX' . $this->_account->delimiter . 'test';
        $this->_controller->create($this->_account->getId(), 'test', 'INBOX');
        $this->_imap->renameFolder($testFolderName, $testFolderName . '_renamed');
        
        $this->_createdFolders = array($testFolderName . '_renamed');
        
        $this->expectException('Felamimail_Exception_IMAPFolderNotFound');
        $this->_controller->rename($this->_account->getId(), $testFolderName, $testFolderName);
    }

    /**
     * create mail folder with quotes in the name directly on the serverand try to get it with tine
     */
    public function testCreateFolderByAnotherClientWithQuotes()
    {
        $parent = '';
        $filter = $this->_getFolderFilter($parent);
        $json = new Felamimail_Frontend_Json();
        $resultBefore = $json->searchFolders($filter);

        $testFolderName = '"test"';
        $this->_imap->createFolder($testFolderName, $parent);

        $this->_createdFolders = array($testFolderName);

        Felamimail_Controller_Cache_Folder::getInstance()->update($this->_account->getId());

        $resultAfter = $json->searchFolders($filter);
        self::assertGreaterThan($resultBefore['totalcount'], $resultAfter['totalcount'],
            'created folder "test" not found');
        $testFolders = array_filter($resultAfter['results'], function ($folder) use ($testFolderName) {
            if ($folder['globalname'] === $testFolderName) {
                return true;
            }
        });
        self::assertCount(1, $testFolders);
    }

    /**
     * rename mail folder on the server
     * 
     * @see 0008516: child folders parent field is not updated when renaming folder
     */
    public function testRenameFolderWithSubfolder()
    {
        $this->_controller->create($this->_account->getId(), 'test', 'INBOX');
        $this->_controller->create($this->_account->getId(), 'sub01', 'INBOX' . $this->_account->delimiter . 'test');
        $this->_controller->create($this->_account->getId(), 'sub02', 'INBOX' . $this->_account->delimiter . 'test' . $this->_account->delimiter . 'sub01');

        $renamedFolder = $this->_controller->rename($this->_account->getId(), 'test_renamed', 'INBOX' . $this->_account->delimiter . 'test');

        $this->_createdFolders[] = 'INBOX' . $this->_account->delimiter . 'test_renamed' . $this->_account->delimiter . 'sub01' . $this->_account->delimiter . 'sub02';
        $this->_createdFolders[] = 'INBOX' . $this->_account->delimiter . 'test_renamed' . $this->_account->delimiter . 'sub01';
        $this->_createdFolders[] = 'INBOX' . $this->_account->delimiter . 'test_renamed';
        
        $this->assertEquals('test_renamed', $renamedFolder->localname);
        
        $resultTestSub = $this->_controller->search($this->_getFolderFilter('INBOX' . $this->_account->delimiter . 'test_renamed'));
        $this->assertEquals(1, count($resultTestSub), 'No subfolders found.');
        $testFolder = $resultTestSub->filter('localname', 'sub01')->getFirstRecord();
        
        $this->assertFalse($testFolder === NULL, 'No renamed folder found.');
        $this->assertTrue(($testFolder->is_selectable == 1));
        $this->assertEquals('INBOX' . $this->_account->delimiter . 'test_renamed' . $this->_account->delimiter . 'sub01', $testFolder->globalname);
    }

    /**
     * rename mail folder on the server and create a subfolder afterwards
     */
    public function testRenameFolderAndCreateSubfolder()
    {
        $this->_controller->create($this->_account->getId(), 'test', 'INBOX');

        $this->_controller->rename($this->_account->getId(), 'test_renamed', 'INBOX' . $this->_account->delimiter . 'test');

        $this->_createdFolders[] = 'INBOX' . $this->_account->delimiter . 'test_renamed' . $this->_account->delimiter . 'testsub';
        $this->_createdFolders[] = 'INBOX' . $this->_account->delimiter . 'test_renamed';

        $subfolder = $this->_controller->create($this->_account->getId(), 'testsub', 'INBOX' . $this->_account->delimiter . 'test_renamed');
        
        $this->assertEquals('INBOX' . $this->_account->delimiter . 'test_renamed' . $this->_account->delimiter . 'testsub', $subfolder->globalname);
    }
    
    /**
     * test update folder counter
     */
    public function testUpdateFolderCounter()
    {
        $inbox = $this->_getInbox();

        $this->_folderCountsTestHelper($inbox, array(
            'cache_totalcount'  => 0,
            'cache_recentcount' => 0,
            'cache_unreadcount' => 0
        ), array(
            'cache_totalcount'  => 0,
            'cache_unreadcount' => 0
        ));
        
        $this->_folderCountsTestHelper($inbox, array(
            'cache_totalcount'  => "+200",
            'cache_unreadcount' => "+25",
        ), array(
            'cache_totalcount'  => 200,
            'cache_unreadcount' => 25
        ));
        
        $this->_folderCountsTestHelper($inbox, array(
            'cache_totalcount'  => "-1",
            'cache_unreadcount' => "22",
        ), array(
            'cache_totalcount'  => 199,
            'cache_unreadcount' => 22
        ));
        
        $this->_folderCountsTestHelper($inbox, array(
            'cache_totalcount'  => "-100",
            'cache_unreadcount' => "-30",
        ), array(
            'cache_totalcount'  => 99,
            'cache_unreadcount' => 0
        ));
        
        // reset
        $updatedCounters = Felamimail_Controller_Cache_Folder::getInstance()->getCacheFolderCounter($inbox);
        $this->assertEquals(0, $updatedCounters['cache_totalcount'], 'cache_totalcount does not match.');
        $this->assertEquals(0, $updatedCounters['cache_unreadcount'], 'cache_unreadcount does not match.');
    }
    
    /**
     * folder counts test helper
     * 
     * @param Felamimail_Model_Folder $_folder
     * @param array $_newCounters
     * @param array $_expectedValues
     */
    protected function _folderCountsTestHelper($_folder, $_newCounters, $_expectedValues)
    {
        $updatedFolder = $this->_controller->updateFolderCounter($_folder, $_newCounters);
        foreach ($_expectedValues as $key => $value) {
            $this->assertEquals($value, $updatedFolder->{$key}, $key . ' does not match.');
        }
        $folderInDb = $this->_controller->get($_folder->getId());
        $this->assertTrue($updatedFolder->toArray() == $folderInDb->toArray(), 'folder values do not match');
    }
    
    /**
     * get folder filter
     *
     * @return Felamimail_Model_FolderFilter
     */
    protected function _getFolderFilter($_globalname = 'INBOX')
    {
        return new Felamimail_Model_FolderFilter(array(
            array('field' => 'globalname', 'operator' => 'equals', 'value' => $_globalname),
            array('field' => 'account_id', 'operator' => 'equals', 'value' => $this->_account->getId())
        ));
    }
}
