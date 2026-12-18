<?php

/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Tinebase
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

declare(strict_types=1);

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Test class for Tinebase_ExternalResource
 */
class Tinebase_ExternalResourceTest extends TestCase
{
    /** @var string[] urls requested from the (mock) client */
    protected array $_requested = [];

    /**
     * @param array<string, MockResponse> $responses url => response
     */
    protected function _getResource(array $responses): Tinebase_ExternalResource
    {
        $this->_requested = [];
        $client = new MockHttpClient(function (string $method, string $url) use ($responses) {
            $this->_requested[] = $url;
            return $responses[$url] ?? new MockResponse('', ['http_code' => 404]);
        });
        return new Tinebase_ExternalResource($client, fn(string $host) => match ($host) {
            'internal.example' => ['10.1.2.3'],
            'metadata.example' => ['169.254.169.254'],
            'mixed.example' => ['93.184.215.14', '192.168.1.1'],
            default => ['93.184.215.14'],
        });
    }

    public static function getPng(): string
    {
        $gd = imagecreatetruecolor(2, 2);
        ob_start();
        imagepng($gd);
        return ob_get_clean();
    }

    public function testFetch(): void
    {
        $png = self::getPng();
        $resource = $this->_getResource([
            'https://images.example/a.png' => new MockResponse($png),
            'https://images.example/b.png' => new MockResponse($png),
        ]);

        $result = $resource->fetchAll(['https://images.example/a.png', 'https://images.example/b.png']);

        self::assertSame($png, $result['https://images.example/a.png']);
        self::assertSame($png, $result['https://images.example/b.png']);
    }

    public function testBlockedUrls(): void
    {
        $urls = [
            'http://127.0.0.1/a.png',
            'http://[::1]/a.png',
            'http://[::ffff:10.0.0.1]/a.png',
            'http://internal.example/a.png',
            'http://metadata.example/latest/meta-data/',
            'http://mixed.example/a.png',
            'http://100.64.0.1/a.png',
            'https://images.example:8080/a.png',
            'https://user:secret@images.example/a.png',
            'file:///etc/passwd',
            'ftp://images.example/a.png',
            'javascript:alert(1)',
        ];
        $resource = $this->_getResource([]);
        $result = $resource->fetchAll($urls);

        foreach ($urls as $url) {
            self::assertInstanceOf(Tinebase_Exception_AccessDenied::class, $result[$url], $url);
        }
        self::assertSame([], $this->_requested, 'no request must be sent for blocked urls');
    }

    public function testRedirects(): void
    {
        $png = self::getPng();
        $resource = $this->_getResource([
            'https://images.example/r1' => new MockResponse('', ['http_code' => 301,
                'response_headers' => ['Location: /img/a.png']]),
            'https://images.example/img/a.png' => new MockResponse($png),
            'https://images.example/private' => new MockResponse('', ['http_code' => 302,
                'response_headers' => ['Location: http://internal.example/a.png']]),
            'https://images.example/loop' => new MockResponse('', ['http_code' => 302,
                'response_headers' => ['Location: https://images.example/loop']]),
        ]);

        $result = $resource->fetchAll(['https://images.example/r1']);
        self::assertSame($png, $result['https://images.example/r1']);

        $result = $resource->fetchAll(['https://images.example/private']);
        self::assertInstanceOf(Tinebase_Exception_AccessDenied::class, $result['https://images.example/private']);
        self::assertNotContains('http://internal.example/a.png', $this->_requested);

        $result = $resource->fetchAll(['https://images.example/loop']);
        self::assertInstanceOf(Tinebase_Exception_UnexpectedValue::class, $result['https://images.example/loop']);
        $loops = array_filter($this->_requested, fn($url) => $url === 'https://images.example/loop');
        self::assertSame(Tinebase_ExternalResource::MAX_REDIRECTS + 1, count($loops));
    }

    public function testLimits(): void
    {
        $big = str_repeat('x', Tinebase_ExternalResource::MAX_SIZE + 1);
        $resource = $this->_getResource([
            'https://images.example/big.png' => new MockResponse($big),
            'https://images.example/missing.png' => new MockResponse('not found', ['http_code' => 404]),
        ]);

        $result = $resource->fetchAll(['https://images.example/big.png', 'https://images.example/missing.png']);

        self::assertInstanceOf(Tinebase_Exception_UnexpectedValue::class, $result['https://images.example/big.png']);
        self::assertInstanceOf(Tinebase_Exception_NotFound::class, $result['https://images.example/missing.png']);
    }

    public function testSanitizeImage(): void
    {
        $png = self::getPng();
        $image = Tinebase_ExternalResource::sanitizeImage($png);
        self::assertSame('image/png', $image['contenttype']);
        self::assertNotFalse(@imagecreatefromstring($image['content']));

        if (class_exists('Imagick')) {
            // metadata is removed
            $imagick = new Imagick();
            $imagick->readImageBlob($png);
            $imagick->setImageProperty('comment', 'secret-tracking-id');
            $withComment = $imagick->getImageBlob();
            self::assertStringContainsString('secret-tracking-id', $withComment);
            $sanitized = Tinebase_ExternalResource::sanitizeImage($withComment)['content'];
            self::assertStringNotContainsString('secret-tracking-id', $sanitized);
        }

        foreach (['<html><body>no image</body></html>', 'GIF89a<script>alert(1)</script>', ''] as $content) {
            try {
                Tinebase_ExternalResource::sanitizeImage($content);
                self::fail('no image must be rejected: ' . $content);
            } catch (Tinebase_Exception_UnexpectedValue) {
            }
        }

        $svg = '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"></svg>';
        try {
            Tinebase_ExternalResource::sanitizeImage($svg);
            self::fail('svg must be rejected');
        } catch (Tinebase_Exception_UnexpectedValue $teuv) {
            self::assertSame('svg', $teuv->getMessage());
        }
        $sanitized = Tinebase_ExternalResource::sanitizeImage($svg, true);
        self::assertSame(Tinebase_ExternalResource::SVG_TYPE, $sanitized['contenttype']);
    }

    public function testResolveUrl(): void
    {
        $cases = [
            ['https://a.example/x/y', 'b.png', 'https://a.example/x/b.png'],
            ['https://a.example/x/y', '/b.png', 'https://a.example/b.png'],
            ['https://a.example/x', '//c.example/b.png', 'https://c.example/b.png'],
            ['https://a.example/x', 'http://c.example/', 'http://c.example/'],
        ];
        foreach ($cases as [$base, $location, $expected]) {
            self::assertSame($expected, Tinebase_ExternalResource::resolveUrl($base, $location));
        }
    }
}
