<?php
/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     CrewScheduling
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Jan Evers <j.evers@metaways.de>
 *
 */

/**
 * Test class for CrewScheduling
 */
class CrewScheduling_Server_RoutingTests extends CrewScheduling_TestCase
{
    /**
     * the cleanup of the session is registered (once per test, see _restoreSessionAfterTest())
     */
    protected bool $_sessionRestoreAdded = false;

    public function setUp(): void
    {
        if (! Tinebase_Application::getInstance()->isInstalled('CrewScheduling')) {
            self::markTestSkipped('Tests need CrewScheduling app');
        }
        parent::setUp();
    }

    public function testPublicGetPoll()
    {
        $response = $this->sendRequest('/CrewScheduling/Poll/notreal');
        $this->assertEquals(404, $response->getStatusCode());

        $poll = CrewScheduling_ControllerTest::createPoll();
        $participant = \CrewScheduling_Controller_PollParticipant::getInstance()->create(
            new \CrewScheduling_Model_PollParticipant([
                \CrewScheduling_Model_PollParticipant::FLD_CONTACT => $this->_personas['pwulf']->contact_id,
                \CrewScheduling_Model_PollParticipant::FLD_POLL => $poll->getId(),
            ])
        );
        $poll->{CrewScheduling_Model_Poll::FLD_PARTICIPANTS}->addRecord($participant);

        $participants = $poll->{CrewScheduling_Model_Poll::FLD_PARTICIPANTS};
        $this->assertNotNull($participants->getFirstRecord(), 'Poll must have participants');
        $participantId = $participants->getFirstRecord()->getId();

        $response = $this->sendRequest('/CrewScheduling/Poll/' . $poll->getId());
        $this->assertEquals(200, $response->getStatusCode());

        $response = $this->sendRequest('/CrewScheduling/Poll/' . $poll->getId() . '/' . $participantId);
        $this->assertEquals(200, $response->getStatusCode());

        // as user
        Tinebase_core::setUser($this->_personas['pwulf']);

        $response = $this->sendRequest('/CrewScheduling/Poll/' . $poll->getId());
        $this->assertEquals(303, $response->getStatusCode());

        $response = $this->sendRequest('/CrewScheduling/Poll/' . $poll->getId() . '/' . $participantId);
        $this->assertEquals(200, $response->getStatusCode());

        // logged out
        Tinebase_Core::unsetUser();

        $response = $this->sendRequest('/CrewScheduling/Poll/' . $poll->getId() . '/' . $participantId);
        $this->assertEquals(200, $response->getStatusCode());

        // the poll client page itself (no broadcasthub config without a user)
        $response = $this->sendRequest('/CrewScheduling/view/Poll/' . $poll->getId() . '/' . $participantId);
        $this->assertEquals(200, $response->getStatusCode());

        unset(Tinebase_Session::getSessionNamespace()->login);
        $response = $this->sendRequest('/CrewScheduling/Poll/' . $poll->getId());
        $this->assertEquals(403, $response->getStatusCode());
        // the client redirects to the login -> after login the user must get back to the poll
        $this->assertSame([
            'method' => 'GET',
            'url' => Tinebase_Core::getUrl() . '/CrewScheduling/view/Poll/' . $poll->getId(),
        ], Tinebase_Session::getSessionNamespace()->login['afterLoginRedirect'] ?? null);
    }

