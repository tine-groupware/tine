<?php
/**
 * tine-groupware - http://www.tine-groupware.de
 *
 * @package     CrewScheduling
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2025 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Cornelius Weiß <c.weiss@metaways.de>
 *
 */

/**
 * Test class for CrewScheduling
 */
class CrewScheduling_Model_EventRoleConfigTest extends CrewScheduling_TestCase
{
    public function testCreateFromEventTypes() : void
    {
        $event = Calendar_Controller_Event::getInstance()->create(new Calendar_Model_Event([
            'summary' => 'Event summary',
            'dtstart' => Tinebase_DateTime::now(),
            'dtend' => Tinebase_DateTime::now()->addHour(1),
            'event_types' => new Tinebase_Record_RecordSet(Calendar_Model_EventTypes::class, array_map(function($eventType) {
                return [
                    Calendar_Model_EventTypes::FLD_EVENT_TYPE => $eventType->getId(),
                    Calendar_Model_EventTypes::FLD_RECORD => '...',
                ];
            }, $this->eventTypes->asArray())),
        ]));

        $eRCs = CrewScheduling_Model_EventRoleConfig::getFromEvent($event);

        $this->assertCount(3, $eRCs);
        $this->assertCount(2, $eRCs->filter(function(CrewScheduling_Model_EventRoleConfig $eRC) { return $eRC['role']['key'] === 'R1'; }));
        $this->assertCount(1, $eRCs->filter(function(CrewScheduling_Model_EventRoleConfig $eRC) { return $eRC['role']['key'] === 'R2'; }));
    }

    public function testEventStatusManagement(): void
    {
        // create event
        $event = Calendar_Controller_Event::getInstance()->create(new Calendar_Model_Event([
            'summary' => 'Event summary',
            'dtstart' => Tinebase_DateTime::now()->addDay(10),
            'dtend' => Tinebase_DateTime::now()->addDay(10)->addHour(1),
            'rrule' => 'FREQ=DAILY;INTERVAL=1',
            'event_types' => new Tinebase_Record_RecordSet(Calendar_Model_EventTypes::class, [[
                Calendar_Model_EventTypes::FLD_EVENT_TYPE => $this->eventTypes->getFirstRecord()->getId(),
                Calendar_Model_EventTypes::FLD_RECORD => '...',
            ]]),
        ]));

        // autostatus for non recur / exceptions only
        $this->assertEquals('CONFIRMED', $event->status);

        // first instance exception
        $event = Calendar_Controller_Event::getInstance()->createRecurException($event);
        $this->assertEquals('TENTATIVE', $event->status);

        // test manual cancel of events
        $event->status = 'CANCELLED';
        $event = Calendar_Controller_Event::getInstance()->update($event);
        $this->assertEquals('CANCELLED', $event->status);

        // regular recurring must not be touched
        $baseEvent = Calendar_Controller_Event::getInstance()->getRecurBaseEvent($event);
        $events = new Tinebase_Record_RecordSet(Calendar_Model_Event::class, [$baseEvent]);
        Calendar_Model_Rrule::mergeRecurrenceSet($events, Tinebase_DateTime::now()->addDay(11), Tinebase_DateTime::now()->addDay(12));
        $event = $events->getFirstRecord();
        $this->assertEquals('CONFIRMED', $event->status);

        // but exception
        $event = Calendar_Controller_Event::getInstance()->createRecurException($event);
        $this->assertEquals('TENTATIVE', $event->status);
        
        // fulfill criteria
        $event->attendee = new Tinebase_Record_RecordSet(Calendar_Model_Attender::class, [new Calendar_Model_Attender([
            Calendar_Model_Attender::FLD_USER_TYPE => Calendar_Model_Attender::USERTYPE_EMAIL,
            Calendar_Model_Attender::FLD_USER_EMAIL => 'test@example.com',
            Calendar_Model_Attender::FLD_STATUS => 'ACCEPTED',
            CrewScheduling_Config::CREWSHEDULING_ROLES => new Tinebase_Record_RecordSet(CrewScheduling_Model_AttendeeRole::class, [new CrewScheduling_Model_AttendeeRole([
                CrewScheduling_Model_AttendeeRole::FLD_ATTENDEE => '...',
                CrewScheduling_Model_AttendeeRole::FLD_ROLE => $this->roles->getFirstRecord()->getId(),
                CrewScheduling_Model_AttendeeRole::FLD_EVENT_TYPES => [ $this->eventTypes->getFirstRecord()->getId() ],
            ])]),
        ])]);
        $event = Calendar_Controller_Event::getInstance()->update($event);
        $this->assertEquals('CONFIRMED', $event->status);

        // rise criteria
        $event->{CrewScheduling_Config::EVENT_ROLES_CONFIGS} = CrewScheduling_Model_EventRoleConfig::getFromEvent($event);
        $event->{CrewScheduling_Config::EVENT_ROLES_CONFIGS}->getFirstRecord()->{CrewScheduling_Model_EventRoleConfig::FLD_NUM_REQUIRED_ROLE_ATTENDEE} = 2;
        $event->{CrewScheduling_Config::EVENT_ROLES_CONFIGS}->getFirstRecord()->{CrewScheduling_Model_EventRoleConfig::FLD_SHORTFALL_ACTION} = 'forbidden';
        $event = Calendar_Controller_Event::getInstance()->update($event);
        $this->assertEquals('TENTATIVE', $event->status);

        // after lead time
        $event->dtstart->subDay(5);
        $event->dtend->subDay(5);
        $event = Calendar_Controller_Event::getInstance()->update($event);
        $this->assertEquals('CANCELLED', $event->status);

        // Test manual cancel of a new recur exception
        $baseEvent = Calendar_Controller_Event::getInstance()->getRecurBaseEvent($event);
        $events = new Tinebase_Record_RecordSet(Calendar_Model_Event::class, [$baseEvent]);
        Calendar_Model_Rrule::mergeRecurrenceSet($events, Tinebase_DateTime::now()->addDay(13), Tinebase_DateTime::now()->addDay(14));
        $event = $events->getFirstRecord();
        $this->assertEquals('CONFIRMED', $event->status);

        $event->status = 'CANCELLED';
        $event = Calendar_Controller_Event::getInstance()->createRecurException($event);
        $this->assertEquals('CANCELLED', $event->status);
    }

