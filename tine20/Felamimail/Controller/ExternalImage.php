<?php

/**
 * Tine 2.0
 *
 * @package     Felamimail
 * @subpackage  Controller
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

declare(strict_types=1);

/**
 * external images of mails: the server loads, checks and stores them (in the attachment cache, part id
 * ext-<sha1 of the url>), the browser gets them from tine and never contacts the external host
 *
 * - only urls which occur in a message the user can read can be loaded (no open proxy)
 * - fetching: Tinebase_ExternalResource (public hosts only, limits), images are re-encoded
 * - antivirus scan (config externalImagesAvScan, filesystem scanner): svg images only with scan
 *
 * @package     Felamimail
 * @subpackage  Controller
 */
class Felamimail_Controller_ExternalImage
{
    /** @use Tinebase_Controller_SingletonTrait<Felamimail_Controller_ExternalImage> */
    use Tinebase_Controller_SingletonTrait;

    // max images of a mail which are prefetched
    public const PREFETCH_MAX_IMAGES = 50;

    // reasons why an image is not delivered (http header of the placeholder, for the client)
    public const REASON_NOT_FOUND = 'not-found';
    public const REASON_FETCH_FAILED = 'fetch-failed';
    public const REASON_BLOCKED = 'blocked';
    public const REASON_NOT_AN_IMAGE = 'not-an-image';
    public const REASON_SVG_REQUIRES_AVSCAN = 'svg-requires-avscan';
    public const REASON_VIRUS = 'virus';

    /**
     * results of loadAll(): url => content or exception, used by fetchImage()
     *
     * @var array<string, string|Throwable>
     */
    protected array $_prefetched = [];

    /**
     * checked images of getImage(), stored by the attachment cache (fetchImage())
     *
     * @var array<string, array{content: string, contenttype: string}>
     */
    protected array $_images = [];

    /**
     * why the last image of a url (sha1) couldn't be loaded
     *
     * @var array<string, string>
     */
    protected array $_failureReasons = [];

    protected static bool $_avNoticeLogged = false;

    /**
     * id of the attachment cache record of an external image
     */
    public static function getCacheId(string $sourceModel, string $sourceId, string $url): string
    {
        return $sourceModel . ':' . $sourceId . ':' . Felamimail_Model_AttachmentCache::EXTERNAL_IMAGE_PREFIX
            . sha1($url);
    }