    /**
     * a logged-in participant without the read grant of the event calendar must get the same events (and event refs
     * of the recur instances) as an anonymous user - otherwise the replies don't match the events
     */
    public function testPublicGetPollEventsOfUnreadableCalendarLoggedInAndOut()
    {
        $uid = 'ut' . Tinebase_Record_Abstract::generateUID(6);
        $poll = CrewScheduling_ControllerTest::createPoll(['key' => $uid, 'name' => $uid]);
        $participant = \CrewScheduling_Controller_PollParticipant::getInstance()->create(
            new \CrewScheduling_Model_PollParticipant([
                \CrewScheduling_Model_PollParticipant::FLD_CONTACT => $this->_personas['pwulf']->contact_id,
                \CrewScheduling_Model_PollParticipant::FLD_POLL => $poll->getId(),
            ])
        );

        // personal calendar of the test user: pwulf has no read grant
        $baseEvent = \Calendar_Controller_Event::getInstance()->create(new \Calendar_Model_Event([
            'summary' => 'recurring poll event',
            'dtstart' => $poll->{CrewScheduling_Model_Poll::FLD_FROM}->getClone()->addHour(1),
            'dtend'   => $poll->{CrewScheduling_Model_Poll::FLD_FROM}->getClone()->addHour(2),
            'rrule'   => 'FREQ=DAILY;INTERVAL=1;COUNT=3',
            'container_id' => $this->_getPersonalContainer(\Calendar_Model_Event::class)->getId(),
            \CrewScheduling_Config::EVENT_ROLES_CONFIGS => new \Tinebase_Record_RecordSet(\CrewScheduling_Model_EventRoleConfig::class, [[
                \CrewScheduling_Model_EventRoleConfig::FLD_ROLE => $poll->{CrewScheduling_Model_Poll::FLD_SCHEDULING_ROLE},
                \CrewScheduling_Model_EventRoleConfig::FLD_NUM_REQUIRED_ROLE_ATTENDEE => 1,
            ]], _bypassFilters: true)
        ]));

        $getEvents = function () use ($poll, $participant): array {
            $response = $this->sendRequest('/CrewScheduling/Poll/' . $poll->getId() . '/' . $participant->getId());
            $this->assertEquals(200, $response->getStatusCode(), (string)$response->getBody());
            $events = [];
            // same as PollReply.getEventRef() of the client
            foreach (json_decode((string)$response->getBody(), true)['events'] as $event) {
                $ref = $event['recurid'] ? $event['base_event_id'] . '/' . $event['recurid'] : $event['id'];
                $events[$ref] = $event['summary'];
            }
            ksort($events);
            return $events;
        };

        Tinebase_Core::setUser($this->_personas['pwulf']);
        $loggedIn = $getEvents();

        Tinebase_Core::unsetUser();
        $loggedOut = $getEvents();

        $this->assertCount(3, $loggedOut, 'base event and two recur instances expected');
        foreach ($loggedOut as $ref => $summary) {
            $this->assertStringStartsWith($baseEvent->getId(), $ref);
            $this->assertEquals('recurring poll event', $summary);
        }
        $this->assertSame($loggedOut, $loggedIn, 'logged-in user must get the same event refs and summaries');
    }

