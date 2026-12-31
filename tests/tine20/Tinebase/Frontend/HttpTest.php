<?php
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Tinebase
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2011-2018 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

/**
 * Test helper
 */
require_once dirname(dirname(dirname(__FILE__))) . DIRECTORY_SEPARATOR . 'TestHelper.php';

/**
 * Test class for Tinebase_Frontend_Http
 */
class Tinebase_Frontend_HttpTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var Tinebase_Frontend_Http
     */
    protected $_uit = NULL;
    
    public function setUp(): void
{
        $this->_uit = new Tinebase_Frontend_Http;
    }

    #[\PHPUnit\Framework\Attributes\Group('needsbuild')]
    public function testMainScreen()
    {
        $response = $this->_uit->mainScreen();
        self::assertEquals(200, $response->getStatusCode());
        self::assertGreaterThan(100, strlen($response->getBody()));
    }

    #[\PHPUnit\Framework\Attributes\Group('needsbuild')]
    public function testgetPostalXWindow()
    {
        $response = $this->_uit->getPostalXWindow();
        self::assertEquals(200, $response->getStatusCode());
        self::assertGreaterThan(100, strlen($response->getBody()));
    }

    public function testDownloadPreviewInvalidPath(): void
    {
        $uit = new class extends Tinebase_Frontend_Http {
            protected function _handleFailure($code = Tinebase_Server_Abstract::HTTP_ERROR_CODE_INTERNAL_SERVER_ERROR)
            {
                // the original sends the header and dies
                throw new LogicException('request failed', $code);
            }
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionCode(Tinebase_Server_Abstract::HTTP_ERROR_CODE_NOT_FOUND);

        // path without container type (personal / shared), e.g. "undefined" + file name of a client bug
        $appId = Tinebase_Application::getInstance()->getApplicationByName(Filemanager_Config::APP_NAME)->getId();
        $uit->downloadPreview('undefinedfile.docx', $appId, 'thumbnail');
    }

    /**
     * the disposition of the request is inline only for exactly "inline" (browsers read e.g. "Inline" as inline, too)
     */
    public function testDownloadTempFileDisposition(): void
    {
        $path = Tinebase_TempFile::getTempPath();
        file_put_contents($path, 'temp file content');
        $tempFile = new Tinebase_Model_TempFile(['name' => 'a.html', 'type' => 'text/html', 'path' => $path], true);
        $uit = new class extends Tinebase_Frontend_Http {
            public array $dispositions = [];

            protected function _prepareHeader($filename, $contentType, $disposition = 'attachment', $additionalHeaders = [])
            {
                $this->dispositions[] = $disposition;
            }

            public function download(Tinebase_Model_TempFile $tempFile, string $disposition): string
            {
                ob_start();
                $this->_downloadTempFile($tempFile, $tempFile->path, $disposition);
                return ob_get_clean();
            }
        };

        try {
            foreach (['inline', 'Inline', '', "inline\r\n", 'attachment'] as $disposition) {
                self::assertSame('temp file content', $uit->download($tempFile, $disposition));
            }
        } finally {
            unlink($path);
        }
        self::assertSame(['inline', 'attachment', 'attachment', 'attachment', 'attachment'], $uit->dispositions);
    }
}
