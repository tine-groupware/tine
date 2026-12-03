<?php

/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Felamimail
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

declare(strict_types=1);

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Test class for Felamimail_Controller_ExternalImage (external images loaded by the server)
 */
class Felamimail_Controller_ExternalImageTest extends Felamimail_TestCase
{
    public const PNG_URL = 'https://images.example/logo.png';
    public const CSS_URL = 'https://images.example/bg.png';
    public const SVG_URL = 'https://images.example/icon.svg';
    public const LINK_URL = 'https://shop.example/offer';

    /** @var string[] */
    protected array $_requested = [];

    protected function setUp(): void
    {
        parent::setUp();

        $png = Tinebase_ExternalResourceTest::getPng();
        $responses = [
            self::PNG_URL => $png,
            self::CSS_URL => $png,
            self::SVG_URL => '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"/>',
        ];
        $client = new MockHttpClient(function (string $method, string $url) use ($responses) {
            $this->_requested[] = $url;
            return isset($responses[$url]) ? new MockResponse($responses[$url])
                : new MockResponse('', ['http_code' => 404]);
        });
        Tinebase_ExternalResource::setTestClient($client, fn() => ['93.184.215.14']);
        Felamimail_Controller_ExternalImage::destroyInstance();
    }

    protected function tearDown(): void
    {
        Tinebase_ExternalResource::setTestClient(null);
        Felamimail_Controller_ExternalImage::destroyInstance();
        parent::tearDown();
    }

    protected function _getCacheId(Felamimail_Model_Message $message, string $url): string
    {
        return Felamimail_Controller_ExternalImage::getCacheId(
            Felamimail_Model_Message::class,
            $message->getId(),
            $url
        );
    }

    protected function _appendHtmlMessage(string $subject): Felamimail_Model_Message
    {
        $eml = "From: sender@example.org\r\n"
            . "To: " . $this->_account->email . "\r\n"
            . "Subject: $subject\r\n"
            . "X-Tine20TestMessage: jsontest\r\n"
            . "MIME-Version: 1.0\r\n"
            . "Content-Type: text/html; charset=utf-8\r\n\r\n"
            . '<html><body><p><img src="' . self::PNG_URL . '" alt="logo"></p>'
            . '<p><a href="' . self::LINK_URL . '" style="background-image:url(' . self::CSS_URL . ')">offer</a></p>'
            . '<p><img src="' . self::SVG_URL . '"></p></body></html>' . "\r\n";
        $stream = fopen('php://memory', 'w+');
        fwrite($stream, $eml);
        rewind($stream);
        $this->_foldersToClear[] = $this->_testFolderName;
        Felamimail_Controller_Message::getInstance()->appendMessage($this->_getFolder($this->_testFolderName), $stream);
        $message = $this->_searchForMessageBySubject($subject, $this->_testFolderName);
        return Felamimail_Controller_Message::getInstance()->get($message['id']);
    }

    public function testExternalImageUrls(): void
    {
        $message = $this->_appendHtmlMessage('external images ' . Tinebase_Record_Abstract::generateUID(8));

        $urls = Felamimail_Controller_Message::getInstance()
            ->getExternalImageUrls(Felamimail_Model_Message::class, $message->getId());

        self::assertEqualsCanonicalizing([self::PNG_URL, self::CSS_URL, self::SVG_URL], array_values($urls));
        self::assertSame(self::PNG_URL, $urls[sha1(self::PNG_URL)]);
        self::assertNotContains(self::LINK_URL, $urls, 'links are no images');
    }

    public function testLoadImage(): void
    {
        $message = $this->_appendHtmlMessage('external images ' . Tinebase_Record_Abstract::generateUID(8));
        $ctrl = Felamimail_Controller_ExternalImage::getInstance();

        $id = $this->_getCacheId($message, self::PNG_URL);
        $record = $ctrl->getImage($id);

        self::assertNotNull($record, $ctrl->getFailureReason(sha1(self::PNG_URL)));
        self::assertSame(self::PNG_URL, $record->{Felamimail_Model_AttachmentCache::FLD_URL});
        $node = $record->attachments->getFirstRecord();
        self::assertSame('ext-' . sha1(self::PNG_URL) . '.png', $node->name);
        $content = file_get_contents(Tinebase_FileSystem::getInstance()->getRealPathForHash($node->hash));
        self::assertNotFalse(@imagecreatefromstring($content));

        // second time from the cache
        $this->_requested = [];
        self::assertNotNull($ctrl->getImage($id));
        self::assertSame([], $this->_requested);
    }

