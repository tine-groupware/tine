<?php
/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     Tinebase
 * @subpackage  Frontend
 * @license     https://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2010-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 */

/**
 * Test class for Tinebase_Frontend_Cli
 */
class Tinebase_Frontend_CliTest extends TestCase
{
    /**
     * Backend
     *
     * @var Tinebase_Frontend_Cli
     */
    protected $_cli;
    
    /**
     * test user
     * 
     * @var Tinebase_Model_FullUser
     */
    protected $_testUser;
    
    /**
     * user plugins, need to be reset after triggerAsyncEvents run
     * 
     * @var array
     */
    protected $_userPlugins = array();
    
    /**
     * Sets up the fixture.
     * This method is called before a test is executed.
     *
     * @access protected
     */
    protected function setUp(): void
{
        parent::setUp();
        
        $this->_cli = new Tinebase_Frontend_Cli();
        $this->_testUser = Tinebase_Core::getUser();
        $this->_userPlugins = Tinebase_User::getInstance()->getPlugins();
    }

    /**
     * Tears down the fixture
     * This method is called after a test is executed.
     *
     * @access protected
     */
    protected function tearDown(): void
{
        $currentUser = Tinebase_Core::getUser();
        if ($currentUser->accountLoginName !== $this->_testUser->accountLoginName) {
            Tinebase_Core::set(Tinebase_Core::USER, $this->_testUser);
        }

        Tinebase_Config::getInstance()->set(Tinebase_Config::SENTRY_URI, '');
        Tinebase_Config::getInstance()->set(Tinebase_Config::MONITORING_EMAILS, []);
        Tinebase_Config::getInstance()->set(Tinebase_Config::MONITORING_EMAIL_THRESHOLD, 3);

        parent::tearDown();
    }
    
    /**
     * test to clear accesslog table
     */
    public function testClearTableAccessLogWithDate()
    {
        $accessLogsBefore = Admin_Controller_AccessLog::getInstance()->search();
        $opts = $this->_getOpts('access_log');
        
        ob_start();
        $this->_cli->clearTable($opts);
        // TODO check $out
        $out = ob_get_clean();
        
        $accessLogsAfter = Admin_Controller_AccessLog::getInstance()->search();
        $this->assertGreaterThan(count($accessLogsAfter), count($accessLogsBefore));
        $this->assertEquals(0, count($accessLogsAfter));
    }
    
    /**
     * get options
     * 
     * @param string $_table
     * @return Zend_Console_Getopt
     */
    protected function _getOpts($_table = NULL)
    {
        $opts = new Zend_Console_Getopt('abp:');
        $tomorrow = Tinebase_DateTime::now()->addDay(1)->toString('Y-m-d');
        $params = array('date=' . $tomorrow);
        if ($_table !== NULL) {
            $params[] = $_table;
        }
        $opts->setArguments($params);
        
        return $opts;
    }

    public function testImportInstances()
    {
        $result = $this->_appCliHelper('Tinebase', 'importInstances', [
            'path=' . dirname(__FILE__) . '/../files/import_instances.yaml',
        ]);
        $this->assertStringContainsString('[totalcount] => 2', $result);
        $instances = Tinebase_Controller_Instance::getInstance()->search(_getRelations: true);
        $this->assertEquals(2, count($instances));

        // test update instances
        $result = $this->_appCliHelper('Tinebase', 'importInstances', [
            'path=' . dirname(__FILE__) . '/../files/import_instances.yaml',
        ]);
        $this->assertStringContainsString('[updatecount] => 2', $result);
    }

    public function testPurgeDeletedRecordsAddressbookDataRetention()
    {
        $deletedRecord = $this->_addAndDeleteContact();
        $contactBackend = new Addressbook_Backend_Sql();
        $deletedRecord = $contactBackend->get($deletedRecord->getId(), true);
        $this->assertSame($deletedRecord->deleted_time->addMonth(Tinebase_Config::getInstance()->{Tinebase_Config::DELETED_DATA_RETENTION_TIME})->format('Y-m-d'), $deletedRecord->purge_date->format('Y-m-d'));
    }

