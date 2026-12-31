<?php
/**
 * tine Groupware - https://www.tine-groupware.de/
 * 
 * @package     Tinebase
 * @subpackage  Account
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2010-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 */

/**
 * Test class for Tinebase_Controller
 */
class Tinebase_ControllerTest extends TestCase
{
    /**
     * controller instance
     * 
     * @var Tinebase_Controller
     */
    protected $_instance = NULL;
    
    /**
     * Sets up the fixture.
     * This method is called before a test is executed.
     *
     * @access protected
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->_instance = Tinebase_Controller::getInstance();
    }

    /**
     * Tears down the fixture
     * This method is called after a test is executed.
     *
     * @access protected
     */
    protected function tearDown(): void
    {
        Tinebase_Config::getInstance()->maintenanceMode = 0;
        parent::tearDown();
    }

    /**
     * testGetIdByTitleProperty
     */
    public function testGetIdByTitleProperty()
    {
        $user = Tinebase_Core::getUser();
        $record = Addressbook_Controller_Contact::getInstance()->getRecordByTitleProperty($user->accountDisplayName);
        self::assertEquals($user->accountDisplayName, $record->n_fileas);
    }

    /**
     * an update must not take over a dependent record of another parent
     */
    public function testUpdateDependentRecordsRefIdMismatch(): void
    {
        $controller = Tinebase_Controller_BankHolidayCalendar::getInstance();
        $calendarA = $controller->create(new Tinebase_Model_BankHolidayCalendar([
            Tinebase_Model_BankHolidayCalendar::FLD_NAME => 'calendar A ' . Tinebase_Record_Abstract::generateUID(8),
            Tinebase_Model_BankHolidayCalendar::FLD_BANKHOLIDAYS => new Tinebase_Record_RecordSet(
                Tinebase_Model_BankHoliday::class, [new Tinebase_Model_BankHoliday([
                    Tinebase_Model_BankHoliday::FLD_NAME => 'holiday of calendar A',
                    Tinebase_Model_BankHoliday::FLD_DATE => '2026-12-24',
                ], true)]),
        ]));
        $calendarB = $controller->create(new Tinebase_Model_BankHolidayCalendar([
            Tinebase_Model_BankHolidayCalendar::FLD_NAME => 'calendar B ' . Tinebase_Record_Abstract::generateUID(8),
        ]));

        $holidayOfA = $calendarA->{Tinebase_Model_BankHolidayCalendar::FLD_BANKHOLIDAYS}->getFirstRecord();
        $this->assertSame($calendarA->getId(),
            $holidayOfA->getIdFromProperty(Tinebase_Model_BankHoliday::FLD_CALENDAR_ID));

        $calendarB->{Tinebase_Model_BankHolidayCalendar::FLD_BANKHOLIDAYS} = new Tinebase_Record_RecordSet(
            Tinebase_Model_BankHoliday::class, [clone $holidayOfA]);

        $this->expectException(Tinebase_Exception_UnexpectedValue::class);
        $this->expectExceptionMessage('refId mismatch');
        $controller->update($calendarB);
    }

    /**
     * the create of a parent must not take over a dependent record of another parent: with its id, the dependent
     * record would be updated with the new parent
     */
    public function testCreateDependentRecordsRefIdMismatch(): void
    {
        // the refused create must not roll back the test transaction (the holiday is checked afterwards)
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);
        $controller = Tinebase_Controller_BankHolidayCalendar::getInstance();
        $holiday = new Tinebase_Model_BankHoliday([
            Tinebase_Model_BankHoliday::FLD_NAME => 'holiday of calendar A',
            Tinebase_Model_BankHoliday::FLD_DATE => '2026-12-24',
        ], true);
        $calendarA = $controller->create(new Tinebase_Model_BankHolidayCalendar([
            Tinebase_Model_BankHolidayCalendar::FLD_NAME => 'calendar A ' . Tinebase_Record_Abstract::generateUID(8),
            Tinebase_Model_BankHolidayCalendar::FLD_BANKHOLIDAYS =>
                new Tinebase_Record_RecordSet(Tinebase_Model_BankHoliday::class, [$holiday]),
        ]));
        $holidayOfA = $calendarA->{Tinebase_Model_BankHolidayCalendar::FLD_BANKHOLIDAYS}->getFirstRecord();

        try {
            $controller->create(new Tinebase_Model_BankHolidayCalendar([
                Tinebase_Model_BankHolidayCalendar::FLD_NAME => 'calendar C '
                    . Tinebase_Record_Abstract::generateUID(8),
                Tinebase_Model_BankHolidayCalendar::FLD_BANKHOLIDAYS =>
                    new Tinebase_Record_RecordSet(Tinebase_Model_BankHoliday::class, [clone $holidayOfA]),
            ]));
            $this->fail('the holiday of calendar A was taken over');
        } catch (Tinebase_Exception_UnexpectedValue $teuv) {
            $this->assertSame('refId mismatch', $teuv->getMessage());
        }

