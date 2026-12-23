<?php
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Tinebase
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2008-2013 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

/**
 * Test helper
 */
require_once dirname(dirname(__FILE__)) . DIRECTORY_SEPARATOR . 'TestHelper.php';

/**
 * Test class for Tinebase_Helper
 */
class Tinebase_HelperTests extends \PHPUnit\Framework\TestCase
{
    /**
     * the name of a download as ascii and as UTF-8 (RFC 6266), without quotes and line breaks - inline only for
     * exactly "inline"
     */
    public function testGetContentDisposition()
    {
        $this->assertSame(
            'attachment; filename="Gro_ x.pdf"; filename*=UTF-8\'\'Gro%C3%9F%20%22x%22.pdf',
            Tinebase_Helper::getContentDisposition("Groß \"x\"\r\n.pdf")
        );
        $this->assertSame(
            'inline; filename="a.txt"; filename*=UTF-8\'\'a.txt',
            Tinebase_Helper::getContentDisposition('a.txt', 'inline')
        );
        foreach (['Inline', "inline\r\n", '', 'inline; x=y'] as $disposition) {
            $this->assertSame(
                'attachment; filename="a.txt"; filename*=UTF-8\'\'a.txt',
                Tinebase_Helper::getContentDisposition('a.txt', $disposition),
                'disposition ' . json_encode($disposition)
            );
        }
    }

    public function testArray_value()
    {
        $array = array(
            0     => 'foo',
            'one' => 'bar'
        );
        
        $this->assertEquals('foo', Tinebase_Helper::array_value(0, $array));
        $this->assertEquals('bar', Tinebase_Helper::array_value('one', $array));
    }
    
    public function testArrayHash()
    {
        $hash = Tinebase_Helper::arrayHash(array('foo' => 'bar'));
        
        $this->assertEquals('37b51d194a7513e45b56f6524f2d51f2', $hash);
        
        $hash = Tinebase_Helper::arrayHash(array('foo' => 'bar'), true);
        
        $this->assertEquals('3858f62230ac3c915f300c664312c63f', $hash);
    }
    
    public function testGetDevelopmentRevision()
    {
        $rev = Tinebase_Helper::getDevelopmentRevision();
        $this->assertFalse(empty($rev));
    }
    
    public function testConvertToBytes()
    {
        $this->assertEquals(1024, Tinebase_Helper::convertToBytes('1024'));
        $this->assertEquals(1024, Tinebase_Helper::convertToBytes('1K'));
        $this->assertEquals(1024*1024, Tinebase_Helper::convertToBytes('1M'));
        $this->assertEquals(1024*1024*1024, Tinebase_Helper::convertToBytes('1G'));
        
    }

    /**
     * testSearchArrayByRegexpKey
     * 
     * @see 0008782: Endless loop login windows when calling Active Sync Page
     */
    public function testSearchArrayByRegexpKey()
    {
        $server = array(
            'REMOTE_USER' => '1',
            'REDIRECT_REMOTE_USER' => '2',
            'REDIRECT_REDIRECT_REMOTE_USER' => '3',
            'OTHER' => '4',
        );
        
        $remoteUserValues = Tinebase_Helper::searchArrayByRegexpKey('/REMOTE_USER$/', $server);
        
        $this->assertTrue(! empty($remoteUserValues));
        $this->assertEquals(3, count($remoteUserValues));
        $firstServerValue = array_shift($remoteUserValues);
        $this->assertEquals('1', $firstServerValue);
    }

    public function testIdnaConvert()
    {
        $input = 'andre@xn--brse-5qa.xn--knrz-1ra.info';
        self::assertEquals('andre@börse.knürz.info', Tinebase_Helper::convertDomainToUnicode($input));

        $input = 'nörgler.com';
        self::assertEquals('xn--nrgler-wxa.com', Tinebase_Helper::convertDomainToPunycode($input));

        $input = 'H.-H.einer@nopel.opel';
        $punyCodedAddress = Tinebase_Helper::convertDomainToPunycode($input);
        if (! preg_match(Tinebase_Mail::EMAIL_ADDRESS_REGEXP, $punyCodedAddress)) {
            self::fail('address is not invalid: ' . $punyCodedAddress);
        }
        self::assertEquals('H.-H.einer@nopel.opel', $punyCodedAddress);
    }