    public function testPublicGetActivePolls()
    {
        // unknown participant
        $response = $this->sendRequest('/CrewScheduling/Poll/active/notreal');
        $this->assertEquals(404, $response->getStatusCode());

        // create polls as the default test user (holds manage_scheduling_roles, required to create the scheduling role)
        $externalContact = \Addressbook_Controller_Contact::getInstance()->create(new \Addressbook_Model_Contact([
            'n_fn' => 'External Active',
            'email' => 'external.active@unitest.external.tld',
        ], true));

        // each poll needs its own scheduling role; the role is a container named after its name, so names/keys must be unique
        $poll1 = CrewScheduling_ControllerTest::createPoll(schedulingRoleData: [
            \CrewScheduling_Model_SchedulingRole::FLD_NAME => 'ActivePollsTest 1',
            \CrewScheduling_Model_SchedulingRole::FLD_KEY => 'apt1',
        ], pollData: [
            \CrewScheduling_Model_Poll::FLD_DESCRIPTION => 'Poll 1',
        ]);
        $poll2 = CrewScheduling_ControllerTest::createPoll(schedulingRoleData: [
            \CrewScheduling_Model_SchedulingRole::FLD_NAME => 'ActivePollsTest 2',
            \CrewScheduling_Model_SchedulingRole::FLD_KEY => 'apt2',
        ], pollData: [
            \CrewScheduling_Model_Poll::FLD_DESCRIPTION => 'Poll 2',
            \CrewScheduling_Model_Poll::FLD_DEADLINE => \Tinebase_DateTime::now()->addDay(5),
        ]);
        $pollClosed = CrewScheduling_ControllerTest::createPoll(schedulingRoleData: [
            \CrewScheduling_Model_SchedulingRole::FLD_NAME => 'ActivePollsTest 3',
            \CrewScheduling_Model_SchedulingRole::FLD_KEY => 'apt3',
        ], pollData: [
            \CrewScheduling_Model_Poll::FLD_IS_CLOSED => true,
        ]);
        $pollExpired = CrewScheduling_ControllerTest::createPoll(schedulingRoleData: [
            \CrewScheduling_Model_SchedulingRole::FLD_NAME => 'ActivePollsTest 4',
            \CrewScheduling_Model_SchedulingRole::FLD_KEY => 'apt4',
        ], pollData: [
            \CrewScheduling_Model_Poll::FLD_DEADLINE => \Tinebase_DateTime::now()->subDay(1),
        ]);
        $pollOtherUser = CrewScheduling_ControllerTest::createPoll(schedulingRoleData: [
            \CrewScheduling_Model_SchedulingRole::FLD_NAME => 'ActivePollsTest 5',
            \CrewScheduling_Model_SchedulingRole::FLD_KEY => 'apt5',
        ], pollData: [
            \CrewScheduling_Model_Poll::FLD_DESCRIPTION => 'Poll other user',
        ]);

        $participants = [];
        foreach ([$poll1, $poll2, $pollClosed, $pollExpired] as $poll) {
            $participants[$poll->getId()] = \CrewScheduling_Controller_PollParticipant::getInstance()->create(new \CrewScheduling_Model_PollParticipant([
                \CrewScheduling_Model_PollParticipant::FLD_POLL => $poll->getId(),
                \CrewScheduling_Model_PollParticipant::FLD_CONTACT => $this->_personas['pwulf']->contact_id,
            ]));
        }
        $participantExternal = \CrewScheduling_Controller_PollParticipant::getInstance()->create(new \CrewScheduling_Model_PollParticipant([
            \CrewScheduling_Model_PollParticipant::FLD_POLL => $poll1->getId(),
            \CrewScheduling_Model_PollParticipant::FLD_CONTACT => $externalContact->getId(),
        ]));
        \CrewScheduling_Controller_PollParticipant::getInstance()->create(new \CrewScheduling_Model_PollParticipant([
            \CrewScheduling_Model_PollParticipant::FLD_POLL => $pollOtherUser->getId(),
            \CrewScheduling_Model_PollParticipant::FLD_CONTACT => $this->_personas['sclever']->contact_id,
        ]));

        // as pwulf: only active polls, sorted by deadline, with per-poll participant ids
        Tinebase_Core::setUser($this->_personas['pwulf']);
        $response = $this->sendRequest('/CrewScheduling/Poll/active/' . $participants[$poll1->getId()]->getId());
        $this->assertEquals(200, $response->getStatusCode());
        $data = json_decode($response->getBody(), true);
        $this->assertCount(2, $data['polls']);
        $this->assertEquals($poll1->getId(), $data['polls'][0]['id']);
        $this->assertEquals($poll2->getId(), $data['polls'][1]['id']);
        foreach ($data['polls'] as $entry) {
            $this->assertEquals($participants[$entry['id']]->getId(), $entry['participantId']);
            $this->assertArrayHasKey('description', $entry);
            $this->assertArrayHasKey('from', $entry);
            $this->assertArrayHasKey('until', $entry);
            $this->assertArrayHasKey('deadline', $entry);
        }
        $this->assertEquals('Poll 1', $data['polls'][0]['description']);

        // as a logged-in user that is neither the participant nor the poll creator (no MANAGE_POLL) => 403
        $creatorId = $poll1->getIdFromProperty('created_by');
        $intruder = null;
        foreach ($this->_personas as $persona) {
            if ($persona->getId() !== $this->_personas['pwulf']->getId() && $persona->getId() !== $creatorId) {
                $intruder = $persona;
                break;
            }
        }
        $this->assertNotNull($intruder, 'need a persona that is neither the participant nor the poll creator');
        Tinebase_Core::setUser($intruder);
        $response = $this->sendRequest('/CrewScheduling/Poll/active/' . $participants[$poll1->getId()]->getId());
        $this->assertEquals(403, $response->getStatusCode());

        // logged out with user participant (anonymous fallback, like publicGetPoll) => 200 with the same active polls
        Tinebase_Core::unsetUser();
        $response = $this->sendRequest('/CrewScheduling/Poll/active/' . $participants[$poll1->getId()]->getId());
        $this->assertEquals(200, $response->getStatusCode());
        $data = json_decode($response->getBody(), true);
        $this->assertCount(2, $data['polls']);
        $this->assertEquals($poll1->getId(), $data['polls'][0]['id']);
        $this->assertEquals($poll2->getId(), $data['polls'][1]['id']);

        // logged out with external participant
        $response = $this->sendRequest('/CrewScheduling/Poll/active/' . $participantExternal->getId());
        $this->assertEquals(200, $response->getStatusCode());
        $data = json_decode($response->getBody(), true);
        $this->assertCount(1, $data['polls']);
        $this->assertEquals($poll1->getId(), $data['polls'][0]['id']);
        $this->assertEquals($participantExternal->getId(), $data['polls'][0]['participantId']);

        // admin mode: a manager with manage_poll on poll 1 only does not see the participant's poll 2 (other role)
        Tinebase_Core::setUser($this->_originalTestUser);
        CrewScheduling_ControllerTest::grantManagePoll($poll1, $intruder);
        Tinebase_Core::setUser($intruder);
        $response = $this->sendRequest('/CrewScheduling/Poll/active/' . $participants[$poll1->getId()]->getId());
        $this->assertEquals(200, $response->getStatusCode());
        $data = json_decode($response->getBody(), true);
        $this->assertEquals([$poll1->getId()], array_column($data['polls'], 'id'));
    }