    /**
     * a recur exception, and the new series of "all following", get copies of the dependent records of the base event
     * (its event types) and of its attendee (their crew scheduling roles) - before, the create took them over (the
     * base event lost them, and with the refId check of the dependent records the create failed with "refId mismatch")
     */
    public function testRecurExceptionCopiesTheDependentRecords(): void
    {
        $eventCtrl = Calendar_Controller_Event::getInstance();
        $contactId = $this->_personas['sclever']->contact_id;
        $roleId = $this->roles->getFirstRecord()->getId();
        $eventTypeId = $this->eventTypes->getFirstRecord()->getId();
        $dtstart = Tinebase_DateTime::now()->addDay(10)->setTime(10, 0);
        $baseEvent = $eventCtrl->create(new Calendar_Model_Event([
            'summary' => 'recurring event with crew',
            'dtstart' => $dtstart,
            'dtend' => $dtstart->getClone()->addHour(1),
            'rrule' => 'FREQ=DAILY;INTERVAL=1;COUNT=5',
            'container_id' => $this->_getPersonalContainer(Calendar_Model_Event::class)->getId(),
            'event_types' => new Tinebase_Record_RecordSet(Calendar_Model_EventTypes::class, [[
                Calendar_Model_EventTypes::FLD_EVENT_TYPE => $eventTypeId,
                Calendar_Model_EventTypes::FLD_RECORD => '...',
            ]]),
            'attendee' => new Tinebase_Record_RecordSet(Calendar_Model_Attender::class, [new Calendar_Model_Attender([
                Calendar_Model_Attender::FLD_USER_TYPE => Calendar_Model_Attender::USERTYPE_USER,
                Calendar_Model_Attender::FLD_USER_ID => $contactId,
                Calendar_Model_Attender::FLD_STATUS => Calendar_Model_Attender::STATUS_ACCEPTED,
                CrewScheduling_Config::CREWSHEDULING_ROLES => new Tinebase_Record_RecordSet(
                    CrewScheduling_Model_AttendeeRole::class,
                    [new CrewScheduling_Model_AttendeeRole([
                        CrewScheduling_Model_AttendeeRole::FLD_ATTENDEE => '...',
                        CrewScheduling_Model_AttendeeRole::FLD_ROLE => $roleId,
                    ])]
                ),
            ])]),
        ]));

        // the dependent records of an event: ['roles' => [attendee role id => scheduling role id],
        // 'event types' => [event types id => event type id]]
        $getDependentRecords = function (string $eventId) use ($eventCtrl, $contactId): array {
            $event = $eventCtrl->get($eventId);
            $attendee = $event->attendee
                ->filter(fn(Calendar_Model_Attender $a) => $a->getIdFromProperty('user_id') === $contactId)
                ->getFirstRecord();
            $this->assertNotNull($attendee, 'attendee is missing');
            $records = ['roles' => [], 'event types' => []];
            foreach ($attendee->{CrewScheduling_Config::CREWSHEDULING_ROLES} ?? [] as $role) {
                $role = $role instanceof CrewScheduling_Model_AttendeeRole ? $role
                    : new CrewScheduling_Model_AttendeeRole($role, true);
                $records['roles'][$role->getId()] =
                    $role->getIdFromProperty(CrewScheduling_Model_AttendeeRole::FLD_ROLE);
            }
            foreach ($event->event_types ?? [] as $eventTypes) {
                $records['event types'][$eventTypes->getId()] =
                    $eventTypes->getIdFromProperty(Calendar_Model_EventTypes::FLD_EVENT_TYPE);
            }
            return $records;
        };
        // the base event changes with each recur exception - compute the instance from the current base event
        $getInstance = function (int $day) use ($eventCtrl, $baseEvent): Calendar_Model_Event {
            $events = new Tinebase_Record_RecordSet(
                Calendar_Model_Event::class,
                [$eventCtrl->get($baseEvent->getId())]
            );
            $from = $baseEvent->dtstart->getClone()->addDay($day)->subHour(1);
            Calendar_Model_Rrule::mergeRecurrenceSet($events, $from, $from->getClone()->addHour(3));
            $instance = $events->filter(fn(Calendar_Model_Event $event) => (bool)$event->recurid)->getFirstRecord();
            $this->assertNotNull($instance, 'instance of day ' . $day . ' is missing');
            return $instance;
        };

        $baseRecords = $getDependentRecords($baseEvent->getId());
        $this->assertSame([$roleId], array_values($baseRecords['roles']));
        $this->assertSame([$eventTypeId], array_values($baseRecords['event types']));

        // the attendee of an exception at the time of the instance are created separately, those of a moved
        // exception and of the new series of "all following" with the event
        $exception = $eventCtrl->createRecurException($getInstance(1));
        $moved = $getInstance(2);
        $moved->dtstart = $moved->dtstart->getClone()->addMinute(30);
        $moved->dtend = $moved->dtend->getClone()->addMinute(30);
        $movedException = $eventCtrl->createRecurException($moved);
        $newSeries = $eventCtrl->createRecurException($getInstance(3), false, true);

        $this->assertSame($baseRecords, $getDependentRecords($baseEvent->getId()), 'the base event must keep them');
        foreach (['exception' => $exception, 'moved exception' => $movedException, 'new series' => $newSeries]
                as $name => $event) {
            $records = $getDependentRecords($event->getId());
            foreach (['roles' => $roleId, 'event types' => $eventTypeId] as $type => $id) {
                $this->assertSame([$id], array_values($records[$type]), 'the ' . $name . ' must have the ' . $type);
                $this->assertEmpty(
                    array_intersect_key($records[$type], $baseRecords[$type]),
                    'the ' . $name . ' must have copies of the ' . $type
                );
            }
        }
    }
}
