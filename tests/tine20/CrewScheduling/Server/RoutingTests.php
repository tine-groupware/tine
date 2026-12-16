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

        // as different user (not the participant)
        Tinebase_Core::setUser($this->_personas['sclever']);
        $response = $this->sendRequest('/CrewScheduling/Poll/' . $poll->getId() . '/' . $participantId, 'POST', $body);
        $this->assertEquals(403, $response->getStatusCode());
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