    public function testPublicPostPoll()
    {
        [$poll, $participantId, $event, $body] = $this->_createPollForPost();

        Tinebase_core::setUser($this->_personas['pwulf']);

        $response = $this->sendRequest('/CrewScheduling/Poll/' . $poll->getId() . '/' . $participantId, 'POST', $body);
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertTrue(json_decode($response->getBody(), true)['success']);

        // verify reply was created
        $replies = \CrewScheduling_Controller_PollReply::getInstance()->search(\Tinebase_Model_Filter_FilterGroup::getFilterForModel(\CrewScheduling_Model_PollReply::class, [
            ['field' => 'poll_participant_id', 'operator' => 'equals', 'value' => $participantId],
            ['field' => 'event_ref', 'operator' => 'equals', 'value' => \CrewScheduling_Model_PollReply::getEventRef($event)],
        ]));
        $this->assertCount(1, $replies);
        $this->assertEquals(\Calendar_Model_Attender::STATUS_ACCEPTED, $replies->getFirstRecord()->status);
        $replyId = $replies->getFirstRecord()->getId();

        // as different user (not the participant, no manage_poll)
        Tinebase_Core::setUser($this->_personas['sclever']);
        $response = $this->sendRequest('/CrewScheduling/Poll/' . $poll->getId() . '/' . $participantId, 'POST', $body);
        $this->assertEquals(403, $response->getStatusCode());

        // as different user WITH manage_poll grant (admin mode, like publicGetPoll) => allowed to modify the participant's reply
        // switch back to the poll creator (default test user, holds manage_scheduling_roles) so the role's grants are loaded
        Tinebase_Core::setUser(Tinebase_User::getInstance()->getFullUserById($poll->getIdFromProperty('created_by')));
        $schedulingRole = \CrewScheduling_Controller_SchedulingRole::getInstance()->get($poll->getIdFromProperty(\CrewScheduling_Model_Poll::FLD_SCHEDULING_ROLE));
        $this->assertInstanceOf(\Tinebase_Record_RecordSet::class, $schedulingRole->grants);
        $schedulingRole->grants->addRecord(new \CrewScheduling_Model_SchedulingRoleGrants([
            'account_id' => $this->_personas['jmcblack']->getId(),
            'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            \CrewScheduling_Model_SchedulingRoleGrants::MANAGE_POLL => true,
        ]));
        \CrewScheduling_Controller_SchedulingRole::getInstance()->update($schedulingRole);

        Tinebase_Core::setUser($this->_personas['jmcblack']);
        // include the existing reply id so this is an update (like the frontend when modifying an existing response),
        // avoiding the unique constraint on (poll_participant_id, event_ref)
        $adminBody = $body + ['id' => $replyId];
        $response = $this->sendRequest('/CrewScheduling/Poll/' . $poll->getId() . '/' . $participantId, 'POST', $adminBody);
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertTrue(json_decode($response->getBody(), true)['success']);
    }

