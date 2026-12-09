<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     CrewScheduling
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Jan Evers <j.evers@metaways.de>
 */

/**
 * Test class for CrewScheduling_Setup_DemoData
 *
 * NOTE: the demo data depends on the day it is created (rolling window, availability of the crew per day). The test
 *       only asserts what holds on every day, e.g. not whether an event got its full crew.
 */
class CrewScheduling_Setup_DemoDataTest extends TestCase
{
    public function tearDown(): void
    {
        parent::tearDown();
        // the demo data enables the site feature and sets the site filter: the rollback resets the db, the config
        // cache would keep them for the following tests
        Tinebase_Config::getInstance()->clearCache();
    }

    public function testCreateDemoData(): void
    {
        $this->_createAndAssertDemoData();
    }

    /**
     * event type names are unique: a name another app has taken already gets the name of the venue appended
     */
    public function testEventTypeNameTaken(): void
    {
        $demoData = new class extends CrewScheduling_Setup_DemoData {
            public function getFreeEventTypeName(string $name): string
            {
                return $this->_getFreeEventTypeName($name);
            }
        };
        $name = 'Concert ' . Tinebase_Record_Abstract::generateUID(8);
        $this->assertSame($name, $demoData->getFreeEventTypeName($name));

        Calendar_Controller_EventType::getInstance()->create(new Calendar_Model_EventType([
            'short_name' => 'CON',
            'name' => $name,
            'color' => '#808000',
        ]));
        $this->assertSame($name . ' (Kulturhalle)', $demoData->getFreeEventTypeName($name));
    }

    /**
     * creates the demo data as if it was created at $now (default: now) and asserts it
     */
    protected function _createAndAssertDemoData(?Tinebase_DateTime $now = null): void
    {
        $this->assertFalse(CrewScheduling_Setup_DemoData::hasBeenRun(), 'needs an installation without demo data');
        // other apps may bring scheduling roles of their own
        $numRolesBefore = CrewScheduling_Controller_SchedulingRole::getInstance()->getAll()->count();

        $demoData = new class ($now) extends CrewScheduling_Setup_DemoData {
            public function __construct(private ?Tinebase_DateTime $fixedNow)
            {
                parent::__construct();
            }

            protected function _getNow(): Tinebase_DateTime
            {
                return $this->fixedNow ? $this->fixedNow->getClone() : parent::_getNow();
            }

            public function getNow(): Tinebase_DateTime
            {
                return $this->_now->getClone();
            }

            public function getOpenPeriodStart(): Tinebase_DateTime
            {
                return $this->_openPeriodStart->getClone();
            }
        };

        ob_start();
        try {
            $result = $demoData->createDemoData(['locale' => 'en']);
        } finally {
            ob_end_clean();
        }
        $this->assertTrue($result);
        $this->assertTrue(CrewScheduling_Setup_DemoData::hasBeenRun());

        $roles = CrewScheduling_Controller_SchedulingRole::getInstance()->getAll();
        $this->assertSame($numRolesBefore + 7, $roles->count());
        $this->assertNotNull($roles->find(CrewScheduling_Model_SchedulingRole::FLD_NAME, 'Shift Lead'));

        $events = $this->_getEvents();
        // every friday and saturday of the 9 weeks has an event, the venue is closed on christmas eve
        $this->assertGreaterThanOrEqual(17, $events->count());

        $this->_assertCrews($events, $roles, $demoData->getOpenPeriodStart());
        $this->_assertPolls($demoData->getNow());
    }

