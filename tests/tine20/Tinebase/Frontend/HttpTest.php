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

    /**
     * @group needsbuild
     */
    public function testMainScreen()
    {
        $response = $this->_uit->mainScreen();
        self::assertEquals(200, $response->getStatusCode());
        self::assertGreaterThan(100, strlen($response->getBody()));
    }

    /**
     * @group needsbuild
     */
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
}