    /**
     * is the av scan of external images active (config + scanner)?
     */
    public function isAvScanActive(): bool
    {
        if (!Felamimail_Config::getInstance()->{Felamimail_Config::EXTERNAL_IMAGES_AV_SCAN}) {
            return false;
        }
        $avScanMode = Tinebase_Config::getInstance()->{Tinebase_Config::FILESYSTEM}
            ->{Tinebase_Config::FILESYSTEM_AVSCAN_MODE};
        if (Tinebase_FileSystem_AVScan_Factory::MODE_OFF === $avScanMode) {
            if (!static::$_avNoticeLogged && Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) {
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__ . ' '
                    . Felamimail_Config::EXTERNAL_IMAGES_AV_SCAN . ' is on, but there is no antivirus scanner ('
                    . Tinebase_Config::FILESYSTEM . '.' . Tinebase_Config::FILESYSTEM_AVSCAN_MODE . ' = '
                    . Tinebase_FileSystem_AVScan_Factory::MODE_OFF . ') - external images are loaded without scan, '
                    . 'svg images are not loaded');
                static::$_avNoticeLogged = true;
            }
            return false;
        }
        return true;
    }

    /**
     * load the image: fetch (or take the result of loadAll()), check, re-encode, scan
     *
     * @return array{content: string, contenttype: string}
     * @throws Tinebase_Exception_UnexpectedValue (with the reason as message)
     */
    public function fetchImage(string $url): array
    {
        $hash = sha1($url);
        if (isset($this->_images[$url])) {
            $image = $this->_images[$url];
            unset($this->_images[$url]);
            return $image;
        }
        try {
            $content = $this->_prefetched[$url] ?? null;
            unset($this->_prefetched[$url]);
            if (null === $content) {
                $content = (new Tinebase_ExternalResource())->fetchAll([$url])[$url];
            }
            if ($content instanceof Tinebase_Exception_AccessDenied) {
                throw new Tinebase_Exception_UnexpectedValue(self::REASON_BLOCKED);
            }
            if ($content instanceof Throwable) {
                throw new Tinebase_Exception_UnexpectedValue(self::REASON_FETCH_FAILED);
            }

            $avScan = $this->isAvScanActive();
            try {
                $image = Tinebase_ExternalResource::sanitizeImage($content, $avScan);
            } catch (Tinebase_Exception_UnexpectedValue $teuv) {
                throw new Tinebase_Exception_UnexpectedValue('svg' === $teuv->getMessage() ?
                    self::REASON_SVG_REQUIRES_AVSCAN : self::REASON_NOT_AN_IMAGE);
            }

            if ($avScan) {
                $this->_avScan($image);
            }
            return $image;
        } catch (Tinebase_Exception_UnexpectedValue $teuv) {
            $this->_failureReasons[$hash] = $teuv->getMessage();
            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
                // no url above debug - it may contain tracking tokens
                Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' external image ' . $hash
                    . ' not loaded: ' . $teuv->getMessage());
            }
            throw $teuv;
        }
    }

    /**
     * @param array{content: string, contenttype: string} $image
     * @throws Tinebase_Exception_UnexpectedValue
     */
    protected function _avScan(array $image): void
    {
        $handle = fopen('php://memory', 'w+');
        fwrite($handle, $image['content']);
        rewind($handle);
        try {
            $result = Tinebase_FileSystem_AVScan_Factory::getScanner()->scan($handle);
        } finally {
            fclose($handle);
        }
        if (Tinebase_FileSystem_AVScan_Result::RESULT_FOUND === $result->result) {
            throw new Tinebase_Exception_UnexpectedValue(self::REASON_VIRUS);
        }
        if (Tinebase_FileSystem_AVScan_Result::RESULT_OK !== $result->result) {
            if (Tinebase_ExternalResource::SVG_TYPE === $image['contenttype']) {
                // svg only with a successful scan
                throw new Tinebase_Exception_UnexpectedValue(self::REASON_SVG_REQUIRES_AVSCAN);
            }
            Tinebase_Core::getLogger()->warn(__METHOD__ . '::' . __LINE__
                . ' antivirus scan of an external image failed - loaded without scan');
        }
    }

    /**
     * load all external images of a message (concurrently) into the attachment cache
     *
     * @return array<string, string|null> sha1 of the url => null (loaded) or the reason why not
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_NotFound
     */
    public function loadAll(string $sourceModel, string $sourceId, ?int $max = null): array
    {
        $urls = Felamimail_Controller_Message::getInstance()->getExternalImageUrls($sourceModel, $sourceId);
        if (empty($urls)) {
            return [];
        }
        if (null !== $max) {
            $urls = array_slice($urls, 0, $max, true);
        }

        $cacheCtrl = Felamimail_Controller_AttachmentCache::getInstance();
        $ids = [];
        foreach ($urls as $url) {
            $ids[$url] = static::getCacheId($sourceModel, $sourceId, $url);
        }
        $existing = $cacheCtrl->getBackend()->getMultiple(array_values($ids))->getArrayOfIds();
        $missing = array_keys(array_diff($ids, $existing));
        if ($missing) {
            $this->_prefetched = array_merge($this->_prefetched, (new Tinebase_ExternalResource())->fetchAll($missing));
        }

        $result = [];
        foreach ($ids as $url => $id) {
            $result[sha1($url)] = $this->getImage($id) ? null : $this->getFailureReason(sha1($url));
        }
        $this->_prefetched = [];
        return $result;
    }

    /**
     * the attachment cache record of an external image (loads it if needed)
     *
     * the image is checked (url of the message, fetched, re-encoded, scanned) before the cache record is created - a
     * record is created for loadable images only
     *
     * @return Felamimail_Model_AttachmentCache|null null if it couldn't be loaded (getFailureReason())
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_InvalidArgument
     */
    public function getImage(string $id): ?Felamimail_Model_AttachmentCache
    {
        $parts = explode(':', $id, 3);
        $prefix = Felamimail_Model_AttachmentCache::EXTERNAL_IMAGE_PREFIX;
        if (3 !== count($parts) || !str_starts_with($parts[2], $prefix)) {
            throw new Tinebase_Exception_InvalidArgument('no external image id');
        }
        [$sourceModel, $sourceId, $partId] = $parts;
        $hash = substr($partId, strlen(Felamimail_Model_AttachmentCache::EXTERNAL_IMAGE_PREFIX));
        $cacheCtrl = Felamimail_Controller_AttachmentCache::getInstance();

        if (0 === $cacheCtrl->getBackend()->getMultiple([$id])->count()) {
            try {
                $urls = Felamimail_Controller_Message::getInstance()->getExternalImageUrls($sourceModel, $sourceId);
            } catch (Tinebase_Exception_NotFound) {
                return null;
            }
            if (!isset($urls[$hash])) {
                // only urls of the message are loaded
                $this->_failureReasons[$hash] = self::REASON_NOT_FOUND;
                return null;
            }
            try {
                $this->_images[$urls[$hash]] = $this->fetchImage($urls[$hash]);
            } catch (Tinebase_Exception_UnexpectedValue) {
                return null;
            }
        }

        try {
            /** @var Felamimail_Model_AttachmentCache $record */
            $record = $cacheCtrl->get($id);
        } catch (Tinebase_Exception_NotFound) {
            return null;
        }
        if (!($node = $record->attachments?->getFirstRecord())) {
            return null;
        }
        if ($node->is_quarantined) {
            $this->_failureReasons[$hash] = self::REASON_VIRUS;
            return null;
        }
        return $record;
    }

    /**
     * replaces the urls of loaded external images (Felamimail.getExternalImage) and the placeholders of blocked ones
     * by the original urls - for mails to be sent (reply / forward / drafts): the recipients get the original mail, no
     * tine urls leave the server
     */
    public function restoreOriginalUrls(string $html): string
    {
        $placeholder = '.svg?' . Felamimail_HTMLPurifier_URIFilter_TransformURI::BLOCKED_IMAGE_PARAM . '=';
        if (!str_contains($html, 'Felamimail.getExternalImage') && !str_contains($html, $placeholder)) {
            return $html;
        }
        $pattern = '#(?:https?://[^"\'\s()<>]*/)?(?:index\.php\?method=Felamimail\.getExternalImage(?:&amp;|&)id='
            . '|images/icon-set/[a-z_]+' . preg_quote($placeholder, '#') . ')([A-Za-z0-9_%:.\-]+)#';
        return preg_replace_callback($pattern, function (array $match): string {
            $parts = explode(':', rawurldecode($match[1]), 3);
            $prefix = Felamimail_Model_AttachmentCache::EXTERNAL_IMAGE_PREFIX;
            $url = '';
            if (3 === count($parts) && str_starts_with($parts[2], $prefix)) {
                try {
                    // acl checked, cached per message
                    $urls = Felamimail_Controller_Message::getInstance()->getExternalImageUrls($parts[0], $parts[1]);
                    $url = $urls[substr($parts[2], strlen($prefix))] ?? '';
                } catch (Tinebase_Exception_ProgramFlow) {
                    // no access / message gone - the image is dropped, no tine url leaves the server
                }
            }
            return htmlspecialchars($url, ENT_QUOTES | ENT_HTML5);
        }, $html);
    }

    public function getFailureReason(string $hash): string
    {
        return $this->_failureReasons[$hash] ?? self::REASON_NOT_FOUND;
    }
}
