<?php
/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Tinebase
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2017 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

/**
 * Test class for Tinebase_Server_Routing
 *
 * @package     Tinebase
 *
 * TODO rename all this stuff once we decided on a name!
 *
 * TODO routing Routing Expressive expressive in case we search for it, remove this comment after renaming stuff
 */
class Tinebase_Server_RoutingTests extends TestCase
{
    /**
     * @throws Tinebase_Exception_InvalidArgument
     * @throws Tinebase_Exception_NotFound
     * @throws Tinebase_Exception_NotImplemented
     */
    #[\PHPUnit\Framework\Attributes\Group('ServerTests')]
    public function testExampleApplicationPublicTestRoute()
    {
        if (! Tinebase_Application::getInstance()->isInstalled('ExampleApplication')) {
            self::markTestSkipped('Test needs ExampleApplication');
        }

        Tinebase_Application::getInstance()->setApplicationStatus(Tinebase_Application::getInstance()
            ->getApplicationByName('ExampleApplication'), Tinebase_Application::ENABLED);

        $emitter = new Tinebase_Server_UnittestEmitter();
        $server = new Tinebase_Server_Expressive($emitter);

        $request = \Laminas\Psr7Bridge\Psr7ServerRequest::fromZend($tRequest = Tinebase_Http_Request::fromString(
            'GET /ExampleApplication/public/testRoute HTTP/1.1' . "\r\n"
            . 'Host: localhost' . "\r\n"
            . 'User-Agent: Mozilla/5.0 (X11; Linux i686; rv:15.0) Gecko/20120824 Thunderbird/15.0 Lightning/1.7' . "\r\n"
            . 'Content-Type: multipart/form-data; boundary=----WebKitFormBoundaryZQRf6nhpOLbSRcoe' . "\r\n"
            . 'Accept: */*' . "\r\n"
            . 'Referer: http://tine20.vagrant/' . "\r\n"
            . 'Accept-Encoding: gzip, deflate' . "\r\n"
            . 'Accept-Language: en-US,en;q=0.8,de-DE;q=0.6,de;q=0.4' . "\r\n"
            . "\r\n"
        ));

        /** @var \Symfony\Component\DependencyInjection\Container $container */
        $container = Tinebase_Core::getPreCompiledContainer();
        $container->set(\Psr\Http\Message\RequestInterface::class, $request);
        Tinebase_Core::setContainer($container);

        $server->handle($tRequest);

        $emitter->response->getBody()->rewind();
        static::assertEquals(ExampleApplication_Controller::publicTestRouteOutput, $emitter->response->getBody()
            ->getContents());
    }

    /**
     * @throws Tinebase_Exception_InvalidArgument
     * @throws Tinebase_Exception_NotFound
     * @throws Tinebase_Exception_NotImplemented
     */
    #[\PHPUnit\Framework\Attributes\Group('ServerTests')]
    public function testExampleApplicationAuthTestRoute()
    {
        if (! Tinebase_Application::getInstance()->isInstalled('ExampleApplication')) {
            self::markTestSkipped('Test needs ExampleApplication');
        }

        Tinebase_Application::getInstance()->setApplicationStatus(Tinebase_Application::getInstance()
            ->getApplicationByName('ExampleApplication'), Tinebase_Application::ENABLED);

        $request = \Laminas\Psr7Bridge\Psr7ServerRequest::fromZend($tRequest = Tinebase_Http_Request::fromString(
            'GET /ExampleApplication/testRoute HTTP/1.1' . "\r\n"
            . 'Host: localhost' . "\r\n"
            . 'User-Agent: Mozilla/5.0 (X11; Linux i686; rv:15.0) Gecko/20120824 Thunderbird/15.0 Lightning/1.7' . "\r\n"
            . 'Content-Type: multipart/form-data; boundary=----WebKitFormBoundaryZQRf6nhpOLbSRcoe' . "\r\n"
            . 'Accept: */*' . "\r\n"
            . 'Referer: http://tine20.vagrant/' . "\r\n"
            . 'Accept-Encoding: gzip, deflate' . "\r\n"
            . 'Accept-Language: en-US,en;q=0.8,de-DE;q=0.6,de;q=0.4' . "\r\n"
            . "\r\n"
        ));

        $content = $this->_emitRequest($request, $tRequest);
        static::assertEquals(ExampleApplication_Controller::authTestRouteOutput, $content);
    }

    protected function _emitRequest($request, $tRequest)
    {
        $emitter = new Tinebase_Server_UnittestEmitter();
        $server = new Tinebase_Server_Expressive($emitter);
        /** @var \Symfony\Component\DependencyInjection\Container $container */
        $container = Tinebase_Core::getPreCompiledContainer();
        $container->set(\Psr\Http\Message\RequestInterface::class, $request);
        Tinebase_Core::setContainer($container);

        $server->handle($tRequest);

        $emitter->response->getBody()->rewind();
        return $emitter->response->getBody()->getContents();
    }

    #[\PHPUnit\Framework\Attributes\Group('ServerTests')]
    public function testHealthCheck()
    {
        $request = \Laminas\Psr7Bridge\Psr7ServerRequest::fromZend($tRequest = Tinebase_Http_Request::fromString(
            'GET /health HTTP/1.1' . "\r\n"
            . 'Host: localhost' . "\r\n"
            . 'User-Agent: Tine 2.0 UNITTEST' . "\r\n"
            . 'Accept: */*' . "\r\n"
            . "\r\n"
        ));

        $content = $this->_emitRequest($request, $tRequest);
        self::assertNotEmpty($content);
        self::assertEquals('{"status":"pass","problems":[]}', $content);
    }

