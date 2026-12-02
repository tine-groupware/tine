<?php
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Calendar
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2011-2015 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Lars Kneschke <l.kneschke@metaways.de>
 */

/**
 * Test class for Calendar_Convert_Event_VCalendar_MacOSX
 */
class Calendar_Convert_Event_VCalendar_MacOSXTest extends Calendar_TestCase
{
    /**
     * @var array test objects
     */
    protected $objects = array();

    /**
     * testBackslashInDescription
     *
     * @see 0009176: iCal adds another backslash to description field
     */
    public function testBackslashInDescription()
    {
        $event = new Calendar_Model_Event(array(
            'summary' => 'CalDAV test',
            'dtstart' => Tinebase_DateTime::now(),
            'dtend' => Tinebase_DateTime::now()->addHour(1),
            'description' => 'lalala \\\\',
            'originator_tz' => 'Europe/Berlin',
            'creation_time' => Tinebase_DateTime::now(),
            'uid' => Tinebase_Record_Abstract::generateUID(),
            'seq' => 1,
        ));

        $converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_MACOSX);
        $vevent = $converter->fromTine20Model($event)->serialize();

        $convertedEvent = $converter->toTine20Model($vevent);

        $this->assertEquals($event->description, $convertedEvent->description);
    }

    /**
     * test converting vcard from apple iCal to Calendar_Model_Event
     */
    public function testConvertToTine20Model()
    {
        $vcalendarStream = fopen(dirname(__FILE__) . '/../../../Import/files/apple_caldendar_mavericks_organizer_only.ics', 'r');

        $converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_MACOSX, '10.9');

        $event = $converter->toTine20Model($vcalendarStream);

        // assert testuser is not attendee
        $this->assertEquals(1, $event->attendee->count(), 'there sould only be one attendee');
        $this->assertNull($event->organizer);
        $this->assertNull($event->attendee[0]->user_id);
        $this->assertNotSame($event->organizer_email, $event->attendee[0]->user_email, 'organizer should not attend');

        // assert alarm
        $this->assertEquals(1, $event->alarms->count(), 'there should be exactly one alarm');
        $this->assertFalse((bool)$event->alarms->getFirstRecord()->getOption('custom'), 'alarm should be duration alarm');
        $this->assertEquals(15, $event->alarms->getFirstRecord()->minutes_before, 'alarm should be 15 min. before');
        $this->assertEquals('2013-11-15 11:47:23', Calendar_Controller_Alarm::getAcknowledgeTime($event->alarms->getFirstRecord())->format(Tinebase_Record_Abstract::ISO8601LONG), 'ACKNOWLEDGED was not imported properly');
    }

    public function testConvertToTine20ModelXCalendarAccess()
    {
        $converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_MACOSX, '10.10.2');

        $vcalendarStream = fopen(dirname(__FILE__) . '/../../../Import/files/apple_calendar_lion_access_private.ics', 'r');
        $event = $converter->toTine20Model($vcalendarStream);
        $this->assertEquals(Calendar_Model_Event::CLASS_PRIVATE, $event->class);

        $vcalendarStream = fopen(dirname(__FILE__) . '/../../../Import/files/apple_calendar_lion_access_attendee.ics', 'r');
        $event = $converter->toTine20Model($vcalendarStream);
        $this->assertEquals(Calendar_Model_Event::CLASS_PUBLIC, $event->class);

        $iosPrivateIcs = dirname(__FILE__) . '/../../../Import/files/ios_private.ics';
        $vcalendarStream = fopen($iosPrivateIcs, 'r');
        $event = $converter->toTine20Model($vcalendarStream);
        $this->assertEquals(Calendar_Model_Event::CLASS_PRIVATE, $event->class);

        // try again with ios user agent
        $iosUserAgent = 'iOS/8.2 (12D508) dataaccessd/1.0';
        list($backend, $version) = Calendar_Convert_Event_VCalendar_Factory::parseUserAgent($iosUserAgent);
        $converter = Calendar_Convert_Event_VCalendar_Factory::factory($backend, $version);
        $vcalendarStream = fopen($iosPrivateIcs, 'r');
        $event = $converter->toTine20Model($vcalendarStream);
        $this->assertEquals(Calendar_Model_Event::CLASS_PRIVATE, $event->class);
    }

    /**
     * testConvertAllDayEventWithExdate
     *
     * - exdate is the base event
     */
    public function testConvertAllDayEventWithExdate()
    {
        $converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_MACOSX, '10.10.2');

        $vcalendarStream = fopen(dirname(__FILE__) . '/../../../Import/files/apple_calendar_birthday.ics', 'r');
        $updateEvent = $converter->toTine20Model($vcalendarStream);
        $eventWithExdateOnBaseEvent = Calendar_Controller_MSEventFacade::getInstance()->create($updateEvent);

        $this->assertEquals(1, count($eventWithExdateOnBaseEvent->exdate));

        // refetch existing event here and pass it to converter
        $eventWithExdateOnBaseEvent = Calendar_Controller_Event::getInstance()->get($eventWithExdateOnBaseEvent->getId());

        $vcalendarStream2 = fopen(dirname(__FILE__) . '/../../../Import/files/apple_calendar_birthday2.ics', 'r');
        $updateEvent2 = $converter->toTine20Model($vcalendarStream2, $eventWithExdateOnBaseEvent);

        $this->assertEquals(1, count($updateEvent2->exdate), print_r($updateEvent2->toArray(), true));
        $this->assertEquals('2015-04-27 22:00:00', $updateEvent2->rrule_until);
    }

    public function testConvertToTine20ModelYosemite()
    {
        $converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_MACOSX, '10.10.4');

        $vcalendarStream = fopen(dirname(__FILE__) . '/../../../Import/files/apple_calendar_yosemite_attendee.ics', 'r');
        $event = $converter->toTine20Model($vcalendarStream);

        $this->assertCount(2, $event->attendee, 'CHAIR should be skipped, Attendee should be recognised');
    }

    public function testConvertToTine20ModelYosemiteRecurringAllDayWithUntil()
    {
        $converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_MACOSX, '10.10.5');

        $vcalendarStream = fopen(dirname(__FILE__) . '/../../../Import/files/apple_calendar_10.10_birthday02-PUT-quit-old.ics', 'r');
        $event = $converter->toTine20Model($vcalendarStream);

        $this->assertEquals('FREQ=YEARLY;INTERVAL=1;UNTIL=2016-09-17 22:00:00', $event->rrule);
    }

    protected function _getVCalendarWithRemoteAttachments(): string
    {
        return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//tine//unittest//EN\r\nBEGIN:VEVENT\r\n"
            . "UID:remote-attachments-unittest\r\nDTSTAMP:20261201T100000Z\r\n"
            . "DTSTART:20261202T100000Z\r\nDTEND:20261202T110000Z\r\nSUMMARY:remote attachments\r\n"
            . "ATTACH;MANAGED-ID=1a2b3c;FILENAME=agenda.txt;FMTTYPE=text/plain:https://caldav.example.org/attachments/agenda.txt\r\n"
            . "ATTACH;VALUE=URI:https://other.example.org/image.png\r\n"
            . "END:VEVENT\r\nEND:VCALENDAR\r\n";
    }

    /**
     * attachment urls are taken from the calendar data (e.g. an iMIP mail): the converter never fetches them itself
     */
    public function testRemoteAttachmentsNotFetchedWithoutFetchClosure()
    {
        $converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_MACOSX, '10.10.2');
        $event = $converter->toTine20Model($this->_getVCalendarWithRemoteAttachments());

        $this->assertSame(0, $event->attachments->count());
    }

    public function testRemoteAttachmentsFetchedByFetchClosure()
    {
        $converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_MACOSX, '10.10.2');
        $urls = [];
        $converter->setOptionsValue(Calendar_Convert_Event_VCalendar_Abstract::OPTION_FETCH_REMOTE_ATTACHMENT,
            function (string $url) use (&$urls) {
                $urls[] = $url;
                if ('https://caldav.example.org/attachments/agenda.txt' !== $url) {
                    return null;
                }
                $stream = fopen('php://memory', 'w+');
                fwrite($stream, 'the agenda');
                rewind($stream);
                return $stream;
            });
        $event = $converter->toTine20Model($this->_getVCalendarWithRemoteAttachments());

        $this->assertSame([
            'https://caldav.example.org/attachments/agenda.txt',
            'https://other.example.org/image.png',
        ], $urls);
        $this->assertSame(1, $event->attachments->count());
        $attachment = $event->attachments->getFirstRecord();
        $this->assertSame('agenda.txt', $attachment->name);
        $this->assertSame('text/plain', $attachment->contenttype);
        $this->assertSame('the agenda', stream_get_contents($attachment->tempFile));
    }
}
