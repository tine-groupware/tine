<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     EventManager
 * @subpackage  Test
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * the JWT secret of EventManager (signs the tokens of the registrants) is not the fixed one of the former demo data
 *
 * @package     EventManager
 * @subpackage  Test
 */
class EventManager_Setup_DemoDataJwtSecretTest extends TestCase
{
    protected const PUBLIC_SECRET = 'jwtSecretCreatedFromEventManagerDemoData';

    protected function setUp(): void
    {
        if (!Tinebase_Application::getInstance()->isInstalled(EventManager_Config::APP_NAME)) {
            self::markTestSkipped('App is not installed');
        }
        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        // the config of the test is rolled back with the transaction, not its cache
        EventManager_Config::getInstance()->clearCache();
    }

    public function testTheDemoDataKeepTheSecret(): void
    {
        if (EventManager_Setup_DemoData::hasBeenRun()) {
            self::markTestSkipped('needs an installation without the demo data of EventManager');
        }
        $config = EventManager_Config::getInstance();
        $config->set(EventManager_Config::JWT_SECRET, 'theSecretOfThisInstallation');
        ob_start();
        try {
            $result = EventManager_Setup_DemoData::getInstance()->createDemoData(['locale' => 'de']);
        } finally {
            ob_end_clean();
        }

        $this->assertTrue($result);
        $this->assertTrue(EventManager_Setup_DemoData::hasBeenRun());
        $this->assertSame('theSecretOfThisInstallation', $config->get(EventManager_Config::JWT_SECRET));
    }

    public function testUpdateReplacesThePublicSecret(): void
    {
        $config = EventManager_Config::getInstance();
        $config->set(EventManager_Config::JWT_SECRET, self::PUBLIC_SECRET);

        (new EventManager_Setup_Update_18(Setup_Backend_Factory::factory()))->update019();

        $secret = $config->get(EventManager_Config::JWT_SECRET);
        $this->assertNotSame(self::PUBLIC_SECRET, $secret);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $secret);
    }

    public function testUpdateKeepsASecretOfItsOwn(): void
    {
        $config = EventManager_Config::getInstance();
        $config->set(EventManager_Config::JWT_SECRET, 'theSecretOfThisInstallation');

        (new EventManager_Setup_Update_18(Setup_Backend_Factory::factory()))->update019();

        $this->assertSame('theSecretOfThisInstallation', $config->get(EventManager_Config::JWT_SECRET));
    }
}
