<?php
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Felamimail
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2009-2020 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 * 
 */

/**
 * Test class for Felamimail_Controller_Account
 */
class Felamimail_Controller_AccountTest extends Felamimail_TestCase
{
    /**
     * @var Felamimail_Controller_Account
     */
    protected $_controller = null;

    /**
     * was the pw changed during tests? if yes, revert.
     *
     * @var boolean
     */
    protected $_pwChanged = false;

    protected $_oldConfig = null;

    protected $_userChanged = false;

    /**
     * Sets up the fixture.
     * This method is called before a test is executed.
     *
     * @access protected
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->_controller = Felamimail_Controller_Account::getInstance();
    }

    /**
     * Tears down the fixture
     * This method is called after a test is executed.
     *
     * @access protected
     */
    protected function tearDown(): void
    {
        Felamimail_Backend_ImapFactory::reset();

        if (Tinebase_Controller::getInstance()->userAccountChanged()) {
            Tinebase_Session::getSessionNamespace()->userAccountChanged = false;
        }

        if ($this->_userChanged) {
            $originalUser = Admin_Controller_User::getInstance()->update($this->_originalTestUser);
            Tinebase_Core::setUser($originalUser);
        }

        parent::tearDown();

        if ($this->_pwChanged) {
            $testCredentials = TestServer::getInstance()->getTestCredentials();
            $this->_setCredentials($testCredentials['username'], $testCredentials['password']);
        }

        if ($this->_oldConfig) {
            Tinebase_Config::getInstance()->set(Tinebase_Config::IMAP, $this->_oldConfig);
            // NOTE: the email user backends were created again while the changed config was active - without a reset
            //  the following tests of the process use them (e.g. endless recursion in getDb() of the account mock)
            $this->_clearEmailUserConfig();
        }

        Tinebase_Config::getInstance()->set(Tinebase_Config::ACCOUNT_DELETION_EVENTCONFIGURATION, new Tinebase_Config_Struct(array(
        )));
    }

    /**
     * set new password & credentials
     *
     * @param string $_username
     * @param string $_password
     */
    protected function _setCredentials($_username, $_password)
    {
        Tinebase_User::getInstance()->setPassword(Tinebase_Core::getUser(), $_password, true, false);

        $oldCredentialCache = Tinebase_Core::getUserCredentialCache();

        // update credential cache
        $credentialCache = Tinebase_Auth_CredentialCache::getInstance()->cacheCredentials($_username, $_password);
        Tinebase_Core::set(Tinebase_Core::USERCREDENTIALCACHE, $credentialCache);
        $event = new Tinebase_Event_User_ChangeCredentialCache($oldCredentialCache);
        Tinebase_Event::fireEvent($event);

        $this->_pwChanged = true;
    }

    public function testUserAccountChangeMasterAccess()
    {
        // Felamimail_Backend_ImapFactory::reset();

        // try to access jsmiths mailaccount
        $jsmith = $this->_personas['jsmith'];
        $jsmithAccount = Admin_Controller_EmailAccount::getInstance()->getSystemAccount($jsmith);
        if (! $jsmithAccount) {
            $jsmithAccount = Felamimail_Controller_Account::getInstance()->createSystemAccount($jsmith, 'abcde');
        }
        Tinebase_Session::getSessionNamespace()->userAccountChanged = true;
        $imap = Felamimail_Backend_ImapFactory::factory($jsmithAccount);
        self::assertInstanceOf(Felamimail_Backend_ImapProxy::class, $imap);
    }

    /**
     * the reset of the IMAP backends closes a lost connection (e.g. closed by the server after its idle timeout)
     * without a new login - its credentials may no longer be valid (e.g. a temporary master password) - and always
     * removes the backends
     */
    public function testResetWithLostConnection()
    {
        $imap = Felamimail_Backend_ImapFactory::factory($this->_account);
        $imap->noop();

        // the server closes the connection, and the credentials of the connection are no longer valid
        $backend = (function () {
            return $this->_backend;
        })->call($imap);
        $protocol = (function () {
            return $this->_protocol;
        })->call($backend);
        (function () {
            stream_socket_shutdown($this->_socket, STREAM_SHUT_RDWR);
        })->call($protocol);
        (function () {
            $this->_params->password = 'no longer valid';
        })->call($imap);

        Felamimail_Backend_ImapFactory::reset();

        $newImap = Felamimail_Backend_ImapFactory::factory($this->_account);
        $this->assertNotSame($imap, $newImap, 'the backend of the lost connection is removed');
        $newImap->noop();
    }

