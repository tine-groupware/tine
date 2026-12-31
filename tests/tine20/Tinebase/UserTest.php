<?php
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Tinebase
 * @subpackage  User
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2009-2018 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Jonas Fischer <j.fischer@metaways.de>
 */

/**
 * Test class for Tinebase_User_Abstract
 */
class Tinebase_UserTest extends TestCase
{
    /**
     * @var array test objects
     */
    protected $_objects = array();
    protected $_originalBackendConfiguration = null;
    protected $_originalBackendType = null;

    /**
     * Sets up the fixture.
     * This method is called before a test is executed.
     *
     * @access protected
     */
    protected function setUp(): void
{
        $this->_originalBackendConfiguration = Tinebase_User::getBackendConfiguration();
        $this->_originalBackendType = Tinebase_User::getConfiguredBackend();
        
        parent::setUp();
    }

    /**
     * Tears down the fixture
     * This method is called after a test is executed.
     *
     * @access protected
     */
    protected function tearDown(): void
{
        parent::tearDown();
        Tinebase_Config::getInstance()->clearCache();
        
        // needs to be reverted because we use Tinebase_User as a singleton
        Tinebase_User::setBackendType($this->_originalBackendType);
        Tinebase_User::deleteBackendConfiguration();
        Tinebase_User::setBackendConfiguration($this->_originalBackendConfiguration);
        Tinebase_User::saveBackendConfiguration();
    }

    /**
     * testSaveBackendConfiguration
     */
    public function testSaveBackendConfiguration()
    {
        Tinebase_User::setBackendType(Tinebase_User::LDAP);
     
        $rawConfigBefore = Tinebase_Config::getInstance()->get(Tinebase_Config::USERBACKEND);
        $key = 'host';
        $testValue = 'phpunit-test-host2';
        Tinebase_User::setBackendConfiguration($testValue, $key);
        Tinebase_User::saveBackendConfiguration();
        $rawConfigAfter = Tinebase_Config::getInstance()->get(Tinebase_Config::USERBACKEND);
        $this->assertNotEquals($rawConfigBefore, $rawConfigAfter);
    }
    
    /**
     * testSetBackendConfiguration
     */
    public function testSetBackendConfiguration()
    {
        Tinebase_User::setBackendType(Tinebase_User::LDAP);
     
        $key = 'host';
        $testValue = 'phpunit-test-host';
        Tinebase_User::setBackendConfiguration($testValue, $key);
        $this->assertEquals($testValue, Tinebase_User::getBackendConfiguration($key));

        $testValues = array(
            'host' => 'phpunit-test-host2',
            'username' => 'cn=testcn,ou=teestou,o=testo',
            'password' => 'secret',
        );
        Tinebase_User::setBackendConfiguration($testValues, null);
        foreach ($testValues as $key => $testValue) {
            $this->assertEquals($testValue, Tinebase_User::getBackendConfiguration($key));
        }
    }
    
    /**
     * testSetBackendConfigurationWithDefaults
     * 
     * @see 0009298: installing with LDAP via CLI should apply default settings for missing options
     */
    public function testSetBackendConfigurationWithDefaults()
    {
        Tinebase_User::setBackendType(Tinebase_User::LDAP);
        $options = array(
            'host' => 'phpunit-test-host2'
        );
        Tinebase_User::setBackendConfiguration($options, null, true);
        
        $testValues = array(
            'host' => 'phpunit-test-host2',
            'minUserId' => '10000',
            'maxUserId' => '29999',
        );
        
        foreach ($testValues as $key => $testValue) {
            $this->assertEquals($testValue, Tinebase_User::getBackendConfiguration($key));
        }
    }
    
    /**
     * delete backend config
     */
    public function testDeleteBackendConfiguration()
    {
        Tinebase_User::setBackendType(Tinebase_User::LDAP);
     
        $key = 'host';
        Tinebase_User::setBackendConfiguration('configured-host', $key);

        Tinebase_User::deleteBackendConfiguration($key);
        $this->assertEquals('default-host', Tinebase_User::getBackendConfiguration($key, 'default-host'));
        
        $configOptionsCount = count(Tinebase_User::getBackendConfiguration());
        Tinebase_User::deleteBackendConfiguration('non-existing-key');
        $this->assertEquals($configOptionsCount, count(Tinebase_User::getBackendConfiguration()));
        
        $this->assertTrue($configOptionsCount > 0, 'user backend config should be not empty');
        Tinebase_User::deleteBackendConfiguration();
        $this->assertTrue(count(Tinebase_User::getBackendConfiguration()) == 0, 'should be empty: ' . print_r(Tinebase_User::getBackendConfiguration(), TRUE));
    }
    
