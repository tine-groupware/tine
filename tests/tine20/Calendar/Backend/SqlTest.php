<?php
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Calendar
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2009-2014 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

/**
 * Test class for Calendar_Backend_Sql
 * 
 * @package     Calendar
 */
class Calendar_Backend_SqlTest extends Calendar_TestCase
{
    use GetProtectedMethodTrait;

    public function testCreateEvent()
    {
        $event = $this->_getEvent();
        $event->creation_time = Tinebase_DateTime::now();
        $persistentEvent = $this->_backend->create($event);
        
        $event->attendee->cal_event_id = $persistentEvent->getId();
        foreach ($event->attendee as $attender) {
            $this->_backend->createAttendee($attender);
        }

        $loadedPersitentEvent = $this->_backend->get($persistentEvent->getId());
        $this->assertEquals($event->summary, $loadedPersitentEvent->summary);
        $this->_assertAttendee($event->attendee, $loadedPersitentEvent->attendee);
        
        return $loadedPersitentEvent;
    }
    
    public function testUpdateEvent()
    {
        $event = $this->_getEvent();
        $persistentEvent = $this->_backend->create($event);
        
        $event->attendee->cal_event_id = $persistentEvent->getId();
        foreach ($event->attendee as $attender) {
            $this->_backend->createAttendee($attender);
        }
        
        $persistentEvent->dtstart->addHour(3);
        $persistentEvent->dtend->addHour(3);
        $persistentEvent->summary = 'Robert Lembke:';
        $persistentEvent->description = 'Wer spät zu Bett geht und früh heraus muß, weiß, woher das Wort Morgengrauen kommt';
        
        $updatedEvent = $this->_backend->update($persistentEvent);
        $loadedPersitentEvent = $this->_backend->get($persistentEvent->getId());
        
        $this->assertEquals($loadedPersitentEvent->summary, $updatedEvent->summary);
        $this->assertTrue($loadedPersitentEvent->dtstart->equals($updatedEvent->dtstart));
        $this->_assertAttendee($loadedPersitentEvent->attendee, $updatedEvent->attendee);
    }
    
    public function testGetEvent()
    {
        $event = $this->_getEvent();
        $persistentEvent = $this->_backend->create($event);
        
        $event->attendee->cal_event_id = $persistentEvent->getId();
        foreach ($event->attendee as $attender) {
            $this->_backend->createAttendee($attender);
        }
        
        $loadedEvent = $this->_backend->get($persistentEvent->getId());
        
        $this->assertEquals($event->summary, $loadedEvent->summary);
        $this->_assertAttendee($event->attendee, $loadedEvent->attendee);
    }
    
    public function testDeleteEvent()
    {
        $event = $this->_getEvent();
        $persistentEvent = $this->_backend->create($event);
        
        $this->_backend->delete($persistentEvent->getId());

        $attendeeBackend = new Calendar_Backend_Sql_Attendee($this->_backend->getAdapter());
        $this->assertEquals(0, count($attendeeBackend->getMultipleByProperty($persistentEvent->getId(), 'cal_event_id')));
        $this->expectException('Tinebase_Exception_NotFound');
        $loadedEvent = $this->_backend->get($persistentEvent->getId());
        
    }
    