    /**
     * check if default account pref is set
     */
    public function testDefaultAccountPreference()
    {
        $this->assertEquals($this->_account->getId(), Tinebase_Core::getPreference(
            'Felamimail')->{Felamimail_Preference::DEFAULTACCOUNT}, 'current account is not the default account');

        $userAccount = clone($this->_account);
        unset($userAccount->id);
        $userAccount->type = Felamimail_Model_Account::TYPE_USER_EXTERNAL;
        $userAccount = $this->_controller->create($userAccount);

        // deleting original account and check if user account is new default account
        $this->_controller->delete($this->_account->getId());
        $this->assertEquals($userAccount->getId(), Tinebase_Core::getPreference(
            'Felamimail')->{Felamimail_Preference::DEFAULTACCOUNT}, 'other account is not default account');
    }

    /**
     * test account capabilities
     */
    public function testGetAccountCapabilities()
    {
        $capabilities = $this->_controller->updateCapabilities($this->_account);
        $account = $this->_controller->get($this->_account);
        $accountToString = print_r($this->_account->toArray(), TRUE);

        $this->assertEquals('', $account->ns_personal, $accountToString);
        $this->assertEquals(1, preg_match('@/|\.@', $account->delimiter), $accountToString);

        $this->assertTrue(in_array('IMAP4', $capabilities['capabilities'])
            || in_array('IMAP4rev1', $capabilities['capabilities']),
            'no IMAP4(rev1) capability found in ' . print_r($capabilities['capabilities'], TRUE));

        $this->assertTrue(in_array('QUOTA', $capabilities['capabilities']), 'no QUOTA capability found in '
            . print_r($capabilities['capabilities'], TRUE));
        $cacheId = Tinebase_Helper::convertCacheId(
            Felamimail_Controller_Account::ACCOUNT_CAPABILITIES_CACHEID . '_' . $account->getId());
        $this->assertTrue(Tinebase_Core::getCache()->test($cacheId) == true);
    }

    /**
     * getMultiple() returns the accounts of the ids - not all accounts the user can see
     */
    public function testGetMultiple(): void
    {
        $account = clone $this->_account;
        $account->type = Felamimail_Model_Account::TYPE_USER_EXTERNAL;
        $account->setId(null);
        $this->_controller->create($account);

        $accounts = $this->_controller->getMultiple([$this->_account->getId()]);
        $this->assertSame([$this->_account->getId()], $accounts->getArrayOfIds());
        $this->assertCount(0, $this->_controller->getMultiple(['not-an-account-id']));
    }

    /**
     * test reset account capabilities
     */
    public function testResetAccountCapabilities()
    {
        $account = clone($this->_account);
        $account->type = Felamimail_Model_Account::TYPE_USER_EXTERNAL;
        $account->setId(null);
        $account = $this->_controller->create($account);

        $account->host = 'unittest.org';
        $this->_controller->update($account);

        $cacheId = Tinebase_Helper::convertCacheId(
            Felamimail_Controller_Account::ACCOUNT_CAPABILITIES_CACHEID . '_' . $account->getId());
        $this->assertFalse(Tinebase_Core::getCache()->test($cacheId));
    }

    /**
     * test create trash on the fly
     */
    public function testCreateTrashOnTheFly()
    {
        // make sure that the delimiter is correct / fetched from server
        $this->_controller->updateCapabilities($this->_account);

        // set another trash folder
        $this->_account->trash_folder = 'newtrash';
        $accountBackend = new Felamimail_Backend_Account();
        $account = $accountBackend->update($this->_account);
        $newtrash = $this->_controller->getSystemFolder($account, Felamimail_Model_Folder::FOLDER_TRASH);
        self::assertNotNull($newtrash);
    }

