<?php
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Filemanager
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2017 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 */

/**
 * Test class for Filemanager_Frontend_Tree
 * 
 * @package     Filemanager
 */
class Filemanager_Frontend_HttpTest extends TestCase
{
    use GetProtectedMethodTrait;

    public function testDownloadPwdPrompt(): void
    {
        $translation = Tinebase_Translation::getTranslation(Filemanager_Config::APP_NAME);
        $twig = new Tinebase_Twig(Tinebase_Core::getLocale(), $translation);
        $template = $twig->load(Filemanager_Config::APP_NAME . '/views/password.html.twig');
        $html = $template->render();
        $this->assertStringContainsString('class="password-form"', $html);
    }

    public function testDownloadFile()
    {
        $jsonTests = new Filemanager_Frontend_JsonTests('setUp');
        $file = $jsonTests->testCreateFileNodeWithTempfile();

        $uit = $this->_getUit();
        ob_start();
        $reflectionMethod = $this->getProtectedMethod(Filemanager_Frontend_Http::class, '_downloadFileNodeByPathOrId');
        $reflectionMethod->invokeArgs($uit, [$file['path'], null]);
        $out = ob_get_clean();

        self::assertEquals('test file content', $out);
    }

    public function testDownloadFileWithNodeId()
    {
        $jsonTests = new Filemanager_Frontend_JsonTests('setUp');
        $file = $jsonTests->testCreateFileNodeWithTempfile();

        $uit = $this->_getUit();
        ob_start();
        $reflectionMethod = $this->getProtectedMethod(Filemanager_Frontend_Http::class, '_downloadFileNodeByPathOrId');
        $reflectionMethod->invokeArgs($uit, [null, $file['id']]);
        $out = ob_get_clean();

        self::assertEquals('test file content', $out);
    }

    /**
     * the disposition of the request is inline (read grant, sandboxed) only for exactly "inline" - for anything else
     * the header says attachment, like the grant check and the missing sandbox assume (browsers read e.g. "Inline" or
     * a missing disposition as inline)
     */
    public function testDownloadFileDisposition(): void
    {
        $jsonTests = new Filemanager_Frontend_JsonTests('setUp');
        $file = $jsonTests->testCreateFileNodeWithTempfile();

        $uit = new class extends Filemanager_Frontend_Http {
            public array $dispositions = [];

            protected function _prepareHeader($filename, $contentType, $disposition = 'attachment', $additionalHeaders = [])
            {
                $this->dispositions[] = $disposition;
            }
        };
        $download = $this->getProtectedMethod(Filemanager_Frontend_Http::class, '_downloadFileNodeByPathOrId');
        // (exactly "inline" would send the sandbox header with header() - not possible after the output of phpunit)
        $dispositions = ['Inline', '', "inline\r\n", 'attachment'];
        foreach ($dispositions as $disposition) {
            ob_start();
            $download->invokeArgs($uit, [$file['path'], null, null, $disposition]);
            self::assertSame('test file content', ob_get_clean());
        }
        self::assertSame(array_fill(0, count($dispositions), 'attachment'), $uit->dispositions);
    }

    protected function _createDownloadFolderStruct(): string
    {
        $fs = Tinebase_FileSystem::getInstance();
        $testPath = $fs->getApplicationBasePath(Filemanager_Config::APP_NAME, Tinebase_FileSystem::FOLDER_TYPE_SHARED)
            . '/unittest';
        $fs->createAclNode($testPath);
        $fs->mkdir($testPath . '/subfolder1');
        $fs->mkdir($testPath . '/subfolder2');

        file_put_contents('tine20://' . $testPath . '/file1', 'file1c');
        file_put_contents('tine20://' . $testPath . '/file2', 'file2c');
        file_put_contents('tine20://' . $testPath . '/subfolder1/file3', 'file3c');

        return '/' . Tinebase_FileSystem::FOLDER_TYPE_SHARED . '/unittest';
    }

    public function testDownloadFolderNotRecursive(): void
    {
        $path = $this->_createDownloadFolderStruct();

        ob_start();
        (new Filemanager_Frontend_Http())->downloadFolder($path, false);
        $zipData = ob_get_clean();

        $path = Tinebase_TempFile::getTempPath();
        try {
            file_put_contents($path, $zipData);
            unset($zipData);
            $z = new ZipArchive();
            $z->open($path);
            $this->assertSame('file1c', $z->getFromName('file1'));
            $this->assertSame('file2c', $z->getFromName('file2'));
            $this->assertSame(false, $z->getFromName('subfolder1/file3'));

            $found = false;
            for ($i = 0; $i < $z->numFiles; $i++) {
                if ('subfolder2/' === $z->getNameIndex($i)) {
                    $found = true;
                    break;
                }
            }
            $this->assertFalse($found, 'subfolder2 found');

        } finally {
            unlink($path);
        }
    }