    public function testHttpFrontend(): void
    {
        $message = $this->_appendHtmlMessage('external images ' . Tinebase_Record_Abstract::generateUID(8));
        $frontend = new Felamimail_Frontend_Http();

        ob_start();
        $frontend->getExternalImage($this->_getCacheId($message, self::PNG_URL));
        $png = ob_get_clean();
        self::assertSame('image/png', (new finfo(FILEINFO_MIME_TYPE))->buffer($png));

        // svg without av scan, url not in the message, no external image id -> transparent placeholder
        $ids = [
            $this->_getCacheId($message, self::SVG_URL),
            $this->_getCacheId($message, 'https://images.example/other.png'),
            Felamimail_Model_Message::class . ':' . $message->getId() . ':1',
        ];
        foreach ($ids as $id) {
            ob_start();
            $frontend->getExternalImage($id);
            self::assertSame('image/gif', (new finfo(FILEINFO_MIME_TYPE))->buffer(ob_get_clean()), $id);
        }
    }

    public function testOnlyUrlsOfTheMessage(): void
    {
        $message = $this->_appendHtmlMessage('external images ' . Tinebase_Record_Abstract::generateUID(8));

        $id = $this->_getCacheId($message, 'https://images.example/not-in-the-message.png');

        self::assertNull(Felamimail_Controller_ExternalImage::getInstance()->getImage($id));
        self::assertSame([], $this->_requested, 'urls which are not in the message must not be fetched');
    }

    public function testOtherUser(): void
    {
        $message = $this->_appendHtmlMessage('external images ' . Tinebase_Record_Abstract::generateUID(8));
        $id = $this->_getCacheId($message, self::PNG_URL);

        // see Felamimail_Frontend_JsonTest::testAttachmentCacheOfOtherUser
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);
        Tinebase_Core::setUser($this->_personas['sclever']);
        try {
            Felamimail_Controller_ExternalImage::getInstance()->getImage($id);
            self::fail('other user must not load the images of a message of an other account');
        } catch (Tinebase_Exception_AccessDenied) {
        } finally {
            Tinebase_Core::setUser($this->_originalTestUser);
        }
        self::assertSame([], $this->_requested);
    }

    public function testSvgOnlyWithAvScan(): void
    {
        $message = $this->_appendHtmlMessage('external images ' . Tinebase_Record_Abstract::generateUID(8));
        $ctrl = Felamimail_Controller_ExternalImage::getInstance();

        // no av scan (default) -> no svg, but the reason for the user
        $result = $ctrl->loadAll(Felamimail_Model_Message::class, $message->getId());
        self::assertNull($result[sha1(self::PNG_URL)]);
        self::assertNull($result[sha1(self::CSS_URL)]);
        $reason = $result[sha1(self::SVG_URL)];
        self::assertSame(Felamimail_Controller_ExternalImage::REASON_SVG_REQUIRES_AVSCAN, $reason);

        // av scan on, no scanner -> as without scan
        Felamimail_Config::getInstance()->set(Felamimail_Config::EXTERNAL_IMAGES_AV_SCAN, true);
        self::assertFalse($ctrl->isAvScanActive());

        // av scan on with scanner -> svg is loaded, infected images are not
        $fsConfig = Tinebase_Config::getInstance()->{Tinebase_Config::FILESYSTEM};
        $fsConfig->{Tinebase_Config::FILESYSTEM_AVSCAN_MODE} = 'unittest';
        Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::FILESYSTEM, $fsConfig);
        $scanner = Felamimail_Controller_ExternalImageTestScanner::class;
        Tinebase_FileSystem_AVScan_Factory::registerScanner('unittest', $scanner);
        try {
            self::assertTrue($ctrl->isAvScanActive());
            $result = $ctrl->loadAll(Felamimail_Model_Message::class, $message->getId());
            self::assertNull($result[sha1(self::SVG_URL)], 'svg is loaded with av scan');

            $scanner::$result = Tinebase_FileSystem_AVScan_Result::RESULT_FOUND;
            $message2 = $this->_appendHtmlMessage('external images ' . Tinebase_Record_Abstract::generateUID(8));
            $result = $ctrl->loadAll(Felamimail_Model_Message::class, $message2->getId());
            self::assertSame(Felamimail_Controller_ExternalImage::REASON_VIRUS, $result[sha1(self::PNG_URL)]);
        } finally {
            $scanner::$result = Tinebase_FileSystem_AVScan_Result::RESULT_OK;
            $fsConfig->{Tinebase_Config::FILESYSTEM_AVSCAN_MODE} = Tinebase_FileSystem_AVScan_Factory::MODE_OFF;
            Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::FILESYSTEM, $fsConfig);
        }
    }
}

/**
 * av scanner for the test
 */
class Felamimail_Controller_ExternalImageTestScanner implements Tinebase_FileSystem_AVScan_Interface
{
    public static string $result = Tinebase_FileSystem_AVScan_Result::RESULT_OK;

    public function scan($handle)
    {
        return new Tinebase_FileSystem_AVScan_Result(static::$result, null);
    }
}