    /**
     * test purge deleted records
     */
    public function testPurgeDeletedRecordsAddressbook()
    {
        $this->_testNeedsTransaction();
        $opts = $this->_getOpts('addressbook');

        $oldDataRetention = Tinebase_Config::getInstance()->{Tinebase_Config::DELETED_DATA_RETENTION_TIME};
        $this->_addCleanup(fn() => Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::DELETED_DATA_RETENTION_TIME, $oldDataRetention));
        Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::DELETED_DATA_RETENTION_TIME, 0);
        Tinebase_Timemachine_ModificationLog::setPurgeDate();

        $deletedRecord = $this->_addAndDeleteContact();
        Tinebase_Timemachine_ModificationLog::setPurgeDate();
        $deletedRecord = (new Addressbook_Backend_Sql())->get($deletedRecord->getId(), true);
        $this->assertSame(Tinebase_DateTime::today()->format('Y-m-d'), $deletedRecord->purge_date->format('Y-m-d'));

        $result = $this->_cli->purgeDeletedRecords($opts);
        self::assertEquals(0, $result);

        $contactBackend = new Addressbook_Backend_Sql();
        $this->expectException('Tinebase_Exception_NotFound');
        $contactBackend->get($deletedRecord->getId(), true);
    }

    /**
     * test purge deleted records
     *
     * @see 0010249: Tinebase.purgeDeletedRecords fails
     */
    public function testPurgeDeletedRecordsAllTables()
    {
        $this->_testNeedsTransaction();

        $opts = $this->_getOpts();
        $oldDataRetention = Tinebase_Config::getInstance()->{Tinebase_Config::DELETED_DATA_RETENTION_TIME};
        $this->_addCleanup(fn() => Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::DELETED_DATA_RETENTION_TIME, $oldDataRetention));
        Tinebase_Config::getInstance()->setInMemory(Tinebase_Config::DELETED_DATA_RETENTION_TIME, 0);
        Tinebase_Timemachine_ModificationLog::setPurgeDate();
        if (Tinebase_Config::getInstance()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_MODLOGACTIVE}) {
            $deletedFile = $this->_addAndDeleteFile();
            static::assertSame(1, Tinebase_FileSystem::getInstance()->_getTreeNodeBackend()->getMultipleByProperty(
                $deletedFile->getId(), 'id', true)->count());
            static::assertSame(1, Tinebase_FileSystem::getInstance()->getFileObjectBackend()->getMultipleByProperty(
                $deletedFile->object_id, 'id', true)->count());
        }
        $deletedContact = $this->_addAndDeleteContact();
        $deletedLead = $this->_addAndDeleteLead();

        // test deleted contact is still there
        $contactBackend = new Addressbook_Backend_Sql();
        $contacts = $contactBackend->getMultipleByProperty($deletedContact->getId(), 'id', TRUE);
        static::assertEquals(1, count($contacts));

        // delete tag too
        Tinebase_Tags::getInstance()->deleteTags($deletedContact->tags->getFirstRecord()->getId());
        Tinebase_Timemachine_ModificationLog::setPurgeDate();
        
        ob_start();
        $result = $this->_cli->purgeDeletedRecords($opts);
        $out = ob_get_clean();
        static::assertStringContainsString('Purging obsolete data from tables...', $out);

        static::assertEquals(0, $result);

        if (Tinebase_Config::getInstance()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_MODLOGACTIVE}) {
            static::assertSame(0, Tinebase_FileSystem::getInstance()->_getTreeNodeBackend()->getMultipleByProperty(
                $deletedFile->getId(), 'id', true)->count());
            static::assertSame(0, Tinebase_FileSystem::getInstance()->getFileObjectBackend()->getMultipleByProperty(
                $deletedFile->object_id, 'id', true)->count());
        }

        // test deleted contact is gone
        $contacts = $contactBackend->getMultipleByProperty($deletedContact->getId(), 'id', TRUE);
        static::assertEquals(0, count($contacts));

        $leadsBackend = new Crm_Backend_Lead();
        $leads = $leadsBackend->getMultipleByProperty($deletedLead->getId(), 'id', TRUE);
        static::assertEquals(0, count($leads));
    }

    protected function _addAndDeleteFile()
    {
        $path = '/Tinebase/folders/shared/unittest' . Tinebase_Record_Abstract::generateUID();
        $node = Tinebase_FileSystem::getInstance()->mkdir($path);
        Tinebase_FileSystem::getInstance()->rmdir($path);

        return $node;
    }
    /**
     * creates and deletes a contact + returns the deleted record
     * 
     * @return Addressbook_Model_Contact
     */
    protected function _addAndDeleteContact()
    {
        $newContact = new Addressbook_Model_Contact(array(
            'n_family'          => 'PHPUNIT',
            'container_id'      => $this->_getPersonalContainer(Addressbook_Model_Contact::class)->getId(),
            'tel_cell_private'  => '+49TELCELLPRIVATE',
            'tags'              => array(array('name' => 'temptag')),
        ));
        $newContact = Addressbook_Controller_Contact::getInstance()->create($newContact);
        Addressbook_Controller_Contact::getInstance()->delete($newContact->getId());

        return $newContact;
    }

    /**
     * creates and deletes a lead + returns the deleted record
     * 
     * @return Crm_Model_Lead
     */
    protected function _addAndDeleteLead()
    {
        $newLead = new Crm_Model_Lead(array(
            'lead_name'     => 'PHPUNIT Lead',
            'container_id'  => Tinebase_Container::getInstance()->getDefaultContainer(Crm_Model_Lead::class)->getId(),
            'leadstate_id'  => 1,
            'leadtype_id'   => 1,
            'leadsource_id' => 1,
            'start'         => Tinebase_DateTime::now(),
        ));
        $newLead = Crm_Controller_Lead::getInstance()->create($newLead);
        Crm_Controller_Lead::getInstance()->delete($newLead->getId());
        
        return $newLead;
    }
    
    /**
     * test trigger events
     */
    public function testTriggerAsyncEvents()
    {
        if (Tinebase_Config::getInstance()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_CREATE_PREVIEWS}) {
            self::markTestSkipped('FIXME: this currently fails with enabled previews - might be some locking issue in the test setup');
        }

        $this->_testNeedsTransaction();
        Tinebase_Lock::clearLocks();

        $scheduler = Tinebase_Core::getScheduler();
        $serverTime = null;
        /** @var Tinebase_Model_SchedulerTask $task */
        foreach ($scheduler->getAll() as $task) {
            if ($serverTime === null) {
                $serverTime = $task->server_time->getClone();
            }
            $config = $task->config->toArray();
            if ($config['config_class'] === Admin_Model_SchedulerTask_Import::class) {
                // remove task: we don't want to depend on remote apis with this test
                $scheduler->delete([$task->getId()]);
            } else {
                $task->next_run = $task->server_time->getClone()->subDay(100);
                $task->lock_id = null;
                $scheduler->update($task);
            }
        }
        $opts = new Zend_Console_Getopt('abp:');
        $opts->setArguments(array());
        $this->_usernamesToDelete[] = Tinebase_User::SYSTEM_USER_CRON;
        $this->_releaseDBLockIds[] = 'Tinebase_Frontend_Cli::triggerAsyncEvents::' . Tinebase_Core::getTinebaseId();

        ob_start();
        // Tinebase_Scheduler::run() stops after 90 seconds and picks the due tasks at random: a slow task (e.g.
        // Tinebase_FileSystemCheckIndex sends every file not indexed yet to tika) leaves the others to the next run,
        // like the next cron run
        for ($run = 1; $run <= 3; ++$run) {
            $result = $this->_cli->triggerAsyncEvents($opts);
            if (0 !== $result || null === $scheduler->getBackend()->getDueTask()) {
                break;
            }
        }
        ob_get_clean();
        static::assertEquals(0, $result, 'cli triggerAsyncEvents did run successfully');
        
        $cronuserId = Tinebase_Config::getInstance()->get(Tinebase_Config::CRONUSERID);
        $this->assertTrue(! empty($cronuserId), 'got empty cronuser id');
        $cronuser = Tinebase_User::getInstance()->getFullUserById($cronuserId);
        $this->assertEquals(Tinebase_User::SYSTEM_USER_CRON, $cronuser->accountLoginName);
        $adminGroup = Tinebase_Group::getInstance()->getDefaultAdminGroup();
        
        $this->assertEquals($adminGroup->getId(), $cronuser->accountPrimaryGroup);

        foreach ($scheduler->getAll() as $task) {
            if (in_array($task->name, [
                // FIXME skip those checks as they fail at random (?)
                'Tinebase_FileRevisionCleanup',
                'Tinebase_DeletedFileCleanup',
                'Tinebase_FileSystemCheckIndex',
                'Tinebase_FileSystemNotifyQuota',
                'Tinebase_FileSystemSizeRecalculation',
                'Tinebase_FileSystem::repairTreeIsDeletedState',
                'Tinebase_LogEntry::cleanup',
                'Tinebase_TempFileCleanup',
                'Tinebase_User/Group::syncUsers/Groups',
                // Sales
                'createAutoInvoicesDailyTask', // skip because invoicing might not be active
                'createAutoInvoicesMonthlyTask', // skip because invoicing might not be active
            ]) || !$task->active) {
                continue;
            }
            static::assertNotEmpty($task->last_run, 'task ' . $task->name . ' did not run successfully: ' .
                print_r($task->toArray(), true));
            static::assertTrue($task->last_run->isLaterOrEquals($serverTime),
                'task ' . $task->name . ' did not run successfully');
        }
    }

    /**
     * testMonitoringCheckDB
     * 
     * NOTE deactivated this test as it might affect other tests
     * 
     * @todo fix this test / make cli method testable
     */
    public function _testMonitoringCheckDB()
    {
        ob_start();
        $result = $this->_cli->monitoringCheckDB();
        $out = ob_get_clean();
        
        $this->assertEquals("DB CONNECTION OK\n", $out);
        $this->assertEquals(0, $result);
    }

    /**
     * testMonitoringCheckConfig
     */
    public function testMonitoringCheckConfig()
    {
        ob_start();
        $result = $this->_cli->monitoringCheckConfig();
        $out = ob_get_clean();
        
        $this->assertEquals("CONFIG FILE OK\n", $out);
        $this->assertEquals(0, $result);
    }

    /**
     * testMonitoringCheckCron
     */
    public function testMonitoringCheckCron()
    {
        ob_start();
        $result = $this->_cli->monitoringCheckCron();
        $out = ob_get_clean();
        
        $lastJob = Tinebase_Scheduler::getInstance()->getLastRun();
        if ($lastJob && $lastJob->last_run instanceof Tinebase_DateTime) {
            if ($lastJob->server_time->isLater($lastJob->last_run->getClone()->addHour(1))) {
                $this->assertStringContainsString('CRON FAIL: NO JOB IN THE LAST HOUR', $out);
                $this->assertEquals(1, $result);
            } else {
                $this->assertStringContainsString('CRON OK', $out);
                $this->assertEquals(0, $result);
            }
        } else {
            $this->assertStringContainsString("CRON FAIL: NO LAST JOB FOUND\n", $out);
            $this->assertEquals(1, $result);
        }
    }

    /**
     * testMonitoringLoginNumber
     */
    public function testMonitoringLoginNumber()
    {
        ob_start();
        $result = $this->_cli->monitoringLoginNumber();
        $out = ob_get_clean();
        $this->assertEquals(0, $result);

        preg_match('/LOGINS OK \| count=(\d+);;;;/', $out, $matches);
        $this->assertGreaterThan(1, count($matches));
        $this->assertGreaterThanOrEqual(0, $matches[1]);
    }

    /**
     * Test for monitoringCheckQuota
     */
    public function testMonitoringCheckQuota()
    {


        $config = Tinebase_Config::getInstance();
        $config->set(Tinebase_Config::QUOTA_MONITORING, true);
        // Capture the output
        ob_start();
        $result = $this->_cli->monitoringCheckQuota();
        $out = ob_get_clean();

        // Assertions
        self::assertStringContainsString('QUOTA', $out);

        // Assert that $result is one of the expected values (0, 1, or 2)
        self::assertContains($result, [0, 1, 2]);
        $config->set(Tinebase_Config::QUOTA_MONITORING, false);
    }


    /**
     * testMonitoringActiveUsers
     *
     * TODO generalize monitoring tests
     */
    public function testMonitoringActiveUsers()
    {
        ob_start();
        $result = $this->_cli->monitoringActiveUsers();
        $out = ob_get_clean();
        $this->assertEquals(0, $result);

        preg_match('/ACTIVE USERS OK \| count=(\d+);;;;/', $out, $matches);
        $this->assertGreaterThan(1, count($matches));
        $this->assertGreaterThanOrEqual(1, $matches[1], 'at least unittest user should have logged in once');
    }

    /**
     * testMonitoringCheckCache
     */
    public function testMonitoringCheckCache()
    {
        ob_start();
        $result = $this->_cli->monitoringCheckCache();
        $out = ob_get_clean();

        self::assertStringContainsString('CACHE ', $out);
        self::assertLessThanOrEqual(1, $result);
    }
    
    /**
     * testMonitoringMailServers
     */
    #[\PHPUnit\Framework\Attributes\Group('nodockerci')]
    public function testMonitoringMailServers()
    {
        $servers = [
            Tinebase_Config::SMTP,
            Tinebase_Config::IMAP,
            Tinebase_Config::SIEVE
        ];
        
        $serverConfig = [];

        foreach ($servers as $key => $server) {
            $serverConfig[$key] = Tinebase_Config::getInstance()->{$server};
            Tinebase_Config::getInstance()->set($server, null);
        }

        ob_start();
        $result = $this->_cli->monitoringMailServers();
        $out = ob_get_clean();

        echo $out;
        self::assertStringContainsString('MAIL INACTIVE', $out);
        self::assertLessThanOrEqual(0, $result);
        
        foreach ($servers as $key => $server) {
            Tinebase_Config::getInstance()->set($server, $serverConfig[$key]);
        }
        
        ob_start();
        $result = $this->_cli->monitoringMailServers();
        $out = ob_get_clean();
               
        self::assertStringContainsString('MAIL OK', $out);
        self::assertLessThanOrEqual(0, $result);
    }

    /**
     * testMonitoringCheckLicense
     */
    public function testMonitoringCheckLicense()
    {
        ob_start();
        $result = $this->_cli->monitoringCheckLicense();
        $out = ob_get_clean();

        self::assertStringContainsString('LICENSE ', $out);
        $licenseStatus = Tinebase_License::getInstance()->getStatus();
        if (in_array($licenseStatus, [Tinebase_License::STATUS_LICENSE_INVALID, Tinebase_License::STATUS_NO_LICENSE_AVAILABLE])) {
            self::assertEquals(2, $result);
        } else {
            self::assertLessThanOrEqual(1, $result);
        }
    }

    /**
     * test cleanNotes
     *
     * @param bool $purge
     *
     * gitlabci: Tinebase_Exception_NotFound: No Application Controller found (checked class OnlyOfficeIntegrator_Controller_Node)!
     */
    #[\PHPUnit\Framework\Attributes\Group('nogitlabci')]
    public function testCleanNotes($purge = false)
    {
        // initial clean... tests don't clean up properly
        ob_start();
        $this->_cli->cleanNotes(new Zend_Console_Getopt([], []));
        $out = ob_get_clean();

        $calPersonalContainer = Tinebase_Container::getInstance()
            ->getDefaultContainer(Calendar_Model_Event::class, Tinebase_Core::getUser());

        $noteController = Tinebase_Notes::getInstance();
        $models = Tinebase_Application::getInstance()->getModelsOfAllApplications();

        $allNotes = $noteController->getAllNotes();
        $dbArtifacts = $allNotes->count();

        $notesCreated = 0;
        $realDataNotes = 0;
        foreach($models as $model) {
            /** @var Tinebase_Record_Interface $instance */
            $instance = new $model([], true);
            if ($instance->has('notes')) {

                if (strpos($model, 'Tinebase') === 0) {
                    continue;
                }

                if (! $this->_idPropertyIsVarChar($instance, $model)) {
                    continue;
                }

                //create dead notes for each of those models
                $note = new Tinebase_Model_Note(array(
                    'note_type_id' => Tinebase_Model_Note::SYSTEM_NOTE_NAME_NOTE,
                    'restricted_to' => null,
                    'note'  => 'test note text',
                    'record_id' => Tinebase_Record_Abstract::generateUID(),
                    'record_model' => $model,
                ));

                $noteController->addNote($note);
                ++$notesCreated;
            }
        }

        // add some real data
        $contact = new Addressbook_Model_Contact(array(
            'n_family' => 'someone',
            'notes' => array(array(
                'note_type_id' => Tinebase_Model_Note::SYSTEM_NOTE_NAME_NOTE,
                'note'  => 'test note text for real record',
            ))
        ));
        try {
            Addressbook_Controller_Contact::getInstance()->create($contact);
        } catch (Tinebase_Exception_Duplicate $ted) {

        }
        $realDataNotes += 2; // created a custom note

        $event = new Calendar_Model_Event(array(
            'container_id' => $calPersonalContainer->getId(),
            'organizer' => 'a@b.shooho',
            'dtstart'   => '2015-01-01 00:00:00',
            'dtend'     => '2015-01-01 01:00:00',
            'summary'   => 'test event',
            'notes' => array(array(
                'note_type_id' => Tinebase_Model_Note::SYSTEM_NOTE_NAME_NOTE,
                'note'  => 'test note text for real record',
            ))
        ));
        Calendar_Controller_Event::getInstance()->create($event);
        $realDataNotes += 2;  // created a custom note

        $allNotes = $noteController->getAllNotes();
        $this->assertEquals($notesCreated + $realDataNotes + $dbArtifacts, $allNotes->count(), 'notes created and notes in DB mismatch');

        ob_start();
        $arguments = ($purge) ? ['purge=1'] : [];
        $this->_cli->cleanNotes(new Zend_Console_Getopt([], $arguments));
        $out = ob_get_clean();

        $this->assertTrue(preg_match('/deleted \d+ notes/', $out) == 1, 'CLI job produced output: ' . $out);

        $allNotes = $noteController->getAllNotes();
        if ($purge) {
            // purged notes are not in $realDataNotes + $dbArtifacts
            $this->assertLessThan($realDataNotes + $dbArtifacts, $allNotes->count());
        } else {
            $this->assertEquals($realDataNotes + $dbArtifacts, $allNotes->count(), 'notes not completely cleaned');
        }
    }

    /**
     * gitlabci: Tinebase_Exception_NotFound: No Application Controller found (checked class OnlyOfficeIntegrator_Controller_Node)!
     */
    #[\PHPUnit\Framework\Attributes\Group('nogitlabci')]
    public function testPurgeNotes()
    {
        $this->testCleanNotes(true);
    }

    protected function _idPropertyIsVarChar($instance, $model)
    {
        $controller = Tinebase_Core::getApplicationInstance($model);
        $backend = $controller->getBackend();
        if (method_exists($backend, 'getSchema')) {
            $schema = $backend->getSchema();
            if (isset($schema[$instance->getIdProperty()]) && strtoupper($schema[$instance->getIdProperty()]['DATA_TYPE']) != 'VARCHAR'
                && strtoupper($schema[$instance->getIdProperty()]['DATA_TYPE']) != 'CHAR'
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * test cleanCustomfields
     *
     * gitlabci: Tinebase_Exception_NotFound: No Application Controller found (checked class OnlyOfficeIntegrator_Controller_Node)!
     */
    #[\PHPUnit\Framework\Attributes\Group('nogitlabci')]
    public function testCleanCustomfields()
    {
        $customFieldController = Tinebase_CustomField::getInstance();
        $models = Tinebase_Application::getInstance()->getModelsOfAllApplications();

        $customFieldConfigs = $customFieldController->searchConfig();
        foreach ($customFieldConfigs as $customFieldConfig) {
            $filter = new Tinebase_Model_CustomField_ValueFilter(array(
                array('field' => 'customfield_id', 'operator' => 'equals', 'value' => $customFieldConfig->id)
            ));
            $customFieldValues = $customFieldController->search($filter);

            $this->assertEquals(0, $customFieldValues->count(), 'custom field values found: '
                . print_r($customFieldValues->toArray(), true) . ' of customfield '
                . print_r($customFieldConfig->toArray(), true));
        }

        $customFieldsCreated = 0;
        $realDataCustomFields = 0;
        foreach($models as $model) {
            /** @var Tinebase_Record_Interface $instance */
            $instance = new $model([], true);
            list($appName) = explode('_', $model);

            if ($instance->has('customfields')) {

                if (strpos($model, 'Tinebase') === 0) {
                    continue;
                }

                if (! $this->_idPropertyIsVarChar($instance, $model)) {
                    continue;
                }

                $cf = $customFieldController->addCustomField(
                    new Tinebase_Model_CustomField_Config(array(
                        'application_id'    => Tinebase_Application::getInstance()->getApplicationByName($appName)->getId(),
                        'model'             => $model,
                        'name'              => $model,
                        'definition'        => array(
                            'label'             => $model,
                            'length'            => 255,
                            'required'          => false,
                            'type'              => 'string',
                        ),
                    ))
                );

                //create dead customfield value for each of those models
                $customFieldValue = new Tinebase_Model_CustomField_Value(array(
                    'record_id' => Tinebase_Record_Abstract::generateUID(),
                    'customfield_id' => $cf->getId(),
                    'value' => 'shoo value',
                ));

                $customFieldController->saveCustomFieldValue($customFieldValue);
                ++$customFieldsCreated;
            }
        }

        // add some real data
        $contact = new Addressbook_Model_Contact(array(
            'n_family' => 'someone',
            'customfields' => array(
                'Addressbook_Model_Contact' => 'test customfield text for real record',
            )
        ));
        Addressbook_Controller_Contact::getInstance()->create($contact);
        $realDataCustomFields += 1;

        $event = new Calendar_Model_Event(array(
            'organizer' => 'a@b.shooho',
            'dtstart'   => '2015-01-01 00:00:00',
            'dtend'     => '2015-01-01 01:00:00',
            'summary'   => 'test event',
            'customfields' => array(
                'Calendar_Model_Event' => 'test customfield text for real record',
            )
        ));
        Calendar_Controller_Event::getInstance()->create($event);
        $realDataCustomFields += 1;

        $sum = 0;
        $customFieldConfigs = $customFieldController->searchConfig();
        foreach($customFieldConfigs as $customFieldConfig) {
            $filter = new Tinebase_Model_CustomField_ValueFilter(array(
                array('field' => 'customfield_id', 'operator' => 'equals', 'value' => $customFieldConfig->id)
            ));
            $customFieldValues = $customFieldController->search($filter);

            $sum += $customFieldValues->count();
        }
        $this->assertEquals($customFieldsCreated + $realDataCustomFields, $sum, 'customfields created and customfields in DB mismatch');

        ob_start();
        $this->_cli->cleanCustomfields();
        $out = ob_get_clean();

        $this->assertTrue(preg_match('/deleted \d+ customfield values/', $out) == 1, 'CLI job produced output: ' . $out);

        $sum = 0;
        foreach($customFieldConfigs as $customFieldConfig) {
            $filter = new Tinebase_Model_CustomField_ValueFilter(array(
                array('field' => 'customfield_id', 'operator' => 'equals', 'value' => $customFieldConfig->id)
            ));
            $customFieldValues = $customFieldController->search($filter);

            $sum += $customFieldValues->count();
        }
        $this->assertEquals($realDataCustomFields, $sum, 'customfields not completely cleaned');
    }


    /**
     * testUserReport
     */
    public function testUserReport()
    {
        Tinebase_Core::setLocale('en');
        ob_start();
        $result = $this->_cli->userReport();
        $out = ob_get_clean();
        $this->assertEquals(0, $result);

        preg_match('/Number of users \(total\): (\d+)/', $out, $matches);
        $this->assertGreaterThan(1, count($matches), $out);
        $this->assertGreaterThanOrEqual(1, $matches[1], 'at least unittest user should be in users: ' . $out);

        preg_match('/Number of users \(enabled\): (\d+)/', $out, $matches);
        $this->assertGreaterThan(1, count($matches));
        $this->assertGreaterThanOrEqual(1, $matches[1], 'at least unittest user should be in users');

        preg_match('/Number of users \(disabled\): (\d+)/', $out, $matches);
        $this->assertGreaterThan(1, count($matches));
        $this->assertGreaterThanOrEqual(0, $matches[1]);

        preg_match('/Number of users \(blocked\): (\d+)/', $out, $matches);
        $this->assertGreaterThan(1, count($matches));
        $this->assertGreaterThanOrEqual(0, $matches[1]);

        preg_match('/Number of users \(expired\): (\d+)/', $out, $matches);
        $this->assertGreaterThan(1, count($matches));
        $this->assertGreaterThanOrEqual(0, $matches[1]);

        preg_match('/Number of distinct users \(lastmonth\): (\d+)/', $out, $matches);
        $this->assertGreaterThan(1, count($matches));
        $this->assertGreaterThanOrEqual(1, $matches[1]);

        preg_match('/Number of distinct users \(last 3 months\): (\d+)/', $out, $matches);
        $this->assertGreaterThan(1, count($matches));
        $this->assertGreaterThanOrEqual(1, $matches[1]);

        $this->assertStringContainsString(Tinebase_Core::getUser()->accountLoginName, $out, 'unittest login name should be found');
        $this->assertStringContainsString('Unit Test Client', $out, 'unittest should have a user agent');
    }

    public function testMonitoringCheckSentry()
    {
        Tinebase_Core::setLocale('en');
        $this->_monitoringCheckSentry(0, "SENTRY INACTIVE\n");

        // set some dummy sentry url
        Tinebase_Config::getInstance()->set(Tinebase_Config::SENTRY_URI, 'https://88123ad22cee14899962a6b0edb04d08f@sentry.example.org/2');
        $this->_monitoringCheckSentry();

        // activate sentry - url is still wrong
        Tinebase_Core::setupSentry();
        $this->_monitoringCheckSentry(1, "SENTRY WARN", false);

        // TODO mock sentry call to make check go "SENTRY OK"
    }

    protected function _monitoringCheckSentry(int $expectedResult = 1,
                                              string $expectedString = "SENTRY WARN\n",
                                              bool $exactMatch = true): void
    {
        ob_start();
        $result = $this->_cli->monitoringCheckSentry();
        $out = ob_get_clean();
        self::assertEquals($expectedResult, $result);
        if ($exactMatch) {
            self::assertEquals($expectedString, $out);
        } else {
            self::assertStringContainsString($expectedString, $out);
        }
    }

    public function testMonitoringCheckDiskUsageMockedDf()
    {
        $cli = new Tinebase_Frontend_Cli_Mock();
        // Test OK (usage < 90%)
        $mockOutput = [
            'Filesystem     1K-blocks    Used Available Use% Mounted on',
            '/dev/sda1      100000000 45000000  55000000  45% /',
        ];
        $result = $cli->monitoringCheckDiskUsageMock($mockOutput);
        self::assertEquals(0, $result);

        // Test WARN (usage >= 90% and < 99%)
        $mockOutput = [
            'Filesystem     1K-blocks    Used Available Use% Mounted on',
            '/dev/sda1      100000000 92000000   8000000  92% /',
        ];
        $result = $cli->monitoringCheckDiskUsageMock($mockOutput);
        self::assertEquals(1, $result);

        // Test CRIT (usage >= 99%)
        $mockOutput = [
            'Filesystem     1K-blocks    Used Available Use% Mounted on',
            '/dev/sda1      100000000 99500000   5000000  99% /',
        ];
        $result = $cli->monitoringCheckDiskUsageMock($mockOutput);
        self::assertEquals(2, $result);

        // Test exact 90% boundary (should be WARN)
        $mockOutput = [
            'Filesystem     1K-blocks    Used Available Use% Mounted on',
            '/dev/sda1      100000000 90000000  10000000  90% /',
        ];
        $result = $cli->monitoringCheckDiskUsageMock($mockOutput);
        self::assertEquals(1, $result);

        // Test exact 99% boundary (should be CRIT)
        $mockOutput = [
            'Filesystem     1K-blocks    Used Available Use% Mounted on',
            '/dev/sda1      100000000 99000000   1000000  99% /',
        ];
        $result = $cli->monitoringCheckDiskUsageMock($mockOutput);
        self::assertEquals(2, $result);
    }

    public function testMonitoringCheckDiskUsageRealDf()
    {
        Tinebase_Core::setLocale('en');
        ob_start();
        $result = $this->_cli->monitoringCheckDiskUsage();
        $out = ob_get_clean();
        // df has to run and its output has to be parsed - the usage (OK / WARN / CRIT) depends on the disk of the
        // test host, the thresholds are tested in testMonitoringCheckDiskUsageMockedDf
        self::assertMatchesRegularExpression('/^DISK (OK|WARN|CRIT): \d+% used$/m', $out);
        preg_match('/^DISK (OK|WARN|CRIT):/m', $out, $matches);
        self::assertEquals(['OK' => 0, 'WARN' => 1, 'CRIT' => 2][$matches[1]], $result, $out);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('externalMonitoringProvider')]
    public function testMonitoringCheckExternal(
        array $config,
        ?array $response,
        int $expectedResult,
        string $expectedOutput
    ): void {
        $this->_setExternalMonitoringConfig($config);
        $cli = new Tinebase_Frontend_Cli_Mock();
        $cli->externalMonitoringResponse = $response ?? [];

        ob_start();
        $result = $cli->monitoringCheckExternal();
        $out = ob_get_clean();

        self::assertSame($expectedOutput . "\n", $out);
        self::assertSame($expectedResult, $result);
        self::assertSame(
            $response === null ? [] : [['http://monitor.example.org:3000', 60]],
            $cli->externalMonitoringRequests
        );
    }

    public static function externalMonitoringProvider(): array
    {
        $config = [
            Tinebase_Config::EXTERNAL_MONITORING_ENABLED => true,
            Tinebase_Config::EXTERNAL_MONITORING_SERVER_URL => 'http://monitor.example.org:3000',
            Tinebase_Config::EXTERNAL_MONITORING_REQUEST_TIMEOUT => 60,
        ];
        $response = fn(int $httpCode, string $body, int $errorCode = 0, string $error = ''): array => [
            'body' => $body,
            'httpCode' => $httpCode,
            'errorCode' => $errorCode,
            'error' => $error,
        ];
        $payload = [
            'name' => 'monitor',
            'status' => 'OK',
            'failedTests' => '',
            'testErrors' => '',
            'timestamp' => '2026-12-28T10-00-00Z',
        ];

        return [
            'disabled' => [
                [Tinebase_Config::EXTERNAL_MONITORING_ENABLED => false] + $config,
                null,
                0,
                'EXTERNAL MONITORING INACTIVE',
            ],
            'server url missing' => [
                [Tinebase_Config::EXTERNAL_MONITORING_SERVER_URL => ''] + $config,
                null,
                2,
                'EXTERNAL MONITORING CRIT: server URL missing',
            ],
            'tests ok' => [
                $config,
                $response(200, json_encode(['ok' => true, 'durationMs' => 1234, 'payload' => $payload])),
                0,
                'EXTERNAL MONITORING OK | name=monitor;status=OK;duration=1234;timestamp=2026-12-28T10-00-00Z;',
            ],
            'tests failed' => [
                $config,
                $response(200, json_encode(['ok' => false, 'durationMs' => 1234, 'payload' => [
                    'status' => 'NOT OK',
                    'failedTests' => 'bookmark',
                    'testErrors' => 'Error: not found',
                ] + $payload])),
                1,
                'EXTERNAL MONITORING FAIL: tests with errors | name=monitor;status=NOT_OK;failedTests=bookmark;'
                    . 'testErrors=Error__not_found;duration=1234;timestamp=2026-12-28T10-00-00Z;',
            ],
            'run in progress' => [
                $config,
                $response(409, json_encode(['ok' => false, 'error' => 'busy'])),
                1,
                'EXTERNAL MONITORING WARN: a monitor test run is already in progress',
            ],
            'monitor error' => [
                $config,
                $response(500, json_encode(['ok' => false, 'error' => 'not writable', 'durationMs' => 5])),
                2,
                'EXTERNAL MONITORING CRIT: monitor error | httpCode=500;error=not_writable;duration=5;',
            ],
            'curl error' => [
                $config,
                $response(0, '', 6, 'Could not resolve host: monitor.example.org'),
                2,
                'EXTERNAL MONITORING CRIT: invalid response | responseCode=6;httpCode=0;'
                    . 'lastLine=Could_not_resolve_host__monitor.example.org;',
            ],
            'response is not json' => [
                $config,
                $response(200, "<html>\nBad Gateway\n\n"),
                2,
                'EXTERNAL MONITORING CRIT: invalid response | responseCode=0;httpCode=200;lastLine=Bad_Gateway;',
            ],
        ];
    }

    /**
     * real request (not mocked): nothing listens on the port
     */
    public function testMonitoringCheckExternalConnectionRefused(): void
    {
        $this->_setExternalMonitoringConfig([
            Tinebase_Config::EXTERNAL_MONITORING_ENABLED => true,
            Tinebase_Config::EXTERNAL_MONITORING_SERVER_URL => 'http://127.0.0.1:1',
            Tinebase_Config::EXTERNAL_MONITORING_REQUEST_TIMEOUT => 5,
        ]);

        ob_start();
        $result = $this->_cli->monitoringCheckExternal();
        $out = ob_get_clean();

        self::assertStringStartsWith(
            'EXTERNAL MONITORING CRIT: invalid response | responseCode=7;httpCode=0;lastLine=Failed_to_connect',
            $out
        );
        self::assertSame(2, $result);
    }

    protected function _setExternalMonitoringConfig(array $config): void
    {
        $tinebaseConfig = Tinebase_Config::getInstance();
        $oldConfig = $tinebaseConfig->get(Tinebase_Config::EXTERNAL_MONITORING);
        $this->_addCleanup(fn() => $tinebaseConfig->setInMemory(
            Tinebase_Config::EXTERNAL_MONITORING,
            $oldConfig->toArray()
        ));
        $tinebaseConfig->setInMemory(Tinebase_Config::EXTERNAL_MONITORING, $config);
    }

    public function testLogMonitoringResultWithEmailNotification()
    {
        $smtpConfig = Tinebase_Config::getInstance()->get(Tinebase_Config::SMTP, new Tinebase_Config_Struct())->toArray();
        if (empty($smtpConfig)) {
            $this->markTestSkipped('No SMTP config found: this is needed to send notifications.');
        }

        // Test: threshold=1, result=1 (WARN) → email sent
        Tinebase_Config::getInstance()->set(Tinebase_Config::MONITORING_EMAILS, [$this->_personas['sclever']->accountEmailAddress]);
        Tinebase_Config::getInstance()->set(Tinebase_Config::MONITORING_EMAIL_THRESHOLD, 1);

        self::flushMailer();
        Tinebase_Config::getInstance()->set(Tinebase_Config::SENTRY_URI, 'https://88123ad22cee14899962a6b0edb04d08f@sentry.example.org/2');
        $this->_monitoringCheckSentry();
        $this->_assertMail('sclever', 'MONITORING ALERT', _assertHostnameInMessageID: false);
    }
}