        $storedHoliday = Tinebase_Controller_BankHoliday::getInstance()->get($holidayOfA->getId());
        $this->assertSame(
            $calendarA->getId(),
            $storedHoliday->getIdFromProperty(Tinebase_Model_BankHoliday::FLD_CALENDAR_ID)
        );
    }

    /**
     * a dependent record must not move to another parent in its own update either: its parent property (config
     * isParent) keeps its value
     */
    public function testDependentRecordKeepsItsParent(): void
    {
        // the refused update must not roll back the test transaction (the item is checked afterwards)
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);
        $dimensionA = $this->_createEvaluationDimension('dimension A');
        $dimensionB = $this->_createEvaluationDimension('dimension B', false);
        $itemController = Tinebase_Controller_EvaluationDimensionItem::getInstance();
        $item = $itemController->get(
            $dimensionA->{Tinebase_Model_EvaluationDimension::FLD_ITEMS}->getFirstRecord()->getId()
        );

        $item->{Tinebase_Model_EvaluationDimensionItem::FLD_EVALUATION_DIMENSION_ID} = $dimensionB->getId();
        try {
            $itemController->update($item);
            $this->fail('the item of dimension A moved to dimension B');
        } catch (Tinebase_Exception_UnexpectedValue $teuv) {
            $this->assertSame('refId mismatch', $teuv->getMessage());
        }

        $this->assertSame($dimensionA->getId(), $itemController->get($item->getId())
            ->getIdFromProperty(Tinebase_Model_EvaluationDimensionItem::FLD_EVALUATION_DIMENSION_ID));
    }

    /**
     * with allowParentChange in the config of the dependent records field, the parent takes over a dependent record
     * of another parent
     */
    public function testDependentRecordMovesWithAllowParentChange(): void
    {
        $mc = Tinebase_Model_EvaluationDimension::getConfiguration();
        $recordsFields = new ReflectionProperty(Tinebase_ModelConfiguration::class, '_recordsFields');
        $fields = $recordsFields->getValue($mc);
        $fields[Tinebase_Model_EvaluationDimension::FLD_ITEMS][Tinebase_ModelConfiguration_Const::CONFIG]
            [Tinebase_ModelConfiguration_Const::ALLOW_PARENT_CHANGE] = true;
        $recordsFields->setValue($mc, $fields);
        $this->_addCleanup(fn () => Tinebase_Model_EvaluationDimension::resetConfiguration());

        $controller = Tinebase_Controller_EvaluationDimension::getInstance();
        $dimensionA = $this->_createEvaluationDimension('dimension A');
        $dimensionB = $this->_createEvaluationDimension('dimension B', false);
        $itemOfA = $dimensionA->{Tinebase_Model_EvaluationDimension::FLD_ITEMS}->getFirstRecord();

        $dimensionB->{Tinebase_Model_EvaluationDimension::FLD_ITEMS} = new Tinebase_Record_RecordSet(
            Tinebase_Model_EvaluationDimensionItem::class,
            [clone $itemOfA]
        );
        $controller->update($dimensionB);

        $itemController = Tinebase_Controller_EvaluationDimensionItem::getInstance();
        $this->assertSame($dimensionB->getId(), $itemController->get($itemOfA->getId())
            ->getIdFromProperty(Tinebase_Model_EvaluationDimensionItem::FLD_EVALUATION_DIMENSION_ID));
        $this->assertCount(0, $controller->get($dimensionA->getId())
            ->{Tinebase_Model_EvaluationDimension::FLD_ITEMS});
        $this->assertFalse($itemController->allowParentChange(), 'the parent property guard is off');
    }

    protected function _createEvaluationDimension(
        string $name,
        bool $withItem = true
    ): Tinebase_Model_EvaluationDimension {
        return Tinebase_Controller_EvaluationDimension::getInstance()->create(new Tinebase_Model_EvaluationDimension([
            Tinebase_Model_EvaluationDimension::FLD_NAME => $name . ' ' . Tinebase_Record_Abstract::generateUID(8),
            Tinebase_Model_EvaluationDimension::FLD_ITEMS => new Tinebase_Record_RecordSet(
                Tinebase_Model_EvaluationDimensionItem::class,
                $withItem ? [new Tinebase_Model_EvaluationDimensionItem([
                    Tinebase_Model_EvaluationDimensionItem::FLD_NUMBER => '1',
                    Tinebase_Model_EvaluationDimensionItem::FLD_NAME => 'item of ' . $name,
                ], true)] : []
            ),
        ]));
    }

    /**
     * testMaintenanceModeLoginFail
     *
     * @param $maintenanceModeSetting
     */
    /**
     * the authentication method references (RFC 8176) of the login context per second factor: amr of the MFA adapter,
     * 'mfa' only for a second factor that isn't a knowledge factor (PIN)
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('loginContextAmrProvider')]
    public function testLoginContextAmr(?string $adapterClass, array $expectedAmr, bool $expectedMfa): void
    {
        $controller = Tinebase_Controller::getInstance();
        $secondFactorAmr = null;
        if ($adapterClass) {
            // getAuthMethodReferences() doesn't depend on the config of the adapter
            $adapter = (new ReflectionClass($adapterClass))->newInstanceWithoutConstructor();
            $this->assertInstanceOf(Tinebase_Auth_MFA_AuthMethodReferencesInterface::class, $adapter);
            $secondFactorAmr = $adapter->getAuthMethodReferences();
        }
        (new ReflectionProperty($controller, '_secondFactorAmr'))->setValue($controller, $secondFactorAmr);
        $oldContext = Tinebase_Session::getSessionNamespace()->{Tinebase_Controller::SESSION_LOGIN_CONTEXT} ?? null;
        try {
            $loginTime = time();
            (new ReflectionMethod($controller, '_setLoginContext'))->invoke($controller, 'secret');

            $context = Tinebase_Controller::getLoginContext();
            $this->assertSame($expectedAmr, $context['amr']);
            $this->assertSame($expectedMfa, $context['mfa']);
            $this->assertGreaterThanOrEqual($loginTime, $context['auth_time']);
            $this->assertNull((new ReflectionProperty($controller, '_secondFactorAmr'))->getValue($controller),
                'the second factor must not be reused for the next login');
        } finally {
            Tinebase_Session::getSessionNamespace()->{Tinebase_Controller::SESSION_LOGIN_CONTEXT} = $oldContext;
        }
    }

    public static function loginContextAmrProvider(): array
    {
        return [
            'password only' => [null, ['pwd'], false],
            'TOTP / HOTP' => [Tinebase_Auth_MFA_HTOTPAdapter::class, ['pwd', 'otp', 'mfa'], true],
            'YubiKey OTP' => [Tinebase_Auth_MFA_YubicoOTPAdapter::class, ['pwd', 'hwk', 'otp', 'mfa'], true],
            'WebAuthn' => [Tinebase_Auth_MFA_WebAuthnAdapter::class, ['pwd', 'hwk', 'mfa'], true],
            'SMS' => [Tinebase_Auth_MFA_GenericSmsAdapter::class, ['pwd', 'sms', 'mfa'], true],
            'SMS (mock)' => [Tinebase_Auth_MFA_MockSmsAdapter::class, ['pwd', 'sms', 'mfa'], true],
            'PIN' => [Tinebase_Auth_MFA_PinAdapter::class, ['pwd', 'pin'], false],
        ];
    }

    public function testMaintenanceModeLoginFail($maintenanceModeSetting = 1)
    {
        if (Tinebase_User::getConfiguredBackend() === Tinebase_User::LDAP ||
            Tinebase_User::getConfiguredBackend() === Tinebase_User::ACTIVEDIRECTORY) {
            $this->markTestSkipped('FIXME: Does not work with LDAP/AD backend (full test suite run)');
        }

        Tinebase_Config::getInstance()->maintenanceMode = $maintenanceModeSetting;
        if ($maintenanceModeSetting === Tinebase_Config::MAINTENANCE_MODE_ALL) {
            $loginName = Tinebase_Core::getUser()->accountLoginName;
        } else {
            $loginName = 'sclever';
            Tinebase_User::getInstance()->setPassword($this->_personas[$loginName], Tinebase_Helper::array_value('password', TestServer::getInstance()->getTestCredentials()));
        }

        try {
            $this->_instance->login(
                $loginName,
                Tinebase_Helper::array_value('password', TestServer::getInstance()->getTestCredentials()),
                new Tinebase_Http_Request()
            );
            $this->fail('expecting exception: Tinebase_Exception_MaintenanceMode');
        } catch (Tinebase_Exception_MaintenanceMode $temm) {
            $this->assertEquals('Installation is in maintenance mode. Please try again later', $temm->getMessage());
        }
    }

    public function testMaintenanceModeLoginFailNormal()
    {
        $this->testMaintenanceModeLoginFail(Tinebase_Config::MAINTENANCE_MODE_NORMAL);
    }

    public function testMaintenanceModeLoginFailAll()
    {
        $this->testMaintenanceModeLoginFail(Tinebase_Config::MAINTENANCE_MODE_ALL);
    }

    public function testLoginCreateMailaccount()
    {
        $this->_skipIfLDAPBackend();
        $this->_skipWithoutEmailSystemAccountConfig();

        self::markTestSkipped('FIXME: test removes sclever mail account ... this should not happen');

        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Felamimail_Model_Account::class, [
            ['field' => 'user_id', 'operator' => 'equals', 'value' => $this->_personas['sclever']->getId()]
        ]);
        $emailAccounts = Admin_Controller_EmailAccount::getInstance()->search($filter);
        Admin_Controller_EmailAccount::getInstance()->delete($emailAccounts->getArrayOfIds());
        Tinebase_User::getInstance()->setPassword($this->_personas['sclever'], Tinebase_Helper::array_value('password', TestServer::getInstance()->getTestCredentials()));

        $this->_instance->login(
            'sclever',
            Tinebase_Helper::array_value('password', TestServer::getInstance()->getTestCredentials()),
            new Tinebase_Http_Request()
        );
        Tinebase_Core::setUser($this->_originalTestUser);
        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Felamimail_Model_Account::class, [
            ['field' => 'user_id', 'operator' => 'equals', 'value' => $this->_personas['sclever']->getId()]
        ]);
        $emailAccounts = Admin_Controller_EmailAccount::getInstance()->search($filter);
        self::assertEquals(1, count($emailAccounts));
    }

    public function testCleanUpCredentialCache(): void
    {
        $cloudAccount = Tinebase_Controller_CloudAccount::getInstance()->create(new Tinebase_Model_CloudAccount([
            Tinebase_Model_CloudAccount::FLD_NAME => 'unittest',
            Tinebase_Model_CloudAccount::FLD_TYPE => Tinebase_Model_CloudAccount_CalDAV::class,
            Tinebase_Model_CloudAccount::FLD_OWNER_ID => Tinebase_Core::getUser()->getId(),
            Tinebase_Model_CloudAccount::FLD_CONFIG => new Tinebase_Model_CloudAccount_CalDAV([
                Tinebase_Model_CloudAccount_CalDAV::FLD_URL => 'http://localhost/unittest',
                Tinebase_Model_CloudAccount_CalDAV::FLD_USERNAME => 'unittest',
                Tinebase_Model_CloudAccount_CalDAV::FLD_PWD => 'unittest',
            ]),
        ], true));

        $date = Tinebase_DateTime::now()->addMonth(7);

        $this->assertNotEmpty($cloudAccount?->{Tinebase_Model_CloudAccount::FLD_CONFIG}?->{Tinebase_Model_CloudAccount_CalDAV::FLD_CC_ID});
        $this->assertGreaterThan($date, Tinebase_Auth_CredentialCache::getInstance()->get($cloudAccount->{Tinebase_Model_CloudAccount::FLD_CONFIG}->{Tinebase_Model_CloudAccount_CalDAV::FLD_CC_ID})->valid_until);

        Tinebase_Controller_CloudAccount::getInstance()->delete([$cloudAccount->getId()]);
        $this->assertLessThan($date, Tinebase_Auth_CredentialCache::getInstance()->get($cloudAccount->{Tinebase_Model_CloudAccount::FLD_CONFIG}->{Tinebase_Model_CloudAccount_CalDAV::FLD_CC_ID})->valid_until);
    }

    /**
     * testCleanupCache
     */
    public function testCleanupCache()
    {
        $this->_instance->cleanupCache(Zend_Cache::CLEANING_MODE_ALL);
        
        $cache = Tinebase_Core::getCache();
        $oldLifetime = $cache->getOption('lifetime');
        $cache->setLifetime(1);
        $cacheId = Tinebase_Helper::convertCacheId('testCleanupCache');
        $cache->save('value', $cacheId);
        sleep(2);
        
        // cleanup with CLEANING_MODE_OLD
        $this->_instance->cleanupCache();
        $cache->setLifetime($oldLifetime);
        
        $this->assertFalse($cache->load($cacheId));
        
        // check for cache files
        $config = Tinebase_Core::getConfig();
        
        if ($config->caching && $config->caching->backend == 'File' && $config->caching->path) {
            $cacheFile = $this->_lookForCacheFile($config->caching->path);
            $this->assertEquals(NULL, $cacheFile, 'found cache file: ' . $cacheFile);
        }
    }
    
    /**
     * look for cache files
     * 
     * @param string $_path
     * @param boolean $_firstLevel
     * @return string|NULL
     */
    protected function _lookForCacheFile($_path, $_firstLevel = TRUE)
    {
        foreach (new DirectoryIterator($_path) as $item) {
            if ($item->isDir() && preg_match('/^zend_cache/', $item->getFileName())) {
                //echo 'scanning ' . $item->getFileName();
                if (null !== ($result = $this->_lookForCacheFile($item->getPathname(), FALSE))) {
                    // file found in subdir
                    return $result;
                }
            } else if ($item->isFile() && ! $_firstLevel) {
                // file found
                return $item->getPathname();
            }
        }
        
        return NULL;
    }

    public function testCleanAclTables()
    {
        $db = Tinebase_Core::getDb();

        $aclTables = [
            'tree_node_acl',
            'filter_acl',
            'container_acl',
        ];
        $counts = [];
        $newCounts = [];

        $this->_instance->cleanAclTables();

        foreach ($aclTables as $table) {
            $row = $db->select()->from(SQL_TABLE_PREFIX . $table, new Zend_Db_Expr('count(*)'))->query()->
                fetch(Zend_Db::FETCH_NUM);
            $counts[$table] = $row[0];
        }

        $pw = 'test7652BA';
        $account = new Tinebase_Model_FullUser(array(
            'accountLoginName'      => 'tine20phpunit',
            'accountDisplayName'    => 'tine20phpunit',
            'accountStatus'         => 'enabled',
            'accountExpires'        => NULL,
            'accountPrimaryGroup'   => Tinebase_Group::getInstance()->getDefaultGroup()->getId(),
            'accountLastName'       => 'Tine 2.0',
            'accountFirstName'      => 'PHPUnit',
            'accountEmailAddress'   => 'phpunit@' . TestServer::getPrimaryMailDomain(),
        ));
        $account = Admin_Controller_User::getInstance()->create($account, $pw, $pw);
        $filter = new Tinebase_Model_PersistentFilter(
            Tinebase_Frontend_Json_PersistentFilterTest::getPersistentFilterData(/*$account*/));
        $newFilter = Tinebase_PersistentFilter::getInstance()->create($filter);
        $newFilter = Tinebase_PersistentFilter::getInstance()->get($newFilter->getId());

        foreach ($aclTables as $table) {
            $row = $db->select()->from(SQL_TABLE_PREFIX . $table, new Zend_Db_Expr('count(*)'))->query()->
                fetch(Zend_Db::FETCH_NUM);
            $newCounts[$table] = $row[0];
            static::assertGreaterThan($counts[$table], $row[0], 'no acl created in table: ' . $table);
        }

        $oldPurgeValue = Tinebase_PersistentFilter::getInstance()->purgeRecords(true);
        try {
            Tinebase_PersistentFilter::getInstance()->delete($newFilter);
            try {
                Tinebase_PersistentFilter::getInstance()->get($newFilter->getId());
                static::fail('Tinebase_PersistentFilter delete failed');
            } catch (Tinebase_Exception_NotFound $tenf) {}
            // if we have a redis action queue here, we are in deep trouble. Direct is fine though
            Tinebase_User::getInstance()->deleteUser($account->getId());

            foreach ($aclTables as $table) {
                $row = $db->select()->from(SQL_TABLE_PREFIX . $table, new Zend_Db_Expr('count(*)'))->query()->
                    fetch(Zend_Db::FETCH_NUM);
                if ('filter_acl' === $table) {
                    static::assertNotEquals($newCounts[$table], $row[0], 'number of acl not changed in table: ' . $table);
                    $newCounts[$table] = $row[0];
                } else {
                    static::assertEquals($newCounts[$table], $row[0], 'number of acl changed in table: ' . $table);
                }
            }

            $this->_instance->cleanAclTables();

            foreach ($aclTables as $table) {
                $row = $db->select()->from(SQL_TABLE_PREFIX . $table, new Zend_Db_Expr('count(*)'))->query()->
                    fetch(Zend_Db::FETCH_NUM);
                if (in_array($table, ['tree_node_acl', 'container_acl'])) {
                    // hard deleting a user also removes acl records
                    static::assertLessThan($newCounts[$table], $row[0], $table . ' acls did not decrease');
                } else {
                    static::assertEquals($counts[$table], $row[0],
                        'number of acl not back to normal in table: ' . $table);
                }
            }
        } finally {
            Tinebase_PersistentFilter::getInstance()->purgeRecords($oldPurgeValue);
        }
    }

    /**
     * testGetStatus
     */
    public function testGetStatus()
    {
        Tinebase_Config::getInstance()->set(Tinebase_Config::STATUS_API_KEY, 'fooobar123');
        Tinebase_Config::getInstance()->set(Tinebase_Config::STATUS_INFO, true);
        
        $jsonResponse = Tinebase_Controller::getInstance()->getStatus('fooobar123');
        $status = Tinebase_Helper::jsonDecode($jsonResponse->getBody()->getContents());
        self::assertTrue(isset($status['actionqueue']));
        self::assertEquals(Tinebase_Config::getInstance()->get(
            Tinebase_Config::ACTIONQUEUE)->{Tinebase_Config::ACTIONQUEUE_ACTIVE}, $status['actionqueue']['active']);
        self::assertEquals(0, $status['actionqueue']['size']);
    }

    /**
     * testGetStatus invalid api key
     */
    public function testGetStatusInvalidApiKey()
    {
        Tinebase_Config::getInstance()->set(Tinebase_Config::STATUS_API_KEY, 'fooobar123');
        Tinebase_Config::getInstance()->set(Tinebase_Config::STATUS_INFO, true);

        static::expectException(Tinebase_Exception_AccessDenied::class);
        Tinebase_Controller::getInstance()->getStatus('hahahaIhackyou!!!');
    }

    /**
     * testGetStatus no api key
     */
    public function testGetStatusNoApiKey()
    {
        Tinebase_Config::getInstance()->set(Tinebase_Config::STATUS_API_KEY, 'fooobar123');
        Tinebase_Config::getInstance()->set(Tinebase_Config::STATUS_INFO, true);

        static::expectException(Tinebase_Exception_AccessDenied::class);
        Tinebase_Controller::getInstance()->getStatus();
    }

    /**
     * @return void
     * @throws Tinebase_Exception_InvalidArgument
     * @throws Tinebase_Exception_NotImplemented
     */
    #[\PHPUnit\Framework\Attributes\Group('ServerTests')]
    public function testWebfinger()
    {
        $relHandler = Tinebase_Config::getInstance()->{Tinebase_Config::WEBFINGER_REL_HANDLER};
        $relHandler['b'] = [self::class, 'webfingerHandlerMock'];
        Tinebase_Config::getInstance()->{Tinebase_Config::WEBFINGER_REL_HANDLER} = $relHandler;

        $emitter = new Tinebase_Server_UnittestEmitter();
        $server = new Tinebase_Server_Expressive($emitter);

        $request = \Laminas\Psr7Bridge\Psr7ServerRequest::fromZend(Tinebase_Http_Request::fromString(
            'GET /.well-known/webfinger?resource=a&rel=b HTTP/1.1' . "\r\n"
            . 'Host: localhost' . "\r\n"
            . 'User-Agent: Mozilla/5.0 (X11; Linux i686; rv:15.0) Gecko/20120824 Thunderbird/15.0 Lightning/1.7' . "\r\n"
            . 'Accept: */*' . "\r\n"
            . 'Referer: http://tine20.vagrant/' . "\r\n"
            . 'Accept-Encoding: gzip, deflate' . "\r\n"
            . 'Accept-Language: en-US,en;q=0.8,de-DE;q=0.6,de;q=0.4' . "\r\n\r\n"
        ));

        /** @var \Symfony\Component\DependencyInjection\Container $container */
        $container = Tinebase_Core::getPreCompiledContainer();
        $container->set(\Psr\Http\Message\RequestInterface::class, $request);
        Tinebase_Core::setContainer($container);

        $server->handle();

        $this->assertSame('application/jrd+json', $emitter->response->getHeader('Content-Type')[0]);

        $this->assertIsArray($jsonResponse = json_decode((string)$emitter->response->getBody(), true));
        $this->assertArrayHasKey('subject', $jsonResponse);
        $this->assertSame('a', $jsonResponse['subject']);

        $this->assertArrayHasKey('aliases', $jsonResponse);
        $this->assertEmpty($jsonResponse['aliases']);

        $this->assertArrayHasKey('properties', $jsonResponse);
        $this->assertEmpty($jsonResponse['properties']);

        $this->assertArrayHasKey('links', $jsonResponse);
        $this->assertArrayHasKey(0, $jsonResponse['links']);
        $this->assertSame([
            'rel' => 'b',
            'href' => 'c'
        ], $jsonResponse['links'][0]);
        $this->assertCount(1, $jsonResponse['links']);

        $this->assertCount(4, $jsonResponse);
    }

    public static function webfingerHandlerMock(&$result)
    {
        $result['links'][] = [
            'rel' => 'b',
            'href' => 'c'
        ];
    }

    public function testGetFaviconLegacy()
    {
        $icon = './images/favicon.png';
        Tinebase_Config::getInstance()->set(Tinebase_Config::BRANDING_FAVICON, $icon);
        $response = Tinebase_Controller::getInstance()->getFavicon();

        $this->assertEquals('image/png', $response->getHeader('Content-Type')[0]);
        $image = Tinebase_ImageHelper::getImageInfoFromBlob($response->getBody());
        $this->assertEquals(16, $image['width']);
        $this->assertEquals(16, $image['height']);
    }

    public function testGetFaviconSingleResize()
    {
        $icon = './images/favicon300.png';
        Tinebase_Config::getInstance()->set(Tinebase_Config::BRANDING_FAVICON, $icon);
        $response = Tinebase_Controller::getInstance()->getFavicon();

        $this->assertEquals('image/png', $response->getHeader('Content-Type')[0]);
        $image = Tinebase_ImageHelper::getImageInfoFromBlob($response->getBody());
        $this->assertEquals(16, $image['width']);
        $this->assertEquals(16, $image['height']);
    }

    public function testGetFaviconMulti()
    {
        $icons = [
             16 => './images/favicon.png',
            180 => './images/favicon300.png',
        ];
        Tinebase_Config::getInstance()->set(Tinebase_Config::BRANDING_FAVICON, $icons);

        // test exact match
        $response = Tinebase_Controller::getInstance()->getFavicon();
        $this->assertEquals('image/png', $response->getHeader('Content-Type')[0]);
        $image = Tinebase_ImageHelper::getImageInfoFromBlob($response->getBody());
        $this->assertEquals(16, $image['width']);
        $this->assertEquals(16, $image['height']);

        // test resize nearest
        $response = Tinebase_Controller::getInstance()->getFavicon(160);
        $this->assertEquals('image/png', $response->getHeader('Content-Type')[0]);
        $image = Tinebase_ImageHelper::getImageInfoFromBlob($response->getBody());
        $this->assertEquals(160, $image['width']);
        $this->assertEquals(160, $image['height']);
    }

    public function testGetFaviconSVG()
    {
        $response = Tinebase_Controller::getInstance()->getFavicon('svg');
        $this->assertEquals('image/svg+xml', $response->getHeader('Content-Type')[0]);
    }

    public function testMeasureActionQueue()
    {
        $tbApp = Tinebase_Application::getInstance();

        $microTime = microtime(true);
        $now = time();
        $tbApp->setApplicationState('Tinebase', Tinebase_Application::STATE_ACTION_QUEUE_LAST_DURATION, 3601);
        $tbApp->setApplicationState('Tinebase', Tinebase_Application::STATE_ACTION_QUEUE_LAST_DURATION_UPDATE,
            $now - 30);

        $this->_instance->measureActionQueue($microTime);
        static::assertEquals(3601, $tbApp->getApplicationState('Tinebase',
            Tinebase_Application::STATE_ACTION_QUEUE_LAST_DURATION));
        static::assertEquals($now - 30, $tbApp->getApplicationState('Tinebase',
            Tinebase_Application::STATE_ACTION_QUEUE_LAST_DURATION_UPDATE));

        $tbApp->setApplicationState('Tinebase', Tinebase_Application::STATE_ACTION_QUEUE_LAST_DURATION_UPDATE,
            $now - 60);
        $this->_instance->measureActionQueue($microTime);
        static::assertLessThan(10, $tbApp->getApplicationState('Tinebase',
            Tinebase_Application::STATE_ACTION_QUEUE_LAST_DURATION));
        static::assertLessThan(10, time() - (int)($tbApp->getApplicationState('Tinebase',
            Tinebase_Application::STATE_ACTION_QUEUE_LAST_DURATION_UPDATE)));
    }

    public static function assertActionLogEntry($type = Tinebase_Model_ActionLog::TYPE_ADD_USER_CONFIRMATION, $count = 1, $ormore = false)
    {
        $actionLogs = Tinebase_Controller_ActionLog::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Tinebase_Model_ActionLog::class, [
                [
                    'field' => Tinebase_Model_ActionLog::FLD_ACTION_TYPE,
                    'operator' => 'equals',
                    'value' => $type
                ]
            ]), new Tinebase_Model_Pagination([
                'sort' => Tinebase_Model_ActionLog::FLD_DATETIME,
                'dir' => 'DESC'
            ])
        );
        if ($ormore) {
            self::assertGreaterThanOrEqual($count, count($actionLogs));
        } else {
            self::assertEquals($count, $actionLogs->count(), 'should find ' . $count . ' action log');
        }
        self::assertEquals(Tinebase_Core::getUser()->getId(), $actionLogs->getFirstRecord()->{Tinebase_Model_ActionLog::FLD_USER});

        return $actionLogs;
    }

    public function testRemoveObsoleteData()
    {
        $this->_testNeedsTransaction();

        $result = $this->_instance->removeObsoleteData();
        self::assertTrue($result);

        $result = $this->_instance->removeObsoleteData(Tinebase_DateTime::now());
        self::assertTrue($result);

        $result = $this->_instance->removeObsoleteData(null, ['addressbook', 'cal_events']);
        self::assertTrue($result);
    }

    /**
     * the images of the vfs and their watermarks: the same checks of the virus scan as the downloads of the
     * Filemanager - a quarantined file and a file whose scan is pending are refused, a new file hidden by the scan is
     * not found; for a user who is not the uploader. The watermark is a copy of the image: blocked as long as the
     * image is
     */
    public function testGetImageChecksTheVirusScan(): void
    {
        $recordAttachments = Tinebase_FileSystem_RecordAttachments::getInstance();
        $contact = Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
            'n_family' => Tinebase_Record_Abstract::generateUID(),
            'container_id' => Addressbook_Controller::getDefaultInternalAddressbook(),
        ]));
        $imageNode = $recordAttachments->addRecordAttachment(
            $contact,
            'image.png',
            fopen(__DIR__ . '/files/tine_logo.png', 'r')
        );
        // the watermark where createWatermark() puts it (without the text: its font is not part of the source)
        $fs = Tinebase_FileSystem::getInstance();
        $watermarkDir = dirname($fs->getPathOfNode($imageNode, true)) . '/watermarks';
        $fs->mkdir($watermarkDir);
        $handle = $fs->fopen($watermarkDir . '/image.png', 'w');
        fwrite($handle, file_get_contents(__DIR__ . '/files/tine_logo.png'));
        $fs->fclose($handle);
        $watermarkId = $recordAttachments->getWatermark($imageNode)->getId();
        self::assertNotSame($imageNode->getId(), $watermarkId);

        $pending = ['avscan_pending' => Tinebase_Model_Tree_FileObject::AVSCAN_PENDING_NEW_REVISION];
        $newFile = ['avscan_pending' => Tinebase_Model_Tree_FileObject::AVSCAN_PENDING_NEW_FILE];
        $quarantined = ['is_quarantined' => 1];
        $denied = Tinebase_Exception_AccessDenied::class;
        $notFound = Tinebase_Exception_NotFound::class;
        // flags of the image, flags of the watermark, expected exception of the image, ... of the watermark
        $cases = [
            'clean'                             => [[], [], null, null],
            'image quarantined'                 => [$quarantined, [], $denied, $denied],
            'image scan pending'                => [$pending, [], $denied, $denied],
            'new image hidden by the scan'      => [$newFile, [], $notFound, $notFound],
            'watermark quarantined'             => [[], $quarantined, null, $denied],
            'watermark scan pending'            => [[], $pending, null, $denied],
            'new watermark hidden by the scan'  => [[], $newFile, null, $notFound],
        ];
        $unset = ['is_quarantined' => 0, 'avscan_pending' => Tinebase_Model_Tree_FileObject::AVSCAN_PENDING_NONE];
        $uploader = Tinebase_Core::getUser();
        try {
            foreach ($cases as $case => [$imageFlags, $watermarkFlags, $expectedImage, $expectedWatermark]) {
                $this->_setAvScanFlags($imageNode->getId(), $imageFlags + $unset);
                $this->_setAvScanFlags($watermarkId, $watermarkFlags + $unset);
                Tinebase_Core::setUser($this->_personas['sclever']);
                $expectations = [
                    Tinebase_Model_Image::LOCATION_VFS => $expectedImage,
                    Tinebase_Model_Image::LOCATION_VFS_WATERMARK => $expectedWatermark,
                ];
                foreach ($expectations as $location => $expected) {
                    try {
                        $image = $this->_instance->getImage('Tinebase', $imageNode->getId(), $location);
                        self::assertNull($expected, $case . ' (' . $location . '): no ' . $expected);
                        self::assertSame('image/png', $image->mime, $case . ' (' . $location . ')');
                    } catch (Tinebase_Exception_AccessDenied | Tinebase_Exception_NotFound $e) {
                        self::assertSame($expected, $e::class, $case . ' (' . $location . '): ' . $e->getMessage());
                    }
                }

                // the uploader gets the image while its scan is pending
                Tinebase_Core::setUser($uploader);
                if ($imageFlags !== $quarantined) {
                    $image = $this->_instance->getImage(
                        'Tinebase',
                        $imageNode->getId(),
                        Tinebase_Model_Image::LOCATION_VFS
                    );
                    self::assertSame('image/png', $image->mime, $case . ' (uploader)');
                }
            }
        } finally {
            Tinebase_Core::setUser($uploader);
        }
    }

    /**
     * sets the flags of the virus scan of the current revision of the node (as the scan does)
     *
     * @param array<string, int> $flags
     */
    protected function _setAvScanFlags(string $nodeId, array $flags): void
    {
        $fs = Tinebase_FileSystem::getInstance();
        $node = $fs->get($nodeId);
        $db = Tinebase_Core::getDb();
        $db->update(
            SQL_TABLE_PREFIX . 'tree_filerevisions',
            $flags,
            $db->quoteInto($db->quoteIdentifier('id') . ' = ?', $node->object_id) . ' AND '
                . $db->quoteInto($db->quoteIdentifier('revision') . ' = ?', (int) $node->revision)
        );
        $fs->clearStatCache();
    }
}