    /**
     * test search events
     */
    public function testSearchEvents()
    {
        $from = '2009-04-03 00:00:00';
        $until = '2009-04-10 23:59:59';
        
        $events = new Tinebase_Record_RecordSet('Calendar_Model_Event', array(
            array(
                'dtstart'      => '2009-04-02 22:00:00',
                'dtend'        => '2009-04-02 23:59:59',
                'summary'      => 'non recur event ending before search period => should _not_ be found',
                'attendee'     => $this->_getAttendee(),
                'container_id' => $this->_getTestCalendar()->getId(),
                'organizer'    => Tinebase_Core::getUser()->getId(),
                'uid'          => Calendar_Model_Event::generateUID(),
                Tinebase_Model_Grants::GRANT_READ    => true,
            ),
            array(
                'dtstart'      => '2009-04-02 23:30:00',
                'dtend'        => '2009-04-03 00:30:00',
                'summary'      => 'non recur event ending within search period => should be found',
                'attendee'     => $this->_getAttendee(),
                'container_id' => $this->_getTestCalendar()->getId(),
                'organizer'    => Tinebase_Core::getUser()->getId(),
                'uid'          => Calendar_Model_Event::generateUID(),
                Tinebase_Model_Grants::GRANT_READ    => true
            ),
            array(
                'dtstart'      => '2009-04-06 12:00:00',
                'dtend'        => '2009-04-07 12:00:00',
                'summary'      => 'non recur event completly within search period => should be found',
                'attendee'     => $this->_getAttendee(),
                'container_id' => $this->_getTestCalendar()->getId(),
                'organizer'    => Tinebase_Core::getUser()->getId(),
                'uid'          => Calendar_Model_Event::generateUID(),
                Tinebase_Model_Grants::GRANT_READ    => true
            ),
            array(
                'dtstart'      => '2009-04-10 23:30:00',
                'dtend'        => '2009-04-11 00:30:00',
                'summary'      => 'non recur event starting within search period => should be found',
                'attendee'     => $this->_getAttendee(),
                'container_id' => $this->_getTestCalendar()->getId(),
                'organizer'    => Tinebase_Core::getUser()->getId(),
                'uid'          => Calendar_Model_Event::generateUID(),
                Tinebase_Model_Grants::GRANT_READ    => true
            ),
            array(
                'dtstart'      => '2009-04-11 00:00:00',
                'dtend'        => '2009-04-11 02:00:00',
                'summary'      => 'non recur event starting after search period => should _not_ be found',
                'attendee'     => $this->_getAttendee(),
                'container_id' => $this->_getTestCalendar()->getId(),
                'organizer'    => Tinebase_Core::getUser()->getId(),
                'uid'          => Calendar_Model_Event::generateUID(),
                Tinebase_Model_Grants::GRANT_READ    => true
            ),
            array(
                'dtstart'      => '2009-03-27 22:00:00',
                'dtend'        => '2009-03-27 23:59:59',
                'rrule'        => 'FREQ=DAILY;INTERVAL=1;UNTIL=2009-04-02 23:59:59',
                'summary'      => 'recur event ending before search period => should _not_ be found',
                'attendee'     => $this->_getAttendee(),
                'container_id' => $this->_getTestCalendar()->getId(),
                'organizer'    => Tinebase_Core::getUser()->getId(),
                'uid'          => Calendar_Model_Event::generateUID(),
                'rrule_until'  => '2009-04-02 23:59:59',
                Tinebase_Model_Grants::GRANT_READ    => true,
                'originator_tz' => Tinebase_Core::getUserTimezone()
            ),
            array(
                'dtstart'      => '2009-03-27 22:00:00',
                'dtend'        => '2009-03-27 23:59:59',
                'rrule'        => 'FREQ=DAILY;INTERVAL=1;UNTIL=2009-04-05 23:59:59',
                'summary'      => 'recur event ending within search period => should be found',
                'attendee'     => $this->_getAttendee(),
                'container_id' => $this->_getTestCalendar()->getId(),
                'organizer'    => Tinebase_Core::getUser()->getId(),
                'uid'          => Calendar_Model_Event::generateUID(),
                'rrule_until'  => '2009-04-05 23:59:59',
                Tinebase_Model_Grants::GRANT_READ    => true,
                'originator_tz' => Tinebase_Core::getUserTimezone()
            ),
            array(
                'dtstart'      => '2009-04-03 22:00:00',
                'dtend'        => '2009-04-03 23:59:59',
                'rrule'        => 'FREQ=DAILY;INTERVAL=1;UNTIL=2009-04-06 23:59:59',
                'summary'      => 'recur event completly within search period => should be found',
                'attendee'     => $this->_getAttendee(),
                'container_id' => $this->_getTestCalendar()->getId(),
                'organizer'    => Tinebase_Core::getUser()->getId(),
                'uid'          => Calendar_Model_Event::generateUID(),
                'rrule_until'  => '2009-04-06 23:59:59',
                Tinebase_Model_Grants::GRANT_READ    => true,
                'originator_tz' => Tinebase_Core::getUserTimezone()
            ),
            array(
                'dtstart'      => '2009-04-03 22:00:00',
                'dtend'        => '2009-04-03 23:59:59',
                'rrule'        => 'FREQ=DAILY;INTERVAL=1;UNTIL=2009-04-12 23:59:59',
                'summary'      => 'recur event starting within search period => should be found',
                'attendee'     => $this->_getAttendee(),
                'container_id' => $this->_getTestCalendar()->getId(),
                'organizer'    => Tinebase_Core::getUser()->getId(),
                'uid'          => Calendar_Model_Event::generateUID(),
                'rrule_until'  => '2009-04-12 23:59:59',
                Tinebase_Model_Grants::GRANT_READ    => true,
                'originator_tz' => Tinebase_Core::getUserTimezone()
            ),
            array(
                'dtstart'      => '2009-04-11 00:00:00',
                'dtend'        => '2009-04-11 02:00:00',
                'rrule'        => 'FREQ=DAILY;INTERVAL=1;UNTIL=2009-04-15 02:00:00',
                'summary'      => 'recur event starting after search period => should _not_ be found',
                'attendee'     => $this->_getAttendee(),
                'container_id' => $this->_getTestCalendar()->getId(),
                'organizer'    => Tinebase_Core::getUser()->getId(),
                'uid'          => Calendar_Model_Event::generateUID(),
                'rrule_until'  => '2009-04-15 02:00:00',
                Tinebase_Model_Grants::GRANT_READ    => true,
                'originator_tz' => Tinebase_Core::getUserTimezone()
            )
        ));
        
        foreach ($events as $event) {
            $persistentEvent = $this->_backend->create($event);
            $event->attendee->cal_event_id = $persistentEvent->getId();
            foreach ($event->attendee as $attender) {
                $this->_backend->createAttendee($attender);
            }
        }
        
        $filter = new Calendar_Model_EventFilter(array(
            array('field' => 'container_id', 'operator' => 'equals', 'value' => $this->_getTestCalendar()->getId()),
            array('field' => 'period'      , 'operator' => 'within', 'value' => array(
                'from'  => $from,
                'until' => $until
            )),
        ));
        
        $eventsFound = $this->_backend->search($filter, new Tinebase_Model_Pagination());
        
        $eventsFoundIds = $eventsFound->getArrayOfIds();
        
        foreach ($events as $event) {
            $eventId = $event->getId();
            if (strpos($event->summary, '_not_') === false) {
                $this->assertTrue(in_array($eventId, $eventsFoundIds), 'The following event is missing in the search result :' . print_r($event->toArray(), true));
            } else {
                $this->assertFalse(in_array($eventId, $eventsFoundIds), 'The following event is in the search result, but should not be :' . print_r($event->toArray(), true));
            }
        }
        
        $expectedAttendee = $this->_getAttendee();
        foreach ($eventsFound as $fetchedEvent) {
            $this->_assertAttendee($expectedAttendee, $fetchedEvent->attendee);
        }
    }
    