    #[\PHPUnit\Framework\Attributes\Group('ServerTests')]
    public function testMetric()
    {
        $apiKey = 'testmetrics123';
        Tinebase_Config::getInstance()->set(Tinebase_Config::METRICS_API_KEY, $apiKey);
        
        $request = \Laminas\Psr7Bridge\Psr7ServerRequest::fromZend($tRequest = Tinebase_Http_Request::fromString(
            'GET /metrics/' . $apiKey . ' HTTP/1.1' . "\r\n"
            . 'Host: localhost' . "\r\n"
            . 'User-Agent: Tine 2.0 UNITTEST' . "\r\n"
            . 'Accept: */*' . "\r\n"
            . "\r\n"
        ));

        $content = $this->_emitRequest($request, $tRequest);
        $decodedContent = json_decode($content, true);
        self::assertIsArray($decodedContent, 'could not decode content: ' . $content);

        $activeUsers = Tinebase_User::getInstance()->getActiveUserCount();
        self::assertEquals($activeUsers, $decodedContent['activeUsers']);
        $quotas = Tinebase_Config::getInstance()->{Tinebase_Config::QUOTA}->toArray();
        self::assertEquals($quotas, $decodedContent['quotas']);
        
        $fileSystem = Tinebase_FileSystem::getInstance();
        $rootPath = $fileSystem->getApplicationBasePath('Tinebase');
        $fileSystemStorage = $fileSystem->getEffectiveAndLocalQuota($fileSystem->stat($rootPath));
        self::assertEquals($fileSystemStorage['effectiveUsage'], $decodedContent['fileStorage']);

        $imapBackend = Tinebase_EmailUser::getInstance();
        if ($imapBackend instanceof Tinebase_EmailUser_Imap_Dovecot) {
            $imapUsageQuota = $imapBackend->getTotalUsageQuota();
            $emailStorage = $imapUsageQuota['mailQuota'];
            self::assertEquals($emailStorage, $decodedContent['emailStorage']);
            self::assertGreaterThanOrEqual(6, $decodedContent['usersWithSystemAccount']);
        }

        if (Tinebase_Application::getInstance()->isInstalled('Felamimail')
            && Tinebase_EmailUser::isEmailSystemAccountConfigured()) {
            self::assertGreaterThanOrEqual(1, $decodedContent['totalEmailSystemAccounts']);
            self::assertGreaterThanOrEqual(0, $decodedContent['totalEmailSharedAccounts']);
            self::assertGreaterThanOrEqual(0, $decodedContent['totalEmailMailingList']);
        }

        if (Tinebase_Application::getInstance()->isInstalled(SaasInstance_Config::APP_NAME)) {
            self::assertIsArray($decodedContent[SaasInstance_Config::APP_NAME]);
            $metrics = $decodedContent[SaasInstance_Config::APP_NAME];
            self::assertGreaterThanOrEqual(2.2, $metrics[SaasInstance_Config::PRICE_PER_USER]);
            self::assertGreaterThanOrEqual(0, $metrics['numberOfReducedPriceUsers']);
            self::assertNull($metrics[SaasInstance_Config::PRICE_PER_USER_VOLUNTEER]);
            self::assertGreaterThanOrEqual(0.5, $metrics[SaasInstance_Config::PRICE_PER_GIGABYTE]);
            self::assertGreaterThanOrEqual(30, $metrics[SaasInstance_Config::NUMBER_OF_INCLUDED_USERS]);
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('ServerTests')]
    public function testRateLimit()
    {
        $oldConfigs = Tinebase_Config::getInstance()->get(Tinebase_Config::RATE_LIMITS)->toArray();
        $configs = $oldConfigs;
        $configs[Tinebase_Config::RATE_LIMITS_FRONTENDS][Tinebase_Server_Expressive::class] = [
            [
                Tinebase_Model_RateLimit::FLD_METHOD            =>  Tinebase_Controller::class . '.getStatusMetrics',
                Tinebase_Model_RateLimit::FLD_MAX_REQUESTS      =>  1,
                Tinebase_Model_RateLimit::FLD_PERIOD            =>  3600
            ],
        ];
        Tinebase_Config::getInstance()->set(Tinebase_Config::RATE_LIMITS, $configs);

        $apiKey = 'testmetrics123';
        Tinebase_Config::getInstance()->set(Tinebase_Config::METRICS_API_KEY, $apiKey);
        $request = \Laminas\Psr7Bridge\Psr7ServerRequest::fromZend(Tinebase_Http_Request::fromString(
            'GET /metrics/' . $apiKey . ' HTTP/1.1' . "\r\n"
            . 'Host: localhost' . "\r\n"
            . 'User-Agent: Tine 2.0 UNITTEST' . "\r\n"
            . 'Accept: */*' . "\r\n"
            . "\r\n"
        ));

        $emitter = new Tinebase_Server_UnittestEmitter();
        $server = new Tinebase_Server_Expressive($emitter);
        /** @var \Symfony\Component\DependencyInjection\Container $container */
        $container = Tinebase_Core::getPreCompiledContainer();
        $container->set(\Psr\Http\Message\RequestInterface::class, $request);
        Tinebase_Core::setContainer($container);
        $server->handle();
        $server->handle();
        $emitter->response->getBody()->rewind();
        $body = $emitter->response;

        Tinebase_Config::getInstance()->set(Tinebase_Config::RATE_LIMITS, $oldConfigs);
        self::assertNotEmpty($body);
        self::assertEquals(429, $body->getStatusCode());
    }
}
