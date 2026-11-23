<?php
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Setup
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2008-2016 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Stefanie Stamer <s.stamer@metaways.de>
 * 
 */

/**
 * Test helper
 */
require_once dirname(dirname(__FILE__)) . DIRECTORY_SEPARATOR . 'TestHelper.php';

/**
 * Test class for Tinebase_Group
 */
class Setup_CliTest extends TestCase
{
    protected $_oldConfigs = array();

    protected $_cli;

    /**
     * Sets up the fixture.
     * This method is called before a test is executed.
     *
     * @access protected
     */
    protected function setUp(): void
    {
        $this->_cli = new Setup_Frontend_Cli();
        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        // reset old configs
        foreach ($this->_oldConfigs as $name => $value) {
            Tinebase_Config::getInstance()->set($name, $value);
        }
    }

    public function testImportConfigToDb(): void
    {
        $oldCfg = SSO_Config::getInstance()->{SSO_Config::OAUTH2}->{SSO_Config::OAUTH2_KEYS};
        $resetCfg = fn() => SSO_Config::getInstance()->{SSO_Config::OAUTH2}->{SSO_Config::OAUTH2_KEYS} = $oldCfg;
        $raii = new Tinebase_RAII($resetCfg);
        $file = dirname(__DIR__) . '/files/importConfigToDb.php';
        $fileContents = @include $file;
        $this->assertNotSame($oldCfg, $fileContents[SSO_Config::APP_NAME][SSO_Config::OAUTH2][SSO_Config::OAUTH2_KEYS]);

        $this->_cliHelper('importConfigToDb', ['--importConfigToDb', '--',
                'file=' . $file,
                'fileKeyPath=' . SSO_Config::APP_NAME . '.' . SSO_Config::OAUTH2 . '.' . SSO_Config::OAUTH2_KEYS,
                'configKeyPath=' . SSO_Config::APP_NAME . '.' . SSO_Config::OAUTH2 . '.' . SSO_Config::OAUTH2_KEYS,
                'mode=set',
        ]);

        $this->assertSame($oldCfg, SSO_Config::getInstance()->{SSO_Config::OAUTH2}->{SSO_Config::OAUTH2_KEYS});

        $this->_cliHelper('importConfigToDb', ['--importConfigToDb', '--',
            'file=' . $file,
            'fileKeyPath=' . SSO_Config::APP_NAME . '.' . SSO_Config::OAUTH2 . '.' . SSO_Config::OAUTH2_KEYS,
            'configKeyPath=' . SSO_Config::APP_NAME . '.' . SSO_Config::OAUTH2 . '.' . SSO_Config::OAUTH2_KEYS,
            'mode=set',
            'execute=1',
        ]);

        $this->assertSame($fileContents[SSO_Config::APP_NAME][SSO_Config::OAUTH2][SSO_Config::OAUTH2_KEYS],
            SSO_Config::getInstance()->{SSO_Config::OAUTH2}->{SSO_Config::OAUTH2_KEYS});

        $resetCfg();

        $this->assertSame($oldCfg, SSO_Config::getInstance()->{SSO_Config::OAUTH2}->{SSO_Config::OAUTH2_KEYS});

        $this->_cliHelper('importConfigToDb', ['--importConfigToDb', '--',
            'file=' . $file,
            'fileKeyPath=' . SSO_Config::APP_NAME . '.' . SSO_Config::OAUTH2 . '.' . SSO_Config::OAUTH2_KEYS,
            'configKeyPath=' . SSO_Config::APP_NAME . '.' . SSO_Config::OAUTH2 . '.' . SSO_Config::OAUTH2_KEYS,
            'mode=mergeKeep',
            'execute=1',
        ]);

        $expectedValue = $oldCfg;
        $expectedValue[0]['foo'] = 'unittest';
        $sort = $expectedValue[0];
        ksort($sort);
        $expectedValue[0] = $sort;
        $isValue = SSO_Config::getInstance()->{SSO_Config::OAUTH2}->{SSO_Config::OAUTH2_KEYS};
        $sort = $isValue[0];
        ksort($sort);
        $isValue[0] = $sort;
        $this->assertSame($expectedValue, $isValue);

        $resetCfg();

        $this->assertSame($oldCfg, SSO_Config::getInstance()->{SSO_Config::OAUTH2}->{SSO_Config::OAUTH2_KEYS});

        $this->_cliHelper('importConfigToDb', ['--importConfigToDb', '--',
            'file=' . $file,
            'fileKeyPath=' . SSO_Config::APP_NAME . '.' . SSO_Config::OAUTH2 . '.' . SSO_Config::OAUTH2_KEYS,
            'configKeyPath=' . SSO_Config::APP_NAME . '.' . SSO_Config::OAUTH2 . '.' . SSO_Config::OAUTH2_KEYS,
            'mode=mergeOverwrite',
            'execute=1',
        ]);

        $expectedValue[0]['use'] = 'unittest';
        $isValue = SSO_Config::getInstance()->{SSO_Config::OAUTH2}->{SSO_Config::OAUTH2_KEYS};
        $sort = $isValue[0];
        ksort($sort);
        $isValue[0] = $sort;
        $this->assertSame($expectedValue, $isValue);

        unset($raii);
    }