    /**
     * get backend cfg defaults
     */
    public function testGetBackendConfigurationDefaults()
    {
        $defaults = Tinebase_User::getBackendConfigurationDefaults();
        $this->assertTrue((isset($defaults[Tinebase_User::SQL]) || array_key_exists(Tinebase_User::SQL, $defaults)));
        $this->assertTrue((isset($defaults[Tinebase_User::LDAP]) || array_key_exists(Tinebase_User::LDAP, $defaults)));
        $this->assertTrue(is_array($defaults[Tinebase_User::LDAP]));
        $this->assertFalse((isset($defaults['host']) || array_key_exists('host', $defaults)));
        
        $defaults = Tinebase_User::getBackendConfigurationDefaults(Tinebase_User::LDAP);
        $this->assertTrue((isset($defaults['host']) || array_key_exists('host', $defaults)));
        $this->assertFalse((isset($defaults[Tinebase_User::LDAP]) || array_key_exists(Tinebase_User::LDAP, $defaults)));
    }
    
    /**
     * testPasswordPolicy
     * 
     * @see 0003008: add password policies
     * @see 0003978: Option to only allow US-ASCII Charsets (for passwords)
     * @see 0006774: fix empty password handling
     */
    public function testPasswordPolicy()
    {
        Tinebase_Core::setLocale('en');

        $policies = array(
            Tinebase_Config::PASSWORD_POLICY_ONLYASCII              => TRUE,
            Tinebase_Config::PASSWORD_POLICY_MIN_LENGTH             => 20,
            Tinebase_Config::PASSWORD_POLICY_MIN_WORD_CHARS         => 4,
            Tinebase_Config::PASSWORD_POLICY_MIN_UPPERCASE_CHARS    => 3,
            Tinebase_Config::PASSWORD_POLICY_MIN_SPECIAL_CHARS      => 3,
            Tinebase_Config::PASSWORD_POLICY_MIN_NUMBERS            => 3,
        );
        $this->_setPwPolicies($policies);
        
        $this->_assertPolicy('nOve!ry1leverPw2ä', 'Only ASCII | Minimum password length | Minimum uppercase chars | Minimum special chars | Minimum numbers');
        $this->_assertPolicy('', 'Minimum password length');
        $this->_assertPolicy('__________abc__________', "- Minimum uppercase chars in password: 3\n- Minimum numbers in password: 3");
    }
    
    /**
     * set pw policy
     * 
     * @param array $policies
     */
    protected function _setPwPolicies($policies)
    {
        $policies[Tinebase_Config::PASSWORD_POLICY_ACTIVE] = TRUE;
        foreach ($policies as $key => $value) {
            Tinebase_Config::getInstance()->get(Tinebase_Config::USER_PASSWORD_POLICY)->{$key} = $value;
        }
    }
    
    /**
     * assert pw policy
     * 
     * @param string $pw
     * @param string $expectedMessage
     * @param boolean 
     */
    protected function _assertPolicy($pw, $expectedMessage, $pwIsValid = FALSE)
    {
        $sclever = Tinebase_User::getInstance()->getUserByLoginName('sclever');
        try {
            Tinebase_User::getInstance()->setPassword($sclever, $pw);
            $this->assertTrue($pwIsValid, 'Expected Tinebase_Exception_PasswordPolicyViolation with message: ' .
                $expectedMessage . ' / used pw: ' . $pw);
        } catch (Tinebase_Exception_PasswordPolicyViolation $tppv) {
            if ($pwIsValid) {
                $this->fail('pw is valid, got message: ' . $tppv->getMessage());
            } else {
                $this->assertStringContainsString('Password failed to match the following policy requirements:', $tppv->getMessage());
                foreach(explode('|', $expectedMessage) as $part) {
                    $this->assertStringContainsString(trim($part), $tppv->getMessage());
                }
            }
        }

    }

    /**
     * testPasswordPolicyUsername
     * 
     * @see 0007716: pw policy: do not allow pws that contain parts of username
     */
    public function testPasswordPolicyUsername()
    {
        $this->_setPwPolicies(array(
            Tinebase_Config::PASSWORD_POLICY_FORBID_USERNAME => TRUE
        ));
        $this->_assertPolicy('sclever', 'Forbid part of username');
        $this->_assertPolicy('clever', 'Forbid part of username');
        $this->_assertPolicy('cle', 'Forbid part of username');
        $this->_assertPolicy('ver', 'Forbid part of username');
        $this->_assertPolicy('sClever123!', '', TRUE); // valid

        // skip this test for AD backends because it has some strict pws policies
        // TODO this should be improved: catch AD policy exceptions and convert to Tinebase_Exception_PasswordPolicyViolation
        // like this:
        //   Zend_Ldap_Exception: 0x13 (Constraint violation; 0000052D: Constraint violation -
        //   check_password_restrictions: the password is too short. It should be equal or longer than 7 characters!)
        if (Tinebase_User::getConfiguredBackend() !== Tinebase_User::ACTIVEDIRECTORY) {
            $this->_assertPolicy('', '', TRUE); // valid
        }
    }
    