    protected function _getEvents(): Tinebase_Record_RecordSet
    {
        $calendar = Tinebase_Container::getInstance()->getContainerByName(
            Calendar_Model_Event::class,
            'Kulturhalle Program',
            Tinebase_Model_Container::TYPE_SHARED
        );
        $events = Calendar_Controller_Event::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Calendar_Model_Event::class,
            [['field' => 'container_id', 'operator' => 'equals', 'value' => $calendar->getId()]]
        ));
        Tinebase_Record_Expander::expandRecords($events);
        return $events;
    }

    /**
     * the crew of an event: never more people per role than required, everyone accepted, qualified for the role,
     * allowed at the site and not declined in the poll - whether the crew is complete depends on the day
     */
    protected function _assertCrews(
        Tinebase_Record_RecordSet $events,
        Tinebase_Record_RecordSet $roles,
        Tinebase_DateTime $openPeriodStart
    ): void {
        Tinebase_Record_Expander::expandRecords($roles);
        $qualified = []; // role id => contact ids, missing: everybody
        foreach ($roles as $role) {
            foreach ($role->{CrewScheduling_Model_SchedulingRole::FLD_ROLE_ATTENDEE_REQUIRED_GROUPS} ?? [] as $requiredGroup) {
                $list = Addressbook_Controller_List::getInstance()->get(
                    $requiredGroup->getIdFromProperty(CrewScheduling_Model_RequiredGroups::FLD_GROUP)
                );
                $qualified[$role->getId()] = array_merge($qualified[$role->getId()] ?? [], $list->members ?: []);
            }
        }
        $declined = $this->_getDeclinedReplies();
        $sitesByContact = [];

        $staffedEvents = 0;
        foreach ($events as $event) {
            $attendees = $event->attendee ?? new Tinebase_Record_RecordSet(Calendar_Model_Attender::class);
            if ($event->dtstart >= $openPeriodStart) {
                $this->assertSame(0, $attendees->count(), 'no crews in the period of the open polls: ' . $event->summary);
                continue;
            }
            if ($attendees->count() > 0) {
                $staffedEvents++;
            }

            $assignedByKey = [];
            foreach ($attendees as $attendee) {
                $contactId = $attendee->getIdFromProperty('user_id');
                $this->assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $attendee->status, $event->summary);
                $attendeeRoles = $attendee->{CrewScheduling_Config::CREWSHEDULING_ROLES};
                $this->assertSame(1, $attendeeRoles?->count(), 'one role per crew member: ' . $event->summary);
                $attendeeRole = $attendeeRoles->getFirstRecord();
                $roleId = $attendeeRole->getIdFromProperty(CrewScheduling_Model_AttendeeRole::FLD_ROLE);
                $assignedByKey[$attendeeRole->getRoleTypesKey()] = ($assignedByKey[$attendeeRole->getRoleTypesKey()] ?? 0) + 1;

                if (isset($qualified[$roleId])) {
                    $this->assertContains($contactId, $qualified[$roleId], 'qualified for the role: ' . $event->summary);
                }
                $this->assertArrayNotHasKey(
                    $roleId . '/' . $contactId . '/' . CrewScheduling_Model_PollReply::getEventRef($event),
                    $declined,
                    'not declined in the poll: ' . $event->summary
                );
                if (!isset($sitesByContact[$contactId])) {
                    $contact = Addressbook_Controller_Contact::getInstance()->get($contactId);
                    Tinebase_Record_Expander::expandRecord($contact);
                    $sitesByContact[$contactId] = $contact->sites?->count()
                        ? $contact->sites->getIdFromProperty(Addressbook_Model_ContactSite::FLD_SITE) : [];
                }
                if ($sitesByContact[$contactId]) {
                    $this->assertContains(
                        $event->getIdFromProperty('event_site'),
                        $sitesByContact[$contactId],
                        'allowed at the site: ' . $event->summary
                    );
                }
            }

            $complete = true;
            foreach (CrewScheduling_Model_EventRoleConfig::getFromEvent($event) as $roleConfig) {
                $required = (int)$roleConfig->{CrewScheduling_Model_EventRoleConfig::FLD_NUM_REQUIRED_ROLE_ATTENDEE};
                $assigned = $assignedByKey[$roleConfig->getRoleTypesKey()] ?? 0;
                unset($assignedByKey[$roleConfig->getRoleTypesKey()]);
                $this->assertLessThanOrEqual($required, $assigned, 'not more crew than required: ' . $event->summary);
                if (
                    $assigned < $required
                    && CrewScheduling_Config::ACTION_NONE !== $roleConfig->{CrewScheduling_Model_EventRoleConfig::FLD_SHORTFALL_ACTION}
                ) {
                    $complete = false;
                }
            }
            $this->assertSame([], $assignedByKey, 'only roles the event requires: ' . $event->summary);
            if ($complete) {
                $this->assertSame(Calendar_Model_Event::STATUS_CONFIRMED, $event->status, $event->summary);
            }
        }
        $this->assertGreaterThan(0, $staffedEvents);
    }

    /**
     * @return array<string, true> "<role id>/<contact id>/<event ref>" of the declined replies in closed polls
     */
    protected function _getDeclinedReplies(): array
    {
        $declined = [];
        $polls = CrewScheduling_Controller_Poll::getInstance()->getAll()->filter(CrewScheduling_Model_Poll::FLD_IS_CLOSED, true);
        foreach ($polls as $poll) {
            $participants = $this->_getParticipants($poll);
            foreach ($this->_getReplies($participants) as $reply) {
                if (Calendar_Model_Attender::STATUS_DECLINED === $reply->{CrewScheduling_Model_PollReply::FLD_STATUS}) {
                    $participant = $participants->getById(
                        $reply->getIdFromProperty(CrewScheduling_Model_PollReply::FLD_POLL_PARTICIPANT_ID)
                    );
                    $declined[$poll->getIdFromProperty(CrewScheduling_Model_Poll::FLD_SCHEDULING_ROLE) . '/'
                        . $participant->getIdFromProperty(CrewScheduling_Model_PollParticipant::FLD_CONTACT) . '/'
                        . $reply->{CrewScheduling_Model_PollReply::FLD_EVENT_REF}] = true;
                }
            }
        }
        return $declined;
    }

    /**
     * closed polls: deadline before the period, every participant replied to every event
     * open polls: deadline in the future and before the period, not more replies than participants x events
     */
    protected function _assertPolls(Tinebase_DateTime $now): void
    {
        $polls = CrewScheduling_Controller_Poll::getInstance()->getAll();
        $this->assertSame(4, $polls->filter(CrewScheduling_Model_Poll::FLD_IS_CLOSED, true)->count());
        $this->assertSame(8, $polls->filter(CrewScheduling_Model_Poll::FLD_IS_CLOSED, false)->count());

        $openReplies = 0;
        foreach ($polls as $poll) {
            // with sites and event types (getAll doesn't resolve them, getEventsForPoll would ignore them)
            $poll = CrewScheduling_Controller_Poll::getInstance()->get($poll->getId());
            $closed = (bool)$poll->{CrewScheduling_Model_Poll::FLD_IS_CLOSED};
            $deadline = $poll->{CrewScheduling_Model_Poll::FLD_DEADLINE}->format('Y-m-d');
            $this->assertLessThan($poll->{CrewScheduling_Model_Poll::FLD_FROM}->format('Y-m-d'), $deadline);
            if (!$closed) {
                $this->assertGreaterThan($now->getClone()->setTimezone('Europe/Berlin')->format('Y-m-d'), $deadline);
            }

            $participants = $this->_getParticipants($poll);
            $this->assertGreaterThan(0, $participants->count());
            $expected = $participants->count()
                * CrewScheduling_Controller_Poll::getInstance()->getEventsForPoll($poll)->count();
            $replies = $this->_getReplies($participants)->count();
            if ($closed) {
                $this->assertSame($expected, $replies, 'everybody replied: ' . $poll->{CrewScheduling_Model_Poll::FLD_DESCRIPTION});
            } else {
                $this->assertLessThanOrEqual($expected, $replies);
                $openReplies += $replies;
            }
        }
        $this->assertGreaterThan(0, $openReplies);
    }

    protected function _getParticipants(CrewScheduling_Model_Poll $poll): Tinebase_Record_RecordSet
    {
        return CrewScheduling_Controller_PollParticipant::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(CrewScheduling_Model_PollParticipant::class, [
                ['field' => CrewScheduling_Model_PollParticipant::FLD_POLL, 'operator' => 'equals', 'value' => $poll->getId()],
            ])
        );
    }

    protected function _getReplies(Tinebase_Record_RecordSet $participants): Tinebase_Record_RecordSet
    {
        return CrewScheduling_Controller_PollReply::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(CrewScheduling_Model_PollReply::class, [[
                'field' => CrewScheduling_Model_PollReply::FLD_POLL_PARTICIPANT_ID,
                'operator' => 'in',
                'value' => $participants->getArrayOfIds(),
            ]])
        );
    }
}
