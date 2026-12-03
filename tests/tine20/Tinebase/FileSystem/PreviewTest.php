<?php

/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Tinebase
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2019-2025 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Milan Mertens <m.mertens@metaways.de>
 */

class Tinebase_FileSystem_PreviewTest extends TestCase
{
    /**
     * @var Tinebase_FileSystem
     */
    protected $_fileSystem;

    /**
     * @var Tinebase_FileSystem_Previews
     */
    protected $_previews;

    /**
     * @var Tinebase_FileSystem_Preview_ServiceInterface
     */
    protected $_previewService;

    protected $_basePath;

    protected $_oldFileSystemConfig;

    protected $_rmDir = array();

    protected $_oldQuota;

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

        $this->_fileSystem = new Tinebase_FileSystem();
        $this->_basePath   = '/' . Tinebase_Application::getInstance()->getApplicationByName('Tinebase')->getId()
            . '/folders/' . Tinebase_Model_Container::TYPE_SHARED;

        $this->_fileSystem->initializeApplication(Tinebase_Application::getInstance()->getApplicationByName('Tinebase'));


        $this->_previewService = new Tinebase_FileSystem_TestPreviewService();

        $this->_previews = Tinebase_FileSystem_Previews::getInstance();
        $this->_previews->setPreviewService($this->_previewService);
    }

    protected function tearDown(): void
    {
        Tinebase_Config::getInstance()->{Tinebase_Config::FILESYSTEM} = $this->_oldFileSystemConfig;
        Tinebase_Config::getInstance()->{Tinebase_Config::QUOTA} = $this->_oldQuota;

        Tinebase_FileSystem::getInstance()->resetBackends();

        parent::tearDown();

        Tinebase_FileSystem::getInstance()->clearStatCache();

        if (!empty($this->_rmDir)) {
            try {
                foreach ($this->_rmDir as $rmDir) {
                    Tinebase_FileSystem::getInstance()->rmdir($rmDir, true);
                }
            } catch (Exception $e) {
            }
            Tinebase_FileSystem::getInstance()->clearStatCache();
        }

        Tinebase_FileSystem::getInstance()->clearDeletedFilesFromFilesystem(false);
    }

    public function assertCreatePreviewsFormNode($preview_count, $preview_status, $preview_error_count_min, $preview_error_count_max)
    {
        $path = $this->_basePath . '/PHPUNIT';
        $this->_fileSystem->mkdir($path);
        $this->_rmDir[] = $path;

        $path .= "/testFile.txt";
        $handle = $this->_fileSystem->fopen($path, 'w');

        fwrite($handle, 'phpunit');

        $this->_fileSystem->fclose($handle);

        $node = $this->_fileSystem->stat($path);

        //create preview could already have run
        $this->_previews->createPreviewsFromNode($node);

        $node = $this->_fileSystem->stat($path);

        $this->assertEquals($preview_count, $node->preview_count, "preview count:");
        $this->assertEquals($preview_status, $node->preview_status, "preview status:");
        $this->assertTrue(
            $node->preview_error_count <= $preview_error_count_max && $node->preview_error_count >= $preview_error_count_min,
            "preview error count ($node->preview_error_count) not in interval [$preview_error_count_min, $preview_error_count_max]"
        );

        return $node;
    }

    public function testCreatePreviewsFormNodeSuccess()
    {
        $node = $this->assertCreatePreviewsFormNode(3, 0, 0, 0);
        self::assertTrue(
            $this->_previews->hasPreviews($node)
        );
        return $node;
    }

    /**
     * the deleted preview nodes are not reused but removed: previews have no history worth keeping, renamed
     * deleted nodes ("thumbnail_0 (1).jpg") would pile up with each regeneration
     */
    public function testRecreatePreviews()
    {
        $node = $this->testCreatePreviewsFormNodeSuccess();
        $basePath = Tinebase_FileSystem::getInstance()->getPathOfNode($this->_previews->getBasePathNode(), true);
        $hashFolderPath = $basePath . '/' . substr($node->hash, 0, 3) . '/' . substr($node->hash, 3);
        $hashFolderNode = Tinebase_FileSystem::getInstance()->stat($hashFolderPath);
        $thumbNode = Tinebase_FileSystem::getInstance()->stat($hashFolderPath . '/thumbnail_0.jpg');
        $this->_previews->deletePreviews([$node->hash]);
        $deletedThumbNode = Tinebase_FileSystem::getInstance()->get($thumbNode->getId(), true);
        $this->assertTrue(1 == $deletedThumbNode->is_deleted);
        $this->assertGreaterThan($thumbNode->seq, $deletedThumbNode->seq);

        $this->_previewService->setReturnValueGetPreviewsForFile(['thumbnail' => ['blub'], 'previews' => ['blub1', 'blub2', 'blub3']]);
        $this->_previews->createPreviewsFromNode($node);

        $newThumbNode = Tinebase_FileSystem::getInstance()->stat($hashFolderPath . '/thumbnail_0.jpg');
        $this->assertNotSame($thumbNode->getId(), $newThumbNode->getId());
        foreach ([$hashFolderNode, $thumbNode] as $oldNode) {
            try {
                Tinebase_FileSystem::getInstance()->get($oldNode->getId(), true);
                $this->fail('the deleted preview node ' . $oldNode->name . ' should be removed');
            } catch (Tinebase_Exception_NotFound) {}
        }
    }

    /**
     * previews are stored per hash: a (stale) node with the same content must not recreate (= delete and
     * overwrite) previews that were already created for another node
     */
    public function testCreatePreviewsForStaleNodeWithSameHash()
    {
        $node = $this->testCreatePreviewsFormNodeSuccess();
        $basePath = Tinebase_FileSystem::getInstance()->getPathOfNode($this->_previews->getBasePathNode(), true)
            . '/' . substr($node->hash, 0, 3) . '/' . substr($node->hash, 3);
        $thumbNode = Tinebase_FileSystem::getInstance()->stat($basePath . '/thumbnail_0.jpg');

        $path = $this->_basePath . '/PHPUNIT/sameContent.txt';
        $handle = $this->_fileSystem->fopen($path, 'w');
        fwrite($handle, 'phpunit');
        $this->_fileSystem->fclose($handle);
        $otherNode = $this->_fileSystem->stat($path);
        $this->assertSame($node->hash, $otherNode->hash);
        $this->assertNotSame($node->getId(), $otherNode->getId());

        // node loaded before the previews of the hash were created (e.g. by a concurrent queue job)
        $otherNode->preview_count = 0;
        $this->_previewService->setThrowExceptionGetPreviewsForFile(
            new Tinebase_Exception('previews must not be created again'));

        $this->assertTrue($this->_previews->createPreviewsFromNode($otherNode));
        $this->assertEquals(3, $otherNode->preview_count);

        Tinebase_FileSystem::getInstance()->clearStatCache();
        $newThumbNode = Tinebase_FileSystem::getInstance()->stat($basePath . '/thumbnail_0.jpg');
        $this->assertSame($thumbNode->getId(), $newThumbNode->getId());
        $this->assertEquals($thumbNode->seq, $newThumbNode->seq, 'previews must not have been recreated');
        $this->assertEquals(3, $this->_fileSystem->stat($path)->preview_count);
    }

    public function testCreatePreviewsFormNodeFailPreviewCreationFailed()
    {
        $this->_previewService->setReturnValueGetPreviewsForFile(false);
        // if createPreviews has run while file creation, it will also run a second time (because there are no previews for the file)
        $this->assertCreatePreviewsFormNode(0, 0, 1, 2);
    }

    public function testCreatePreviewsFormNodeFailUnusableFile()
    {
        $this->_previewService->setThrowExceptionGetPreviewsForFile(new Tinebase_FileSystem_Preview_BadRequestException("File not usable", 400));
        $this->assertCreatePreviewsFormNode(0, 400, 1, 1);
    }

    public function testSmallImageSizeNoPreview()
    {
        // create node from file
        $imgFile = $this->_createTestNode(
            'image.png',
            dirname(__FILE__) . '/Preview/image.png'
        );
        $imgFileNode = Tinebase_FileSystem::getInstance()->get($imgFile[0]['id']);
        // check canNodeHavePreviews
        self::assertFalse(Tinebase_FileSystem_Previews::getInstance()->canNodeHavePreviews($imgFileNode)
            , 'image node should not have preview');
    }
}