    /**
     * test change pw + credential cache
     */
    public function testChangePasswordAndUpdateCredentialCache()
    {
        $this->markTestSkipped('FIXME 0009250: fix test testChangePasswordAndUpdateCredentialCache');
        $testCredentials = TestServer::getInstance()->getTestCredentials();

        $account = clone($this->_account);
        unset($account->id);
        $account->type = Felamimail_Model_Account::TYPE_USER_EXTERNAL;
        $account->user = $testCredentials['username'];
        $imapConfig = Tinebase_Config::getInstance()->get(Tinebase_Config::IMAP, new Tinebase_Config_Struct())->toArray();
        if (isset($imapConfig['domain']) && !empty($imapConfig['domain'])) {
            $account->user .= '@' . $imapConfig['domain'];
        }
        $account->password = $testCredentials['password'];
        $account = $this->_controller->create($account);

        $testPw = 'testpwd';

        // change pw & update credential cache
        $this->_setCredentials($testCredentials['username'], $testPw);
        $account = $this->_controller->get($account->getId());

        // try to connect to imap
        $loginSuccessful = TRUE;
        try {
            $imap = Felamimail_Backend_ImapFactory::factory($account);
        } catch (Felamimail_Exception_IMAPInvalidCredentials $e) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                . ' config: ' . print_r($imapAccountConfig, true) . ' / exception:' . $e);
            $loginSuccessful = FALSE;
        }

        $this->assertTrue($loginSuccessful, 'wrong credentials');
    }

    /**
     * testEmptySignature
     *
     * @see 0006666: Signature delimeter not removed if no Signature is used
     */
    public function testEmptySignature()
    {
        $this->_account->signature = '<html><body><div><br /></div><p>   </p>&nbsp;<br /></body></html>';
        $account = $this->_controller->update($this->_account);

        $this->assertEquals('', $account->signature, 'did not save empty signature');
    }

    /**
     * @see 0011810: credential cache decode fails sometimes
     */
    public function testSaveAccountAndCredentialCache()
    {
        $account = new Felamimail_Model_Account(array(
            'from' => 'Admin Account, Tine 2.0',
            'port' => '143',
            'smtp_port' => '25',
            'smtp_ssl' => 'none',
            'sieve_port' => '2000',
            'sieve_ssl' => 'none',
            'signature' => 'Sent with love from the Tine 2.0 email client ...<br>Please visit <a href="http://www.tine20.com">http://www.tine20.com</a>',
            'sent_folder' => 'Sent',
            'trash_folder' => 'Trash',
            'name' => 'test',
            'user' => 'abcde@tine20.org',
            'host' => 'mail.abc.de',
            'email' => 'abcde@tine20.org',
            'password' => 'abcde',
            'organization' => '',
            'ssl' => 'none',
            'display_format' => 'html',
            'signature_position' => 'below',
            'smtp_auth' => 'login',
        ));

        $savedAccount = $this->_controller->create($account);

        $savedAccount->resolveCredentials();
        $this->assertEquals('abcde@tine20.org', $savedAccount->user);
        $this->assertEmpty($savedAccount->password);

        $savedAccount->resolveCredentials(false);
        static::assertSame('abcde', $savedAccount->password);
    }

    /**
     * testUseEmailAsLoginName without dovecot imap user backend
     *
     * @see 0012404: useEmailAsUsername IMAP config option not working for standard system accounts
     */
    public function testUseEmailAsLoginName()
    {
        // change config to standard imap backend (tearDown restores it)
        $imapConfig = Tinebase_Config::getInstance()->get(Tinebase_Config::IMAP);
        $this->_oldConfig = clone $imapConfig;
        $imapConfig->backend = 'Standard';
        $imapConfig->domain = '';
        $imapConfig->instanceName = '';
        $imapConfig->useEmailAsUsername = true;
        Tinebase_Config::getInstance()->set(Tinebase_Config::IMAP, $imapConfig);
        Tinebase_EmailUser::clearCaches();

        Felamimail_Controller_Account::getInstance()->delete(array($this->_account->getId()));

        $credentialsBackend = Tinebase_Auth_CredentialCache::getInstance();

        $credentials = Tinebase_Core::getUserCredentialCache();
        $credentialsBackend->getCachedCredentials($credentials);

        $this->_account = $this->_controller->createSystemAccount(Tinebase_Core::getUser(), $credentials->password);
        // make sure the user is resolved again
        unset($this->_account->user);
        $this->_account->resolveCredentials();
        $this->assertEquals(Tinebase_Core::getUser()->accountEmailAddress, $this->_account->user);
    }

    /**
     * test if email address and name of system account changes if user email is updated
     */
    public function testChangeSystemAccountEmailAddress()
    {
        $user = $this->_createUserWithEmailAccount();
        $user->accountEmailAddress = 'someaddress@' . TestServer::getPrimaryMailDomain();

        Admin_Controller_User::getInstance()->update($user);
        $account = Admin_Controller_EmailAccount::getInstance()->getSystemAccount($user);

        self::assertEquals($user->accountEmailAddress, $account->name,
            'name mismatch: ' . print_r($account->toArray(), true));
        self::assertEquals($user->accountEmailAddress, $account->email,
            'email mismatch: ' . print_r($account->toArray(), true));
    }

    public function testSearchMailsInSharedAccount()
    {
        $this->_testNeedsTransaction();

        $account = $this->_createSharedAccount();
        // write mail to shared account
        $message = $this->_sendAndAssertMail([$account->email], $account);

        // try to access the message
        $messageViaGet = Felamimail_Controller_Message::getInstance()->getCompleteMessage($message['id']);
        self::assertStringContainsString('aaaaaä', $messageViaGet->body);
    }

    public function testUpdateSharedAccount()
    {
        // change email address and check if email user is updated, too
        $this->_testNeedsTransaction();
        $account = $this->_createSharedAccount();
        $account->email = 'shared' . Tinebase_Record_Abstract::generateUID(10) . '@' . TestServer::getPrimaryMailDomain();
        Felamimail_Controller_Account::getInstance()->update($account);
        $emailUser = Tinebase_EmailUser_XpropsFacade::getEmailUserFromRecord($account);
        $emailUserBackend = Tinebase_EmailUser::getInstance(Tinebase_Config::SMTP);
        $userInBackend = $emailUserBackend->getRawUserById($emailUser);
        self::assertEquals($account->email, $userInBackend['email'], 'email was not updated');
    }

    public function testUpdatePwSharedAccount()
    {
        $this->_testNeedsTransaction();
        $account = $this->_createSharedAccount();
        $pw = 'acbd';
        $account->password = $pw;
        Felamimail_Controller_Account::getInstance()->update($account);

        $modlogs = Tinebase_Timemachine_ModificationLog::getInstance()->getModifications('Felamimail',$account->getId());
        $this->assertStringNotContainsString('"password":"' . $pw . '"', $modlogs->getLastRecord()->new_value,
            'password is not hidden ("****")');

        $changedNote = Tinebase_Notes::getInstance()->getNotesOfRecord(
            Felamimail_Model_Account::class, $account->getId(),
            Tinebase_Notes::DEFAULT_RECORD_BACKEND, false
        )->filter(Tinebase_Model_Note::FLD_NOTE_TYPE_ID, Tinebase_Model_Note::SYSTEM_NOTE_NAME_CHANGED)
         ->getFirstRecord();
        self::assertNotNull($changedNote);
        self::assertStringContainsString('password ( -> ********)', $changedNote->note,
            'password is not hidden ("****")');
    }

    public function testDeleteSharedAccount()
    {
        $this->_testNeedsTransaction();
        $account = $this->_createSharedAccount();
        Felamimail_Controller_Account::getInstance()->delete($account->getId());
        $emailUser = Tinebase_EmailUser_XpropsFacade::getEmailUserFromRecord($account);
        // make sure email user is deleted, too
        $emailUserBackend = Tinebase_EmailUser::getInstance(Tinebase_Config::IMAP);
        $userInBackend = $emailUserBackend->getRawUserById($emailUser);
        self::assertFalse($userInBackend, 'user should be deleted from backend');
    }

    public function testChangeAccountFromByUserUpdate()
    {
        $user = $this->_createUserWithEmailAccount();

        // change name of user
        $user->accountLastName = 'lala';
        $updatedUser = Admin_Controller_User::getInstance()->update($user);

        // from of system account should change
        $account = Admin_Controller_EmailAccount::getInstance()->getSystemAccount($user);
        self::assertEquals($updatedUser->accountFullName, $account->from);
    }

    public function testChangeAccountNameByUserUpdate()
    {
        // change name of user
        $user = $this->_createUserWithEmailAccount();
        $oldMail = $user->accountEmailAddress;
        $user->accountEmailAddress = 'shaaclewver@' . TestServer::getPrimaryMailDomain();
        $updatedUser = Admin_Controller_User::getInstance()->update($user);

        // name of system account should change
        Felamimail_Controller_Account::getInstance()->doContainerACLChecks(false);
        $account = Felamimail_Controller_Account::getInstance()->getSystemAccount($user);
        self::assertEquals($updatedUser->accountEmailAddress, $account->name);

        // change account name (via admin controller) - email change should not change name
        $account->name = 'my custom name';
        $updatedAccount = Admin_Controller_EmailAccount::getInstance()->update($account);
        $updatedUser->accountEmailAddress = $oldMail;
        Admin_Controller_User::getInstance()->update($updatedUser);
        $account = Felamimail_Controller_Account::getInstance()->get($account->getId());
        self::assertEquals($updatedAccount->name, $account->name);
        Felamimail_Controller_Account::getInstance()->doContainerACLChecks(true);
    }

    public function testSharedAccountAcl()
    {
        $account = $this->_createSharedAccount();

        // switch user and check if user sees the shared account
        $sclever = Tinebase_User::getInstance()->getFullUserByLoginName('sclever');
        Tinebase_Core::set(Tinebase_Core::USER, $sclever);

        $filter = Felamimail_Controller_Account::getInstance()->getVisibleAccountsFilterForUser();
        $scleverAccounts = Felamimail_Controller_Account::getInstance()->search($filter);
        self::assertFalse($scleverAccounts->getById($account->getId()), 'sclever should not see the shared account!');
    }

    public function testSharedAccountSendGrant()
    {
        $account = $this->_createSharedAccount(false);

        $message = new Felamimail_Model_Message(array(
            'account_id'    => $account->getId(),
            'subject'       => 'xxx',
            'to'            => Tinebase_Core::getUser()->accountEmailAddress,
            'body'          => 'aaaaaä <br>',
        ));

        try {
            Felamimail_Controller_Message_Send::getInstance()->sendMessage($message);
            self::fail('it should not be possible to send a mail without addGrant');
        } catch (Tinebase_Exception_AccessDenied $tead) {
            self::assertEquals('User is not allowed to send a message with this account', $tead->getMessage());
        }
    }

    public function testCreateUserInternalAccount()
    {
        $extraAccount = $this->_createUserInternalAccount($this->_personas['jsmith']);
        $json = new Felamimail_Frontend_Json();
        $result = $json->searchAccounts([]);
        foreach ($result['results'] as $account) {
            if ($extraAccount->getId() === $account['id']) {
                self::fail('should not find sclevers account! ' . print_r($account, true));
            }
        }

        $extraUserInBackend = self::checkInternalUserAccount($extraAccount);

        // compare with original email home (should be different!)
        $emailUser = Tinebase_EmailUser_XpropsFacade::getEmailUserFromRecord($this->_personas['jsmith']);
        $emailUserBackend = Tinebase_EmailUser::getInstance(Tinebase_Config::IMAP);
        $originalUserInBackend = $emailUserBackend->getRawUserById($emailUser);
        if ($originalUserInBackend) {
            self::assertNotEquals($originalUserInBackend['home'], $extraUserInBackend['home']);
        }
    }

    public static function checkInternalUserAccount(Felamimail_Model_Account $account)
    {
        $emailUser = Tinebase_EmailUser_XpropsFacade::getEmailUserFromRecord($account, [
            'user_id' => Felamimail_Controller_Account::getUserInternalEmailUserId($account)
        ]);
        $emailUserBackend = Tinebase_EmailUser::getInstance(Tinebase_Config::IMAP);
        $extraUserInBackend = $emailUserBackend->getRawUserById($emailUser);
        self::assertNotFalse($extraUserInBackend, 'email user not found');
        self::assertNotEmpty($extraUserInBackend['loginname'], 'loginname empty: '
            . print_r($extraUserInBackend, true));
        self::assertNotEmpty($extraUserInBackend['username'], 'username empty: '
            . print_r($extraUserInBackend, true));
        self::assertStringContainsString(TestServer::getPrimaryMailDomain() . '/'
            . $extraUserInBackend['userid'], $extraUserInBackend['home'],
            'home not matching: ' . print_r($extraUserInBackend, true));

        return $extraUserInBackend;
    }

    public function testCreateNewUserAccountWithINBOX()
    {
        $this->_testNeedsTransaction();

        $creds = TestServer::getInstance()->getTestCredentials();
        $user = $this->_createUserWithEmailAccount([
            'password' => $creds['password']
        ]);
        Tinebase_Core::setUser($user);
        $json = new Felamimail_Frontend_Json();
        $result = $json->searchAccounts([]);
        self::assertEquals(1, $result['totalcount']);
        $account = $result['results'][0];
        $folders = $json->searchFolders([
            ['field' => 'account_id', 'operator' => 'equals', 'value' => $account['id']],
            ['field' => 'globalname', 'operator' => 'equals', 'value' => ''],
        ]);
        self::assertEquals(5, $folders['totalcount'], 'should find 5 initial folders. got: '
            . print_r($folders, true));

        return $result['results'][0];
    }

    public function testDeleteUserDeletesAccounts()
    {
        Tinebase_Config::getInstance()->set(Tinebase_Config::ACCOUNT_DELETION_EVENTCONFIGURATION, new Tinebase_Config_Struct(array(
            Tinebase_Config::ACCOUNT_DELETION_DELETE_EMAIL_ACCOUNTS => true,
        )));

        $accountArray = $this->testCreateNewUserAccountWithINBOX();
        Tinebase_Core::setUser($this->_originalTestUser);

        // user deletion need the confirmation header
        Admin_Controller_User::getInstance()->setRequestContext(['confirm' => true]);
        Admin_Controller_User::getInstance()->delete($accountArray['user_id']['accountId']);
        $accountBackend = new Felamimail_Backend_Account();
        try {
            $accountBackend->get($accountArray['id']);
            self::fail('account should be deleted: ' . print_r($accountArray, true));
        } catch (Tinebase_Exception_NotFound $tenf) {
            self::assertStringContainsString('Felamimail_Model_Account record with id', $tenf->getMessage());
        }
    }

    public function testAutoMoveNotifications()
    {
        $this->_testNeedsTransaction();
        $this->_setFeatureForTest(Felamimail_Config::getInstance(), Felamimail_Config::FEATURE_ACCOUNT_MOVE_NOTIFICATIONS);
        // create new user with fmail account
        $creds = TestServer::getInstance()->getTestCredentials();
        $user = $this->_createUserWithEmailAccount([
            'password' => $creds['password']
        ]);
        $account = Admin_Controller_EmailAccount::getInstance()->getSystemAccount($user);

        self::assertEquals(Felamimail_Model_Account::SIEVE_NOTIFICATION_MOVE_ACTIVE, $account->sieve_notification_move);
        self::assertEquals('Notifications', $account->sieve_notification_move_folder);

        $script = Felamimail_Controller_Sieve::getInstance()->getSieveScript($account);
        $sieveScript = $script->getSieve();

        self::assertStringContainsString('Notification', $sieveScript);
        self::assertStringContainsString('fileinto', $sieveScript);

        $account->sieve_notification_move_folder = '';
        Admin_Controller_EmailAccount::getInstance()->update($account);
        $script = Felamimail_Controller_Sieve::getInstance()->getSieveScript($account);
        $sieveScript = $script->getSieve();
        self::assertStringNotContainsString('Notification', $sieveScript);
        self::assertStringNotContainsString('fileinto', $sieveScript);

        $account->sieve_notification_move_folder = 'Notification';
        Admin_Controller_EmailAccount::getInstance()->update($account);
        $script = Felamimail_Controller_Sieve::getInstance()->getSieveScript($account);
        $sieveScript = $script->getSieve();
        self::assertStringContainsString('Notification', $sieveScript);

        return $account;
    }

    public function testEnableDisableAutoMoveNotifications()
    {
        $account = $this->testAutoMoveNotifications();
        $account->sieve_notification_move = Felamimail_Model_Account::SIEVE_NOTIFICATION_MOVE_INACTIVE;
        $updatedAccount = Admin_Controller_EmailAccount::getInstance()->update($account);
        self::assertEquals(Felamimail_Model_Account::SIEVE_NOTIFICATION_MOVE_INACTIVE, $updatedAccount->sieve_notification_move);

        $script = Felamimail_Controller_Sieve::getInstance()->getSieveScript($account);
        $sieveScript = $script->getSieve();
        self::assertStringNotContainsString('Notification', $sieveScript);
        self::assertStringNotContainsString('fileinto', $sieveScript);
    }

    public function testAutoMoveSpamScript()
    {
        $this->_testNeedsTransaction();

        $oldSpamSuspicionStrategy = Felamimail_Config::getInstance()->get(Felamimail_Config::SPAM_SUSPICION_STRATEGY, 'subject');
        Felamimail_Config::getInstance()->set(Felamimail_Config::SPAM_SUSPICION_STRATEGY, 'header');
        Felamimail_Config::getInstance()->set(Felamimail_Config::SPAM_MOVE_FOLDER, 'INBOX/Spamverdacht');
        Felamimail_Config::getInstance()->set(Felamimail_Config::SPAM_SUSPICION_HEADER_STRATEGY_CONFIG, [
            'header' => 'X-Rspamd-Action',
            'value' => 'add header',
        ]);
        $account = Felamimail_Controller_Account::getInstance()->getSystemAccount(Tinebase_Core::getUser());
        $account->sieve_spam_move = true;
        $account = Felamimail_Controller_Account::getInstance()->update($account);
        $folderName = Felamimail_Config::getInstance()->get(Felamimail_Config::SPAM_MOVE_FOLDER);
        $spamMoveFolder = Felamimail_Model_MessagePipeConfig::getTargetFolder($account, $folderName);
        self::assertEquals('INBOX.Spamverdacht', $spamMoveFolder->globalname);

        $script = Felamimail_Controller_Sieve::getInstance()->getSieveScript($account);
        $sieveScript = $script->getSieve();

        self::assertStringContainsString('Spamverdacht', $sieveScript);
        self::assertStringContainsString('fileinto', $sieveScript);
        self::assertStringContainsString('mailbox', $sieveScript);

        $account->sieve_spam_move = false;
        $account = Felamimail_Controller_Account::getInstance()->update($account);

        self::assertEquals(false, $account->sieve_spam_move);

        $script = Felamimail_Controller_Sieve::getInstance()->getSieveScript($account);
        $sieveScript = $script->getSieve();
        self::assertStringNotContainsString('Spamverdacht', $sieveScript);
        Felamimail_Config::getInstance()->set(Felamimail_Config::SPAM_SUSPICION_STRATEGY, $oldSpamSuspicionStrategy);

        return $account;
    }

    public function testChangeFrom()
    {
        $user = $this->_createUserWithEmailAccount();

        // from of system account should change
        $account = Admin_Controller_EmailAccount::getInstance()->getSystemAccount($user);
        $account->from = 'changeFrom';
        $account = Admin_Controller_EmailAccount::getInstance()->update($account);
        self::assertEquals('changeFrom', $account->from);
    }

    public function testChangeOrganization()
    {
        $user = $this->_createUserWithEmailAccount();

        // from of system account should change
        $account = Admin_Controller_EmailAccount::getInstance()->getSystemAccount($user);
        $account->organization = 'changeOrganization';
        $account = Admin_Controller_EmailAccount::getInstance()->update($account);
        self::assertEquals('changeOrganization', $account->organization);
    }

    public function testUpdateEmailAccountContact()
    {
        // change email address and check if email user is updated, too
        $this->_testNeedsTransaction();
        $account = $this->_createSharedAccount();
        $account->visibility = Felamimail_Model_Account::VISIBILITY_DISPLAYED;
        $account['from'] = 'test from name';
        try {
            $account = Admin_Controller_EmailAccount::getInstance()->update($account);
            $contact = Addressbook_Controller_Contact::getInstance()->get($account->contact_id);
            self::assertEquals('test from name', $contact['n_fileas'], 'name was not updated');
            self::assertEquals($account->email, $contact['email'], 'email was not updated');
            self::assertEquals('test from name', $contact['n_family'], 'family name was not updated');

            $account['from'] = 'test update from name';
            $account = Admin_Controller_EmailAccount::getInstance()->update($account);
            $contact = Addressbook_Controller_Contact::getInstance()->get($account->contact_id);
            self::assertEquals('test update from name', $contact['n_fileas'], 'name was not updated');

            $account->visibility = Felamimail_Model_Account::VISIBILITY_HIDDEN;
            $account = Admin_Controller_EmailAccount::getInstance()->update($account);
            $existContact = Addressbook_Controller_Contact::getInstance()->get($account->contact_id, null, true, true);
            self::assertEquals(true, $existContact['is_deleted'], 'contact soft delete failed');

            $account->visibility = Felamimail_Model_Account::VISIBILITY_DISPLAYED;
            $account = Admin_Controller_EmailAccount::getInstance()->update($account);
            $existContact = Addressbook_Controller_Contact::getInstance()->get($account->contact_id, null, true, true);
            self::assertEquals('0', $existContact['is_deleted'], 'contact should be restored');
        } finally {
            Felamimail_Controller_Account::getInstance()->deleteEmailAccountContact([$account->getId()], true);
        }
    }

    /**
     * Test that changeCredentials refills the credential cache for system accounts.
     * System account credentials are admin-managed and should never be changed on the account record.
     * However, when a user re-enters their correct password (triggered by IMAP auth failure),
     * the credential cache must be refilled so the existing encrypted account credentials
     * can be decrypted for IMAP/SMTP authentication.
     *
     * @see https://github.com/tine-groupware/tine/issues/XXX
     */
    public function testChangeCredentialsForSystemAccountUpdatesCredentialCache()
    {
        // Use the existing system account from the test fixture
        $systemAccount = $this->_account;
        self::assertEquals(Felamimail_Model_Account::TYPE_SYSTEM, $systemAccount->type);

        // Get the current test user's password
        $testCredentials = TestServer::getInstance()->getTestCredentials();
        $username = $testCredentials['username'] . '@' . TestServer::getPrimaryMailDomain();
        $password = $testCredentials['password'];

        // keep the credential cache: the following tests need it for the imap login
        $credentialCache = Tinebase_Core::getUserCredentialCache();
        $session = null;
        $sessionCredentialCache = null;
        try {
            // Clear credential cache from session only (not from database)
            try {
                $session = Tinebase_Session::getSessionNamespace();
                $sessionCredentialCache = $session->{Tinebase_Auth_CredentialCache::SESSION_NAMESPACE};
                unset($session->{Tinebase_Auth_CredentialCache::SESSION_NAMESPACE});
            } catch (Zend_Session_Exception $e) {
                // Session may not be available in some test environments
            }
            Tinebase_Core::set(Tinebase_Core::USERCREDENTIALCACHE, null);

            // Verify cache is cleared
            self::assertNull(Tinebase_Core::getUserCredentialCache());

            // the exception contains the login name for the credentials dialog
            Felamimail_Backend_ImapFactory::reset();
            try {
                Felamimail_Backend_ImapFactory::factory($systemAccount->getId());
                self::fail('expected Felamimail_Exception_IMAPInvalidCredentials');
            } catch (Felamimail_Exception_IMAPInvalidCredentials $feiic) {
                self::assertEquals(Tinebase_Core::getUser()->accountLoginName, $feiic->toArray()['username']);
            }

            // wrong password is rejected
            $result = $this->_json->changeCredentials($systemAccount->getId(), $username, 'wrong password');
            self::assertEquals('failure', $result['status']);
            self::assertNull(Tinebase_Core::getUserCredentialCache());

            // Call changeCredentials with the current test user's password
            // This should refill the credential cache
            $result = $this->_json->changeCredentials(
                $systemAccount->getId(),
                $username,
                $password
            );

            // Verify success
            self::assertEquals('success', $result['status']);

            // Verify account can resolve credentials — getImapConfig() needs the credential cache
            // to decrypt the stored password; without it resolveCredentials() returns false
            $imapConfig = $systemAccount->getImapConfig();
            self::assertNotFalse($imapConfig, 'getImapConfig should succeed with refilled credential cache');
            self::assertEquals($password, $imapConfig['password'], 'Resolved password should match the test user password');
        } finally {
            Tinebase_Core::set(Tinebase_Core::USERCREDENTIALCACHE, $credentialCache);
            if ($session !== null) {
                $session->{Tinebase_Auth_CredentialCache::SESSION_NAMESPACE} = $sessionCredentialCache;
            }
            Felamimail_Backend_ImapFactory::reset();
        }
    }
}