    /**
     * Test SetConfig
     */
    public function testSetConfig()
    {
        $this->_oldConfigs[Tinebase_Config::ALLOWEDJSONORIGINS] = Tinebase_Config::getInstance()->get(Tinebase_Config::ALLOWEDJSONORIGINS);
        $output = $this->_cliHelper('setconfig', array('--setconfig','--','configkey=allowedJsonOrigins', 'configvalue='.'["foo","bar"]'));
        $this->assertStringContainsString('OK - Updated configuration option allowedJsonOrigins for application Tinebase', $output);
        $result = Tinebase_Config_Abstract::factory('Tinebase')->get('allowedJsonOrigins');
        $this->assertEquals("foo", $result[0]);
        $this->assertEquals("bar", $result[1]);
    }

    public function testParseConfigValue()
    {
        $this->assertSame(['foo', 'bar'], Setup_Frontend_Cli::parseConfigValue('["foo","bar"]'));
        $this->assertSame('true', Setup_Frontend_Cli::parseConfigValue('true'));
        $this->assertSame('foo,bar', Setup_Frontend_Cli::parseConfigValue('foo\,bar'));
        $this->assertSame('', Setup_Frontend_Cli::parseConfigValue(''));

        $this->assertSame([
            'active' => 1,
            'backend' => 'ldap_univention',
            'username' => 'notification@example.org',
            'password' => 'pass;wo§rd:with_colon',
            'dovecot' => [
                'home' => '/var/spool/mail/%d/%n',
                'password' => 'a,b:c',
            ],
            'baseDn' => 'cn=users,dc=example,dc=org',
            'defaultUserGroupName' => 'Domain Users',
            'url' => 'https://example.org',
            'my_key' => 'a\\_b',
            'sub' => [
                'my_key' => 'value',
            ],
        ], Setup_Frontend_Cli::parseConfigValue(
            "backend:ldap_univention,username:notification@example.org,password:pass;wo§rd:with_colon,"
            . "dovecot_home:/var/spool/mail/%d/%n,dovecot_password:a\\,b\\:c,\n"
            . "baseDn:cn=users\\,dc=example\\,dc=org,defaultUserGroupName:Domain Users,url:https://example.org,"
            . "my\\_key:a\\_b,sub_my\\_key:value"
        ));
    }

    public function testParseConfigValueInvalid()
    {
        $this->expectException(Tinebase_Exception_UnexpectedValue::class);
        Setup_Frontend_Cli::parseConfigValue('host:localhost,foo');
    }

