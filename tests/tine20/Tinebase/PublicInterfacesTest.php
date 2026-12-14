<?php

/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Tinebase
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

declare(strict_types=1);

use Tinebase_Expressive_RouteHandler as RouteHandler;

/**
 * Test class for the register of the public interfaces (Tinebase_PublicInterfaces)
 *
 * @package     Tinebase
 */
class Tinebase_PublicInterfacesTest extends TestCase
{
    protected const SECURED_BY = [RouteHandler::SECURED_BY_NONE, RouteHandler::SECURED_BY_TOKEN,
        RouteHandler::SECURED_BY_JWT, RouteHandler::SECURED_BY_API_KEY, RouteHandler::SECURED_BY_IP,
        RouteHandler::SECURED_BY_CREDENTIALS, RouteHandler::SECURED_BY_PASSWORD, RouteHandler::SECURED_BY_PROTOCOL];
    protected const ACTS_AS = [RouteHandler::ACTS_AS_ANONYMOUS, RouteHandler::ACTS_AS_LINK_CREATOR,
        RouteHandler::ACTS_AS_URL_OWNER, RouteHandler::ACTS_AS_ROUTE_ROLE, RouteHandler::ACTS_AS_TOKEN_USER];

    /**
     * @return array<string, array> the entries of the register by id
     */
    protected function _getInterfaces(): array
    {
        Tinebase_Cache_PerRequest::getInstance()->reset();
        $result = [];
        foreach (Tinebase_PublicInterfaces::getInstance()->getInterfaces() as $entry) {
            $result[$entry[Tinebase_PublicInterfaces::FLD_ID]] = $entry;
        }
        return $result;
    }

    /**
     * every public route declares how it is secured, as whom it acts and what it is for
     */
    public function testAllPublicRoutesAreDocumented(): void
    {
        $routes = array_filter($this->_getInterfaces(), fn($entry) =>
            Tinebase_PublicInterfaces::TYPE_ROUTE === $entry[Tinebase_PublicInterfaces::FLD_TYPE]);

        $this->assertArrayHasKey('route:GET /favicon[/{size}[/{ext}]]', $routes);
        foreach ($routes as $id => $route) {
            $this->assertTrue($route[Tinebase_PublicInterfaces::FLD_DOCUMENTED], $id . ' declares no metadata');
            $this->assertNotEmpty($route[Tinebase_PublicInterfaces::FLD_SECURED_BY], $id);
            $this->assertEmpty(array_diff($route[Tinebase_PublicInterfaces::FLD_SECURED_BY], self::SECURED_BY), $id);
            $this->assertNotEmpty($route[Tinebase_PublicInterfaces::FLD_ACTS_AS], $id);
            $this->assertEmpty(array_diff($route[Tinebase_PublicInterfaces::FLD_ACTS_AS], self::ACTS_AS), $id);
            $this->assertNotEmpty($route[Tinebase_PublicInterfaces::FLD_DESCRIPTION], $id);
            // a route acts as its route role exactly if it has one (RouteHandler::PUBLIC_USER_ROLES)
            $this->assertSame(
                in_array(RouteHandler::ACTS_AS_ROUTE_ROLE, $route[Tinebase_PublicInterfaces::FLD_ACTS_AS]),
                !empty($route[Tinebase_PublicInterfaces::FLD_ROLES]),
                $id . ": actsAs routeRole without route roles or the other way round"
            );
            foreach ($route[Tinebase_PublicInterfaces::FLD_MODELS] as $model) {
                $this->assertTrue(class_exists($model['model']), $id . ': no model ' . $model['model']);
                $this->assertContains($model['access'], ['read', 'write'], $id);
            }
            foreach ($route[Tinebase_PublicInterfaces::FLD_SWITCHES] as $switch) {
                $this->assertContains($switch['type'], [RouteHandler::SWITCH_APP, RouteHandler::SWITCH_CONFIG,
                    RouteHandler::SWITCH_FEATURE], $id);
                $this->assertIsBool($switch['enabled'], $id);
            }
            [$class, $method] = explode('::', $route[Tinebase_PublicInterfaces::FLD_HANDLER]);
            $this->assertTrue(method_exists($class, $method), $id);
        }
    }