    /**
     * posting a response for the same (participant, event) without an id (like using a carried-over
     * suggestion after already answering) must update the existing reply, not violate the unique constraint
     */
    public function testPublicPostPollUpsertWithoutId()
    {
        [$poll, $participantId, $event] = $this->_createPollForPost();
        $eventRef = \CrewScheduling_Model_PollReply::getEventRef($event);

        Tinebase_Core::setUser($this->_personas['pwulf']);

        // first response: creates the reply
        $response = $this->sendRequest('/CrewScheduling/Poll/' . $poll->getId() . '/' . $participantId, 'POST', [
            \CrewScheduling_Model_PollReply::FLD_POLL_PARTICIPANT_ID => $participantId,
            \CrewScheduling_Model_PollReply::FLD_EVENT_REF => $eventRef,
            \CrewScheduling_Model_PollReply::FLD_STATUS => \Calendar_Model_Attender::STATUS_ACCEPTED,
        ]);
        $this->assertEquals(200, $response->getStatusCode());

        // second response for the same (participant, event) WITHOUT an id => must update, not duplicate
        $response = $this->sendRequest('/CrewScheduling/Poll/' . $poll->getId() . '/' . $participantId, 'POST', [
            \CrewScheduling_Model_PollReply::FLD_POLL_PARTICIPANT_ID => $participantId,
            \CrewScheduling_Model_PollReply::FLD_EVENT_REF => $eventRef,
            \CrewScheduling_Model_PollReply::FLD_STATUS => \Calendar_Model_Attender::STATUS_DECLINED,
        ]);
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertTrue(json_decode($response->getBody(), true)['success']);

        $replies = \CrewScheduling_Controller_PollReply::getInstance()->search(\Tinebase_Model_Filter_FilterGroup::getFilterForModel(\CrewScheduling_Model_PollReply::class, [
            ['field' => 'poll_participant_id', 'operator' => 'equals', 'value' => $participantId],
            ['field' => 'event_ref', 'operator' => 'equals', 'value' => $eventRef],
        ]));
        $this->assertCount(1, $replies, 'no duplicate reply for the same participant + event');
        $this->assertEquals(\Calendar_Model_Attender::STATUS_DECLINED, $replies->getFirstRecord()->status);
    }

    /**
     * posting a response for a (participant, event) whose stored reply was modified after creation
     * (e.g. the participant changed their answer in another tab) must not raise a spurious
     * concurrency conflict: the poll status is last-write-wins
     */
    public function testPublicPostPollUpsertConcurrentEdit()
    {
        [$poll, $participantId, $event] = $this->_createPollForPost();
        $eventRef = \CrewScheduling_Model_PollReply::getEventRef($event);

        Tinebase_Core::setUser($this->_personas['pwulf']);

        // first response: creates the reply
        $response = $this->sendRequest('/CrewScheduling/Poll/' . $poll->getId() . '/' . $participantId, 'POST', [
            \CrewScheduling_Model_PollReply::FLD_POLL_PARTICIPANT_ID => $participantId,
            \CrewScheduling_Model_PollReply::FLD_EVENT_REF => $eventRef,
            \CrewScheduling_Model_PollReply::FLD_STATUS => \Calendar_Model_Attender::STATUS_ACCEPTED,
        ]);
        $this->assertEquals(200, $response->getStatusCode());

        // simulate a concurrent edit (e.g. the participant changed their answer in another tab) so the
        // stored reply's last_modified_time is newer than its creation_time
        sleep(1);
        $reply = \CrewScheduling_Controller_PollReply::getInstance()->search(\Tinebase_Model_Filter_FilterGroup::getFilterForModel(\CrewScheduling_Model_PollReply::class, [
            ['field' => 'poll_participant_id', 'operator' => 'equals', 'value' => $participantId],
            ['field' => 'event_ref', 'operator' => 'equals', 'value' => $eventRef],
        ]))->getFirstRecord();
        $reply->{\CrewScheduling_Model_PollReply::FLD_STATUS} = \Calendar_Model_Attender::STATUS_TENTATIVE;
        \CrewScheduling_Controller_PollReply::getInstance()->update($reply);

        // second response for the same (participant, event) WITHOUT an id and WITHOUT a fresh
        // last_modified_time => must update the (already modified) reply, not raise a concurrency conflict
        $response = $this->sendRequest('/CrewScheduling/Poll/' . $poll->getId() . '/' . $participantId, 'POST', [
            \CrewScheduling_Model_PollReply::FLD_POLL_PARTICIPANT_ID => $participantId,
            \CrewScheduling_Model_PollReply::FLD_EVENT_REF => $eventRef,
            \CrewScheduling_Model_PollReply::FLD_STATUS => \Calendar_Model_Attender::STATUS_DECLINED,
        ]);
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertTrue(json_decode($response->getBody(), true)['success']);

        $replies = \CrewScheduling_Controller_PollReply::getInstance()->search(\Tinebase_Model_Filter_FilterGroup::getFilterForModel(\CrewScheduling_Model_PollReply::class, [
            ['field' => 'poll_participant_id', 'operator' => 'equals', 'value' => $participantId],
            ['field' => 'event_ref', 'operator' => 'equals', 'value' => $eventRef],
        ]));
        $this->assertCount(1, $replies, 'no duplicate reply for the same participant + event');
        $this->assertEquals(\Calendar_Model_Attender::STATUS_DECLINED, $replies->getFirstRecord()->status);
    }