    public function testDownloadFolderRecursive(): void
    {
        $path = $this->_createDownloadFolderStruct();

        ob_start();
        (new Filemanager_Frontend_Http())->downloadFolder($path, true);
        $zipData = ob_get_clean();

        $path = Tinebase_TempFile::getTempPath();
        try {
            file_put_contents($path, $zipData);
            unset($zipData);
            $z = new ZipArchive();
            $z->open($path);
            $this->assertSame('file1c', $z->getFromName('file1'));
            $this->assertSame('file2c', $z->getFromName('file2'));
            $this->assertSame('file3c', $z->getFromName('subfolder1/file3'));

            $found = false;
            for ($i = 0; $i < $z->numFiles; $i++) {
                if ('subfolder2/' === $z->getNameIndex($i)) {
                    $found = true;
                    break;
                }
            }
            $this->assertTrue($found, 'subfolder2 not found');

        } finally {
            unlink($path);
        }
    }

    /**
     * the zip of a folder leaves out the files blocked by the virus scan (also hidden ones: the recursive search
     * ignores the acl)
     */
    public function testDownloadFolderLeavesOutBlockedFiles(): void
    {
        $path = $this->_createDownloadFolderStruct();
        $statPath = Tinebase_FileSystem::getInstance()->getApplicationBasePath(Filemanager_Config::APP_NAME,
            Tinebase_FileSystem::FOLDER_TYPE_SHARED) . '/unittest';
        $this->_setAvScanFlags($statPath . '/file1', ['is_quarantined' => 1]);
        $this->_setAvScanFlags($statPath . '/subfolder1/file3', [
            'avscan_pending' => Tinebase_Model_Tree_FileObject::AVSCAN_PENDING_NEW_FILE,
            'created_by' => $this->_personas['sclever']->getId(),
        ]);

        ob_start();
        (new Filemanager_Frontend_Http())->downloadFolder($path, true);
        $zipData = ob_get_clean();

        $zipPath = Tinebase_TempFile::getTempPath();
        try {
            file_put_contents($zipPath, $zipData);
            $z = new ZipArchive();
            $z->open($zipPath);
            $this->assertSame(false, $z->getFromName('file1'), 'quarantined');
            $this->assertSame('file2c', $z->getFromName('file2'));
            $this->assertSame(false, $z->getFromName('subfolder1/file3'), 'hidden until the first scan');
            $z->close();
        } finally {
            unlink($zipPath);
        }
    }

    /**
     * a download by path refuses a file blocked by the virus scan with 403 (not with a server error)
     */
    public function testDownloadFileBlockedByTheVirusScan(): void
    {
        $file = (new Filemanager_Frontend_JsonTests('setUp'))->testCreateFileNodeWithTempfile();
        $this->_setAvScanFlags(Tinebase_Model_Tree_Node_Path::createFromPath(
            Filemanager_Controller_Node::getInstance()->addBasePath($file['path']))->statpath, ['is_quarantined' => 1]);

        $uit = new class extends Filemanager_Frontend_Http {
            protected function _handleFailure($code = Tinebase_Server_Abstract::HTTP_ERROR_CODE_INTERNAL_SERVER_ERROR)
            {
                // the original sends the header and dies
                throw new LogicException('request failed', $code);
            }
        };
        $this->expectException(LogicException::class);
        $this->expectExceptionCode(Tinebase_Server_Abstract::HTTP_ERROR_CODE_FORBIDDEN);
        $this->getProtectedMethod(Filemanager_Frontend_Http::class, '_downloadFileNodeByPathOrId')
            ->invokeArgs($uit, [$file['path'], null]);
    }

    /**
     * sets the virus scan flags of the current revision of a file
     */
    protected function _setAvScanFlags(string $statPath, array $flags): void
    {
        $fs = Tinebase_FileSystem::getInstance();
        $node = $fs->stat($statPath);
        $db = Tinebase_Core::getDb();
        $db->update(SQL_TABLE_PREFIX . 'tree_filerevisions', $flags,
            $db->quoteInto($db->quoteIdentifier('id') . ' = ?', $node->object_id) . ' AND '
            . $db->quoteInto($db->quoteIdentifier('revision') . ' = ?', (int)$node->revision));
        $fs->clearStatCache();
    }

    public function testDownloadFileWithoutGrant()
    {
        $jsonTests = new Filemanager_Frontend_JsonTests('setUp');
        $file = $jsonTests->testCreateFileNodeWithTempfile();

        // remove download grant from folder node
        $testPath = Tinebase_FileSystem::getInstance()->getApplicationBasePath('Filemanager', Tinebase_FileSystem::FOLDER_TYPE_SHARED)
            . '/testcontainer';
        $node = Tinebase_FileSystem::getInstance()->stat($testPath);
        Tinebase_FileSystem::getInstance()->setGrantsForNode($node, Tinebase_Model_Grants::getDefaultGrants());

        $uit = $this->_getUit();
        try {
            $reflectionMethod = $this->getProtectedMethod(Filemanager_Frontend_Http::class, '_downloadFileNodeByPathOrId');
            $reflectionMethod->invokeArgs($uit, [$file['path'], null]);
            self::fail('download should not be allowed');
        } catch (Tinebase_Exception_AccessDenied $tead) {
            self::assertEquals('download not allowed', $tead->getMessage());
        }
    }
}