    /**
     * the anonymous methods of the HTTP, JSON, Setup and CLI APIs exist
     */
    public function testAnonymousMethodsExist(): void
    {
        $methods = array_filter($this->_getInterfaces(), fn($entry) =>
            Tinebase_PublicInterfaces::TYPE_ROUTE !== $entry[Tinebase_PublicInterfaces::FLD_TYPE]);

        $expected = [
            'http:Tinebase.login',
            'http:Download.downloadNode',
            'json:Tinebase.login',
            'json:Tinebase_AreaLock.unlock',
            'setup:Setup.login',
            'cli:Tinebase.triggerAsyncEvents',
        ];
        foreach ($expected as $id) {
            $this->assertArrayHasKey($id, $methods);
        }
        foreach ($methods as $id => $entry) {
            [$class, $method] = explode('::', $entry[Tinebase_PublicInterfaces::FLD_HANDLER]);
            $this->assertTrue(method_exists($class, $method), $id . ': no method ' . $class . '::' . $method);
        }
    }

    /**
     * routes switched off by a feature are listed, as off
     */
    public function testRouteOfDisabledFeatureIsListedAsOff(): void
    {
        $id = 'route:GET /Calendar/poll/{pollId}[/{userKey}[/{authKey}]]';

        $this->_setFeatureForTest(Calendar_Config::getInstance(), Calendar_Config::FEATURE_POLLS, true);
        $poll = $this->_getInterfaces()[$id] ?? null;
        $this->assertNotNull($poll);
        $this->assertTrue($poll[Tinebase_PublicInterfaces::FLD_ENABLED]);
        $this->assertSame(RouteHandler::SWITCH_FEATURE, $poll[Tinebase_PublicInterfaces::FLD_SWITCHES][0]['type']);

        $this->_setFeatureForTest(Calendar_Config::getInstance(), Calendar_Config::FEATURE_POLLS, false);
        $poll = $this->_getInterfaces()[$id] ?? null;
        $this->assertNotNull($poll, 'the route of a disabled feature has to be listed');
        $this->assertFalse($poll[Tinebase_PublicInterfaces::FLD_ENABLED]);
        $this->assertTrue($poll[Tinebase_PublicInterfaces::FLD_APPLICATION_ENABLED]);
        $this->assertFalse($poll[Tinebase_PublicInterfaces::FLD_SWITCHES][0]['enabled']);
    }

    /**
     * routes of a disabled application are listed, as off
     */
    public function testRouteOfDisabledApplicationIsListedAsOff(): void
    {
        $exampleApp = Tinebase_Application::getInstance()->getApplicationByName('ExampleApplication');
        Tinebase_Application::getInstance()->setApplicationStatus($exampleApp, Tinebase_Application::DISABLED);
        $this->_addCleanup(fn() => Tinebase_Application::getInstance()
            ->setApplicationStatus($exampleApp, Tinebase_Application::ENABLED));

        $route = $this->_getInterfaces()['route:GET /ExampleApplication/public/testRoute'] ?? null;
        $this->assertNotNull($route, 'the route of a disabled application has to be listed');
        $this->assertFalse($route[Tinebase_PublicInterfaces::FLD_ENABLED]);
        $this->assertFalse($route[Tinebase_PublicInterfaces::FLD_APPLICATION_ENABLED]);
    }

    /**
     * the FastRoute cache doesn't get the metadata of the register
     */
    public function testRouteArrayOnlyHasMetadataWhileRecording(): void
    {
        $handler = new RouteHandler(ExampleApplication_Controller::class, 'publicTestRoute', [
            RouteHandler::IS_PUBLIC => true,
            RouteHandler::PUBLIC_SECURED_BY => [RouteHandler::SECURED_BY_NONE],
            RouteHandler::PUBLIC_DESCRIPTION => 'test',
        ]);
        $this->assertArrayNotHasKey(RouteHandler::PUBLIC_DESCRIPTION, $handler->toArray());

        $routes = Tinebase_Expressive_RouteRecorder::record(function (\FastRoute\RouteCollector $r) use ($handler) {
            $r->get('/test', $handler->toArray());
        });
        $this->assertSame('test', $routes[0]['handler'][RouteHandler::PUBLIC_DESCRIPTION]);
        $this->assertSame('test', RouteHandler::fromArray($routes[0]['handler'])->getPublicInfo()
            [RouteHandler::PUBLIC_DESCRIPTION]);
        $this->assertFalse(Tinebase_Expressive_RouteRecorder::isRecording());
    }
}
