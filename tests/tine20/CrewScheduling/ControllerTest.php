<?php
/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     CrewScheduling
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2017-2025 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 *
 */

use Tinebase_Model_Filter_Abstract as TMFA;

/**
 * Test class for CrewScheduling
 */
class CrewScheduling_ControllerTest extends TestCase
{

    public function testCSEventsFilter()
    {
        $this->_setFeatureForTest(Calendar_Config::getInstance(), Calendar_Config::FEATURE_EVENT_TYPE, true);
        $role = CrewScheduling_Controller_SchedulingRole::getInstance()->create(new CrewScheduling_Model_SchedulingRole([
            CrewScheduling_Model_SchedulingRole::FLD_KEY => 'CSR',
            CrewScheduling_Model_SchedulingRole::FLD_NAME => 'CS role',
        ]));
        Calendar_Controller_EventType::getInstance()->create(new Calendar_Model_EventType([
            'short_name' => 'CSE',
            'name' => 'CS Enabled eventType',
            'cs_role_configs' => new Tinebase_Record_RecordSet(CrewScheduling_Model_EventTypeConfig::class, [ new CrewScheduling_Model_EventTypeConfig([
                CrewScheduling_Model_EventTypeConfig::FLD_SCHEDULING_ROLE => $role,
                CrewScheduling_Model_EventTypeConfig::FLD_EVENT_TYPE => '...',
            ])])
        ]));
        Calendar_Controller_EventType::getInstance()->create(new Calendar_Model_EventType([
            'short_name' => 'CSD',
            'name' => 'non CS eventType'
        ]));

        // search cs enabled eventTypes
        $eventTypes = Calendar_Controller_EventType::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Calendar_Model_EventType::class, [
            ['field' => 'cs_role_configs', 'operator' => 'definedBy', 'value' => [
                ['field' => "id", 'operator' => "not", 'value' => null]
            ]]
        ]));

        $this->assertEquals(1, $eventTypes->filter('short_name', 'CSE')->count());
        $this->assertEquals(0, $eventTypes->filter('short_name', 'CSD')->count());
    }

    public function testCalEventSysCF()
    {
        if (! Tinebase_Application::getInstance()->isInstalled('ChurchEdition')) {
            self::markTestSkipped('only works with ChurchEdition');
        }

        $allRoles = CrewScheduling_Controller_SchedulingRole::getInstance()->getAll('order');
        $this->assertGreaterThan(1, $allRoles->count()); // we need at least 2
        $allTypes = Calendar_Controller_EventType::getInstance()->getAll();
        $this->assertGreaterThan(0, $allTypes->count()); // we need at least 1

        $container = $this->_getPersonalContainer(Calendar_Model_Event::class);
        $event = new Calendar_Model_Event([
            'summary' => 'test',
            'dtstart' => Tinebase_DateTime::now(),
            'dtend' => Tinebase_DateTime::now()->addHour(1),
            'container_id' => $container,
            'attendee' => new Tinebase_Record_RecordSet(Calendar_Model_Attender::class, [
                [
                    'user_id'   => Tinebase_Core::getUser()->contact_id,
                    'user_type' => Calendar_Model_Attender::USERTYPE_USER,
                    'role'      => Calendar_Model_Attender::ROLE_REQUIRED,
                    CrewScheduling_Config::CREWSHEDULING_ROLES => new Tinebase_Record_RecordSet(CrewScheduling_Model_AttendeeRole::class,[[
                        CrewScheduling_Model_AttendeeRole::FLD_ROLE => $allRoles->getFirstRecord(),
                    ]], _bypassFilters: true),
                ]], _bypassFilters: true),
            CrewScheduling_Config::EVENT_ROLES_CONFIGS => new Tinebase_Record_RecordSet(CrewScheduling_Model_EventRoleConfig::class, [[
                CrewScheduling_Model_EventRoleConfig::FLD_ROLE => $allRoles->getFirstRecord(),
                CrewScheduling_Model_EventRoleConfig::FLD_NUM_REQUIRED_ROLE_ATTENDEE => 1,
                CrewScheduling_Model_EventRoleConfig::FLD_EVENT_TYPES => new Tinebase_Record_RecordSet(Calendar_Model_EventType::class, [
                    $allTypes->getFirstRecord(),
                ]),
            ]], _bypassFilters: true),
        ]);

        $createdEvent = Calendar_Controller_Event::getInstance()->create($event);
        Tinebase_Record_Expander::expandRecord($createdEvent);

        $this->assertInstanceOf(Calendar_Model_EventType::class,
            $createdEvent->{CrewScheduling_Config::EVENT_ROLES_CONFIGS}?->getFirstRecord()?->{CrewScheduling_Model_EventRoleConfig::FLD_EVENT_TYPES}->getFirstRecord());

        $allAttendeeRoles = CrewScheduling_Controller_AttendeeRole::getInstance()->getAll();
        $this->assertSame(1, $allAttendeeRoles->count());
        $this->assertSame($allAttendeeRoles->getFirstRecord()->getId(), $createdEvent->attendee->getFirstRecord()->{CrewScheduling_Config::CREWSHEDULING_ROLES}?->getFirstRecord()?->getId());
        $this->assertSame($allRoles->getFirstRecord()->getId(), $createdEvent->attendee->getFirstRecord()->{CrewScheduling_Config::CREWSHEDULING_ROLES}?->getFirstRecord()?->{CrewScheduling_Model_AttendeeRole::FLD_ROLE}?->getId());

        $allEventRoleConfig = CrewScheduling_Controller_EventRoleConfig::getInstance()->getAll();
        $this->assertSame(1, $allEventRoleConfig->count());
        $this->assertSame($allEventRoleConfig->getFirstRecord()->getId(), $createdEvent->{CrewScheduling_Config::EVENT_ROLES_CONFIGS}?->getFirstRecord()?->getId());
        $this->assertSame($allRoles->getFirstRecord()->getId(), $createdEvent->{CrewScheduling_Config::EVENT_ROLES_CONFIGS}?->getFirstRecord()?->{CrewScheduling_Model_EventRoleConfig::FLD_ROLE}?->getId());

        $this->assertNotSame($allRoles->getFirstRecord()->getId(), $allRoles->getLastRecord()->getId());
        $createdEvent->{CrewScheduling_Config::EVENT_ROLES_CONFIGS}->getFirstRecord()->{CrewScheduling_Model_EventRoleConfig::FLD_ROLE} = $allRoles->getLastRecord();
        $createdEvent->attendee->getFirstRecord()->{CrewScheduling_Config::CREWSHEDULING_ROLES}->getFirstRecord()->{CrewScheduling_Model_AttendeeRole::FLD_ROLE} = $allRoles->getLastRecord();
        $updatedEvent = Calendar_Controller_Event::getInstance()->update($createdEvent);
        Tinebase_Record_Expander::expandRecord($updatedEvent);

        $this->assertSame($allAttendeeRoles->getFirstRecord()->getId(), $updatedEvent->attendee->getFirstRecord()->{CrewScheduling_Config::CREWSHEDULING_ROLES}?->getFirstRecord()?->getId());
        $this->assertSame($allRoles->getLastRecord()->getId(), $updatedEvent->attendee->getFirstRecord()->{CrewScheduling_Config::CREWSHEDULING_ROLES}?->getFirstRecord()?->{CrewScheduling_Model_AttendeeRole::FLD_ROLE}?->getId());

        $this->assertSame($allEventRoleConfig->getFirstRecord()->getId(), $updatedEvent->{CrewScheduling_Config::EVENT_ROLES_CONFIGS}?->getFirstRecord()?->getId());
        $this->assertSame($allRoles->getLastRecord()->getId(), $updatedEvent->{CrewScheduling_Config::EVENT_ROLES_CONFIGS}?->getFirstRecord()?->{CrewScheduling_Model_EventRoleConfig::FLD_ROLE}?->getId());

        Calendar_Controller_Event::getInstance()->delete([$createdEvent->getId()]);

        $this->assertSame(0, CrewScheduling_Controller_EventRoleConfig::getInstance()->getAll()->count());
    }

    public function testNameDuplication(): void
    {
        // we want duplicate check, not some random exception
    }

    public function testEvenTypeReplication(): void
    {
        $instance_seq = Tinebase_Timemachine_ModificationLog::getInstance()->getMaxInstanceSeq();
        $schedulingRole = CrewScheduling_Controller_SchedulingRole::getInstance()->create(new CrewScheduling_Model_SchedulingRole([
            CrewScheduling_Model_SchedulingRole::FLD_KEY => 'key',
            CrewScheduling_Model_SchedulingRole::FLD_NAME => 'name',
        ]));

        $eventType = Calendar_Controller_EventType::getInstance()->create(new Calendar_Model_EventType([
            'short_name' => 'unt',
            'name' => 'unittest',
            CrewScheduling_Config::CS_ROLE_CONFIGS => new Tinebase_Record_RecordSet(CrewScheduling_Model_EventTypeConfig::class, [
                new CrewScheduling_Model_EventTypeConfig([
                    CrewScheduling_Model_EventTypeConfig::FLD_SCHEDULING_ROLE => $schedulingRole,
                ], true),
            ]),
        ]));

        $eventType->color = '#123456';
        $eventType->{CrewScheduling_Config::CS_ROLE_CONFIGS}->getFirstRecord()
            ->{CrewScheduling_Model_EventRoleConfig::FLD_NUM_REQUIRED_ROLE_ATTENDEE} = 1;
        $eventType = Calendar_Controller_EventType::getInstance()->update($eventType);

        $modifications = Tinebase_Timemachine_ModificationLog::getInstance()->getReplicationModificationsByInstanceSeq($instance_seq);
        $this->assertCount(5, $modifications);
        Tinebase_TransactionManager::getInstance()->rollBack();
        $this->_transactionId = Tinebase_TransactionManager::getInstance()->startTransaction(Tinebase_Core::getDb());

        // create container
        $modLog = $modifications->getFirstRecord();
        $modifications->removeRecord($modLog);
        $result = Tinebase_Timemachine_ModificationLog::getInstance()->applyReplicationModLogs(new Tinebase_Record_RecordSet(Tinebase_Model_ModificationLog::class, [$modLog]));
        static::assertTrue($result, 'applyReplicationModLogs failed');

        // update container
        $modLog = $modifications->getFirstRecord();
        $modifications->removeRecord($modLog);
        $result = Tinebase_Timemachine_ModificationLog::getInstance()->applyReplicationModLogs(new Tinebase_Record_RecordSet(Tinebase_Model_ModificationLog::class, [$modLog]));
        static::assertTrue($result, 'applyReplicationModLogs failed');

        // create scheduling role
        $modLog = $modifications->getFirstRecord();
        $modifications->removeRecord($modLog);
        $result = Tinebase_Timemachine_ModificationLog::getInstance()->applyReplicationModLogs(new Tinebase_Record_RecordSet(Tinebase_Model_ModificationLog::class, [$modLog]));
        static::assertTrue($result, 'applyReplicationModLogs failed');

        // create event type
        $modLog = $modifications->getFirstRecord();
        $modifications->removeRecord($modLog);
        $result = Tinebase_Timemachine_ModificationLog::getInstance()->applyReplicationModLogs(new Tinebase_Record_RecordSet(Tinebase_Model_ModificationLog::class, [$modLog]));
        static::assertTrue($result, 'applyReplicationModLogs failed');

        $eventType = Calendar_Controller_EventType::getInstance()->get($eventType->getId());
        $this->assertEmpty($eventType->color);
        $this->assertCount(1, $eventType->{CrewScheduling_Config::CS_ROLE_CONFIGS});
        $this->assertEmpty($eventType->{CrewScheduling_Config::CS_ROLE_CONFIGS}->getFirstRecord()
            ->{CrewScheduling_Model_EventRoleConfig::FLD_NUM_REQUIRED_ROLE_ATTENDEE});

        // update event type
        $modLog = $modifications->getFirstRecord();
        $modifications->removeRecord($modLog);
        $result = Tinebase_Timemachine_ModificationLog::getInstance()->applyReplicationModLogs(new Tinebase_Record_RecordSet(Tinebase_Model_ModificationLog::class, [$modLog]));
        static::assertTrue($result, 'applyReplicationModLogs failed');
        $this->assertCount(0, $modifications);

        $eventType = Calendar_Controller_EventType::getInstance()->get($eventType->getId());
        $this->assertSame('#123456', $eventType->color);
        $this->assertCount(1, $eventType->{CrewScheduling_Config::CS_ROLE_CONFIGS});
        $this->assertSame(1, $eventType->{CrewScheduling_Config::CS_ROLE_CONFIGS}->getFirstRecord()
            ->{CrewScheduling_Model_EventRoleConfig::FLD_NUM_REQUIRED_ROLE_ATTENDEE});
    }

    /**
     * the modlogs of a disabled app are replicated - the scheduling role used to fail with
     * "manage_scheduling_roles right required to create" (nobody has rights in a disabled app)
     */
    public function testReplicationOfDisabledApplication(): void
    {
        $modLog = Tinebase_Timemachine_ModificationLog::getInstance();
        $instance_seq = $modLog->getMaxInstanceSeq();
        $roleController = CrewScheduling_Controller_SchedulingRole::getInstance();
        $schedulingRole = $roleController->create(new CrewScheduling_Model_SchedulingRole([
            CrewScheduling_Model_SchedulingRole::FLD_KEY => 'key',
            CrewScheduling_Model_SchedulingRole::FLD_NAME => 'name',
        ]));
        $modifications = $modLog->getReplicationModificationsByInstanceSeq($instance_seq);
        $this->assertCount(1, $modifications->filter('record_type', CrewScheduling_Model_SchedulingRole::class));

        Tinebase_TransactionManager::getInstance()->rollBack();
        $this->_transactionId = Tinebase_TransactionManager::getInstance()->startTransaction(Tinebase_Core::getDb());
        Tinebase_Container::getInstance()->resetClassCache();

        $appController = Tinebase_Application::getInstance();
        $appController->setApplicationStatus(CrewScheduling_Config::APP_NAME, Tinebase_Application::DISABLED);
        try {
            $result = $modLog->applyReplicationModLogs($modifications);
        } finally {
            $appController->setApplicationStatus(CrewScheduling_Config::APP_NAME, Tinebase_Application::ENABLED);
        }

        $this->assertTrue($result, 'applyReplicationModLogs failed');
        $this->assertEquals($modifications->getLastRecord()->instance_seq, $appController->getApplicationState(
            'Tinebase', Tinebase_Application::STATE_REPLICATION_MASTER_ID));
        $replicatedRole = $roleController->get($schedulingRole->getId());
        $this->assertSame('name', $replicatedRole->{CrewScheduling_Model_SchedulingRole::FLD_NAME});
        $this->assertSame($schedulingRole->container_id, $replicatedRole->container_id);
        $this->assertSame('name', Tinebase_Container::getInstance()->get($schedulingRole->container_id)->name);
    }


    /**
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_Record_DefinitionFailure
     */
    public function testFavoritePartner()
    {
        $contact1 = new Addressbook_Model_Contact();
        $contact1 = Addressbook_Controller_Contact::getInstance()->create($contact1);

        $contact2 = new Addressbook_Model_Contact();
        $contact2 = Addressbook_Controller_Contact::getInstance()->create($contact2);

        $contact1->customfields = [
            'favorite_partner' => [
                $contact2
            ]
        ];

        $contact1 = Addressbook_Controller_Contact::getInstance()->update($contact1);

        $contact2->customfields = [
            'favorite_partner' => [
                $contact1
            ]
        ];

        $contact2 = Addressbook_Controller_Contact::getInstance()->update($contact2);

        static::assertTrue(isset($contact1->customfields['favorite_partner'][0]['id'])
            && $contact1->customfields['favorite_partner'][0]['id'] === $contact2->getId(), print_r($contact1->toArray(), true));
        static::assertTrue(isset($contact2->customfields['favorite_partner'][0]['id'])
            && $contact2->customfields['favorite_partner'][0]['id'] === $contact1->getId(), print_r($contact2->toArray(), true));
    }

    public static function createPoll(array $schedulingRoleData = [], array $pollData = []): CrewScheduling_Model_Poll
    {
        $schedulingRole = CrewScheduling_Controller_SchedulingRole::getInstance()->create(
            new CrewScheduling_Model_SchedulingRole(array_merge([
                CrewScheduling_Model_SchedulingRole::FLD_NAME => 'unittest',
                CrewScheduling_Model_SchedulingRole::FLD_KEY => 'unittest',
            ], $schedulingRoleData), true)
        );

        return CrewScheduling_Controller_Poll::getInstance()->create(new CrewScheduling_Model_Poll(array_merge([
            CrewScheduling_Model_Poll::FLD_SCHEDULING_ROLE => $schedulingRole,
            CrewScheduling_Model_Poll::FLD_FROM => Tinebase_DateTime::now(),
            CrewScheduling_Model_Poll::FLD_UNTIL => Tinebase_DateTime::now()->addDay(3),
            CrewScheduling_Model_Poll::FLD_DEADLINE => Tinebase_DateTime::now()->addDay(3),
        ], $pollData)));
    }
    public function testPollGrants(): void
    {
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);

        $poll = static::createPoll();
        $schedulingRole = $poll->{CrewScheduling_Model_Poll::FLD_SCHEDULING_ROLE};

        $poll->{CrewScheduling_Model_Poll::FLD_FROM}->addDay(1);
        $poll = CrewScheduling_Controller_Poll::getInstance()->update($poll);

        Tinebase_Core::setUser($this->_personas['sclever']);
        CrewScheduling_Controller_Poll::getInstance()->get($poll->getId());
        CrewScheduling_Controller_Poll::getInstance()->search($filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(CrewScheduling_Model_Poll::class, [
            [Tinebase_Model_Filter_Abstract::FIELD => 'id', Tinebase_Model_Filter_Abstract::OPERATOR => Tinebase_Model_Filter_Abstract::OP_EQUALS, Tinebase_Model_Filter_Abstract::VALUE => $poll->getId()],
        ]));

        $poll->{CrewScheduling_Model_Poll::FLD_FROM}->addDay(1);
        try {
            CrewScheduling_Controller_Poll::getInstance()->update($poll);
            $this->fail('expect ' . Tinebase_Exception_AccessDenied::class . ' exception');
        } catch (Tinebase_Exception_AccessDenied) {}

        try {
            CrewScheduling_Controller_Poll::getInstance()->create(new CrewScheduling_Model_Poll([
                CrewScheduling_Model_Poll::FLD_SCHEDULING_ROLE => $schedulingRole,
                CrewScheduling_Model_Poll::FLD_FROM => Tinebase_DateTime::now(),
                CrewScheduling_Model_Poll::FLD_UNTIL => Tinebase_DateTime::now()->addDay(3),
                CrewScheduling_Model_Poll::FLD_DEADLINE => Tinebase_DateTime::now()->addDay(3),
            ]));
            $this->fail('expect ' . Tinebase_Exception_AccessDenied::class . ' exception');
        } catch (Tinebase_Exception_AccessDenied) {}


        try {
            CrewScheduling_Controller_Poll::getInstance()->delete([$poll->getId()]);
            $this->fail('expect ' . Tinebase_Exception_AccessDenied::class . ' exception');
        } catch (Tinebase_Exception_AccessDenied) {}

        CrewScheduling_Controller_Poll::getInstance()->get($poll->getId());

        //Tinebase_Core::setUser($this->_originalTestUser);
    }

    /**
     * CrewScheduling update 19.4 repairs the event_ref of poll replies to recur instances
     */
    public function testUpdateRepairsReplyEventRefs(): void
    {
        $createPollEvent = function (CrewScheduling_Model_Poll $poll, int $count): Calendar_Model_Event {
            return Calendar_Controller_Event::getInstance()->create(new Calendar_Model_Event([
                'summary' => 'recurring poll event',
                'dtstart' => $poll->{CrewScheduling_Model_Poll::FLD_FROM}->getClone()->addHour(1),
                'dtend'   => $poll->{CrewScheduling_Model_Poll::FLD_FROM}->getClone()->addHour(2),
                'rrule'   => 'FREQ=DAILY;INTERVAL=1;COUNT=' . $count,
                'container_id' => $this->_getPersonalContainer(Calendar_Model_Event::class)->getId(),
                CrewScheduling_Config::EVENT_ROLES_CONFIGS => $this->_getPollRoleConfigs($poll),
            ]));
        };
        $participantCtrl = CrewScheduling_Controller_PollParticipant::getInstance();
        $createParticipant = fn(CrewScheduling_Model_Poll $poll) => $participantCtrl
            ->create(new CrewScheduling_Model_PollParticipant([
                CrewScheduling_Model_PollParticipant::FLD_POLL => $poll->getId(),
                CrewScheduling_Model_PollParticipant::FLD_CONTACT => $this->_personas['pwulf']->contact_id,
            ]));
        $db = Tinebase_Core::getDb();
        $replyTable = SQL_TABLE_PREFIX . CrewScheduling_Model_PollReply::TABLE_NAME;
        $createReply = function (
            string $participantId,
            string $eventRef,
            string $status,
            string $lastModified
        ) use (
            $db,
            $replyTable
        ): string {
            $replyId = CrewScheduling_Controller_PollReply::getInstance()->create(new CrewScheduling_Model_PollReply([
                CrewScheduling_Model_PollReply::FLD_POLL_PARTICIPANT_ID => $participantId,
                CrewScheduling_Model_PollReply::FLD_EVENT_REF => $eventRef,
                CrewScheduling_Model_PollReply::FLD_STATUS => $status,
            ]))->getId();
            $db->update($replyTable, ['last_modified_time' => $lastModified], $db->quoteInto('id = ?', $replyId));
            return $replyId;
        };

        $uid = 'ut' . Tinebase_Record_Abstract::generateUID(6);
        // until: all instances are within the poll, also when the test runs shortly before midnight
        $poll = static::createPoll(['key' => $uid, 'name' => $uid], [
            CrewScheduling_Model_Poll::FLD_UNTIL => Tinebase_DateTime::now()->addDay(6),
        ]);
        $participant = $createParticipant($poll);
        $baseEvent = $createPollEvent($poll, 6);

        $instances = CrewScheduling_Controller_Poll::getInstance()->getEventsForPoll($poll)
            ->filter(fn(Calendar_Model_Event $event) => (bool)$event->recurid);
        $instances->sort('dtstart');
        $this->assertCount(5, $instances);
        [$instance1, $instance2, $instance3, $instance4, $instance5] = array_values($instances->asArray());
        $createRecurException = function (Calendar_Model_Event $instance, int $moveMinutes) use ($poll) {
            // the base event changes with each recur exception - take the instance of a fresh computation
            $exception = clone CrewScheduling_Controller_Poll::getInstance()->getEventsForPoll($poll)
                ->find('recurid', $instance->recurid);
            $exception->summary = 'recur exception';
            $exception->dtstart = $exception->dtstart->getClone()->addMinute($moveMinutes);
            $exception->dtend = $exception->dtend->getClone()->addMinute($moveMinutes);
            $exception->{CrewScheduling_Config::EVENT_ROLES_CONFIGS} = $this->_getPollRoleConfigs($poll);
            return Calendar_Controller_Event::getInstance()->createRecurException($exception);
        };
        $exception = $createRecurException($instance2, 0);
        // 2025.11: anonymous reply to the computed instance, which became a (moved) recur exception later
        $fakeIdOfException = $instance4->getId();
        $this->assertStringStartsWith('fakeid', $fakeIdOfException);
        $movedException = $createRecurException($instance4, 30);
        $pollEvents = CrewScheduling_Controller_Poll::getInstance()->getEventsForPoll($poll);
        $this->assertNotNull($pollEvents->getById($exception->getId()), 'recur exception must be part of the poll');
        $this->assertNotNull($pollEvents->getById($movedException->getId()), 'moved recur exception is missing');

        $ref = fn(Calendar_Model_Event $event) => $baseEvent->getId() . '/' . $event->recurid;
        [$accepted, $declined, $tentative] = [
            Calendar_Model_Attender::STATUS_ACCEPTED,
            Calendar_Model_Attender::STATUS_DECLINED,
            Calendar_Model_Attender::STATUS_TENTATIVE,
        ];
        $replies = [
            // [stored event_ref, status, last modified]
            'base event'          => [$baseEvent->getId(), $accepted, '2026-01-01 10:00:00'],
            'correct, older'      => [$ref($instance1), $declined, '2026-01-01 10:00:00'],
            'logged in'           => ['null/' . $instance1->recurid, $accepted, '2026-01-02 10:00:00'],
            'exception id'        => [$exception->getId(), $tentative, '2026-01-01 10:00:00'],
            'computed id'         => [$instance3->getId(), $declined, '2026-01-01 10:00:00'],
            'fakeid of exception' => [$fakeIdOfException, $accepted, '2026-01-01 10:00:00'],
            // same time: the reply with the correct ref wins
            'undefined, same time' => ['undefined/' . $instance5->recurid, $accepted, '2026-01-03 10:00:00'],
            'correct, same time'   => [$ref($instance5), $tentative, '2026-01-03 10:00:00'],
            'empty, older'         => ['/' . $instance5->recurid, $declined, '2026-01-02 10:00:00'],
            'unknown instance'     => ['null/unknown-2026-01-01 10:00:00', $accepted, '2026-01-01 10:00:00'],
        ];
        $replyIds = [];
        foreach ($replies as $case => [$eventRef, $status, $lastModified]) {
            $replyIds[$case] = $createReply($participant->getId(), $eventRef, $status, $lastModified);
        }
        $supersededIds = [$replyIds['correct, older'], $replyIds['undefined, same time'], $replyIds['empty, older']];
        $seqBefore = $db->fetchPairs($db->select()->from($replyTable, ['id', 'seq'])
            ->where('id IN (?)', $supersededIds));

        // a poll that can't be repaired (its event has a broken rrule) is skipped, the others are repaired
        $brokenUid = 'ut' . Tinebase_Record_Abstract::generateUID(6);
        $brokenPoll = static::createPoll(['key' => $brokenUid, 'name' => $brokenUid]);
        $brokenEvent = $createPollEvent($brokenPoll, 3);
        $db->update(
            SQL_TABLE_PREFIX . 'cal_events',
            ['rrule' => 'FREQ=DAILY;INTERVAL=1;COUNT=3;BROKEN=1'],
            $db->quoteInto('id = ?', $brokenEvent->getId())
        );
        $brokenReplyId = $createReply($createParticipant($brokenPoll)->getId(), 'null/' . $brokenEvent->uid
            . '-2026-01-01 10:00:00', Calendar_Model_Attender::STATUS_ACCEPTED, '2026-01-01 10:00:00');

        // like setup.php --update
        Tinebase_Core::setUser(Setup_Update_Abstract::getSetupFromConfigOrCreateOnTheFly());
        (new CrewScheduling_Setup_Update_19(Setup_Backend_Factory::factory()))->update004();
        Tinebase_Core::setUser($this->_originalTestUser);

        $result = [];
        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(CrewScheduling_Model_PollReply::class, [
            [
                TMFA::FIELD => CrewScheduling_Model_PollReply::FLD_POLL_PARTICIPANT_ID,
                TMFA::OPERATOR => TMFA::OP_EQUALS,
                TMFA::VALUE => $participant->getId(),
            ],
        ]);
        foreach (CrewScheduling_Controller_PollReply::getInstance()->search($filter) as $reply) {
            $result[$reply->getId()] = [
                $reply->{CrewScheduling_Model_PollReply::FLD_EVENT_REF},
                $reply->{CrewScheduling_Model_PollReply::FLD_STATUS},
            ];
        }
        ksort($result);
        $expected = [
            $replyIds['base event'] => [$baseEvent->getId(), $accepted],
            // the more recent reply of the logged-in user wins, the older one with the correct ref is deleted
            $replyIds['logged in'] => [$ref($instance1), $accepted],
            $replyIds['exception id'] => [$ref($instance2), $tentative],
            $replyIds['computed id'] => [$ref($instance3), $declined],
            $replyIds['fakeid of exception'] => [$ref($instance4), $accepted],
            $replyIds['correct, same time'] => [$ref($instance5), $tentative],
            $replyIds['unknown instance'] => ['null/unknown-2026-01-01 10:00:00', $accepted],
        ];
        ksort($expected);
        $this->assertEquals($expected, $result);

        // soft deleted like by the backend: a client that still has the reply gets a concurrency conflict
        $superseded = $db->fetchAssoc($db->select()->from($replyTable, ['id', 'is_deleted', 'seq'])
            ->where('id IN (?)', $supersededIds));
        foreach ($supersededIds as $id) {
            $this->assertEquals(1, $superseded[$id]['is_deleted'], 'superseded reply must be deleted');
            $this->assertEquals($seqBefore[$id] + 1, $superseded[$id]['seq'], 'seq of the superseded reply');
        }

        $this->assertSame(
            'null/' . $brokenEvent->uid . '-2026-01-01 10:00:00',
            $db->fetchOne($db->select()->from($replyTable, [CrewScheduling_Model_PollReply::FLD_EVENT_REF])
                ->where('id = ?', $brokenReplyId)),
            'the reply of the skipped poll stays as it is'
        );
    }

    protected function _getPollRoleConfigs(CrewScheduling_Model_Poll $poll): Tinebase_Record_RecordSet
    {
        return new Tinebase_Record_RecordSet(CrewScheduling_Model_EventRoleConfig::class, [[
            CrewScheduling_Model_EventRoleConfig::FLD_ROLE => $poll->{CrewScheduling_Model_Poll::FLD_SCHEDULING_ROLE},
            CrewScheduling_Model_EventRoleConfig::FLD_NUM_REQUIRED_ROLE_ATTENDEE => 1,
        ]], _bypassFilters: true);
    }

    /**
     * carried-over replies: a participant's answers to the current poll's events in other polls
     */
    public function testGetSuggestedRepliesForParticipant(): void
    {
        // This test is order-dependent: a prior test (testPollGrants, which sets
        // unitTestForceSkipRollBack(true) and runs ops that expect AccessDenied) can leave
        // state such that the first createPoll below throws inside the create flow, whose
        // catch rolls back the shared transaction and drops the freshly created container
        // (=> FK violation in container_content). Reset to a clean transaction and, if the
        // first createPoll still fails, reset again and retry once so the test does not
        // depend on prior tests' state.
        $resetToCleanTransaction = function (): void {
            Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(false);
            Tinebase_TransactionManager::getInstance()->rollBack();
            $this->_transactionId = Tinebase_TransactionManager::getInstance()->startTransaction(Tinebase_Core::getDb());
            Tinebase_Acl_Roles::getInstance()->resetClassCache();
            Tinebase_Core::setUser($this->_originalTestUser);
        };
        $resetToCleanTransaction();

        $contactId = $this->_personas['pwulf']->contact_id;

        // current poll (poll A) and other polls (poll B, poll C) for the same contact
        try {
            $pollA = static::createPoll([
                CrewScheduling_Model_SchedulingRole::FLD_NAME => 'SuggestA',
                CrewScheduling_Model_SchedulingRole::FLD_KEY => 'sugA',
            ]);
        } catch (\Throwable $e) {
            // the failed create already rolled back its own transaction; start clean and retry once
            $resetToCleanTransaction();
            $pollA = static::createPoll([
                CrewScheduling_Model_SchedulingRole::FLD_NAME => 'SuggestA',
                CrewScheduling_Model_SchedulingRole::FLD_KEY => 'sugA',
            ]);
        }
        $pollB = static::createPoll([
            CrewScheduling_Model_SchedulingRole::FLD_NAME => 'SuggestB',
            CrewScheduling_Model_SchedulingRole::FLD_KEY => 'sugB',
        ]);
        $pollC = static::createPoll([
            CrewScheduling_Model_SchedulingRole::FLD_NAME => 'SuggestC',
            CrewScheduling_Model_SchedulingRole::FLD_KEY => 'sugC',
        ]);

        $participantA = $this->_createPollParticipant($pollA, $contactId);
        $participantB = $this->_createPollParticipant($pollB, $contactId);
        $participantC = $this->_createPollParticipant($pollC, $contactId);

        // an event that is part of the current poll (poll A)
        $event = $this->_createPollEvent($pollA);
        $eventRef = \CrewScheduling_Model_PollReply::getEventRef($event);
        $events = new \Tinebase_Record_RecordSet(\Calendar_Model_Event::class, [$event]);

        $pollController = CrewScheduling_Controller_Poll::getInstance();

        // pwulf answered the event in poll B (another poll) => must be suggested
        Tinebase_Core::setUser($this->_personas['pwulf']);
        $this->_createPollReply($participantB, $eventRef, \Calendar_Model_Attender::STATUS_ACCEPTED);

        $suggested = $pollController->getSuggestedRepliesForParticipant($participantA, $events);
        $this->assertCount(1, $suggested);
        $this->assertArrayHasKey($eventRef, $suggested);
        $this->assertCount(1, $suggested[$eventRef]);
        $this->assertEquals(\Calendar_Model_Attender::STATUS_ACCEPTED, $suggested[$eventRef][0]['status']);
        $this->assertEquals($pollB->getId(), $suggested[$eventRef][0]['pollId']);
        $this->assertEquals('sugB', $suggested[$eventRef][0]['roleKey']);
        $this->assertEquals('SuggestB', $suggested[$eventRef][0]['roleName']);
        $this->assertArrayHasKey('roleColor', $suggested[$eventRef][0]);

        // a reply under a different role in another poll is suggested in addition (one entry per role, most recent first)
        sleep(1);
        $this->_createPollReply($participantC, $eventRef, \Calendar_Model_Attender::STATUS_DECLINED);
        $suggested = $pollController->getSuggestedRepliesForParticipant($participantA, $events);
        $this->assertArrayHasKey($eventRef, $suggested);
        $this->assertCount(2, $suggested[$eventRef], 'one entry per distinct role');
        $this->assertEquals('sugC', $suggested[$eventRef][0]['roleKey'], 'most recently modified role first');
        $this->assertEquals(\Calendar_Model_Attender::STATUS_DECLINED, $suggested[$eventRef][0]['status']);
        $this->assertEquals($pollC->getId(), $suggested[$eventRef][0]['pollId']);
        $this->assertEquals('sugB', $suggested[$eventRef][1]['roleKey']);
        $this->assertEquals(\Calendar_Model_Attender::STATUS_ACCEPTED, $suggested[$eventRef][1]['status']);
        $this->assertEquals($pollB->getId(), $suggested[$eventRef][1]['pollId']);

        // an event already answered in the current poll is still suggested (suggestions persist)
        $this->_createPollReply($participantA, $eventRef, \Calendar_Model_Attender::STATUS_TENTATIVE);
        $suggested = $pollController->getSuggestedRepliesForParticipant($participantA, $events);
        $this->assertArrayHasKey($eventRef, $suggested, 'already answered in the current poll => still suggested');
        $this->assertCount(2, $suggested[$eventRef], 'both carried-over roles are still suggested');

        // a reply for an event that is not part of the current poll is not suggested
        $otherEvent = $this->_createPollEvent($pollA, 2);
        $otherEventRef = \CrewScheduling_Model_PollReply::getEventRef($otherEvent);
        $this->_createPollReply($participantB, $otherEventRef, \Calendar_Model_Attender::STATUS_ACCEPTED);
        $suggested = $pollController->getSuggestedRepliesForParticipant($participantA, new \Tinebase_Record_RecordSet(\Calendar_Model_Event::class, [$event]));
        $this->assertArrayNotHasKey($otherEventRef, $suggested, 'event not in the current poll => not suggested');

        // another user's replies are not suggested.
        // managing poll participants requires managePollGrant, so create them as the admin;
        // only the reply itself is done as the other user.
        Tinebase_Core::setUser($this->_originalTestUser);
        $participantOther = $this->_createPollParticipant($pollB, $this->_personas['sclever']->contact_id);
        Tinebase_Core::setUser($this->_personas['sclever']);
        $this->_createPollReply($participantOther, $otherEventRef, \Calendar_Model_Attender::STATUS_ACCEPTED);
        Tinebase_Core::setUser($this->_originalTestUser);
        $participantFresh = $this->_createPollParticipant($pollA, $this->_personas['jmcblack']->contact_id);
        $suggested = $pollController->getSuggestedRepliesForParticipant($participantFresh, new \Tinebase_Record_RecordSet(\Calendar_Model_Event::class, [$event]));
        $this->assertSame([], $suggested, 'another users replies are not suggested');

        // a "NEEDS-ACTION" reply means the participant has not answered, so it is not offered as a suggestion
        $needsActionEvent = $this->_createPollEvent($pollA, 3);
        $needsActionEventRef = \CrewScheduling_Model_PollReply::getEventRef($needsActionEvent);
        $this->_createPollReply($participantB, $needsActionEventRef, \Calendar_Model_Attender::STATUS_NEEDSACTION);
        $suggested = $pollController->getSuggestedRepliesForParticipant($participantA, new \Tinebase_Record_RecordSet(\Calendar_Model_Event::class, [$needsActionEvent]));
        $this->assertArrayNotHasKey($needsActionEventRef, $suggested, 'a "NEEDS-ACTION" reply is treated as no response and not suggested');
    }

    /**
     * admin mode: a user with manage_poll on the current poll only gets the participant's other polls and
     * carried-over replies from polls they may manage as well
     */
    public function testOtherPollsOfParticipantOnlyFromManagedPolls(): void
    {
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(false);

        $contactId = $this->_personas['pwulf']->contact_id;
        $managedPoll = static::createPoll([
            CrewScheduling_Model_SchedulingRole::FLD_NAME => 'ManagedRole',
            CrewScheduling_Model_SchedulingRole::FLD_KEY => 'mgd',
        ]);
        $unmanagedPoll = static::createPoll([
            CrewScheduling_Model_SchedulingRole::FLD_NAME => 'UnmanagedRole',
            CrewScheduling_Model_SchedulingRole::FLD_KEY => 'umgd',
        ]);
        $managedParticipant = $this->_createPollParticipant($managedPoll, $contactId);
        $unmanagedParticipant = $this->_createPollParticipant($unmanagedPoll, $contactId);

        $event = $this->_createPollEvent($managedPoll);
        $eventRef = \CrewScheduling_Model_PollReply::getEventRef($event);
        $events = new \Tinebase_Record_RecordSet(\Calendar_Model_Event::class, [$event]);

        Tinebase_Core::setUser($this->_personas['pwulf']);
        $this->_createPollReply($unmanagedParticipant, $eventRef, \Calendar_Model_Attender::STATUS_ACCEPTED);

        Tinebase_Core::setUser($this->_originalTestUser);
        static::grantManagePoll($managedPoll, $this->_personas['sclever']);
        Tinebase_Core::setUser($this->_personas['sclever']);

        $pollController = CrewScheduling_Controller_Poll::getInstance();
        $this->assertTrue($pollController->checkGrant($managedPoll, CrewScheduling_Model_SchedulingRoleGrants::MANAGE_POLL, false));
        $this->assertFalse($pollController->checkGrant($unmanagedPoll, CrewScheduling_Model_SchedulingRoleGrants::MANAGE_POLL, false));

        $activePollIds = array_column($pollController->getActivePollsForParticipant($managedParticipant), 'id');
        $this->assertEqualsCanonicalizing([$managedPoll->getId(), $unmanagedPoll->getId()], $activePollIds);
        $activePollIds = array_column($pollController->getActivePollsForParticipant($managedParticipant, true), 'id');
        $this->assertEquals([$managedPoll->getId()], $activePollIds, 'only polls the user may manage');

        $this->assertArrayHasKey($eventRef, $pollController->getSuggestedRepliesForParticipant($managedParticipant, $events));
        $this->assertSame([], $pollController->getSuggestedRepliesForParticipant($managedParticipant, $events, true),
            'no replies from polls the user may not manage');
    }

    public static function grantManagePoll(CrewScheduling_Model_Poll $poll, Tinebase_Model_FullUser $account): void
    {
        $role = CrewScheduling_Controller_SchedulingRole::getInstance()->get($poll->getIdFromProperty(CrewScheduling_Model_Poll::FLD_SCHEDULING_ROLE));
        $grants = Tinebase_Container::getInstance()->getGrantsOfContainer($role->container_id, true);
        $grants->addRecord(new CrewScheduling_Model_SchedulingRoleGrants([
            'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            'account_id' => $account->getId(),
            CrewScheduling_Model_SchedulingRoleGrants::MANAGE_POLL => true,
        ]));
        Tinebase_Container::getInstance()->setGrants($role->container_id, $grants, true);
        Tinebase_Container::getInstance()->resetClassCache();
    }

    protected function _createPollParticipant(CrewScheduling_Model_Poll $poll, $contactId): CrewScheduling_Model_PollParticipant
    {
        return \CrewScheduling_Controller_PollParticipant::getInstance()->create(new \CrewScheduling_Model_PollParticipant([
            \CrewScheduling_Model_PollParticipant::FLD_POLL => $poll->getId(),
            \CrewScheduling_Model_PollParticipant::FLD_CONTACT => $contactId,
        ]));
    }

    protected function _createPollEvent(CrewScheduling_Model_Poll $poll, int $hourOffset = 1): Calendar_Model_Event
    {
        return \Calendar_Controller_Event::getInstance()->create(new \Calendar_Model_Event([
            'summary' => 'suggested reply event',
            'dtstart' => $poll->{CrewScheduling_Model_Poll::FLD_FROM}->getClone()->addHour($hourOffset),
            'dtend'   => $poll->{CrewScheduling_Model_Poll::FLD_FROM}->getClone()->addHour($hourOffset + 1),
            'container_id' => $this->_getPersonalContainer(\Calendar_Model_Event::class)->getId(),
            \CrewScheduling_Config::EVENT_ROLES_CONFIGS => new \Tinebase_Record_RecordSet(\CrewScheduling_Model_EventRoleConfig::class, [[
                \CrewScheduling_Model_EventRoleConfig::FLD_ROLE => $poll->{CrewScheduling_Model_Poll::FLD_SCHEDULING_ROLE},
                \CrewScheduling_Model_EventRoleConfig::FLD_NUM_REQUIRED_ROLE_ATTENDEE => 1,
            ]], _bypassFilters: true)
        ]));
    }

    protected function _createPollReply(CrewScheduling_Model_PollParticipant $participant, $eventRef, $status): CrewScheduling_Model_PollReply
    {
        return \CrewScheduling_Controller_PollReply::getInstance()->create(new \CrewScheduling_Model_PollReply([
            \CrewScheduling_Model_PollReply::FLD_POLL_PARTICIPANT_ID => $participant->getId(),
            \CrewScheduling_Model_PollReply::FLD_EVENT_REF => $eventRef,
            \CrewScheduling_Model_PollReply::FLD_STATUS => $status,
        ], true));
    }
}