    public function testExDate()
    {
        $event = $this->_getEvent();
        $event->rrule = 'FREQ=WEEKLY;INTERVAL=1;UNTIL=2009-05-20 23:59:59';
        $event->exdate = array(
            new Tinebase_DateTime('2009-04-29 06:00:00'),
            new Tinebase_DateTime('2009-05-06 06:00:00'),
        );
        
        $persistentEvent = $this->_backend->create($event);
        
        $this->assertEquals(2, count($persistentEvent->exdate), 'We put in two exdates, we should get out two exdates!');
        foreach ($persistentEvent->exdate as $exdate) {
            $this->assertTrue($exdate->equals($event->exdate[0]) || $exdate->equals($event->exdate[1]), 'exdates mismatch');
        }
    }
    
    /**
     * asserts attendee
     *
     * @param Tinebase_Record_RecordSet $_expected
     * @param Tinebase_Record_RecordSet $_actual
     */
    protected function _assertAttendee($_expected, $_actual)
    {
        $this->assertEquals(count($_expected), count($_actual));
    }
    
    /**
     * testDeleteDuplicateEvents
     * 
     * @see 0008182: event with lots of exceptions breaks calendar sync
     */
    public function testDeleteDuplicateEvents()
    {
        $this->_backend->deleteByProperty('Wakeup', 'summary');
        
        $event1 = $this->testCreateEvent();
        sleep(1);
        $event2 = $this->testCreateEvent();
        sleep(1);
        $event3 = $this->testCreateEvent();
        
        $filter = new Calendar_Model_EventFilter(array(array(
            'field'    => 'summary',
            'operator' => 'equals',
            'value'    => 'Wakeup',
        )));
        $deletedDuplicates = $this->_backend->deleteDuplicateEvents($filter, FALSE);
        
        $this->assertGreaterThan(1, $deletedDuplicates);
        $this->_backend->get($event1->getId());
        $this->assertEquals(0, $event1->is_deleted);
    }

