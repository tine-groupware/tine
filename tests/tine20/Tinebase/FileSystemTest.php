<?php
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Tinebase
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2010-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Lars Kneschke <l.kneschke@metaways.de>
 */

/**
 * Test class for Tinebase_FileSystem
 */
class Tinebase_FileSystemTest extends TestCase
{
    /**
     * @var array test objects
     */
    protected $objects = array();

    /**
     * @var Tinebase_FileSystem
     */
    protected $_controller;

    protected $_oldFileSystemConfig;
    protected $_oldQuota;

    protected $_rmDir = array();

    protected $_transactionId = null;
    protected $_basePath = null;

    /**
     * Sets up the fixture.
     * This method is called before a test is executed.
     *
     * @access protected
     */
    protected function setUp(): void
    {
        if (empty(Tinebase_Core::getConfig()->filesdir)) {
            $this->markTestSkipped('filesystem base path not found');
        }

        parent::setUp();

        $this->_rmDir = array();

        $this->_oldFileSystemConfig = clone Tinebase_Config::getInstance()->{Tinebase_Config::FILESYSTEM};
        Tinebase_Core::getConfig()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_MODLOGACTIVE} = true;
        $this->_oldQuota = Tinebase_Config::getInstance()->{Tinebase_Config::QUOTA};

        $this->_controller = new Tinebase_FileSystem();
        $this->_basePath   = '/' . Tinebase_Application::getInstance()->getApplicationByName('Tinebase')->getId() . '/folders/' . Tinebase_Model_Container::TYPE_SHARED;
        
