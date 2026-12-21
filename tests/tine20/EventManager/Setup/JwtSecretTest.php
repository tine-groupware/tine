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
 * the secret that signs the tokens of the registrants: random per installation, never the public one the event
 * templates used to set
 *
 * @package     EventManager
 * @subpackage  Test
 */
class EventManager_Setup_JwtSecretTest extends TestCase
{
    use GetProtectedMethodTrait;

    protected const PUBLIC_SECRET = 'jwtSecretCreatedFromEventManagerTemplates';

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
        // the secrets set by the tests are rolled back in the db, not in the cache of the config
        EventManager_Config::getInstance()->clearCache();
    }

    public function testTheSecretOfTheInstallationIsNotPublic(): void
    {
        $secret = $this->_getSecret();
        $this->assertNotSame(self::PUBLIC_SECRET, $secret);
        $this->assertGreaterThanOrEqual(32, strlen($secret));
    }

    public function testRandomSecret(): void
    {
        EventManager_Setup_Initialize::setRandomJwtSecret();
        $first = $this->_getSecret();
        EventManager_Setup_Initialize::setRandomJwtSecret();
        $second = $this->_getSecret();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $second);
        $this->assertNotSame($first, $second);
    }

    public function testUpdateReplacesThePublicSecret(): void
    {
        $this->_setSecret(self::PUBLIC_SECRET);

        (new EventManager_Setup_Update_19(Setup_Backend_Factory::factory()))->update020();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $this->_getSecret());
    }

    public function testUpdateKeepsASecretOfItsOwn(): void
    {
        $this->_setSecret('a secret the admin chose');

        (new EventManager_Setup_Update_19(Setup_Backend_Factory::factory()))->update020();

        $this->assertSame('a secret the admin chose', $this->_getSecret());
    }

    public function testTheTemplatesKeepTheSecret(): void
    {
        $this->_setSecret('a secret the admin chose');

        $templates = new EventManager_Setup_EventTemplates();
        $this->getProtectedMethod(EventManager_Setup_EventTemplates::class, '_getTemplateContext')
            ->invoke($templates);

        $this->assertSame('a secret the admin chose', $this->_getSecret());
    }

    protected function _setSecret(string $secret): void
    {
        EventManager_Config::getInstance()->set(EventManager_Config::JWT_SECRET, $secret);
    }

    protected function _getSecret(): string
    {
        $config = EventManager_Config::getInstance();
        $config->clearCache();
        return (string)$config->get(EventManager_Config::JWT_SECRET);
    }
}