    public function testParseConfigValueKeyConflict()
    {
        $this->expectException(Tinebase_Exception_UnexpectedValue::class);
        Setup_Frontend_Cli::parseConfigValue('dovecot_host:localhost,dovecot:foo');
    }

    /**
     * Test SetBoolConfig
     */
    public function testSetBoolConfig()
    {
        $config = Tinebase_Config::REDIRECTTOREFERRER;
        $this->_oldConfigs[$config] = Tinebase_Config::getInstance()->get($config);

        $values = array(1, "true");
        foreach ($values as $configValue) {
            $output = $this->_cliHelper('setconfig', array('--setconfig', '--', 'configkey=' . $config, 'configvalue=' . $configValue));
            $this->assertStringContainsString('OK - Updated configuration option ' . $config . ' for application Tinebase', $output);
            $result = Tinebase_Config_Abstract::factory('Tinebase')->get($config);
            $this->assertTrue($result);
        }
    }

    /**
     * Test GetConfig
     */
    public function testGetConfig()
    {
        $this->testSetConfig();
        $result = $this->_cliHelper('getconfig', array('--getconfig','--','configkey=allowedJsonOrigins'));
        $result = Zend_Json::decode($result);
        $this->assertEquals("foo", $result[0]);
        $this->assertEquals("bar", $result[1]);
    }

    /**
     * Test compare
     */
    public function testCompare()
    {
        $this->testSetConfig();
        $result = $this->_cliHelper('compare', array('--compare','--','otherdb='
            . Tinebase_Config::getInstance()->get('database')->dbname));
        $this->assertStringContainsString("Array
(
)", $result);
    }

    /**
     * Test setpassword of replicationuser
     */
    public function testSetPassword()
    {
        $this->testSetConfig();
        $result = $this->_cliHelper('setpassword', array('--setpassword','--','username='
            . Tinebase_User::SYSTEM_USER_REPLICATION, 'password=xxxx1234'));
        self::assertEmpty($result);
        $auth = Tinebase_Auth::getInstance()->authenticate(Tinebase_User::SYSTEM_USER_REPLICATION, 'xxxx1234');
        self::assertTrue($auth->isValid(), print_r($auth, true));
    }

    /**
     * Test isInstalled
     *
     * Test expects Tinebase_Application->isInstalled('Tinebase', ture) to work correctly.
     * Testing with out mocking requires to uninstall and install all applications.
     * After uninstalling 'Tinebase' is still cached in Tinebase_PerRequestCache. So that isInstalled dose not work correctly.
     * Resetting the cache solves that. But than reinstalling the applications fails.
     */
    public function testIsInstalled() {
        $opts = new Zend_Console_Getopt(array('is_installed' => 'is_installed'));
        $opts->setArguments(array('--is_installed'));

        $stub = $this->getMockBuilder(Tinebase_Application::class)->disableOriginalConstructor()->getMock();
        $stub->method('isInstalled')->with(
            $this->equalTo('Tinebase'),
            $this->equalTo(true)
        )->willReturn(true);
        $result = (new Setup_Frontend_Cli($stub))->handle($opts, false);
        self::assertEquals(0, $result);

        $stub = $this->getMockBuilder(Tinebase_Application::class)->disableOriginalConstructor()->getMock();
        $stub->method('isInstalled')->with(
            $this->equalTo('Tinebase'),
            $this->equalTo(true)
        )->willReturn(false);
        $result = (new Setup_Frontend_Cli($stub))->handle($opts, false);
        self::assertEquals(1, $result);

        $stub = $this->getMockBuilder(Tinebase_Application::class)->disableOriginalConstructor()->getMock();
        $stub->method('isInstalled')->with(
            $this->equalTo('Tinebase'),
            $this->equalTo(true)
        )->willThrowException(new Exception("A test Exception"));
        $result = (new Setup_Frontend_Cli($stub))->handle($opts, false);
        self::assertEquals(1, $result);
    }
}