        $this->_controller->initializeApplication(Tinebase_Application::getInstance()->getApplicationByName('Tinebase'));
    }

    /**
     * Tears down the fixture
     * This method is called after a test is executed.
     *
     * @access protected
     */
    protected function tearDown(): void
    {
        Tinebase_Config::getInstance()->{Tinebase_Config::FILESYSTEM} = $this->_oldFileSystemConfig;
        Tinebase_Config::getInstance()->{Tinebase_Config::QUOTA} = $this->_oldQuota;

        Tinebase_FileSystem::getInstance()->resetBackends();

        parent::tearDown();

        Tinebase_FileSystem::getInstance()->clearStatCache();

        if (!empty($this->_rmDir)) {
            try {
                foreach($this->_rmDir as $rmDir) {
                    Tinebase_FileSystem::getInstance()->rmdir($rmDir, true);
                }
            } catch (Exception $e) {
            }
            Tinebase_FileSystem::getInstance()->clearStatCache();
        }

        Tinebase_FileSystem::getInstance()->clearDeletedFilesFromFilesystem(false);
    }
    
    public function testMkdir()
    {
        $basePathNode = $this->_controller->stat($this->_basePath);
        
        $testPath = $this->_basePath . '/PHPUNIT';
        if ($this->_controller->isDir($testPath)) {
            return $testPath;
        }

        $node = $this->_controller->mkdir($testPath);
        Tinebase_FileSystem::flushRefLogs();
        $this->_controller->processRefLogs();
        $this->_controller->clearStatCache();
        
        $this->assertInstanceOf('Tinebase_Model_Tree_Node', $node);
        $this->assertTrue($this->_controller->fileExists($testPath), 'path created by mkdir not found');
        $this->assertTrue($this->_controller->isDir($testPath),      'path created by mkdir is not a directory');
        $this->assertEquals(1, $node->revision);
        static::assertNull($node->deleted_time, 'deleted_time should be null');
        
        return $testPath;
    }

    public function testMkdirRecycle()
    {
        $testPath = $this->testMkdir();

        Tinebase_FileSystem::getInstance()->rmdir($testPath);

        $this->testMkdir();
    }

    /**
     * a deleted node with the same name is not recovered (with its history) but renamed with a counter
     */
    public function testCreateAndRenameToNameOfDeletedNode()
    {
        $testDir = $this->testMkdir();
        $this->_rmDir[] = $testDir;

        // folder: create - delete - create again
        $deletedFolder = $this->_controller->mkdir($testDir . '/folder');
        $this->_controller->rmdir($testDir . '/folder');
        $folder = $this->_controller->mkdir($testDir . '/folder');
        static::assertNotEquals($deletedFolder->getId(), $folder->getId(), 'the deleted folder must not be recovered');
        static::assertEquals('folder', $folder->name);
        $deletedFolder = $this->_controller->get($deletedFolder->getId(), true);
        static::assertEquals('folder (1)', $deletedFolder->name);
        static::assertEquals(1, $deletedFolder->is_deleted);

        // once more: the next counter
        $this->_controller->rmdir($testDir . '/folder');
        $this->_controller->mkdir($testDir . '/folder');
        static::assertEquals('folder (2)', $this->_controller->get($folder->getId(), true)->name);

        // file: the counter is put before the extension, the new file has no history of the deleted one
        $deletedFile = $this->_controller->stat($this->testCreateFile('file.txt', 'old content'));
        $this->_controller->unlink($testDir . '/file.txt');
        $this->testCreateFile('file.txt', 'new');
        $file = $this->_controller->stat($testDir . '/file.txt');
        static::assertNotEquals($deletedFile->getId(), $file->getId(), 'the deleted file must not be recovered');
        static::assertNotEquals($deletedFile->object_id, $file->object_id, 'the new file must get a new file object');
        static::assertEquals(1, $file->revision);
        static::assertEquals('file (1).txt', $this->_controller->get($deletedFile->getId(), true)->name);

        // rename to the name of a deleted file
        $this->_controller->unlink($testDir . '/file.txt');
        $other = $this->_controller->stat($this->testCreateFile('other.txt'));
        $this->_controller->rename($testDir . '/other.txt', $testDir . '/file.txt');
        static::assertEquals($other->getId(), $this->_controller->stat($testDir . '/file.txt')->getId());
        static::assertEquals('file (2).txt', $this->_controller->get($file->getId(), true)->name);

        // file and folder with the same name: the new node has the requested type
        $this->testCreateFile('notes', 'file');
        $this->_controller->unlink($testDir . '/notes');
        $this->_controller->mkdir($testDir . '/notes');
        static::assertTrue($this->_controller->isDir($testDir . '/notes'), 'a deleted file must not become the folder');
        $this->_controller->rmdir($testDir . '/notes');
        $this->testCreateFile('notes', 'file again');
        static::assertTrue($this->_controller->isFile($testDir . '/notes'), 'a deleted folder must not become the file');
    }

    /**
     * the counter of the deleted node: before the extension (not for folders), unique, at most 255 characters
     */
    public function testDeletedNodeNameSuffix()
    {
        $testDir = $this->testMkdir();
        $this->_rmDir[] = $testDir;
        $write = function (string $name, string $content) use ($testDir) {
            $handle = $this->_controller->fopen($testDir . '/' . $name, 'w');
            fwrite($handle, $content);
            $this->_controller->fclose($handle);
            $this->_controller->clearStatCache();
        };
        // create - delete - create again, returns the name of the deleted node
        $recreate = function (string $name, bool $folder = false) use ($testDir, $write) {
            $path = $testDir . '/' . $name;
            if ($folder) {
                $deleted = $this->_controller->mkdir($path);
                $this->_controller->rmdir($path);
                $this->_controller->mkdir($path);
            } else {
                $write($name, 'old');
                $deleted = $this->_controller->stat($path);
                $this->_controller->unlink($path);
                $write($name, 'new');
            }
            $this->_controller->clearStatCache();
            return $this->_controller->get($deleted->getId(), true)->name;
        };

        static::assertSame('Makefile (1)', $recreate('Makefile'));
        static::assertSame('archive.tar (1).gz', $recreate('archive.tar.gz'));
        static::assertSame('.htaccess (1)', $recreate('.htaccess'));
        static::assertSame('v1.2 (1)', $recreate('v1.2', true), 'no extension for folders');

        // the name with counter 1 is taken by a live file
        $write('taken (1).txt', 'live');
        static::assertSame('taken (2).txt', $recreate('taken.txt'));
        static::assertSame('live', file_get_contents('tine20://' . $testDir . '/taken (1).txt'));

        // 255 characters: the name is shortened, the counter and the extension stay
        $long = str_repeat('ä', 251) . '.txt';
        $name = $recreate($long);
        static::assertSame(255, mb_strlen($name));
        static::assertSame(str_repeat('ä', 247) . ' (1).txt', $name);
    }

    public function testMkdirFailAppId()
    {
        try {
            $this->_controller->mkdir('/shalalala');
            static::fail('it should not be possible to create a path like /shalalala');
        } catch (Tinebase_Exception_InvalidArgument $teia) {
            static::assertEquals('path needs to start with /appId/folders/...', $teia->getMessage());
        }
    }

    public function testMkdirFailFoldersPart()
    {
        try {
            $path = '/' . Tinebase_Core::getTinebaseId() . '/shalalala';
            $this->_controller->mkdir($path);
            static::fail('it should not be possible to create a path like ' . $path);
        } catch (Tinebase_Exception_InvalidArgument $teia) {
            static::assertEquals('path needs to start with /appId/folders/...', $teia->getMessage());
        }
    }
    
    public function testDirectoryHashUpdate()
    {
        $testPath = $this->testMkdir();
        
        $basePathNode = $this->_controller->stat($testPath);
        
        $this->assertEquals(1, $basePathNode->revision);
        $this->assertNotEmpty($basePathNode->hash);
        
        $testNode = $this->_controller->mkdir($testPath . '/phpunit');
        Tinebase_FileSystem::flushRefLogs();
        $this->_controller->processRefLogs();
        $this->_controller->clearStatCache();
        
        $this->assertEquals(1, $testNode->revision);
        $this->assertNotEmpty($testNode->hash);
        $this->assertNotEquals($basePathNode->hash, $this->_controller->stat($testPath)->hash);
    }

    public function testFlySystemWebDav()
    {
        $oldClientClass = Tinebase_Model_Tree_FlySystem_AdapterConfig_WebDAV::$clientClass;
        $raii = $this->_addCleanup(fn() => Tinebase_Model_Tree_FlySystem_AdapterConfig_WebDAV::$clientClass = $oldClientClass);
        Tinebase_Model_Tree_FlySystem_AdapterConfig_WebDAV::$clientClass = Tinebase_FileSystem_FlySystem_SabreDavClientMock::class;

        Tinebase_FileSystem_FlySystem_SabreDavClientMock::$callBack = function() {
            static $calls = 0;
            static $time = null;
            if (!$time) {
                $time = date('Y-m-d H:i:s');
            }
            switch ($calls++) {
                case 0:
                    $response = '<?xml version="1.0" encoding="utf-8" ?>
<multistatus xmlns="DAV:">
    <response>
        <href>/</href>
        <propstat>
            <prop>
                <iscollection>1</iscollection>
                <resourcetype>
                    <collection/>
                </resourcetype>
                <displayname>/</displayname>
                <getlastmodified>' . $time . '</getlastmodified>
            </prop>
            <status>HTTP/1.1 200 OK</status>
        </propstat>
    </response>
</multistatus>';
                    return new \Sabre\HTTP\Response(207, [
                            'Content-Type' => 'text/xml; charset="utf-8"',
                            'Content-Length' => strlen($response),
                        ], $response);

                case 1:
                    $response = '<?xml version="1.0" encoding="utf-8" ?>
<multistatus xmlns="DAV:">
    <response>
        <href>/</href>
        <propstat>
            <prop>
                <iscollection>1</iscollection>
                <resourcetype>
                    <collection/>
                </resourcetype>
                <displayname>/</displayname>
                <getlastmodified>' . $time . '</getlastmodified>
            </prop>
            <status>HTTP/1.1 200 OK</status>
        </propstat>
    </response>
    <response>
        <href>/test.txt</href>
        <propstat>
            <prop>
                <displayname>test.txt</displayname>
                <iscollection>0</iscollection>
                <resourcetype/>
                <getlastmodified>' . $time . '</getlastmodified>
                <getcontenttype>text/text</getcontenttype>
                <getcontentlength>23</getcontentlength>
            </prop>
            <status>HTTP/1.1 200 OK</status>
        </propstat>
    </response>
</multistatus>';
                    return new \Sabre\HTTP\Response(207, [
                        'Content-Type' => 'text/xml; charset="utf-8"',
                        'Content-Length' => strlen($response),
                    ], $response);
                case 2:
                    return new \Sabre\HTTP\Response(200, [
                        'Content-Type' => 'text/xml; charset="utf-8"',
                        'Content-Length' => 23,
                    ], join('', array_fill(0, 23, 'a')));
            }
        };

        $flySystem = Tinebase_Controller_Tree_FlySystem::getInstance()->create(new Tinebase_Model_Tree_FlySystem([
            Tinebase_Model_Tree_FlySystem::FLD_NAME => 'unittest',
            Tinebase_Model_Tree_FlySystem::FLD_ADAPTER_CONFIG_CLASS => Tinebase_Model_Tree_FlySystem_AdapterConfig_WebDAV::class,
            Tinebase_Model_Tree_FlySystem::FLD_ADAPTER_CONFIG => new Tinebase_Model_Tree_FlySystem_AdapterConfig_WebDAV([
                Tinebase_Model_Tree_FlySystem_AdapterConfig_WebDAV::FLD_URL => 'http://unittest.test',
                Tinebase_Model_Tree_FlySystem_AdapterConfig_WebDAV::FLD_USERNAME => 'user',
                Tinebase_Model_Tree_FlySystem_AdapterConfig_WebDAV::FLD_PWD => 'secret',
            ]),
            Tinebase_Model_Tree_FlySystem::FLD_SYNC_ACCOUNT => $this->_originalTestUser->getId(),
        ]));

        $row = Tinebase_Core::getDb()->select()->from(SQL_TABLE_PREFIX . Tinebase_Model_Tree_FlySystem::TABLE_NAME)
            ->where('id = "' . $flySystem->getId() . '"')->query()->fetch(Zend_Db::FETCH_ASSOC);
        $this->assertStringNotContainsString(Tinebase_Model_Tree_FlySystem_AdapterConfig_WebDAV::FLD_PWD . '":"secret"',
            $row[Tinebase_Model_Tree_FlySystem::FLD_ADAPTER_CONFIG]);

        $this->assertNull($flySystem->{Tinebase_Model_Tree_FlySystem::FLD_ADAPTER_CONFIG}
            ->{Tinebase_Model_Tree_FlySystem_AdapterConfig_WebDAV::FLD_PWD});
        $this->assertSame('secret', $flySystem->{Tinebase_Model_Tree_FlySystem::FLD_ADAPTER_CONFIG}
            ->getPasswordFromProperty(Tinebase_Model_Tree_FlySystem_AdapterConfig_WebDAV::FLD_PWD));

        $node = $this->_controller->mkdir($this->_basePath . '/flysystem');
        $node->flysystem = $flySystem->getId();
        $node->flypath = '/';

        $node = $this->_controller->update($node);
        $this->assertSame($flySystem->getId(), $node->flysystem);
        $this->assertSame('/', $node->flypath);

        $this->_controller->syncFlySystem($node);
        $this->_controller->clearStatCache($this->_basePath . '/flysystem/test.txt');
        $fileNode = $this->_controller->stat($this->_basePath . '/flysystem/test.txt');
        $this->_controller->clearStatCache($this->_basePath . '/flysystem/test.txt');
        \Tinebase_FileSystem::$syncFlySystemRecursionCache = [];

        $this->_controller->syncFlySystem($node);
        $unchangedFileNode = $this->_controller->stat($this->_basePath . '/flysystem/test.txt');
        $this->assertSame($fileNode->seq, $unchangedFileNode->seq);

        $raii();
    }

    public static function setupFlySystemLocal(): string
    {
        Tinebase_Config::getInstance()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_FLYSYSTEM_LOCAL_BASE_PATHS} = [
            $basePath = realpath(Tinebase_Config::getInstance()->filesdir),
        ];

        if (is_dir($basePath . '/flysystem')) {
            exec('rm -rf ' . $basePath. '/flysystem');
        }
        exec('mkdir ' . $basePath. '/flysystem');

        return $basePath;
    }

    public function testCreateFlysystemDir()
    {
        $basePath = static::setupFlySystemLocal();
        
        $flySystem = Tinebase_Controller_Tree_FlySystem::getInstance()->create(new Tinebase_Model_Tree_FlySystem([
            Tinebase_Model_Tree_FlySystem::FLD_NAME => 'unittest',
            Tinebase_Model_Tree_FlySystem::FLD_ADAPTER_CONFIG_CLASS => Tinebase_Model_Tree_FlySystem_AdapterConfig_Local::class,
            Tinebase_Model_Tree_FlySystem::FLD_ADAPTER_CONFIG => new Tinebase_Model_Tree_FlySystem_AdapterConfig_Local([
                Tinebase_Model_Tree_FlySystem_AdapterConfig_Local::FLD_BASE_PATH => $basePath . '/flysystem/',
            ]),
            Tinebase_Model_Tree_FlySystem::FLD_SYNC_ACCOUNT => $this->_originalTestUser->getId(),
        ]));

        $node = $this->_controller->mkdir($this->_basePath . '/flysystem');
        $node->flysystem = $flySystem->getId();
        $node->flypath = '/';

        $node = $this->_controller->update($node);
        $this->assertSame($flySystem->getId(), $node->flysystem);
        $this->assertSame('/', $node->flypath);

        $data = 'shalalalu';
        file_put_contents('tine20://' . $this->_basePath . '/flysystem/test.txt', $data);

        $path = Tinebase_Config::getInstance()->filesdir . '/flysystem/test.txt';
        $this->assertTrue(file_exists($path));
        $this->assertSame($data, file_get_contents($path));

        $node = $this->_controller->stat($this->_basePath . '/flysystem/test.txt');
        $this->assertSame(1, (int)$node->revision);
        $this->assertSame(['1'], $node->available_revisions);
        $oldHash = $node->hash;

        $node = $this->_controller->mkdir($this->_basePath . '/flysystem/subdir');
        $this->assertSame($flySystem->getId(), $node->flysystem);
        $this->assertSame('/subdir', $node->flypath);
        $path = Tinebase_Config::getInstance()->filesdir . '/flysystem/subdir';
        $this->assertTrue(is_dir($path));

        $data = 'lorem ipsum';
        file_put_contents('tine20://' . $this->_basePath . '/flysystem/test.txt', $data);
        $this->assertSame($data, file_get_contents($basePath. '/flysystem/test.txt'));
        $node = $this->_controller->get($node->getId());
        $this->assertSame(1, (int)$node->revision);
        $this->assertSame(['1'], $node->available_revisions);
        $this->assertNotSame($oldHash, $node->hash);

        file_put_contents('tine20://' . $this->_basePath . '/flysystem/subdir/test.txt', $data);

        $path = $basePath . '/flysystem/subdir/test.txt';
        $this->assertTrue(file_exists($path));
        $this->assertSame($data, file_get_contents($path));

        $this->assertTrue($this->_controller->rmdir($this->_basePath . '/flysystem/subdir', true));
        $this->assertFalse(file_exists($basePath . '/flysystem/subdir'));
        $this->assertFalse(file_exists($path));

        $this->assertSame(0, $this->_controller->clearDeletedFilesFromDatabase());
    }

    public function testDeleteFlySystem()
    {
        $basePath = static::setupFlySystemLocal();

        $flySystem = Tinebase_Controller_Tree_FlySystem::getInstance()->create(new Tinebase_Model_Tree_FlySystem([
            Tinebase_Model_Tree_FlySystem::FLD_NAME => 'unittest',
            Tinebase_Model_Tree_FlySystem::FLD_ADAPTER_CONFIG_CLASS => Tinebase_Model_Tree_FlySystem_AdapterConfig_Local::class,
            Tinebase_Model_Tree_FlySystem::FLD_ADAPTER_CONFIG => new Tinebase_Model_Tree_FlySystem_AdapterConfig_Local([
                Tinebase_Model_Tree_FlySystem_AdapterConfig_Local::FLD_BASE_PATH => $basePath . '/flysystem/',
            ]),
            Tinebase_Model_Tree_FlySystem::FLD_SYNC_ACCOUNT => $this->_originalTestUser->getId(),
        ]));

        $node = $this->_controller->mkdir($this->_basePath . '/flysystem');
        $node->flysystem = $flySystem->getId();
        $node->flypath = '/';
        $this->_controller->update($node);

        $this->_controller->mkdir($this->_basePath . '/flysystem/subdir');
        file_put_contents('tine20://' . $this->_basePath . '/flysystem/test.txt', 'lorem');
        file_put_contents('tine20://' . $this->_basePath . '/flysystem/subdir/test.txt', 'ipsum');
        $this->_controller->unlink($this->_basePath . '/flysystem/subdir/test.txt');
        file_put_contents('tine20://' . $this->_basePath . '/flysystem/subdir/test2.txt', 'dolor');

        Tinebase_Controller_Tree_FlySystem::getInstance()->delete([$flySystem->getId()]);

        $this->assertSame([], Tinebase_Controller_Tree_FlySystem::getInstance()->has([$flySystem->getId()]));
        $this->assertSame(0, (int)Tinebase_Core::getDb()->select()
            ->from(SQL_TABLE_PREFIX . 'tree_fileobjects', new Zend_Db_Expr('count(*)'))
            ->where('flysystem = ?', $flySystem->getId())->query()->fetchColumn(),
            'file objects of the flysystem should be purged');
        $this->_controller->clearStatCache();
        $this->assertFalse($this->_controller->fileExists($this->_basePath . '/flysystem'),
            'mount point should be purged');

        // only the mount configuration is deleted, not the data in the flysystem
        $this->assertSame('lorem', file_get_contents($basePath . '/flysystem/test.txt'));
        $this->assertSame('dolor', file_get_contents($basePath . '/flysystem/subdir/test2.txt'));
    }

    /**
     * mount configurations contain remote urls, user names and credential cache ids: admin only.
     * file access through a mount point (internal usage) must keep working for everybody
     */
    public function testFlySystemConfigNeedsAdminRight()
    {
        $basePath = static::setupFlySystemLocal();
        $ctrl = Tinebase_Controller_Tree_FlySystem::getInstance();

        $flySystem = $ctrl->create(new Tinebase_Model_Tree_FlySystem([
            Tinebase_Model_Tree_FlySystem::FLD_NAME => 'unittest',
            Tinebase_Model_Tree_FlySystem::FLD_ADAPTER_CONFIG_CLASS => Tinebase_Model_Tree_FlySystem_AdapterConfig_Local::class,
            Tinebase_Model_Tree_FlySystem::FLD_ADAPTER_CONFIG => new Tinebase_Model_Tree_FlySystem_AdapterConfig_Local([
                Tinebase_Model_Tree_FlySystem_AdapterConfig_Local::FLD_BASE_PATH => $basePath . '/flysystem/',
            ]),
            Tinebase_Model_Tree_FlySystem::FLD_SYNC_ACCOUNT => $this->_originalTestUser->getId(),
        ]));
        $this->assertSame('unittest', $ctrl->get($flySystem->getId())->{Tinebase_Model_Tree_FlySystem::FLD_NAME},
            'admin can read mount configuration');

        $fmBasePath = '/' . Tinebase_Application::getInstance()->getApplicationByName(Filemanager_Config::APP_NAME)
            ->getId() . '/folders/' . Tinebase_Model_Container::TYPE_SHARED;
        $node = $this->_controller->createAclNode($fmBasePath . '/flysystem');
        $node->flysystem = $flySystem;
        $node->flypath = '/';
        $node = $this->_controller->update($node);
        file_put_contents($basePath . '/flysystem/a.txt', 'unittest');
        $this->_controller->syncFlySystem($node);
        $this->_controller->clearStatCache();

        Tinebase_Core::setUser($this->_personas['jmcblack']);
        $this->assertFalse(Tinebase_Core::getUser()->hasRight(Tinebase_Config::APP_NAME, Tinebase_Acl_Rights::ADMIN));

        // mounted folders stay usable, their json must not contain the mount configuration
        $fmJson = new Filemanager_Frontend_Json();
        $result = $fmJson->searchNodes([
            ['field' => 'path', 'operator' => 'equals', 'value' => '/shared/flysystem/'],
        ], []);
        $this->assertSame(['a.txt'], array_column($result['results'], 'name'));
        $this->assertFalse(is_array($result['results'][0]['flysystem']), 'mount configuration in node json');
        $result = $fmJson->searchNodes([
            ['field' => 'path', 'operator' => 'equals', 'value' => '/shared/'],
        ], []);
        foreach ($result['results'] as $nodeData) {
            $this->assertFalse(is_array($nodeData['flysystem'] ?? null), 'mount configuration in node json');
        }

        // internal usage
        $this->assertInstanceOf(\League\Flysystem\Filesystem::class,
            Tinebase_Controller_Tree_FlySystem::getFlySystem($flySystem->getId()));
        $this->assertTrue($ctrl->doRightChecks(), 'right checks need to be switched on again');

        // NOTE: a denied write action rolls back the transaction of the test, so these checks come last
        $newMount = new Tinebase_Model_Tree_FlySystem([
            Tinebase_Model_Tree_FlySystem::FLD_NAME => 'unittest2',
            Tinebase_Model_Tree_FlySystem::FLD_ADAPTER_CONFIG_CLASS => Tinebase_Model_Tree_FlySystem_AdapterConfig_Local::class,
            Tinebase_Model_Tree_FlySystem::FLD_ADAPTER_CONFIG => new Tinebase_Model_Tree_FlySystem_AdapterConfig_Local([
                Tinebase_Model_Tree_FlySystem_AdapterConfig_Local::FLD_BASE_PATH => $basePath . '/flysystem/',
            ]),
            Tinebase_Model_Tree_FlySystem::FLD_SYNC_ACCOUNT => $this->_personas['jmcblack']->getId(),
        ]);
        $actions = [
            'get'    => fn() => $ctrl->get($flySystem->getId()),
            'getAll' => fn() => $ctrl->getAll(),
            'search' => fn() => $ctrl->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
                Tinebase_Model_Tree_FlySystem::class, [])),
            'create' => fn() => $ctrl->create($newMount),
            'update' => fn() => $ctrl->update($flySystem),
            'delete' => fn() => $ctrl->delete([$flySystem->getId()]),
        ];
        foreach ($actions as $action => $fn) {
            try {
                $fn();
                $this->fail($action . ' of flysystem mount configuration is possible without admin right');
            } catch (Tinebase_Exception_AccessDenied) {
            }
        }
    }

    public function testFlySystemSyncOtherUser()
    {
        $basePath = static::setupFlySystemLocal();

        $flySystem = Tinebase_Controller_Tree_FlySystem::getInstance()->create(new Tinebase_Model_Tree_FlySystem([
            Tinebase_Model_Tree_FlySystem::FLD_NAME => 'unittest',
            Tinebase_Model_Tree_FlySystem::FLD_ADAPTER_CONFIG_CLASS => Tinebase_Model_Tree_FlySystem_AdapterConfig_Local::class,
            Tinebase_Model_Tree_FlySystem::FLD_ADAPTER_CONFIG => new Tinebase_Model_Tree_FlySystem_AdapterConfig_Local([
                Tinebase_Model_Tree_FlySystem_AdapterConfig_Local::FLD_BASE_PATH => $basePath . '/flysystem/',
            ]),
            Tinebase_Model_Tree_FlySystem::FLD_SYNC_ACCOUNT => $this->_personas['sclever']->getId(),
        ]));

        $this->_basePath   = '/' . Tinebase_Application::getInstance()->getApplicationByName(Filemanager_Config::APP_NAME)->getId() . '/folders/' . Tinebase_Model_Container::TYPE_SHARED;

        $grants = Tinebase_Model_Grants::getDefaultGrants();
        $grants = $grants->filter(fn($grant) => $grant->account_type === 'user');
        $node = $this->_controller->createAclNode($this->_basePath . '/flysystem', $grants);
        $node->flysystem = $flySystem;
        $node->flypath = '/';
        $node = $this->_controller->update($node);
        $this->assertSame($flySystem->getId(), $node->flysystem);
        $this->assertSame('/', $node->flypath);

        $path = $basePath . '/flysystem/';
        mkdir($path . 'a');
        file_put_contents($path .'a/b', 'unittest');

        Tinebase_Core::setUser($this->_personas['jmcblack']);

        $this->_controller->clearStatCache();
        $this->_controller->syncFlySystem($node);
        $this->_controller->clearStatCache();

        $node = $this->_controller->stat($this->_basePath . '/flysystem/a');
        $this->assertSame($flySystem->getId(), $node->flysystem);
        $this->assertSame('/a', $node->flypath);
        $this->assertSame($this->_personas['sclever']->getId(), $node->created_by);
        $this->assertNull($node->last_modified_by);

        $node = $this->_controller->stat($this->_basePath . '/flysystem/a/b');
        $this->assertSame($flySystem->getId(), $node->flysystem);
        $this->assertSame('/a/b', $node->flypath);
        $this->assertSame('unittest', file_get_contents('tine20://' . $this->_basePath . '/flysystem/a/b'));
        $this->assertSame($this->_personas['sclever']->getId(), $node->created_by);
        $this->assertSame($this->_personas['sclever']->getId(), $node->last_modified_by);
    }

    public function testFlySystemSync()
    {
        $basePath = static::setupFlySystemLocal();

        $flySystem = Tinebase_Controller_Tree_FlySystem::getInstance()->create(new Tinebase_Model_Tree_FlySystem([
            Tinebase_Model_Tree_FlySystem::FLD_NAME => 'unittest',
            Tinebase_Model_Tree_FlySystem::FLD_ADAPTER_CONFIG_CLASS => Tinebase_Model_Tree_FlySystem_AdapterConfig_Local::class,
            Tinebase_Model_Tree_FlySystem::FLD_ADAPTER_CONFIG => new Tinebase_Model_Tree_FlySystem_AdapterConfig_Local([
                Tinebase_Model_Tree_FlySystem_AdapterConfig_Local::FLD_BASE_PATH => $basePath. '/flysystem/',
            ]),
            Tinebase_Model_Tree_FlySystem::FLD_SYNC_ACCOUNT => $this->_personas['sclever']->getId(),
        ]));

        $node = $this->_controller->mkdir($this->_basePath . '/flysystem');

        $this->_controller->mkdir($this->_basePath . '/flysystem/a');
        $this->_controller->createFileTreeNode($this->_controller->stat($this->_basePath . '/flysystem/a'), 'b');
        $this->_controller->mkdir($this->_basePath . '/flysystem/a/c');
        $this->_controller->createFileTreeNode($this->_controller->stat($this->_basePath . '/flysystem/a/c'), 'd');
        $this->_controller->mkdir($this->_basePath . '/flysystem/a/c/e');
        $this->_controller->createFileTreeNode($this->_controller->stat($this->_basePath . '/flysystem/a/c/e'), 'f');

        $path = $basePath . '/flysystem/';
        mkdir($path . 'a');
        file_put_contents($path .'a/b', 'unittest');
        mkdir($path . 'z');
        file_put_contents($path .'z/y', 'unittest');
        mkdir($path . 'z/x');
        file_put_contents($path .'z/x/w', 'unittest');

        $node->flysystem = $flySystem;
        $node->flypath = '/';
        $node = $this->_controller->update($node);
        $this->assertSame($flySystem->getId(), $node->flysystem);
        $this->assertSame('/', $node->flypath);

        $this->_controller->syncFlySystem($node);
        $this->_controller->clearStatCache();

        $node = $this->_controller->stat($this->_basePath . '/flysystem/a');
        $this->assertSame($flySystem->getId(), $node->flysystem);
        $this->assertSame('/a', $node->flypath);

        $node = $this->_controller->stat($this->_basePath . '/flysystem/a/b');
        $this->assertSame($flySystem->getId(), $node->flysystem);
        $this->assertSame('/a/b', $node->flypath);
        $this->assertSame('unittest', file_get_contents('tine20://' . $this->_basePath . '/flysystem/a/b'));

        $this->assertFalse($this->_controller->fileExists($this->_basePath . '/flysystem/a/c'));
        $this->assertFalse($this->_controller->fileExists($this->_basePath . '/flysystem/a/c/d'));
        $this->assertFalse($this->_controller->fileExists($this->_basePath . '/flysystem/a/c/e'));
        $this->assertFalse($this->_controller->fileExists($this->_basePath . '/flysystem/a/c/e/f'));

        $node = $this->_controller->stat($this->_basePath . '/flysystem/z');
        $this->assertSame($flySystem->getId(), $node->flysystem);
        $this->assertSame('/z', $node->flypath);
        $this->assertNull($node->last_modified_by);
        $this->assertSame($this->_personas['sclever']->getId(), $node->created_by);

        $node = $this->_controller->stat($this->_basePath . '/flysystem/z/y');
        $this->assertSame($flySystem->getId(), $node->flysystem);
        $this->assertSame('/z/y', $node->flypath);
        $this->assertSame('unittest', file_get_contents('tine20://' . $this->_basePath . '/flysystem/z/y'));
        $this->assertSame($this->_personas['sclever']->getId(), $node->created_by);
        $this->assertSame($this->_personas['sclever']->getId(), $node->last_modified_by);

        $node = $this->_controller->stat($this->_basePath . '/flysystem/z/x');
        $this->assertSame($flySystem->getId(), $node->flysystem);
        $this->assertSame('/z/x', $node->flypath);
        $this->assertSame($this->_personas['sclever']->getId(), $node->created_by);
        $this->assertNull($node->last_modified_by);

        $node = $this->_controller->stat($this->_basePath . '/flysystem/z/x/w');
        $this->assertSame($flySystem->getId(), $node->flysystem);
        $this->assertSame('/z/x/w', $node->flypath);
        $this->assertSame('unittest', file_get_contents('tine20://' . $this->_basePath . '/flysystem/z/x/w'));
        $this->assertSame($this->_personas['sclever']->getId(), $node->created_by);
        $this->assertSame($this->_personas['sclever']->getId(), $node->last_modified_by);
    }

    /**
     * an external file is replaced by a folder with the same name (and the other way round)
     */
    public function testFlySystemSyncTypeChanged()
    {
        $basePath = static::setupFlySystemLocal();
        $flySystem = Tinebase_Controller_Tree_FlySystem::getInstance()->create(new Tinebase_Model_Tree_FlySystem([
            Tinebase_Model_Tree_FlySystem::FLD_NAME => 'unittest',
            Tinebase_Model_Tree_FlySystem::FLD_ADAPTER_CONFIG_CLASS => Tinebase_Model_Tree_FlySystem_AdapterConfig_Local::class,
            Tinebase_Model_Tree_FlySystem::FLD_ADAPTER_CONFIG => new Tinebase_Model_Tree_FlySystem_AdapterConfig_Local([
                Tinebase_Model_Tree_FlySystem_AdapterConfig_Local::FLD_BASE_PATH => $basePath . '/flysystem/',
            ]),
            Tinebase_Model_Tree_FlySystem::FLD_SYNC_ACCOUNT => $this->_personas['sclever']->getId(),
        ]));
        $path = $basePath . '/flysystem/';
        file_put_contents($path . 'k', 'file');
        mkdir($path . 'm');
        file_put_contents($path . 'm/n', 'file');

        $node = $this->_controller->mkdir($this->_basePath . '/flysystem');
        $node->flysystem = $flySystem;
        $node->flypath = '/';
        $node = $this->_controller->update($node);
        $sync = function () use ($node) {
            Tinebase_FileSystem::$syncFlySystemRecursionCache = [];
            $this->_controller->syncFlySystem($node);
            $this->_controller->clearStatCache();
        };
        $sync();
        $this->assertTrue($this->_controller->isFile($this->_basePath . '/flysystem/k'));
        $this->assertTrue($this->_controller->isDir($this->_basePath . '/flysystem/m'));

        unlink($path . 'k');
        mkdir($path . 'k');
        file_put_contents($path . 'k/l', 'file');
        unlink($path . 'm/n');
        rmdir($path . 'm');
        file_put_contents($path . 'm', 'file');
        $sync();
        $this->assertTrue($this->_controller->isDir($this->_basePath . '/flysystem/k'), 'k should be a folder now');
        $this->assertTrue($this->_controller->isFile($this->_basePath . '/flysystem/k/l'));
        $this->assertTrue($this->_controller->isFile($this->_basePath . '/flysystem/m'), 'm should be a file now');
        $this->assertSame('file', file_get_contents('tine20://' . $this->_basePath . '/flysystem/m'));

        // and back: the deleted nodes of the other type are not recovered
        unlink($path . 'k/l');
        rmdir($path . 'k');
        file_put_contents($path . 'k', 'file again');
        $sync();
        $this->assertTrue($this->_controller->isFile($this->_basePath . '/flysystem/k'), 'k should be a file again');
        $this->assertSame('file again', file_get_contents('tine20://' . $this->_basePath . '/flysystem/k'));
    }

    /**
     * test copying directory to existing directory
     */
    public function testCopyDirectoryToExistingDirectory()
    {
        $sourcePath      = $this->testMkdir();
        $destinationPath = $this->_basePath . '/TESTCOPY2';
        $this->_controller->mkdir($destinationPath);
        
        $createdNode = $this->_controller->copy($sourcePath, $destinationPath);
        
        $this->assertNotEquals($this->_controller->stat($sourcePath)->getId(), $createdNode->getId());
        $this->assertEquals(Tinebase_Model_Tree_FileObject::TYPE_FOLDER, $createdNode->type);
        $this->assertEquals($this->_controller->stat($sourcePath)->name, $createdNode->name);
        $this->assertTrue($this->_controller->fileExists($this->_basePath . '/TESTCOPY2/PHPUNIT'));
    }
    
    /**
     * test copying file to existing directory
     */
    public function testCopyFileToExistingDirectory()
    {
        $sourcePath      = $this->testCreateFile();
        $destinationPath = $this->_basePath . '/TESTCOPY2';
        $this->_controller->mkdir($destinationPath);
        
        $createdNode = $this->_controller->copy($sourcePath, $destinationPath);
        
        $this->assertNotEquals($this->_controller->stat($sourcePath)->getId(), $createdNode->getId());
        $this->assertEquals(Tinebase_Model_Tree_FileObject::TYPE_FILE, $createdNode->type);
        $this->assertEquals($this->_controller->stat($sourcePath)->name, $createdNode->name);
        $this->assertTrue($this->_controller->fileExists($this->_basePath . '/TESTCOPY2/' . basename($sourcePath)));
    }
    
    /**
     * test copying file to existing directory and change name
     */
    public function testCopyFileToExistingDirectoryAndChangeName()
    {
        $sourcePath      = $this->testCreateFile();
        $destinationPath = $this->_basePath . '/TESTCOPY2/phpunit2.txt';

        $this->_controller->mkdir($this->_basePath . '/TESTCOPY2');
        
        $createdNode = $this->_controller->copy($sourcePath, $destinationPath);
        
        $this->assertNotEquals($this->_controller->stat($sourcePath)->getId(), $createdNode->getId());
        $this->assertEquals(Tinebase_Model_Tree_FileObject::TYPE_FILE, $createdNode->type);
        $this->assertEquals(basename($destinationPath), $createdNode->name);
        $this->assertTrue($this->_controller->fileExists($this->_basePath . '/TESTCOPY2/' . basename($destinationPath)));
    }
    
    /**
     * test copying directory to existing directory
     */
    public function testCopySourceAndDestinationTheSame()
    {
        $sourcePath      = $this->testCreateFile();
        $destinationPath = $this->testMkdir();
        
        $this->expectException('Tinebase_Exception_UnexpectedValue');

        $this->_controller->copy($sourcePath, $destinationPath);
    }
    
    public function testRename()
    {
        $testPath = $this->testMkdir();
        $this->testCreateFile();
    
        $testPath2 = $testPath . '/RENAMED';
        Tinebase_FileSystem::getInstance()->mkdir($testPath2);
    
        Tinebase_FileSystem::getInstance()->rename($testPath . '/phpunit.txt', $testPath2 . '/phpunit2.txt');
    
        $nameOfChildren = Tinebase_FileSystem::getInstance()->scanDir($testPath)->name;
        $this->assertFalse(in_array('phpunit.txt', $nameOfChildren));

        $nameOfChildren = Tinebase_FileSystem::getInstance()->scanDir($testPath2)->name;
        $this->assertTrue(in_array('phpunit2.txt', $nameOfChildren));
    }
    
    public function testRmdir()
    {
        $testPath = $this->testMkdir();
    
        $result = $this->_controller->rmdir($testPath);
    
        $this->assertTrue($result,                                    'wrong result for rmdir command');
        $this->assertFalse($this->_controller->fileExists($testPath), 'failed to delete directory');

        return $testPath;
    }

    public function testRecreateDir()
    {
        $testPath = $this->testRmdir();

        $node = $this->_controller->mkdir($testPath);
        $this->assertTrue($this->_controller->isDir($testPath),      'path created by mkdir is not a directory');

        $this->assertEquals(1, $node->revision);
    }
    
    public function testScandir()
    {
        $this->testMkdir();
        
        $children = $this->_controller->scanDir($this->_basePath)->name;
        
        $this->assertTrue(in_array('PHPUNIT', $children));
    }
    
    public function testStat()
    {
        $this->testCreateFile();
    
        $node = $this->_controller->stat($this->_basePath . '/PHPUNIT/phpunit.txt');
    
        $this->assertEquals(Tinebase_Model_Tree_FileObject::TYPE_FILE, $node->type);
        $this->assertEquals('phpunit.txt', $node->name);
        $this->assertEquals(7, $node->size);
    }
    
    /**
     * test for isDir with existing directory 
     */
    public function testIsDir()
    {
        $this->testMkdir();
        
        $result = $this->_controller->isDir($this->_basePath . '/PHPUNIT');
        
        $this->assertTrue($result);

        $result = $this->_controller->isFile($this->_basePath . '/PHPUNIT');
    
        $this->assertFalse($result);
    }
    
    /**
     * test for isDir with non existing directory
     */
    public function testIsDirNotExisting()
    {
        $result = $this->_controller->isDir($this->_basePath . '/PHPUNITNotExisting');
        
        $this->assertFalse($result);
    }
    
    public function testCreateFile($_name = 'phpunit.txt', $_data = null)
    {
        $testDir  = $this->testMkdir();
        $testFile = $_name;
        $testPath = $testDir . '/' . $testFile;

        $basePathNode = $this->_controller->stat($testDir);
        $this->assertEquals(1, $basePathNode->revision);

        $handle = $this->_controller->fopen($testPath, 'x');
        
        $this->assertEquals('resource', gettype($handle), 'opening file failed');

        if (null === $_data) $_data = 'phpunit';
        $written = fwrite($handle, $_data);
        
        $this->assertEquals(strlen($_data), $written);
        
        $this->_controller->fclose($handle);
        Tinebase_FileSystem::flushRefLogs();
        $this->_controller->processRefLogs();
        $this->_controller->clearStatCache();

        $children = $this->_controller->scanDir($testDir)->name;

        $updatedBasePathNode = $this->_controller->stat($testDir);

        $this->assertcontains($testFile, $children);
        $this->assertEquals(1, $updatedBasePathNode->revision);
        $this->assertNotEquals($basePathNode->hash, $updatedBasePathNode->hash);
        
        return $testPath;
    }

    /**
     * the download of a node: streamed with its name (RFC 6266) and nosniff - the virus scan blocks it (hidden for
     * others than the uploader, pending, quarantined)
     */
    public function testDownloadResponseAndBlocker()
    {
        $path = $this->testCreateFile('Groß phpunit.txt', 'download content');
        $node = $this->_controller->stat($path);

        $this->assertNull($node->getDownloadBlocker());
        $response = $this->_controller->getDownloadResponse($node);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('download content', (string)$response->getBody());
        $this->assertSame((string)strlen('download content'), $response->getHeaderLine('Content-Length'));
        $this->assertSame(
            Tinebase_Helper::getContentDisposition('Groß phpunit.txt'),
            $response->getHeaderLine('Content-Disposition')
        );
        $this->assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));

        $node->is_quarantined = 1;
        $this->assertSame(Tinebase_Model_Tree_Node::DOWNLOAD_BLOCKER_QUARANTINED, $node->getDownloadBlocker());
        $node->is_quarantined = 0;
        $node->avscan_pending = Tinebase_Model_Tree_FileObject::AVSCAN_PENDING_NEW_REVISION;
        $this->assertNull($node->getDownloadBlocker(), 'the uploader gets the content');

        Tinebase_Core::setUser($this->_personas['sclever']);
        try {
            $this->assertSame(
                Tinebase_Model_Tree_Node::DOWNLOAD_BLOCKER_AV_SCAN_PENDING,
                $node->getDownloadBlocker()
            );
            $node->avscan_pending = Tinebase_Model_Tree_FileObject::AVSCAN_PENDING_NEW_FILE;
            $this->assertSame(Tinebase_Model_Tree_Node::DOWNLOAD_BLOCKER_HIDDEN, $node->getDownloadBlocker());
        } finally {
            Tinebase_Core::setUser($this->_originalTestUser);
        }
    }

    /**
     * every HTTP download of a node (Tinebase_Frontend_Http_Abstract::_downloadFileNode(): Filemanager by path or
     * id, record attachments, download links) checks the virus scan - of the revision that is downloaded
     */
    public function testDownloadFileNodeChecksTheVirusScan()
    {
        $path = $this->testCreateFile('scanned.txt', 'revision 1');
        $handle = $this->_controller->fopen($path, 'w');
        fwrite($handle, 'revision 2');
        $this->_controller->fclose($handle);

        $uit = new class extends Tinebase_Frontend_Http {
            protected function _handleFailure($code = Tinebase_Server_Abstract::HTTP_ERROR_CODE_INTERNAL_SERVER_ERROR)
            {
                // the original sends the header and dies
                throw new LogicException('request failed', $code);
            }

            public function download(Tinebase_Model_Tree_Node $node, string $path, ?int $revision): string
            {
                ob_start();
                try {
                    $this->_downloadFileNode($node, Tinebase_Model_Tree_Node_Path::STREAMWRAPPERPREFIX . $path,
                        $revision, true);
                } finally {
                    $content = ob_get_clean();
                }
                return $content;
            }
        };
        $fs = Tinebase_FileSystem::getInstance();
        $download = function (?int $revision = null) use ($uit, $fs, $path): string|int {
            $fs->clearStatCache();
            try {
                return $uit->download($fs->stat($path), $path, $revision);
            } catch (LogicException $e) {
                return $e->getCode();
            }
        };
        $setFlags = function (int $revision, array $flags) use ($fs, $path): void {
            $db = Tinebase_Core::getDb();
            $db->update(SQL_TABLE_PREFIX . 'tree_filerevisions', $flags,
                $db->quoteInto($db->quoteIdentifier('id') . ' = ?', $fs->stat($path)->object_id) . ' AND '
                . $db->quoteInto($db->quoteIdentifier('revision') . ' = ?', $revision));
            $fs->clearStatCache();
        };

        $this->assertSame(2, (int)$fs->stat($path)->revision);
        $this->assertSame('revision 2', $download());
        $this->assertSame('revision 1', $download(1));

        $setFlags(1, ['is_quarantined' => 1]);
        $this->assertSame(403, $download(1), 'the quarantined revision');
        $this->assertSame('revision 2', $download(), 'the current revision is clean');
        $this->assertSame(404, $download(3), 'a revision that does not exist');

        // a revision of another user waiting for the scan
        $setFlags(2, [
            'avscan_pending' => Tinebase_Model_Tree_FileObject::AVSCAN_PENDING_NEW_REVISION,
            'created_by' => $this->_personas['sclever']->getId(),
        ]);
        $this->assertSame(403, $download(), 'the scan of the revision is pending');
        $setFlags(2, ['avscan_pending' => Tinebase_Model_Tree_FileObject::AVSCAN_PENDING_NEW_FILE]);
        $this->assertSame(404, $download(), 'hidden until the first scan');
    }

    public function testModLogAndIndexContent()
    {
        // check for tika installation
        if ('' == Tinebase_Core::getConfig()->get(Tinebase_Config::FULLTEXT)->{Tinebase_Config::FULLTEXT_TIKAJAR}) {
            self::markTestSkipped('no tika.jar found');
        }

        $this->_rmDir[] = $this->_basePath . '/PHPUNIT';

        $fsConfig = Tinebase_Core::getConfig()->get(Tinebase_Config::FILESYSTEM);
        $fsConfig->{Tinebase_Config::FILESYSTEM_MODLOGACTIVE} = true;
        $fsConfig->{Tinebase_Config::FILESYSTEM_INDEX_CONTENT} = true;
        $fsConfig->{Tinebase_Config::FILESYSTEM_MONTHKEEPREVISIONS} = 1;
        $fsConfig->{Tinebase_Config::FILESYSTEM_NUMKEEPREVISIONS} = 1;
        $this->_controller->resetBackends();

        $testPath = $this->testCreateFile();

        $node = $this->_controller->stat($testPath);
        $this->assertEquals(7, $node->size);
        $this->assertEquals(7, $node->revision_size);
        $this->assertEquals(array(1), $node->available_revisions);

        Tinebase_TransactionManager::getInstance()->commitTransaction($this->_transactionId);

        $this->_transactionId = Tinebase_TransactionManager::getInstance()->startTransaction(Tinebase_Core::getDb());

        $filter = new Tinebase_Model_Tree_Node_Filter(array(
            array('field' => 'id',          'operator' => 'equals',     'value' => $node->getId()),
            array('field' => 'content',     'operator' => 'contains',   'value' => 'phpunit'),
            array('field' => 'isIndexed',   'operator' => 'equals',     'value' => 1),
        ), /* $_condition = */ '', /* $_options */ array('ignoreAcl' => true));
        $result = $this->_controller->search($filter);
        $this->assertEquals(1, $result->count(), 'didn\'t find file (is tika.jar installed?)');


        $filter = new Tinebase_Model_Tree_Node_Filter(array(
            array('field' => 'id',          'operator' => 'equals',     'value' => $node->getId()),
            array('field' => 'content',     'operator' => 'contains',   'value' => 'shooo'),
            array('field' => 'isIndexed',   'operator' => 'equals',     'value' => 1),
        ), /* $_condition = */ '', /* $_options */ array('ignoreAcl' => true));
        $result = $this->_controller->search($filter);
        $this->assertEquals(0, $result->count(), 'did find file where non should be found');


        $handle = $this->_controller->fopen($testPath, 'w');
        $written = fwrite($handle, 'abcde');
        $this->assertEquals(5, $written);
        $this->_controller->fclose($handle);

        $node = $this->_controller->stat($testPath);
        $this->assertEquals(5, $node->size);
        $this->assertEquals(12, $node->revision_size);
        $this->assertEquals(array(1,2), $node->available_revisions);
        $this->assertEquals(2, $node->revision);
        $records = Tinebase_Notes::getInstance()->searchNotes(new Tinebase_Model_NoteFilter([
            ['field' => 'record_id', 'operator' => 'equals', 'value' => $node->getId()],
            ['field' => 'record_model', 'operator' => 'equals', 'value' => Tinebase_Model_Tree_Node::class],
        ]));
        static::assertEquals(1, $records->filter('note', '/revision \(0 -> 1\)/', true)->count(),
            'did not find "revision (0 -> 1)" in the notes');
        static::assertEquals(1, $records->filter('note', '/revision \(1 -> 2\)/', true)->count(),
            'did not find "revision (1 -> 2)" in the notes');
        static::assertEquals(0, $records->filter('note', '/hash \(/', true)->count(),
            'shouldn\'t find hash in the notes');


        Tinebase_TransactionManager::getInstance()->commitTransaction($this->_transactionId);
        $this->_transactionId = Tinebase_TransactionManager::getInstance()->startTransaction(Tinebase_Core::getDb());

        $filter = new Tinebase_Model_Tree_Node_Filter(array(
            array('field' => 'id',          'operator' => 'equals',     'value' => $node->getId()),
            array('field' => 'content',     'operator' => 'contains',   'value' => 'abcde'),
            array('field' => 'isIndexed',   'operator' => 'equals',     'value' => 1),
        ), /* $_condition = */ '', /* $_options */ array('ignoreAcl' => true));
        $result = $this->_controller->search($filter);
        $this->assertEquals(1, $result->count(), 'didn\'t find file');
        $this->assertTrue((bool) $result->getFirstRecord()->isIndexed, 'isIndexed should be true');


        $filter = new Tinebase_Model_Tree_Node_Filter(array(
            array('field' => 'id',          'operator' => 'equals',     'value' => $node->getId()),
            array('field' => 'content',     'operator' => 'contains',   'value' => 'phpunit'),
            array('field' => 'isIndexed',   'operator' => 'equals',     'value' => 1),
        ), /* $_condition = */ '', /* $_options */ array('ignoreAcl' => true));
        $result = $this->_controller->search($filter);
        $this->assertEquals(0, $result->count(), 'did find file where non should be found');

        $streamContext = stream_context_create(array(
            'Tinebase_FileSystem_StreamWrapper' => array(
                'revision' => 1
            )
        ));
        $handle = fopen(Tinebase_Model_Tree_Node_Path::STREAMWRAPPERPREFIX . $testPath, 'r', false, $streamContext);
        $oldContent = fread($handle, 1024);
        $this->assertEquals('phpunit', $oldContent, 'could not properly read revision 1');

        $testPath2 = $this->testCreateFile('phpunittest2.txt');

        $handle = $this->_controller->fopen($testPath2, 'w');
        $written = fwrite($handle, 'abcdef');
        $this->assertEquals(6, $written);
        $this->_controller->fclose($handle);

        $node = $this->_controller->stat($testPath2);
        $this->assertEquals(6, $node->size);
        $this->assertEquals(13, $node->revision_size);
        $this->assertEquals(array(1,2), $node->available_revisions);
        $this->assertEquals(2, $node->revision);

        $db = Tinebase_Core::getDb();
        $db->query('UPDATE ' . $db->quoteIdentifier(SQL_TABLE_PREFIX . 'tree_filerevisions') . ' SET ' . $db->quoteIdentifier('creation_time') . ' = \'' . date('Y-m-d H:i:s', time() - 3600 * 24 * 30 * 3) . '\' WHERE ' . $db->quoteIdentifier('id') . ' = \'' . $node->object_id .'\' and ' . $db->quoteIdentifier('revision') . ' = 1')->closeCursor();

        $this->_controller->clearFileRevisions();
        $this->_controller->recalculateRevisionSize();
        $this->_controller->clearStatCache();

        $node = $this->_controller->stat($testPath);
        $this->assertEquals(5, $node->size);
        $this->assertEquals(5, $node->revision_size);
        $this->assertEquals(array(2), $node->available_revisions);
        $this->assertEquals(2, $node->revision);

        $node = $this->_controller->stat($testPath2);
        $this->assertEquals(6, $node->size);
        $this->assertEquals(6, $node->revision_size);
        $this->assertEquals(array(2), $node->available_revisions);
        $this->assertEquals(2, $node->revision);

        // test queries with dummy content:
        $fileObject = new Tinebase_Tree_FileObject(null, array(
            Tinebase_Config::FILESYSTEM_MODLOGACTIVE => true
        ));
        $fileObject->deleteRevisions('shooBiDuBiDu', array(1,2,3));
        $fileObject->clearOldRevisions('shooBiDuBiDu', 5);
    }

    /**
     * test for isDir with existing directory
     */
    public function testIsFile()
    {
        $this->testCreateFile();
    
        $result = $this->_controller->isFile($this->_basePath . '/PHPUNIT/phpunit.txt');
    
        $this->assertTrue($result);

        $result = $this->_controller->isDir($this->_basePath . '/PHPUNIT/phpunit.txt');
    
        $this->assertFalse($result);
    }
    
    public function testOpenFile()
    {
        $this->testCreateFile();
        
        $handle = $this->_controller->fopen($this->_basePath . '/PHPUNIT/phpunit.txt', 'r');
        
        $this->assertEquals('phpunit', stream_get_contents($handle), 'file content mismatch');
        
        $this->_controller->fclose($handle);
    }
    
    public function testDeleteFile()
    {
        $this->testCreateFile();
        
        $this->_controller->unlink($this->_basePath . '/PHPUNIT/phpunit.txt');
        
        $children = $this->_controller->scanDir($this->_basePath . '/PHPUNIT')->name;
        
        $this->assertTrue(!in_array('phpunit.txt', $children));
    }

    public function testRecreateFile()
    {
        $path = $this->_basePath . '/PHPUNIT/phpunit.txt';
        $deletedNode = $this->_controller->stat($this->testCreateFile());
        $this->_controller->unlink($path);

        $handle = $this->_controller->fopen($path, 'w');
        $this->assertEquals('resource', gettype($handle), 'opening file failed');
        $written = fwrite($handle, 'somethingNew');
        $this->assertEquals(12, $written);
        $this->_controller->fclose($handle);

        $children = $this->_controller->scanDir($this->_basePath . '/PHPUNIT')->name;

        $this->assertContains('phpunit.txt', $children);
        $handle = $this->_controller->fopen($path, 'r');
        $contents = stream_get_contents($handle);
        $this->_controller->fclose($handle);
        $this->assertEquals('somethingNew', $contents);

        // the recreated file is a new file, the deleted one keeps its content and history with another name
        $node = $this->_controller->stat($path);
        $this->assertNotEquals($deletedNode->getId(), $node->getId());
        $deletedNode = $this->_controller->get($deletedNode->getId(), true);
        $this->assertEquals('phpunit (1).txt', $deletedNode->name);
        $this->_controller->unDeleteFileNode($deletedNode->getId());
        $this->_controller->clearStatCache();
        $handle = $this->_controller->fopen($this->_basePath . '/PHPUNIT/phpunit (1).txt', 'r');
        $contents = stream_get_contents($handle);
        $this->_controller->fclose($handle);
        $this->assertEquals('phpunit', $contents);

        $handle = $this->_controller->fopen($path, 'w');
        $this->assertEquals('resource', gettype($handle), 'opening file failed');
        $written = fwrite($handle, 'somethingVeryNew');
        $this->assertEquals(16, $written);
        $this->_controller->fclose($handle);

        $handle = $this->_controller->fopen($path, 'r');
        $contents = stream_get_contents($handle);
        $this->_controller->fclose($handle);
        $this->assertEquals('somethingVeryNew', $contents);

        $handle = $this->_controller->fopen($path, 'w');
        $this->assertEquals('resource', gettype($handle), 'opening file failed');
        $written = fwrite($handle, 'somethingNew');
        $this->assertEquals(12, $written);
        $this->_controller->fclose($handle);

        $handle = $this->_controller->fopen($path, 'r');
        $contents = stream_get_contents($handle);
        $this->_controller->fclose($handle);
        $this->assertEquals('somethingNew', $contents);
    }

    public function testCopyRecreateFile()
    {
        $destinationPath = $this->_basePath . '/TESTCOPY2/phpunit.txt';
        $this->_controller->mkdir($this->_basePath . '/TESTCOPY2');
        $handle = $this->_controller->fopen($destinationPath, 'w');
        $this->assertEquals('resource', gettype($handle), 'opening file failed');
        $written = fwrite($handle, 'somethingNew');
        $this->assertEquals(12, $written);
        $this->_controller->fclose($handle);
        $node = $this->_controller->stat($destinationPath);
        $this->_controller->deleteFileNode($node);

        $this->testCopyFileToExistingDirectory();
    }
    
    public function testGetFileSize()
    {
        $this->testCreateFile();

        /** @noinspection PhpDeprecationInspection */
        $filesize = $this->_controller->filesize($this->_basePath . '/PHPUNIT/phpunit.txt');
        
        $this->assertEquals(7, $filesize);
    }
    
    /**
     * test get content type
     */
    public function testGetContentType()
    {
        $this->testCreateFile();

        /** @noinspection PhpDeprecationInspection */
        $contentType = $this->_controller->getContentType($this->_basePath . '/PHPUNIT/phpunit.txt');

        $this->assertEquals('text/plain', $contentType);
    }
    
    public function testGetMTime()
    {
        $now = Tinebase_DateTime::now()->getTimestamp();
        
        $this->testCreateFile();
        
        $timestamp = $this->_controller->getMTime($this->_basePath . '/PHPUNIT/phpunit.txt');
        
        $this->assertGreaterThanOrEqual(sprintf('%u', $now), sprintf('%u', $timestamp));
    }
    
    public function testGetEtag()
    {
        $this->testCreateFile();
        
        $node = $this->_controller->stat($this->_basePath . '/PHPUNIT/phpunit.txt');

        /** @noinspection PhpDeprecationInspection */
        $etag = $this->_controller->getETag($this->_basePath . '/PHPUNIT/phpunit.txt');
        
        $this->assertEquals($node->hash, $etag);
    }
    
    /**
     * @return Tinebase_Model_Tree_Node
     */
    public static function getTestRecord()
    {
        $object  = new Tinebase_Model_Tree_Node(array(
            'name'     => 'PHPUnit test node',
        ), true);
        
        return $object;
    }

    /**
     * testGetAllChildFolderIds
     *
     * @see 0012788: allow acl for all folder nodes
     */
    public function testGetAllChildIds()
    {
        $scleverPath = $this->_getPersonalPath();
        $node = $this->_createAclNode($scleverPath);
        $subdir = $node->path . '/sub';
        $childNode = $this->_controller->mkdir($subdir);

        $result = $this->_controller->getAllChildIds(array($node->getId()));
        self::assertEquals(1, count($result));
        self::assertEquals($childNode->getId(), $result[0]);
    }

    /**
     * testCreateAclNodeWithGrants
     *
     * @see 0012788: allow acl for all folder nodes
     */
    public function testCreateAclNodeWithGrants()
    {
        // create acl node for another user
        $scleverPath = $this->_getPersonalPath();
        $node = $this->_createAclNode($scleverPath);
        $this->_testNodeAcl($node, $scleverPath);
    }

    /**
     * @param $parentPath
     * @return Tinebase_Model_Tree_Node
     * @throws Tinebase_Exception_SystemGeneric
     */
    protected function _createAclNode($parentPath)
    {
        $path = $parentPath . '/test';
        return $this->_controller->createAclNode($path);
    }

    /**
     * @param Tinebase_Model_Tree_Node $node
     * @param string $parentPath
     * @param string $persona
     * @throws Tinebase_Exception_InvalidArgument
     */
    protected function _testNodeAcl($node, $parentPath, $persona = 'sclever')
    {
        // check grant with hasGrant()
        self::assertFalse(Tinebase_Core::getUser()->hasGrant($node, Tinebase_Model_Grants::GRANT_READ),
            'unittest user should not have access to ' . $node->name . ' node');

        // try sclever
        /** @noinspection PhpUndefinedMethodInspection */
        self::assertTrue($this->_personas[$persona]->hasGrant($node, Tinebase_Model_Grants::GRANT_READ),
            $persona . ' user should have access to ' . $node->name . ' node');

        // test acl filter
        $filter = new Tinebase_Model_Tree_Node_Filter(array(
            array('field' => 'path', 'operator' => 'equals', 'value' => $parentPath)
        ));
        $result = $this->_controller->search($filter);
        self::assertEquals(0, count($result));

        // try $persona
        Tinebase_Core::set(Tinebase_Core::USER, $this->_personas[$persona]);
        $result = $this->_controller->search($filter);
        self::assertGreaterThanOrEqual(1, count($result), $persona . ' should see the node');
    }

    /**
     * testUpdateAclNodeChildren
     *
     * @see 0012788: allow acl for all folder nodes
     */
    public function testUpdateAclNodeChildren()
    {
        // create acl node and children
        $scleverPath = $this->_getPersonalPath();
        $node = $this->_createAclNode($scleverPath);
        $subdir = $node->path . '/sub';
        $childNode = $this->_controller->mkdir($subdir);

        self::assertEquals($node->acl_node, $childNode->acl_node);

        // check if grants are applied to children
        $this->_testNodeAcl($childNode, $node->path);
    }

    /**
     * testMakeExistingNodeAclNode
     *
     * @see 0012788: allow acl for all folder nodes
     */
    public function testMakeExistingNodeAclNode()
    {
        // create pwulf acl node and 2 children
        $path = $this->_getPersonalPath('pwulf');
        $node = $this->_createAclNode($path);
        $subdir = $node->path . '/sub';
        $childNode = $this->_controller->mkdir($subdir);
        $subsubdir = $subdir . '/subsub';
        $childChildNode = $this->_controller->mkdir($subsubdir);

        $this->_testNodeAcl($childNode, $node->path, 'pwulf');

        // make middle child acl node for sclever
        $this->_controller->setGrantsForNode($childNode, Tinebase_Model_Grants::getPersonalGrants($this->_personas['sclever']));

        // check sclever acl in third child
        $this->_testNodeAcl($childChildNode, $subdir);
        return array($node, $childNode, $childChildNode);
    }

    /**
     * testRemoveAclFromNode
     *
     * @see 0012788: allow acl for all folder nodes
     */
    public function testRemoveAclFromNode()
    {
        // create acl node and 2 children
        // make middle child acl node
        // check acl in third child
        // remove acl from middle child
        // check acl in third child again
        list(, $middleChildNode, $childChildNode) = $this->testMakeExistingNodeAclNode();
        Tinebase_Core::set(Tinebase_Core::USER, $this->_originalTestUser);

        $this->_controller->removeAclFromNode($middleChildNode);

        $middleChildNodePath = $this->_getPersonalPath('pwulf'). '/test/sub';
        $this->_testNodeAcl($childChildNode, $middleChildNodePath, 'pwulf');
    }

    /**
     * testMoveNodeAclUpdate
     *
     * @see 0012788: allow acl for all folder nodes
     */
    public function testMoveNodeAclUpdate()
    {
        list(, $middleChildNode, $childChildNode) = $this->testMakeExistingNodeAclNode();
        Tinebase_Core::set(Tinebase_Core::USER, $this->_originalTestUser);

        // create folder for sclever and move middlechild there
        $path = $this->_getPersonalPath('sclever');
        $node = $this->_createAclNode($path);
        $this->_controller->rename($this->_getPersonalPath('pwulf') . '/test/sub', $node->path . '/sub');

        // check sclever acl in middle and third child
        $this->_testNodeAcl($middleChildNode, $path . '/test');

        Tinebase_Core::set(Tinebase_Core::USER, $this->_originalTestUser);
        $middleChildNodePath = $path . '/test/sub';
        $this->_testNodeAcl($childChildNode, $middleChildNodePath);
    }

    public static function addTransactionId(string $transactionId): void
    {
        Tinebase_TransactionManager::getInstance()->unitTestAddTransactionId($transactionId);
    }
    public static function addTransactionable(): void
    {
        Tinebase_TransactionManager::getInstance()->unitTestAddTransactionable(Tinebase_Core::getDb());
    }

    public function testPreviewImageGeneration()
    {
        Tinebase_Config::getInstance()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_CREATE_PREVIEWS} = true;
        Tinebase_Config::getInstance()->{Tinebase_Config::ENABLED_FEATURES}->{Tinebase_Config::FEATURE_CREATE_PREVIEWS} = true;
        $previewController = Tinebase_FileSystem_Previews::getInstance();
        Tinebase_FileSystem::getInstance()->resetBackends();
        try {
            $oldService = $previewController->setPreviewService(new Tinebase_FileSystem_TestPreviewService());

            Tinebase_TransactionManager::getInstance()->registerOnCommitCallback([self::class, 'addTransactionId'], [$this->_transactionId]);
            Tinebase_TransactionManager::getInstance()->registerAfterCommitCallback([self::class, 'addTransactionable'], [$this->_transactionId]);
            $path = $this->testCreateFile('test.pdf');
            try {
                Tinebase_TransactionManager::getInstance()->unitTestRemoveTransactionables();
                Tinebase_TransactionManager::getInstance()->commitTransaction($this->_transactionId);
            } finally {
                Tinebase_TransactionManager::getInstance()->unitTestAddTransactionable(Tinebase_Core::getDb());
            }
            $fileNode = $this->_controller->stat($path);

            static::assertEquals(3, $fileNode->preview_count, 'preview count wrong');

            $previewController->getPreviewForNode($fileNode, 'thumbnail', 0);
            $previewController->getPreviewForNode($fileNode, 'previews', 0);
            $previewController->getPreviewForNode($fileNode, 'previews', 1);
            $previewController->getPreviewForNode($fileNode, 'previews', 2);

        } finally {
            $previewController->setPreviewService($oldService);
        }
    }

    /**
     * test that an invalid folder size (< 0) will be set to 0 instead
     */
    public function testInvalidFolderSize()
    {
        $testFile = $this->testCreateFile();
        $testDir = dirname($testFile);
        $fileObjectController = new Tinebase_Tree_FileObject();

        $dirNode = $this->_controller->stat($testDir);
        /** @var Tinebase_Model_Tree_FileObject $dirObject */
        $dirObject = $fileObjectController->get($dirNode->object_id);
        static::assertGreaterThanOrEqual(7, $dirObject->size, 'direcotry size wrong');

        $dirObject->size = 3;
        $fileObjectController->update($dirObject);
        $dirObject = $fileObjectController->get($dirNode->object_id);
        static::assertEquals(3, $dirObject->size, 'direcotry size update did not work');

        $this->_controller->unlink($testFile);
        Tinebase_FileSystem::flushRefLogs();
        $this->_controller->processRefLogs();

        $dirObject = $fileObjectController->get($dirNode->object_id);
        static::assertEquals(0, $dirObject->size, 'direcotry size should not become negative, it should be set to 0 instead');
    }

    public function testAVModeOff()
    {
        Tinebase_Core::getConfig()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_AVSCAN_MODE} =
            Tinebase_FileSystem_AVScan_Factory::MODE_OFF;

        $node = Tinebase_FileSystem::getInstance()->stat($this->testCreateFile());
        static::assertNull($node->lastavscan_time, 'expect lastavscan_time to be null');
        static::assertTrue(!$node->is_quarantined, 'expect is_quarantined to be false');
    }

    public function testAVModeUnittestAll()
    {
        $fObjIds = array_keys(Tinebase_FileSystem::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Tinebase_Model_Tree_Node_Filter::class, [
                ['field' => 'type', 'operator' => 'equals', 'value' => Tinebase_Model_Tree_FileObject::TYPE_FILE],
            ]
        ), null, ['object_id']));

        $db = Tinebase_Core::getDb();
        $count = $db->query($db->quoteInto('SELECT count(*) FROM ' . SQL_TABLE_PREFIX . 'tree_filerevisions WHERE id IN (?)', $fObjIds))->fetchColumn();
        $countNull = $db->query($db->quoteInto('SELECT count(*) FROM ' . SQL_TABLE_PREFIX . 'tree_filerevisions WHERE id IN (?) AND lastavscan_time IS NULL', $fObjIds))->fetchColumn();
        $this->assertSame($count, $countNull);
        $this->assertGreaterThan(0, (int)$countNull);

        Tinebase_Core::getConfig()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_AVSCAN_MODE} =
            'unittest';
        Tinebase_FileSystem_AVScan_Factory::registerScanner('unittest', Tinebase_FileSystem_TestAVScanner::class);
        Tinebase_FileSystem_TestAVScanner::$desiredResult = null;

        Tinebase_FileSystem::getInstance()->avScan();

        $countNull = $db->query($db->quoteInto('SELECT count(*) FROM ' . SQL_TABLE_PREFIX . 'tree_filerevisions WHERE id IN (?) AND lastavscan_time IS NULL', $fObjIds))->fetchColumn();
        $this->assertNotFalse($countNull);
        $this->assertSame(0, (int)$countNull);
    }

    public function testAVModeUnittest()
    {
        Tinebase_Core::getConfig()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_AVSCAN_MODE} =
            'unittest';
        Tinebase_FileSystem_AVScan_Factory::registerScanner('unittest', Tinebase_FileSystem_TestAVScanner::class);
        Tinebase_FileSystem_TestAVScanner::$desiredResult = null;

        $now = Tinebase_DateTime::now();
        $node = Tinebase_FileSystem::getInstance()->stat($this->testCreateFile('avModeUnittest.txt',
            'shalalalalablabla'));
        static::assertFalse(!$node->lastavscan_time, 'expect lastavscan_time to be set');
        static::assertGreaterThanOrEqual($now->toString(), $node->lastavscan_time);
        static::assertTrue(!$node->is_quarantined, 'expect is_quarantined to be false');

        $filter = new Tinebase_Model_NoteFilter(array(array(
            'field' => 'note_type_id',
            'operator' => 'equals',
            'value' => Tinebase_Model_Note::SYSTEM_NOTE_AVSCAN
        )));
        $notes = Tinebase_Notes::getInstance()->searchNotes($filter, new Tinebase_Model_Pagination());
        $this->assertCount(0, $notes);
    }

    public function testAVModeUnittestFound()
    {
        Tinebase_Core::getConfig()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_AVSCAN_MODE} =
            'unittest';
        Tinebase_FileSystem_AVScan_Factory::registerScanner('unittest', Tinebase_FileSystem_TestAVScanner::class);
        Tinebase_FileSystem_TestAVScanner::$desiredResult = new Tinebase_FileSystem_AVScan_Result(
            Tinebase_FileSystem_AVScan_Result::RESULT_FOUND, 'unittest virus');

        $now = Tinebase_DateTime::now();
        $node = Tinebase_FileSystem::getInstance()->stat($this->testCreateFile('avModeUnittestFound.txt',
            'shubidubidulala'));
        static::assertFalse(!$node->lastavscan_time, 'expect lastavscan_time to be set');
        static::assertGreaterThanOrEqual($now->toString(), $node->lastavscan_time);
        static::assertFalse(!$node->is_quarantined, 'expect is_quarantined to be true');
    }

    public function testAVModeUnittestLargeFileFound()
    {
        $oldConfig = clone Tinebase_Core::getConfig()->{Tinebase_Config::FILESYSTEM};
        Tinebase_Core::getConfig()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_AVSCAN_MODE} =
            'unittest';
        Tinebase_Core::getConfig()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_AVSCAN_QUEUE_FSIZE} = 1;
        Tinebase_FileSystem_AVScan_Factory::registerScanner('unittest', Tinebase_FileSystem_TestAVScanner::class);
        Tinebase_FileSystem_TestAVScanner::$desiredResult = new Tinebase_FileSystem_AVScan_Result(
            Tinebase_FileSystem_AVScan_Result::RESULT_FOUND, 'unittest virus');

        $now = Tinebase_DateTime::now();
        $file = $this->testCreateFile('avModeUnittestFound.txt',
            'shubidubidulala');
        Tinebase_FileSystem::getInstance()->clearStatCache();
        Tinebase_TransactionManager::getInstance()->unitTestExecCallBacks();
        $node = Tinebase_FileSystem::getInstance()->stat($file);
        static::assertFalse(!$node->lastavscan_time, 'expect lastavscan_time to be set');
        static::assertGreaterThanOrEqual($now->toString(), $node->lastavscan_time);
        static::assertFalse(!$node->is_quarantined, 'expect is_quarantined to be true');
        Tinebase_Core::getConfig()->{Tinebase_Config::FILESYSTEM} = $oldConfig;
    }

    #[\PHPUnit\Framework\Attributes\Group('nogitlabciad')]
    public function testAVScanUnittestFound()
    {
        $imapConfig = Tinebase_Config::getInstance()->get(Tinebase_Config::IMAP, new Tinebase_Config_Struct())->toArray();
        if (empty($imapConfig)) {
            static::markTestSkipped('no mail configuration');
        }
        
        $this->flushMailer();
        
        Tinebase_Core::getConfig()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_AVSCAN_MODE} =
            'unittest';
        Tinebase_Config::getInstance()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_AVSCAN_NOTIFICATION_ROLE} =
            'admin role';
        Tinebase_FileSystem_AVScan_Factory::registerScanner('unittest', Tinebase_FileSystem_TestAVScanner::class);
        Tinebase_FileSystem_TestAVScanner::$desiredResult = new Tinebase_FileSystem_AVScan_Result(
            Tinebase_FileSystem_AVScan_Result::RESULT_FOUND, 'unittest virus');
        
        $node = Tinebase_FileSystem::getInstance()->stat($this->testCreateFile('avModeUnittestFound.txt',
            'shubidubidulala'));
        Tinebase_Core::unittestSkipForceDbReconnect();
        Tinebase_FileSystem::getInstance()->avScan();

        $messages = $this->getMessages();

        static::assertEquals(1, count($messages), 'should have received 1 notification emails');
        /** @var Tinebase_Mail $message */
        $message = $messages[0];
        $body =  $message->getBodyText();
        static::assertEquals('Filemanager avscan Result notification', $message->getSubject());
        static::assertStringContainsString($this->_controller->getPathOfNode($node, true) , $body->getRawContent());
        static::assertStringContainsString(Tinebase_Core::getUrl(), $body->getRawContent());
    }

    public function testAVModeQuahogWithClamAVTestFiles()
    {
        if (!is_dir('/usr/share/clamav-testfiles/')) {
            static::markTestSkipped('package clamav-testfiles not installed or not found');
        }

        Tinebase_Core::getConfig()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_AVSCAN_MODE} =
            Tinebase_FileSystem_AVScan_Factory::MODE_QUAHOG;

        $testDir  = $this->testMkdir();
        $testFile = $testDir . '/' . 'unittestAvFile';
        static::assertNotFalse($fh = $this->_controller->fopen($testFile, 'w'),
            'could not open testfile');
        $avFiles = glob('/usr/share/clamav-testfiles/*.*');
        $avFile = $avFiles[array_rand($avFiles)];
        static::assertNotFalse($avFh = fopen($avFile, 'r'), 'could not open clamav test file ' . $avFile);
        static::assertNotFalse(stream_copy_to_stream($avFh, $fh), 'could not stream copy files');
        fclose($avFh);
        static::assertNotFalse($this->_controller->fclose($fh), 'could not close tine file handle');

        $node = $this->_controller->stat($testFile);
        static::assertTrue(true == $node->is_quarantined, 'file should be quarantined');
        static::assertFalse(!$node->lastavscan_time, 'expect lastavscan_time to be set');
        static::assertGreaterThanOrEqual(Tinebase_DateTime::now()->toString(), $node->lastavscan_time);
    }

    public function testAVModeNotOff()
    {
        if (Tinebase_FileSystem_AVScan_Factory::MODE_OFF === Tinebase_Core::getConfig()->{Tinebase_Config::FILESYSTEM}
                ->{Tinebase_Config::FILESYSTEM_AVSCAN_MODE}) {
            static::markTestSkipped('requires real AV to be configured');
        }

        $now = Tinebase_DateTime::now();
        $node = Tinebase_FileSystem::getInstance()->stat($this->testCreateFile());
        static::assertFalse(!$node->lastavscan_time, 'expect lastavscan_time to be set');
        static::assertGreaterThanOrEqual($now->toString(), $node->lastavscan_time);
        static::assertTrue(!$node->is_quarantined, 'expect is_quarantined to be false');
    }

    public function testNotification()
    {
        $smtpConfig = Tinebase_Config::getInstance()->get(Tinebase_Config::SMTP, new Tinebase_Config_Struct())->toArray();
        if (empty($smtpConfig)) {
            $this->markTestSkipped('No SMTP config found: this is needed to send notifications.');
        }

        $mailer = Tinebase_Smtp::getDefaultTransport();
        $mailer->flush();

        Tinebase_Core::getConfig()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_ENABLE_NOTIFICATIONS} = true;
        $this->_controller = new Tinebase_FileSystem();
        Tinebase_FileSystem::getInstance()->resetBackends();

        $testDir = '/shared/test';
        $baseFolder = Filemanager_Controller_Node::getInstance()->createNodes(array($testDir), Tinebase_Model_Tree_FileObject::TYPE_FOLDER)->getFirstRecord();
        $baseFolder->{Tinebase_Model_Tree_Node::XPROPS_NOTIFICATION} = array(array(
            Tinebase_Model_Tree_Node::XPROPS_NOTIFICATION_ACCOUNT_ID => Tinebase_Core::getUser()->getId(),
            Tinebase_Model_Tree_Node::XPROPS_NOTIFICATION_ACCOUNT_TYPE => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            Tinebase_Model_Tree_Node::XPROPS_NOTIFICATION_ACTIVE => true
        ));
        Filemanager_Controller_Node::getInstance()->update($baseFolder);

        $handle = $this->_controller->fopen($this->_controller->getPathOfNode($baseFolder, true) . '/test.file', 'x');
        $this->assertEquals('resource', gettype($handle), 'opening file failed');
        $written = fwrite($handle, 'phpunit');
        $this->assertEquals(7, $written);
        $this->_controller->fclose($handle);

        // mail foo?
        // check mail
        $messages = $mailer->getMessages();
        $this->assertEquals(1, count($messages));
        $headers = $messages[0]->getHeaders();
        $this->assertEquals('filemanager notification', $headers['Subject'][0]);
        $this->assertTrue(strpos($headers['To'][0], Tinebase_Core::getUser()->accountEmailAddress) !== false);
    }

    public function testGetNotIndexedObjectIds()
    {
        Tinebase_Core::getConfig()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_INDEX_CONTENT} = false;
        $this->_controller->resetBackends();

        $file1 = $this->_controller->stat($this->testCreateFile());
        $file2 = $this->_controller->stat($this->testCreateFile('shoo'));
        static::assertEquals($file1->hash, $file2->hash);
        static::assertNotEquals($file1->hash, $file1->indexed_hash);

        $ids = $this->_controller->getFileObjectBackend()->getNotIndexedObjectIds();
        static::assertGreaterThanOrEqual(2, count($ids));
        $this->assertContains($file1->object_id, $ids);

        // check for tika installation
        if ('' == Tinebase_Core::getConfig()->get(Tinebase_Config::FULLTEXT)->{Tinebase_Config::FULLTEXT_TIKAJAR}
        ) {
            return;
        }

        Tinebase_Core::getConfig()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_INDEX_CONTENT} = true;
        $this->_controller->resetBackends();

        static::assertTrue($this->_controller->indexFileObject($file1->object_id));
        $ids1 = $this->_controller->getFileObjectBackend()->getNotIndexedObjectIds();
        static::assertEquals(count($ids) - 1, count($ids1));
    }

    public function testSuspendIndexing()
    {
        // the indexing is only active with tika
        if ('' == Tinebase_Core::getConfig()->get(Tinebase_Config::FULLTEXT)->{Tinebase_Config::FULLTEXT_TIKAJAR}) {
            self::markTestSkipped('no tika.jar found');
        }
        $indexingActive = new ReflectionProperty(Tinebase_FileSystem::class, '_indexingActive');
        $fileSystem = Tinebase_FileSystem::getInstance();

        Tinebase_Core::getConfig()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_INDEX_CONTENT} = true;
        $fileSystem->resetBackends();
        static::assertTrue($indexingActive->getValue($fileSystem));

        $suspendRaii = Tinebase_FileSystem::suspendIndexing();
        static::assertFalse($indexingActive->getValue($fileSystem));
        // a reset reads the config again (e.g. record controllers reset the file system when they purge attachments)
        $fileSystem->resetBackends();
        static::assertFalse($indexingActive->getValue($fileSystem), 'reset ends the suspension');
        static::assertFalse($indexingActive->getValue(new Tinebase_FileSystem()), 'new instance indexes');

        unset($suspendRaii);
        static::assertTrue($indexingActive->getValue($fileSystem), 'indexing still suspended');
    }

    public function testSuspendIndexingRelease(): void
    {
        $indexingSuspended = new ReflectionProperty(Tinebase_FileSystem::class, '_indexingSuspended');

        $suspendRaii = Tinebase_FileSystem::suspendIndexing();
        static::assertTrue($indexingSuspended->getValue());
        // release() ends the suspension at once: the RAII itself may be destroyed much later (e.g. Xdebug in mode
        // develop keeps the variables of the frames of the last exceptions)
        $suspendRaii->release();
        static::assertFalse($indexingSuspended->getValue(), 'release() does not end the suspension');

        $otherSuspendRaii = Tinebase_FileSystem::suspendIndexing();
        unset($suspendRaii);
        static::assertTrue($indexingSuspended->getValue(), 'destruction after release() ends another suspension');
        $otherSuspendRaii->release();
        static::assertFalse($indexingSuspended->getValue());
    }

    public function testQuotaNotifications()
    {
        $imapConfig = Tinebase_Config::getInstance()->get(Tinebase_Config::IMAP, new Tinebase_Config_Struct())->toArray();
        if (empty($imapConfig)) {
            static::markTestSkipped('no mail configuration');
        }

        self::flushMailer();
        $this->_controller->notifyQuota();
        $messages = $this->getMessages();
        static::assertEquals(0, count($messages), 'should not have received any notification email');

        $quotaConfig = Tinebase_Config::getInstance()->{Tinebase_Config::QUOTA};
        $orgQuotaConfig = clone $quotaConfig;
        $applicationController = Tinebase_Application::getInstance();
        /** @var Tinebase_Model_Application $tinebaseApplication */
        $tinebaseApplication = $applicationController->getApplicationByName('Tinebase');

        try {
            $applicationController->setApplicationState($tinebaseApplication,
                Tinebase_Application::STATE_FILESYSTEM_ROOT_SIZE, 10000000);
            $quotaConfig->{Tinebase_Config::QUOTA_FILESYSTEM_TOTALINMB} = 1;
            Tinebase_FileSystem_Quota::clearConfigCache();

            //test file system total quota
            $this->_controller->notifyQuota();
            $messages = $this->getMessages();
            $senders = Tinebase_FileSystem::getInstance()->getNotificationSenders(null);
            $totalCount = 0;
            foreach ($senders as $sender) {
                $recipients = Tinebase_FileSystem::getInstance()->getQuotaNotificationRecipients($sender, false);
                $totalCount += count($recipients);
            }
            static::assertGreaterThan(1, $totalCount, 'should have more than 1 recipient');
            static::assertEquals($totalCount, count($messages), 'should have received ' . $totalCount . ' notification emails');
            /** @var Tinebase_Mail $message */
            $message = $messages[0];
            $body = $message->getBodyText()->getContent();
            static::assertEquals('Filesystem exceeded quota', $body);
        } finally {
            Tinebase_Config::getInstance()->{Tinebase_Config::QUOTA} = $orgQuotaConfig;
        }

        // test folder quota
        self::flushMailer();
        /** @var Tinebase_Model_Tree_Node $node */
        $node = $this->_controller->_getTreeNodeBackend()->search(new Tinebase_Model_Tree_Node_Filter(array(
            array('field' => 'type', 'operator' => 'equals', 'value' => Tinebase_Model_Tree_FileObject::TYPE_FOLDER),
            array('field' => 'size', 'operator' => 'greater', 'value' => 2)
        )), new Tinebase_Model_Pagination(['limit' => 1]))->getFirstRecord();
        $node->quota = 1;
        $this->_controller->update($node);
        $this->_controller->notifyQuota();
        $messages = $this->getMessages();

        static::assertEquals(1, count($messages), 'should have received one notification emails');
        /** @var Tinebase_Mail $message */
        $message = $messages[0];
        static::assertEquals('filemanager quota notification', $message->getSubject());
        static::assertEquals($this->_controller->getPathOfNode($node, true) . ' exceeded quota', $message->getBodyText()
            ->getRawContent());

    }

    public function testFileObjectsCleanup()
    {
        $foBackend = Tinebase_FileSystem::getInstance()->getFileObjectBackend();
        $result = $foBackend->deletedUnusedObjects();
        static::assertEquals(0, $result, 'there should not be any orphant file objects');

        $foBackend->create(new Tinebase_Model_Tree_FileObject(['type' => Tinebase_Model_Tree_FileObject::TYPE_FOLDER]));

        $result = $foBackend->deletedUnusedObjects();
        static::assertEquals(1, $result, 'there should be one orphant file objects');
    }

    public function testAclAdjustDuringMove()
    {
        try {
            $sharedNode = $this->_controller->stat($this->_controller->getApplicationBasePath('Filemanager',
                Tinebase_FileSystem::FOLDER_TYPE_SHARED));

            if (null !== $sharedNode->acl_node) {
                $sharedNode->acl_node = null;
                $this->_controller->update($sharedNode);
            }
        } catch (Tinebase_Exception_NotFound $tenf) {}

        /** @var Tinebase_Model_Tree_Node $aclSharedFolder */
        $aclSharedFolder = Filemanager_Controller_Node::getInstance()->createNodes(['/shared/testAcl'],
            Tinebase_Model_Tree_FileObject::TYPE_FOLDER)->getFirstRecord();
        static::assertEquals($aclSharedFolder->getId(), $aclSharedFolder->acl_node,
            'expected that new folder gets default acls');
        /** @var Tinebase_Model_Tree_Node $aclPersonalFolder */
        $aclPersonalFolder = Filemanager_Controller_Node::getInstance()->createNodes(
            ['/personal/' . Tinebase_Core::getUser()->getId() . '/testAcl'],
            Tinebase_Model_Tree_FileObject::TYPE_FOLDER)->getFirstRecord();
        static::assertEquals($aclPersonalFolder->getId(), $aclPersonalFolder->acl_node,
            'expected that new folder gets default acls');

        $noAclSharedFolder = $this->_controller->createFileTreeNode($aclSharedFolder->parent_id, 'testNoAcl',
            Tinebase_Model_Tree_FileObject::TYPE_FOLDER);
        static::assertEquals(null, $noAclSharedFolder->acl_node, 'new folder should have no acls');
        $noAclPersonalFolder = $this->_controller->createFileTreeNode($aclPersonalFolder->parent_id, 'testNoAcl',
            Tinebase_Model_Tree_FileObject::TYPE_FOLDER);
        static::assertEquals(null, $noAclPersonalFolder->acl_node, 'new folder should have no acls');

        $sharedPath = dirname($this->_controller->getPathOfNode($noAclSharedFolder, true));
        $personalPath = dirname($this->_controller->getPathOfNode($noAclPersonalFolder, true));

        $this->_controller->rename($sharedPath . '/testNoAcl', $personalPath . '/movedTest');
        $this->_controller->rename($personalPath . '/testNoAcl', $sharedPath . '/movedTest');

        $noAclSharedFolder = $this->_controller->get($noAclSharedFolder->getId());
        static::assertEquals($noAclSharedFolder->getId(), $noAclSharedFolder->acl_node,
            'expected that moved folder gets default acls');
        $noAclPersonalFolder = $this->_controller->get($noAclPersonalFolder->getId());
        static::assertEquals($noAclPersonalFolder->getId(), $noAclPersonalFolder->acl_node,
            'expected that moved folder gets default acls');
    }
}