    public function testIpAddressMatchNetmasks()
    {
        $_SERVER['HTTP_X_REAL_IP'] = '127.0.0.1';
        $byPassMasks = [
            '127.0.0.1'
        ];
        self::assertTrue(Tinebase_Helper::ipAddressMatchNetmasks($byPassMasks));
    }

    public function testNewCurlMulti(): void
    {
        $this->markTestSkipped('this is only for local execution / testing, leave it skipped so static analyze can find class usage!');
        /**
         * use this local js server
        const http = require('node:http');

        console.log('preping server');
        let a = 0;
const server = http.createServer((req, res) => {
        let timeout = 10;
  if (++a % 2) {
      timeout = 500;
  }
  console.log('received req ', a);
  setTimeout(((a) => { return () => {
            res.writeHead(200, { 'Content-Type': 'text/plain' });
    res.end('' + a);
    console.log('send res ', a);
  }})(a), timeout);
});

server.listen(8182);

setTimeout(() => {
        console.log('closing server');
        server.close();
    }, 4000);
         */
        $httpClient = new Tinebase_Http_ConcurrentClient(maxConnections: 3);

        $process = proc_open('node ' . dirname(dirname(__DIR__)) . '/testServer.js', [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        sleep(1);
        $start = microtime(true);

        foreach ($httpClient->generateMultiCurlResponses([
            new Tinebase_Http_CC_CurlRequest('http://localhost:8182/'),
            new Tinebase_Http_CC_CurlRequest('http://localhost:8182/'),
            new Tinebase_Http_CC_CurlRequest('http://localhost:8182/'),
            new Tinebase_Http_CC_CurlRequest('http://localhost:8182/'),
            new Tinebase_Http_CC_CurlRequest('http://localhost:8182/'),
            new Tinebase_Http_CC_CurlRequest('http://localhost:8182/'),
            new Tinebase_Http_CC_CurlRequest('http://localhost:8182/'),
            new Tinebase_Http_CC_CurlRequest('http://localhost:8182/'),
            new Tinebase_Http_CC_CurlRequest('http://localhost:8182/'),
            new Tinebase_Http_CC_CurlRequest('http://localhost:8182/'),
            new Tinebase_Http_CC_CurlRequest('http://localhost:8182/'),
            new Tinebase_Http_CC_CurlRequest('http://localhost:8182/'),
        ]) as $key => $response) {
            echo $key . ' - ' . $response->content . PHP_EOL;
            echo microtime(true) - $start . PHP_EOL;
        }


        echo microtime(true) - $start . PHP_EOL;
        echo PHP_EOL . 'server log:' . PHP_EOL;
        echo stream_get_contents($pipes[1]);
        echo stream_get_contents($pipes[2]);
        proc_close($process);
    }

    /**
    public function testAmpHttpConcurrentClient(): void
    {
        $httpClient = new Tinebase_Http_ConcurrentClient(maxConnections: 3);

        $request = new Amp\Http\Client\Request("http://localhost:8182", "GET");
        $requests = [
            $request,
            clone $request,
            clone $request,
            clone $request,
            clone $request,
            clone $request,
            clone $request,
            clone $request,
            clone $request,
            clone $request,
            clone $request,
            clone $request,
        ];

        $process = proc_open('node ' . dirname(dirname(__DIR__)) . '/testServer.js', [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        sleep(1);

try {
    $start = microtime(true);
    //$httpResponses = [];
    foreach ($httpClient->generateResponses($requests) as $httpResponse) {
        echo microtime(true) - $start . PHP_EOL;
        echo $httpResponse->getBody()->buffer() . PHP_EOL;
        $httpResponse->getBody()->close();
        echo microtime(true) - $start . PHP_EOL;
    }
} catch (\Exception $e) { echo $e->getMessage() . PHP_EOL;}
        echo PHP_EOL . 'server log:' . PHP_EOL;
        echo stream_get_contents($pipes[1]);
        echo stream_get_contents($pipes[2]);
        proc_close($process);
    }*/
}