    public function testPublicPostPollDeadline()
    {
        $today = Tinebase_DateTime::now()->setTimezone(Tinebase_Core::getUserTimezone())->setTime(0, 0);

        $cases = [
            'deadline day' => [[CrewScheduling_Model_Poll::FLD_DEADLINE => $today->getClone()], 200],
            'after deadline' => [[CrewScheduling_Model_Poll::FLD_DEADLINE => $today->getClone()->subDay(1)], 403],
            'closed manually' => [[
                CrewScheduling_Model_Poll::FLD_DEADLINE => $today->getClone()->addDay(3),
                CrewScheduling_Model_Poll::FLD_IS_CLOSED => true,
            ], 403],
        ];
        foreach ($cases as $case => [$pollData, $expectedStatus]) {
            Tinebase_Core::setUser($this->_originalTestUser);
            [$poll, $participantId, , $body] = $this->_createPollForPost($pollData);

            Tinebase_core::setUser($this->_personas['pwulf']);
            $url = '/CrewScheduling/Poll/' . $poll->getId() . '/' . $participantId;
            $response = $this->sendRequest($url, 'POST', $body);
            $this->assertEquals($expectedStatus, $response->getStatusCode(), $case);
        }
    }

    public function testPollIsClosed()
    {
        $tz = Tinebase_Core::getUserTimezone();
        $now = new Tinebase_DateTime('2026-12-05 22:30:00', $tz);
        $poll = new CrewScheduling_Model_Poll([], true);

        $poll->{CrewScheduling_Model_Poll::FLD_DEADLINE} = new Tinebase_DateTime('2026-12-06 00:00:00');
        $this->assertFalse($poll->isClosed($now), 'day before deadline');
        $poll->{CrewScheduling_Model_Poll::FLD_DEADLINE} = new Tinebase_DateTime('2026-12-05 00:00:00');
        $this->assertFalse($poll->isClosed($now), 'deadline day');
        $poll->{CrewScheduling_Model_Poll::FLD_DEADLINE} = new Tinebase_DateTime('2026-12-04 00:00:00');
        $this->assertTrue($poll->isClosed($now), 'day after deadline');

        $poll->{CrewScheduling_Model_Poll::FLD_DEADLINE} = new Tinebase_DateTime('2026-12-06 00:00:00');
        $poll->{CrewScheduling_Model_Poll::FLD_IS_CLOSED} = true;
        $this->assertTrue($poll->isClosed($now), 'closed manually');
    }

