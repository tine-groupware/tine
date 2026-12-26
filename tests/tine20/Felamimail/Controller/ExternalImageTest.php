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

    protected function _appendHtmlMessage(string $subject, ?string $folderName = null): Felamimail_Model_Message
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
        $this->_requested = [];
        $folderName = $folderName ?? $this->_testFolderName;
        $this->_foldersToClear[] = $folderName;
        Felamimail_Controller_Message::getInstance()->appendMessage($this->_getFolder($folderName), $stream);
        $message = $this->_searchForMessageBySubject($subject, $folderName);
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

    public function testPurifyModes(): void
    {
        $ctrl = Felamimail_Controller_Message::getInstance();
        $html = '<p><img src="' . self::PNG_URL . '"><a href="' . self::LINK_URL . '" style="background-image:url('
            . self::CSS_URL . ')">offer</a></p>';
        $blocked = new ReflectionProperty($ctrl, '_blockedExternalImages');

        try {
            $ctrl->setExternalImagesMode(Felamimail_Controller_Message::EXTERNAL_IMAGES_BLOCK);
            $blocked->setValue($ctrl, 0);
            $body = $ctrl->purifyBodyContent($html, 'msgid');
            self::assertStringNotContainsString('images.example', $body);
            self::assertStringContainsString('href="' . self::LINK_URL . '"', $body);
            self::assertSame(2, $blocked->getValue($ctrl));

            $ctrl->setExternalImagesMode(Felamimail_Controller_Message::EXTERNAL_IMAGES_PROXY);
            $body = $ctrl->purifyBodyContent($html, 'msgid');
            self::assertStringNotContainsString('images.example', $body);
            foreach ([self::PNG_URL, self::CSS_URL] as $url) {
                $id = Felamimail_Controller_ExternalImage::getCacheId(Felamimail_Model_Message::class, 'msgid', $url);
                self::assertStringContainsString('index.php?method=Felamimail.getExternalImage&amp;id='
                    . rawurlencode($id), $body);
            }
            self::assertStringContainsString('href="' . self::LINK_URL . '"', $body);

            $ctrl->setExternalImagesMode(Felamimail_Controller_Message::EXTERNAL_IMAGES_DIRECT);
            self::assertStringContainsString(self::PNG_URL, $ctrl->purifyBodyContent($html, 'msgid'));
        } finally {
            $ctrl->setExternalImagesMode(null);
        }

        // config -> mode
        $config = Felamimail_Config::getInstance();
        $expected = [
            Felamimail_Config::EXTERNAL_IMAGES_NEVER => [Felamimail_Controller_Message::EXTERNAL_IMAGES_REMOVE,
                Felamimail_Controller_Message::EXTERNAL_IMAGES_REMOVE],
            Felamimail_Config::EXTERNAL_IMAGES_ON_DEMAND => [Felamimail_Controller_Message::EXTERNAL_IMAGES_BLOCK,
                Felamimail_Controller_Message::EXTERNAL_IMAGES_PROXY],
            Felamimail_Config::EXTERNAL_IMAGES_ALWAYS => [Felamimail_Controller_Message::EXTERNAL_IMAGES_PROXY,
                Felamimail_Controller_Message::EXTERNAL_IMAGES_PROXY],
            Felamimail_Config::EXTERNAL_IMAGES_DIRECT => [Felamimail_Controller_Message::EXTERNAL_IMAGES_DIRECT,
                Felamimail_Controller_Message::EXTERNAL_IMAGES_DIRECT],
        ];
        try {
            foreach ($expected as $configValue => [$default, $load]) {
                $config->set(Felamimail_Config::EXTERNAL_IMAGES, $configValue);
                self::assertSame($default, $ctrl->getExternalImagesMode(), $configValue);
                self::assertSame($load, $ctrl->getExternalImagesMode(true), $configValue);
            }
        } finally {
            $config->set(Felamimail_Config::EXTERNAL_IMAGES, Felamimail_Config::EXTERNAL_IMAGES_ON_DEMAND);
        }
    }

    public function testGetMessageLoadImages(): void
    {
        $onDemand = Felamimail_Config::EXTERNAL_IMAGES_ON_DEMAND;
        Felamimail_Config::getInstance()->set(Felamimail_Config::EXTERNAL_IMAGES, $onDemand);
        $message = $this->_appendHtmlMessage('external images ' . Tinebase_Record_Abstract::generateUID(8));

        // on demand: blocked, the client shows the info bar
        $data = $this->_json->getMessage($message->getId(), 'text/html');
        self::assertSame(3, (int)$data['blocked_external_images']);
        self::assertStringNotContainsString('images.example', $data['body']);

        // "show images": the body with the urls of the server, all images loaded before
        $data = $this->_json->getMessage($message->getId(), 'text/html', true);
        self::assertSame(0, (int)$data['blocked_external_images']);
        self::assertSame(1, (int)$data['external_images_svg_blocked']);
        self::assertStringContainsString('Felamimail.getExternalImage', $data['body']);
        self::assertStringNotContainsString('images.example', $data['body']);
        self::assertEqualsCanonicalizing([self::PNG_URL, self::CSS_URL, self::SVG_URL], $this->_requested);
        $id = $this->_getCacheId($message, self::PNG_URL);
        self::assertNotNull(Felamimail_Controller_ExternalImage::getInstance()->getImage($id));

        // the default body is cached separately
        $data = $this->_json->getMessage($message->getId(), 'text/html');
        self::assertSame(3, (int)$data['blocked_external_images']);

        // reply / forward: the recipients get the original urls
        $reply = $this->_json->getMessage($message->getId(), 'text/html', true)['body'];
        $absolute = str_replace('index.php?', 'https://tine.example/index.php?', $reply);
        foreach ([$reply, $absolute] as $html) {
            $restored = Felamimail_Controller_ExternalImage::getInstance()->restoreOriginalUrls($html);
            self::assertStringNotContainsString('Felamimail.getExternalImage', $restored);
            self::assertStringContainsString('src="' . self::PNG_URL . '"', $restored);
            self::assertStringContainsString(self::CSS_URL, $restored);
        }
        $foreign = 'index.php?method=Felamimail.getExternalImage&amp;id='
            . rawurlencode($this->_getCacheId($message, 'https://images.example/other.png'));
        self::assertSame('<img src="">', Felamimail_Controller_ExternalImage::getInstance()
            ->restoreOriginalUrls('<img src="' . $foreign . '">'));
    }

    /**
     * on demand: a blocked image is a placeholder (with the size the mail gives it) - and a reply / forward of the
     * mail gets the original urls again
     */
    public function testBlockedImagePlaceholder(): void
    {
        // the mimetype icon of the image
        $placeholder = fn(Felamimail_Model_Message|string $message, string $url, string $icon) =>
            'images/icon-set/' . $icon . '.svg?blocked_image=' . rawurlencode(
                Felamimail_Controller_ExternalImage::getCacheId(Felamimail_Model_Message::class,
                    is_string($message) ? $message : $message->getId(), $url));

        $ctrl = Felamimail_Controller_Message::getInstance();
        try {
            $ctrl->setExternalImagesMode(Felamimail_Controller_Message::EXTERNAL_IMAGES_BLOCK);
            $body = $ctrl->purifyBodyContent('<p><img src="' . self::PNG_URL . '" width="120" height="40" alt="logo">'
                . '<span style="background-image:url(' . self::CSS_URL . ')">offer</span></p>', 'msgid');
            self::assertStringContainsString('<img src="' . $placeholder('msgid', self::PNG_URL, 'icon_mime_png')
                . '" width="120" height="40" alt="logo"', $body);
            // only images get a placeholder, css url() is removed as before
            self::assertStringNotContainsString('url(', $body);
            self::assertStringNotContainsString('images.example', $body);

            foreach ([
                'https://images.example/photo.JPG?size=big' => 'icon_mime_jpg',
                'https://images.example/photo.jpeg' => 'icon_mime_jpeg',
                'https://images.example/a.b/anim.gif' => 'icon_mime_gif',
                // no (image) extension in the path: the general image icon
                'https://images.example/image' => 'icon_file_image',
                'https://images.example/image.php?file=logo.png' => 'icon_file_image',
                'https://images.example' => 'icon_file_image',
            ] as $url => $icon) {
                self::assertStringContainsString('<img src="' . $placeholder('msgid', $url, $icon) . '"',
                    $ctrl->purifyBodyContent('<p><img src="' . $url . '" alt=""></p>', 'msgid'));
                self::assertFileExists(dirname(__DIR__, 4) . '/tine20/images/icon-set/' . $icon . '.svg');
            }
        } finally {
            $ctrl->setExternalImagesMode(null);
        }

        Felamimail_Config::getInstance()->set(Felamimail_Config::EXTERNAL_IMAGES,
            Felamimail_Config::EXTERNAL_IMAGES_ON_DEMAND);
        $message = $this->_appendHtmlMessage('external images ' . Tinebase_Record_Abstract::generateUID(8));
        $data = $this->_json->getMessage($message->getId(), 'text/html');
        self::assertSame(3, (int)$data['blocked_external_images']);
        self::assertStringContainsString('<img src="' . $placeholder($message, self::PNG_URL, 'icon_mime_png')
            . '" alt="logo"', $data['body']);
        self::assertStringContainsString('<img src="' . $placeholder($message, self::SVG_URL, 'icon_mime_svg')
            . '"', $data['body']);
        self::assertStringNotContainsString('images.example', $data['body']);
        self::assertSame([], $this->_requested, 'nothing is loaded for the placeholders');

        // reply / forward: the recipients get the original urls
        $restored = Felamimail_Controller_ExternalImage::getInstance()->restoreOriginalUrls($data['body']);
        self::assertStringContainsString('src="' . self::PNG_URL . '"', $restored);
        self::assertStringContainsString('src="' . self::SVG_URL . '"', $restored);
        self::assertStringNotContainsString('images/icon-set/', $restored);
    }

    /**
     * @return string[] ids of the messages for which the prefetch is queued (until the commit in tests)
     */
    protected function _getQueuedPrefetches(): array
    {
        $cache = new ReflectionProperty(Tinebase_ActionQueue::getInstance(), '_messageCache');
        $ids = [];
        foreach ($cache->getValue(Tinebase_ActionQueue::getInstance()) as $queued) {
            if ('Felamimail.prefetchExternalImages' === $queued['action']) {
                $ids[] = $queued['params'][0];
            }
        }
        return $ids;
    }

    /**
     * prefetch queued (until the commit) or executed directly (queue of the tests)
     */
    protected function _isPrefetched(Felamimail_Model_Message $message): bool
    {
        $requested = $this->_requested;
        $this->_requested = [];
        return in_array($message->getId(), $this->_getQueuedPrefetches()) || !empty($requested);
    }

    public function testPrefetch(): void
    {
        // the queue of the tests executes the action directly
        Felamimail_Controller_Cache_Message::$prefetchExternalImagesWithDirectQueue = true;
        try {
            $this->_testPrefetch();
        } finally {
            Felamimail_Controller_Cache_Message::$prefetchExternalImagesWithDirectQueue = false;
        }
    }

    protected function _testPrefetch(): void
    {
        // the body of new mails is cached as html (that counts the external images)
        $this->_account->display_format = Felamimail_Model_Account::DISPLAY_HTML;
        $this->_account = Felamimail_Controller_Account::getInstance()->update($this->_account);
        $config = Felamimail_Config::getInstance();
        $config->set(Felamimail_Config::EXTERNAL_IMAGES, Felamimail_Config::EXTERNAL_IMAGES_ON_DEMAND);

        // new mail in the junk folder (the test folder) -> no prefetch (it would confirm the address to a spammer)
        $message = $this->_appendHtmlMessage('external images ' . Tinebase_Record_Abstract::generateUID(8));
        self::assertFalse($this->_isPrefetched($message));

        // new mail in the inbox -> prefetch (queued, executed directly by the queue of the tests)
        $message = $this->_appendHtmlMessage('external images ' . Tinebase_Record_Abstract::generateUID(8), 'INBOX');
        $queued = in_array($message->getId(), $this->_getQueuedPrefetches());
        self::assertTrue($this->_isPrefetched($message));
        if ($queued) {
            // the worker
            Felamimail_Controller::getInstance()->prefetchExternalImages($message->getId());
        }

        // "show images" fetches nothing more (only the svg again - not stored without av scan)
        $this->_requested = [];
        $data = $this->_json->getMessage($message->getId(), 'text/html', true);
        self::assertStringContainsString('Felamimail.getExternalImage', $data['body']);
        self::assertSame([self::SVG_URL], $this->_requested);

        // prefetch off / external images never -> not queued
        try {
            $config->set(Felamimail_Config::EXTERNAL_IMAGES_PREFETCH, false);
            $message = $this->_appendHtmlMessage('external images ' . Tinebase_Record_Abstract::generateUID(4), 'INBOX');
            self::assertFalse($this->_isPrefetched($message));

            $config->set(Felamimail_Config::EXTERNAL_IMAGES_PREFETCH, true);
            $config->set(Felamimail_Config::EXTERNAL_IMAGES, Felamimail_Config::EXTERNAL_IMAGES_NEVER);
            $message = $this->_appendHtmlMessage('external images ' . Tinebase_Record_Abstract::generateUID(4), 'INBOX');
            self::assertFalse($this->_isPrefetched($message));
        } finally {
            $config->set(Felamimail_Config::EXTERNAL_IMAGES_PREFETCH, true);
            $config->set(Felamimail_Config::EXTERNAL_IMAGES, Felamimail_Config::EXTERNAL_IMAGES_ON_DEMAND);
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