    /**
     * testIncreaseSeqForContainerId
     */
    #[\PHPUnit\Framework\Attributes\Group('nodockerci')]
    public function testIncreaseSeqsForContainerId()
    {
        $event = $this->testCreateEvent();
        $this->_backend->increaseSeqsForContainerId($event->container_id);

        $updatedEvent = $this->_backend->get($event->getId());

        $this->assertEquals($event->seq + 1, $updatedEvent->seq);
    }

    /**
     * inherited grants (SQL): the current user has the grant on the display calendar of an attendee, and the
     * attendee has it on the physical calendar - here only via a group
     */
    public function testInheritedGrantViaGroupOfAttendee()
    {
        $sclever = $this->_personas['sclever'];
        $pwulf = $this->_personas['pwulf'];
        $group = $this->_createGroup();
        Tinebase_Group::getInstance()->addGroupMember($group->getId(), $pwulf->getId());

        // physical calendar: pwulf may edit only via the group, sclever has no grant
        $calendar = $this->_getTestCalendar();
        Tinebase_Container::getInstance()->setGrants($calendar, new Tinebase_Record_RecordSet(
            $calendar->getGrantClass(),
            [
                $this->_getAllCalendarGrants(),
                [
                    'account_id' => $group->getId(),
                    'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP,
                    Tinebase_Model_Grants::GRANT_READ => true,
                    Tinebase_Model_Grants::GRANT_EDIT => true,
                ],
            ]
        ), true);

        // display calendar of the attendee pwulf: sclever may edit
        $displayCalendar = $this->_getTestContainer('Calendar', Calendar_Model_Event::class, true);
        Tinebase_Container::getInstance()->setGrants($displayCalendar, new Tinebase_Record_RecordSet(
            $displayCalendar->getGrantClass(),
            [
                $this->_getAllCalendarGrants(),
                [
                    'account_id' => $sclever->getId(),
                    'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
                    Tinebase_Model_Grants::GRANT_READ => true,
                    Tinebase_Model_Grants::GRANT_EDIT => true,
                ],
            ]
        ), true);

        $event = $this->_backend->create($this->_getEvent());
        $attender = $this->_createAttender($pwulf->contact_id);
        $attender->cal_event_id = $event->getId();
        $attender->displaycontainer_id = $displayCalendar->getId();
        $this->_backend->createAttendee($attender);

        // computed in SQL (_appendEffectiveGrantCalculationSql, e.g. getAll()); get() / search() compute the grants
        // in PHP and don't inherit the edit grant at all
        $getScleverEditGrant = function () use ($event, $sclever): bool {
            Tinebase_Core::setUser($sclever);
            try {
                return (bool) $this->_backend->getRawDataByProperty($event->getId(), 'id')
                    [Tinebase_Model_Grants::GRANT_EDIT];
            } finally {
                Tinebase_Core::setUser($this->_originalTestUser);
            }
        };

        $this->assertTrue($getScleverEditGrant(), 'attendee is member of the group with the edit grant');

        Tinebase_Group::getInstance()->removeGroupMember($group->getId(), $pwulf->getId());
        $this->assertFalse($getScleverEditGrant(), 'attendee is no member of the group any more');
    }

    public function testContainGrantConditionWithAnyoneDisabled()
    {
        $method = $this->getProtectedMethod(Calendar_Backend_Sql::class, '_getContainGrantCondition');
        $args = ['physgrants', 'groupmemberships', 'rolememberships'];
        $anyone = $this->_backend->getAdapter()->quote(Tinebase_Acl_Rights::ACCOUNT_TYPE_ANYONE);
        $this->assertStringContainsString($anyone, $method->invokeArgs($this->_backend, $args));

        Tinebase_Config::getInstance()->set(Tinebase_Config::ANYONE_ACCOUNT_DISABLED, true);
        $this->_addCleanup(function (): void {
            Tinebase_Config::getInstance()->set(Tinebase_Config::ANYONE_ACCOUNT_DISABLED, false);
        });

        $message = 'the grants of anyone should not apply if the anyone account is disabled';
        $this->assertStringNotContainsString($anyone, $method->invokeArgs($this->_backend, $args), $message);
    }
}