    protected function _createPollForPost(array $pollData = []): array
    {
        $uid = 'ut' . Tinebase_Record_Abstract::generateUID(6);
        $poll = CrewScheduling_ControllerTest::createPoll(['key' => $uid, 'name' => $uid], $pollData);
        $participant = \CrewScheduling_Controller_PollParticipant::getInstance()->create(
            new \CrewScheduling_Model_PollParticipant([
                \CrewScheduling_Model_PollParticipant::FLD_CONTACT => $this->_personas['pwulf']->contact_id,
                \CrewScheduling_Model_PollParticipant::FLD_POLL => $poll->getId(),
            ])
        );
        $poll->{CrewScheduling_Model_Poll::FLD_PARTICIPANTS}->addRecord($participant);
        $participantId = $participant->getId();

        $event = \Calendar_Controller_Event::getInstance()->create(new \Calendar_Model_Event([
            'summary' => 'test event',
            'dtstart' => $poll->{CrewScheduling_Model_Poll::FLD_FROM}->getClone()->addHour(1),
            'dtend'   => $poll->{CrewScheduling_Model_Poll::FLD_FROM}->getClone()->addHour(2),
            'container_id' => $this->_getPersonalContainer(\Calendar_Model_Event::class)->getId(),
            \CrewScheduling_Config::EVENT_ROLES_CONFIGS => new \Tinebase_Record_RecordSet(\CrewScheduling_Model_EventRoleConfig::class, [[
                \CrewScheduling_Model_EventRoleConfig::FLD_ROLE => $poll->{CrewScheduling_Model_Poll::FLD_SCHEDULING_ROLE},
                \CrewScheduling_Model_EventRoleConfig::FLD_NUM_REQUIRED_ROLE_ATTENDEE => 1,
            ]], _bypassFilters: true)
        ]));

        $body = [
            \CrewScheduling_Model_PollReply::FLD_POLL_PARTICIPANT_ID => $participantId,
            \CrewScheduling_Model_PollReply::FLD_EVENT_REF => \CrewScheduling_Model_PollReply::getEventRef($event),
            \CrewScheduling_Model_PollReply::FLD_STATUS => \Calendar_Model_Attender::STATUS_ACCEPTED,
        ];

        return [$poll, $participantId, $event, $body];
    }

    /**
     * the user that sendRequest() puts into the session must not stay there after the test: every request takes its
     * user from the session (Tinebase_Core::startCoreSession()), so all later requests of the test run would run as
     * that persona - e.g. DFCom_HTTPAPIv1Test then misses the rights of the test user ("add_divisions right required")
     */
    protected function _restoreSessionAfterTest(Zend_Session_Namespace $session): void
    {
        if ($this->_sessionRestoreAdded) {
            return;
        }
        $this->_sessionRestoreAdded = true;

        $oldValues = [];
        foreach (['currentAccount', 'timezone'] as $key) {
            $oldValues[$key] = isset($session->{$key}) ? $session->{$key} : null;
        }
        $this->_addCleanup(function () use ($session, $oldValues) {
            foreach ($oldValues as $key => $value) {
                if (null === $value) {
                    unset($session->{$key});
                } else {
                    $session->{$key} = $value;
                }
            }
        });
    }

    protected function sendRequest($url, $method = 'GET', $body = null)
    {
        // sync registry user to session so Tinebase_Server_Expressive::handle -> startCoreSession doesn't overwrite it
        try {
            $session = \Tinebase_Session::getSessionNamespace();
            $this->_restoreSessionAfterTest($session);
            $user = Tinebase_Core::getUser();
            if ($user instanceof \Tinebase_Model_FullUser) {
                $session->currentAccount = $user;
            } else {
                unset($session->currentAccount);
            }
            unset($session->timezone);
        } catch (\Zend_Session_Exception $e) {
            // session might not be started yet, that's fine
        }

        $emitter = new Tinebase_Server_UnittestEmitter();
        $server = new Tinebase_Server_Expressive($emitter);
        $tRequest = Tinebase_Http_Request::fromString(
            $method . ' ' . $url . ' HTTP/1.1' . "\r\n"
            . 'Host: localhost' . "\r\n"
            . 'User-Agent: Tine 2.0 UNITTEST' . "\r\n"
            . 'Accept: */*' . "\r\n"
            . "\r\n"
        );
        if ($body !== null) {
            $contentString = json_encode($body, JSON_THROW_ON_ERROR);
            $tRequest->getHeaders()->addHeaderLine('Content-Length', strlen($contentString));
            $tRequest->setContent($contentString);
        }
        $request = \Laminas\Psr7Bridge\Psr7ServerRequest::fromZend($tRequest);

        /** @var \Symfony\Component\DependencyInjection\Container $container */
        $container = Tinebase_Core::getPreCompiledContainer();
        $container->set(\Psr\Http\Message\RequestInterface::class, $request);
        Tinebase_Core::setContainer($container);

        $server->handle($tRequest);
        $emitter->response->getBody()->rewind();

        return $emitter->response;
    }
}
