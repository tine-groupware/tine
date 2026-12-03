<?php

/**
 * Tine 2.0
 *
 * @package     Tinebase
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

declare(strict_types=1);

use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * fetches external resources (e.g. images referenced in mails) on behalf of the user - safely:
 *
 * - http / https only, default ports only, no credentials in the url
 * - the host must resolve to public addresses only (no loopback / private / link-local / reserved, e.g. no
 *   169.254.169.254), checked for every redirect; without proxy the connection is pinned to the checked address
 * - max MAX_REDIRECTS redirects (followed here, not by the client), MAX_SIZE bytes, short timeouts
 * - no cookies, no referer, no auth headers, neutral user agent
 * - all urls of one call are fetched concurrently
 *
 * images are sniffed and re-encoded (sanitizeImage) - this drops metadata, polyglots and broken files
 *
 * @package     Tinebase
 */
class Tinebase_ExternalResource
{
    public const MAX_SIZE = 5 * 1024 * 1024;
    public const MAX_REDIRECTS = 3;
    public const MAX_PIXELS = 40_000_000;
    public const CONNECT_TIMEOUT = 3;
    public const TOTAL_TIMEOUT = 10;
    public const USER_AGENT = 'Mozilla/5.0 (compatible)';

    public const IMAGE_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
    ];
    public const SVG_TYPE = 'image/svg+xml';

    protected static ?HttpClientInterface $_testClient = null;
    /** @var null|callable(string): array */
    protected static $_testResolver = null;

    protected HttpClientInterface $_client;
    /** @var callable(string): array host => ips */
    protected $_resolver;
    protected bool $_viaProxy = false;

    /**
     * @param null|HttpClientInterface $client
     * @param null|callable(string): array $resolver host => list of ips (for tests)
     */
    public function __construct(?HttpClientInterface $client = null, ?callable $resolver = null)
    {
        $client = $client ?? static::$_testClient;
        $resolver = $resolver ?? static::$_testResolver;

        if (null === $client) {
            $options = [
                'max_redirects' => 0,
                'timeout' => static::CONNECT_TIMEOUT,
                'max_duration' => static::TOTAL_TIMEOUT,
            ];
            $proxyConfig = Tinebase_Config::getInstance()->get(Tinebase_Config::INTERNET_PROXY);
            if (!empty($proxyConfig['proxy_host'])) {
                $auth = !empty($proxyConfig['proxy_user']) ? rawurlencode($proxyConfig['proxy_user']) . ':'
                    . rawurlencode($proxyConfig['proxy_pass'] ?? '') . '@' : '';
                $options['proxy'] = 'http://' . $auth . $proxyConfig['proxy_host']
                    . (!empty($proxyConfig['proxy_port']) ? ':' . $proxyConfig['proxy_port'] : '');
                $this->_viaProxy = true;
            }
            $client = HttpClient::create($options);
        }

        $this->_client = $client;
        $this->_resolver = $resolver ?? [$this, '_resolve'];
    }

    /**
     * for tests: http client / resolver used by new instances
     */
    public static function setTestClient(?HttpClientInterface $client, ?callable $resolver = null): void
    {
        static::$_testClient = $client;
        static::$_testResolver = $resolver;
    }

    /**
     * fetch urls concurrently
     *
     * @param string[] $urls
     * @return array<string, string|Throwable> url => content or the reason why it couldn't be fetched
     *   (Tinebase_Exception_AccessDenied: blocked url)
     */
    public function fetchAll(array $urls): array
    {
        $results = [];
        $pending = array_combine($urls, $urls); // original url => url of the current hop

        for ($hop = 0; $pending && $hop <= static::MAX_REDIRECTS; ++$hop) {
            /** @var array<string, ResponseInterface> $responses */
            $responses = [];
            foreach ($pending as $url => $current) {
                try {
                    $responses[$url] = $this->_request($current);
                } catch (Tinebase_Exception_AccessDenied $tead) {
                    $results[$url] = $tead;
                }
            }
            $pending = [];
            $bodies = [];

            foreach ($responses as $url => $response) {
                $bodies[$url] = '';
            }
            $byResponse = new SplObjectStorage();
            foreach ($responses as $url => $response) {
                $byResponse[$response] = $url;
            }

            foreach ($this->_client->stream(array_values($responses)) as $response => $chunk) {
                $url = $byResponse[$response];
                if (isset($results[$url]) || isset($pending[$url])) {
                    continue;
                }
                try {
                    if ($chunk->isFirst()) {
                        $status = $response->getStatusCode();
                        if (in_array($status, [301, 302, 303, 307, 308])) {
                            $location = $response->getHeaders(false)['location'][0] ?? null;
                            $response->cancel();
                            if (null === $location) {
                                throw new Tinebase_Exception_UnexpectedValue('redirect without location');
                            }
                            $pending[$url] = static::resolveUrl($responses[$url]->getInfo('url'), $location);
                            continue;
                        }
                        if (200 !== $status) {
                            $response->cancel();
                            throw new Tinebase_Exception_NotFound('http status ' . $status);
                        }
                        $length = $response->getHeaders(false)['content-length'][0] ?? null;
                        if (null !== $length && (int)$length > static::MAX_SIZE) {
                            $response->cancel();
                            throw new Tinebase_Exception_UnexpectedValue('too large');
                        }
                    }
                    $bodies[$url] .= $chunk->getContent();
                    if (strlen($bodies[$url]) > static::MAX_SIZE) {
                        $response->cancel();
                        throw new Tinebase_Exception_UnexpectedValue('too large');
                    }
                    if ($chunk->isLast()) {
                        $results[$url] = $bodies[$url];
                    }
                } catch (Tinebase_Exception | Tinebase_Exception_UnexpectedValue $te) {
                    $results[$url] = $te;
                } catch (Throwable $t) {
                    // transport errors (timeout, dns, connection, blocked address of the connection)
                    $response->cancel();
                    $results[$url] = new Tinebase_Exception_NotFound(get_class($t) . ': ' . $t->getMessage());
                }
            }
            foreach (array_keys($responses) as $url) {
                if (!isset($results[$url]) && !isset($pending[$url])) {
                    $results[$url] = new Tinebase_Exception_NotFound('no response');
                }
            }
        }

        foreach (array_keys($pending) as $url) {
            $results[$url] = new Tinebase_Exception_UnexpectedValue('too many redirects');
        }

        if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
            foreach ($results as $url => $result) {
                // no full urls above debug - they may contain tracking tokens (personal data)
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' ' . $url . ': '
                    . (is_string($result) ? strlen($result) . ' bytes' : $result->getMessage()));
            }
        }

        return $results;
    }

    /**
     * fetch one url
     *
     * @throws Throwable
     */
    public function fetch(string $url): string
    {
        $result = $this->fetchAll([$url])[$url];
        if ($result instanceof Throwable) {
            throw $result;
        }
        return $result;
    }

    /**
     * check the url and its host, start the request
     *
     * @throws Tinebase_Exception_AccessDenied
     */
    protected function _request(string $url): ResponseInterface
    {
        $parts = parse_url($url);
        if (
            false === $parts || !isset($parts['scheme'], $parts['host'])
            || !in_array(strtolower($parts['scheme']), ['http', 'https'])
        ) {
            throw new Tinebase_Exception_AccessDenied('only http(s) urls are allowed');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new Tinebase_Exception_AccessDenied('no credentials in urls');
        }
        if (isset($parts['port']) && !in_array((int)$parts['port'], [80, 443])) {
            throw new Tinebase_Exception_AccessDenied('only the default ports are allowed');
        }

        $host = strtolower(trim($parts['host'], '[]'));
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : ($this->_resolver)($host);
        if (empty($ips)) {
            throw new Tinebase_Exception_AccessDenied('host could not be resolved');
        }
        foreach ($ips as $ip) {
            if (!static::isPublicIp($ip)) {
                throw new Tinebase_Exception_AccessDenied('host resolves to a non public address');
            }
        }

        $options = [
            'headers' => [
                'User-Agent' => static::USER_AGENT,
                'Accept' => 'image/avif,image/webp,image/png,image/svg+xml,image/*;q=0.8',
            ],
            'max_redirects' => 0,
            'timeout' => static::CONNECT_TIMEOUT,
            'max_duration' => static::TOTAL_TIMEOUT,
        ];
        if (!$this->_viaProxy && !filter_var($host, FILTER_VALIDATE_IP)) {
            // connect to the checked address (no second dns lookup - dns rebinding)
            $options['resolve'] = [$host => $ips[0]];
        }

        return $this->_client->request('GET', $url, $options);
    }

    /**
     * @return string[]
     */
    protected function _resolve(string $host): array
    {
        $ips = gethostbynamel($host) ?: [];
        $records = @dns_get_record($host, DNS_AAAA) ?: [];
        foreach ($records as $record) {
            if (isset($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }
        return $ips;
    }

    public static function isPublicIp(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        // IPv4 mapped IPv6 addresses
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m)) {
            $ip = $m[1];
        }
        return !IpUtils::isPrivateIp($ip)
            && false !== filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
            // carrier grade nat, benchmarking, multicast
            && !IpUtils::checkIp($ip, ['100.64.0.0/10', '198.18.0.0/15', '224.0.0.0/4', 'ff00::/8']);
    }

    /**
     * resolve a (relative) redirect location against the url
     */
    public static function resolveUrl(string $base, string $location): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $location)) {
            return $location;
        }
        $parts = parse_url($base);
        $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        if (str_starts_with($location, '//')) {
            return $parts['scheme'] . ':' . $location;
        }
        if (str_starts_with($location, '/')) {
            return $origin . $location;
        }
        $path = $parts['path'] ?? '/';
        return $origin . substr($path, 0, strrpos($path, '/') + 1) . $location;
    }

    /**
     * check and re-encode an image: only jpeg / png / gif / webp (svg optionally, not re-encoded), re-encoding drops
     * metadata, polyglots and broken files
     *
     * @return array{content: string, contenttype: string}
     * @throws Tinebase_Exception_UnexpectedValue
     */
    public static function sanitizeImage(string $content, bool $allowSvg = false): array
    {
        $type = (new finfo(FILEINFO_MIME_TYPE))->buffer($content) ?: '';
        $isXml = 'text/xml' === $type || 'application/xml' === $type;
        if (static::SVG_TYPE === $type || $isXml && preg_match('/<svg[\s>]/i', substr($content, 0, 4096))) {
            if (!$allowSvg) {
                throw new Tinebase_Exception_UnexpectedValue('svg', 415);
            }
            return ['content' => $content, 'contenttype' => static::SVG_TYPE];
        }
        if (!isset(static::IMAGE_TYPES[$type])) {
            throw new Tinebase_Exception_UnexpectedValue('not an image: ' . $type, 415);
        }

        $size = @getimagesizefromstring($content);
        if (!$size || $size[0] * $size[1] > static::MAX_PIXELS) {
            throw new Tinebase_Exception_UnexpectedValue('broken or too large image');
        }

        $format = static::IMAGE_TYPES[$type];
        try {
            if (class_exists('Imagick')) {
                $imagick = new Imagick();
                $imagick->setResourceLimit(Imagick::RESOURCETYPE_AREA, static::MAX_PIXELS);
                $imagick->readImageBlob($content);
                if ('gif' === $format && $imagick->getNumberImages() > 1) {
                    $imagick = $imagick->coalesceImages();
                }
                foreach ($imagick as $frame) {
                    $frame->stripImage();
                }
                $imagick->setFormat('jpg' === $format ? 'jpeg' : $format);
                $result = $imagick->getImagesBlob();
                $imagick->clear();
            } else {
                $gd = imagecreatefromstring($content);
                if (false === $gd) {
                    throw new Tinebase_Exception_UnexpectedValue('broken image');
                }
                ob_start();
                match ($format) {
                    'jpg' => imagejpeg($gd, null, 90),
                    'gif' => imagegif($gd),
                    'webp' => imagewebp($gd),
                    default => imagepng($gd),
                };
                $result = ob_get_clean();
            }
        } catch (ImagickException $ie) {
            throw new Tinebase_Exception_UnexpectedValue('broken image: ' . $ie->getMessage());
        }

        if (!$result) {
            throw new Tinebase_Exception_UnexpectedValue('broken image');
        }
        return ['content' => $result, 'contenttype' => $type];
    }
}