    /**
     * testPasswordPolicyUsernameNotSet
     */
    public function testPasswordPolicyUsernameNotSet()
    {
        if (Tinebase_User::getConfiguredBackend() === Tinebase_User::ACTIVEDIRECTORY) {
            $this->markTestSkipped('skipped for ad backends - see testPasswordPolicyUsername()');
        }

        Tinebase_Core::setLocale('en');

        $this->_setPwPolicies(array(
            Tinebase_Config::PASSWORD_POLICY_FORBID_USERNAME => false
        ));
        $this->_assertPolicy('sclever', '', true);
    }

    public static function generatedPasswordPolicyProvider(): array
    {
        return [
            'defaults' => [[
                Tinebase_Config::PASSWORD_POLICY_MIN_LENGTH             => 12,
                Tinebase_Config::PASSWORD_POLICY_MIN_WORD_CHARS         => 5,
                Tinebase_Config::PASSWORD_POLICY_MIN_UPPERCASE_CHARS    => 1,
                Tinebase_Config::PASSWORD_POLICY_MIN_SPECIAL_CHARS      => 1,
                Tinebase_Config::PASSWORD_POLICY_MIN_NUMBERS            => 1,
            ]],
            'strict' => [[
                Tinebase_Config::PASSWORD_POLICY_MIN_LENGTH             => 30,
                Tinebase_Config::PASSWORD_POLICY_MIN_WORD_CHARS         => 10,
                Tinebase_Config::PASSWORD_POLICY_MIN_UPPERCASE_CHARS    => 4,
                Tinebase_Config::PASSWORD_POLICY_MIN_SPECIAL_CHARS      => 5,
                Tinebase_Config::PASSWORD_POLICY_MIN_NUMBERS            => 7,
            ]],
            'many numbers' => [[
                Tinebase_Config::PASSWORD_POLICY_MIN_LENGTH             => 8,
                Tinebase_Config::PASSWORD_POLICY_MIN_WORD_CHARS         => 1,
                Tinebase_Config::PASSWORD_POLICY_MIN_UPPERCASE_CHARS    => 0,
                Tinebase_Config::PASSWORD_POLICY_MIN_SPECIAL_CHARS      => 0,
                Tinebase_Config::PASSWORD_POLICY_MIN_NUMBERS            => 20,
            ]],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('generatedPasswordPolicyProvider')]
    public function testGeneratedPasswordsFulfillPolicy(array $policies)
    {
        $this->_setPwPolicies($policies + [Tinebase_Config::PASSWORD_POLICY_ONLYASCII => true]);
        $sclever = Tinebase_User::getInstance()->getFullUserByLoginName('sclever');

        foreach ([true, false] as $readable) {
            for ($i = 0; $i < 200; ++$i) {
                $pw = Tinebase_User_PasswordPolicy::generatePolicyConformPassword([], $readable);
                try {
                    Tinebase_User_PasswordPolicy::checkPasswordPolicy($pw, $sclever);
                } catch (Tinebase_Exception_PasswordPolicyViolation $tppv) {
                    $this->fail('generated pw ' . $pw . ' violates policy: ' . $tppv->getMessage());
                }
                if ($readable) {
                    $this->assertMatchesRegularExpression('/^[a-zA-Z0-9]{5}(-[a-zA-Z0-9]{5}){2,}$/', $pw);
                }
            }
        }
    }

    public function testGeneratedPasswordReadableConfig()
    {
        $readablePattern = '/^[a-zA-Z0-9]{5}(-[a-zA-Z0-9]{5}){2,}$/';

        // default: off
        $this->assertFalse(Tinebase_Config::getInstance()->{Tinebase_Config::USER_PASSWORD_GENERATOR_READABLE});
        $this->assertFalse(Tinebase_Config::getInstance()->{Tinebase_Config::DOWNLOAD_PASSWORD_GENERATOR_READABLE});
        $pw = Tinebase_User_PasswordPolicy::generatePolicyConformPassword();
        $this->assertDoesNotMatchRegularExpression($readablePattern, $pw);

        Tinebase_Config::getInstance()->set(Tinebase_Config::USER_PASSWORD_GENERATOR_READABLE, true);
        $pw = Tinebase_User_PasswordPolicy::generateUserPassword();
        $this->assertMatchesRegularExpression($readablePattern, $pw);
        $this->assertDoesNotMatchRegularExpression(
            '/[ilo01]/i',
            $pw,
            'readable pw must not contain easily confused chars'
        );

        // passwords nobody reads (e.g. of the replication user) stay random
        $pw = Tinebase_User_PasswordPolicy::generatePolicyConformPassword();
        $this->assertDoesNotMatchRegularExpression($readablePattern, $pw);

        // import definitions use the generator name as string
        $user = new Tinebase_Model_FullUser(['accountLoginName' => 'readabletest'], true);
        $pw = $user->applyOptionsAndGeneratePassword([
            'passwordGenerator' => '\Tinebase_User_PasswordPolicy::generateUserPassword',
        ]);
        $this->assertMatchesRegularExpression($readablePattern, $pw);
    }

    public function testGeneratedPasswordInactivePolicy()
    {
        $policy = Tinebase_Config::getInstance()->get(Tinebase_Config::USER_PASSWORD_POLICY);
        $policy->{Tinebase_Config::PASSWORD_POLICY_ACTIVE} = false;
        foreach (array_keys(Tinebase_User_PasswordPolicy::GENERATOR_POLICY_FALLBACKS) as $key) {
            $policy->{$key} = 0;
        }

        // no lowercase only passwords - also the user backends (e.g. AD) might have their own policy
        for ($i = 0; $i < 20; ++$i) {
            $pw = Tinebase_User_PasswordPolicy::generatePolicyConformPassword();
            $this->assertSame(16, strlen($pw), $pw);
            $this->assertMatchesRegularExpression('/[A-Z]/', $pw);
            $this->assertMatchesRegularExpression('/[^a-zA-Z0-9]/', $pw);

            $pw = Tinebase_User_PasswordPolicy::generatePolicyConformPassword([], true);
            $this->assertMatchesRegularExpression('/^[A-Z][a-z]{4}(-[a-z]{5}){2}$/', $pw);
        }
    }

    /**
     * the admin user already exists (e.g. in the ldap after a reinstall): its email user is kept
     */
    public function testCreateInitialAccountsKeepsEmailUserOfExistingAdmin()
    {
        $this->_skipWithoutEmailSystemAccountConfig();

        $user = $this->_createUserWithEmailAccount();
        $emailUserId = $user->xprops()[Tinebase_EmailUser_XpropsFacade::XPROP_EMAIL_USERID_IMAP] ?? null;
        self::assertNotEmpty($emailUserId, 'test user has no email user');

        $admin = $this->_createInitialAdmin($user);

        self::assertEquals($emailUserId,
            $admin->xprops()[Tinebase_EmailUser_XpropsFacade::XPROP_EMAIL_USERID_IMAP] ?? null,
            'email user id changed: ' . print_r($admin->xprops(), true));
    }

    /**
     * the admin user already exists without email user: the new email user is saved in its xprops
     */
    public function testCreateInitialAccountsAddsEmailUserToExistingAdmin()
    {
        $this->_skipWithoutEmailSystemAccountConfig();
        $this->_testNeedsTransaction();

        $user = $this->_createUserWithEmailAccount();
        Tinebase_EmailUser_XpropsFacade::deleteEmailUsers($user);
        unset($user->xprops()[Tinebase_EmailUser_XpropsFacade::XPROP_EMAIL_USERID_IMAP]);
        unset($user->xprops()[Tinebase_EmailUser_XpropsFacade::XPROP_EMAIL_USERID_SMTP]);
        $user = Tinebase_User::getInstance()->updateUserInSqlBackend($user);
        self::assertEmpty($user->xprops()[Tinebase_EmailUser_XpropsFacade::XPROP_EMAIL_USERID_IMAP] ?? null);

        $admin = $this->_createInitialAdmin($user);

        $emailUserId = $admin->xprops()[Tinebase_EmailUser_XpropsFacade::XPROP_EMAIL_USERID_IMAP] ?? null;
        self::assertNotEmpty($emailUserId, 'email user id missing: ' . print_r($admin->xprops(), true));
        self::assertNotEmpty($admin->imapUser?->emailUsername, 'email user not found');
        self::assertStringStartsWith($emailUserId, $admin->imapUser->emailUsername);
    }

    protected function _createInitialAdmin(Tinebase_Model_FullUser $user): Tinebase_Model_FullUser
    {
        Tinebase_User::createInitialAccounts([
            'adminLoginName' => $user->accountLoginName,
            'adminPassword' => Tinebase_User_PasswordPolicy::generatePolicyConformPassword(),
            'adminEmailAddress' => $user->accountLoginName . '@' . TestServer::getPrimaryMailDomain(),
        ], true);

        return Tinebase_User::getInstance()->getFullUserById($user->getId());
    }
}
