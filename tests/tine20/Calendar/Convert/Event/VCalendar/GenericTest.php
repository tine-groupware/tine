<?php
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Calendar
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2011-2016 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Lars Kneschke <l.kneschke@metaways.de>
 */

/**
 * Test helper
 */
require_once dirname(dirname(dirname(dirname(dirname(__FILE__))))) . DIRECTORY_SEPARATOR . 'TestHelper.php';

/**
 * Test class for Calendar_Convert_Event_VCalendar_Generic
 */
class Calendar_Convert_Event_VCalendar_GenericTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var array test objects
     */
    protected $objects = array();
    
    /**
     * the converter
     * 
     * @var Calendar_Convert_Event_VCalendar_Abstract
     */
    protected $_converter = null;
    
    /**
     * Sets up the fixture.
     * This method is called before a test is executed.
     *
     * @access protected
     */
    protected function setUp(): void
{
        if (Tinebase_User::getConfiguredBackend() === Tinebase_User::ACTIVEDIRECTORY) {
            // account email addresses are empty with AD backend
            $this->markTestSkipped('skipped for ad backend');
        }

        Calendar_Controller_Event::getInstance()->sendNotifications(false);
        Tinebase_TransactionManager::getInstance()->startTransaction(Tinebase_Core::getDb());
    }

    /**
     * Tears down the fixture
     * This method is called after a test is executed.
     *
     * @access protected
     */
    protected function tearDown(): void
{
        Tinebase_TransactionManager::getInstance()->rollBack();
    }
    
    /**
     * test converting vcard from lighting to Calendar_Model_Event
     * 
     * @return Calendar_Model_Event
     */
    public function testConvertToTine20Model()
    {
        $event = $this->_convertHelper(dirname(__FILE__) . '/../../../Import/files/lightning.ics');
        //var_dump($event->toArray());
        
        $this->assertEquals(Calendar_Model_Event::CLASS_PRIVATE, $event->class);
        $this->assertEquals('Hamburg',                           $event->location);
        $this->assertEquals('https://www.test.com',              $event->url);
        $this->assertEquals('Europe/Berlin',                     $event->originator_tz);
        $this->assertEquals("2011-10-04 10:00:00",               (string)$event->dtend);
        $this->assertEquals("2011-10-04 08:00:00",               (string)$event->dtstart);
        $this->assertEquals("2011-10-04 06:45:00",               (string)$event->alarms[0]->alarm_time);
        $this->assertEquals("75",                                (string)$event->alarms[0]->minutes_before);
        $this->assertEquals("This is a descpription\nwith a linebreak and a ; , and : a", $event->description);
        $this->assertEquals(2, count($event->attendee));
        $this->assertEquals(1, count($event->alarms));
        $this->assertContains('CATEGORY 1',                      $event->tags->name);
        $this->assertContains('CATEGORY 2',                      $event->tags->name);
        
        return $event;
    }
    
    /**
     * convert helper
     * 
     * @param string $filename
     * @return Calendar_Model_Event
     */
    protected function _convertHelper($filename)
    {
        $vcalendar = Calendar_Frontend_WebDAV_EventTest::getVCalendar($filename);
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
        $event = $this->_converter->toTine20Model($vcalendar);
        
        return $event;
    }
    
    /**
     * test converting vcalendar from iCloud to Calendar_Model_Event
     *
     * @return Calendar_Model_Event
     */
    public function testConvertToTine20ModelFromICloud()
    {
        $vcalendar = Calendar_Frontend_WebDAV_EventTest::getVCalendar(dirname(__FILE__) . '/../../../Import/files/calendarserver_external_invitation.ics');
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
        $event = $this->_converter->toTine20Model($vcalendar);
    
        //var_dump($event->toArray());
    
        $this->assertEquals(Calendar_Model_Event::CLASS_PUBLIC,     $event->class);
        $this->assertEquals('9320E052-6AF0-45E7-9352-04BBEC898D47', $event->uid);
        $this->assertEquals(2, count($event->attendee));
        $this->assertNull($event->organizer);
        $this->assertNotEmpty($event->organizer_email);
        $this->assertNotEmpty($event->organizer_displayname);
        $this->assertEquals('2012-02-27 15:56:00', $event->creation_time->toString(), 'CREATED not taken from ics');
        $this->assertEquals('2012-02-27 15:56:20', $event->last_modified_time, 'DTSTAMP not taken from ics');
        $this->assertTrue($event->hasExternalOrganizer(), 'external organizer expected');
        $this->assertEquals(3, $event->external_seq, 'SEQUENCE not taken from ics');
        
        
        return $event;
    }
    
    /**
     * test converting vcalendar from Lotus Notes to Calendar_Model_Event
     *
     * @return Calendar_Model_Event
     */
    public function testConvertToTine20ModelFromLotusNotes()
    {
        $vcalendar = Calendar_Frontend_WebDAV_EventTest::getVCalendar(dirname(__FILE__) . '/../../../Import/files/lotusnotes_external_invitation.ics');
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
        $event = $this->_converter->toTine20Model($vcalendar);
    
        //var_dump($event->toArray());
    
        $this->assertEquals(Calendar_Model_Event::CLASS_PUBLIC,     $event->class);
        $this->assertEquals('A5C4058C8C5926C8C12579B100622D66-Lotus_Notes_Generated', $event->uid);
        $this->assertEquals(3, count($event->attendee));
        $this->assertNull($event->organizer);
        $this->assertNotEmpty($event->organizer_email);
        $this->assertNotEmpty($event->organizer_displayname);
    
        return $event;
    }
    
    /**
    * test converting vcard from lighting to Calendar_Model_Event (with unrecognized timezone)
    */
    public function testConvertToTine20ModelWithBadTZ()
    {
        $vcalendarStream = Calendar_Frontend_WebDAV_EventTest::getVCalendar(dirname(__FILE__) . '/../../../Import/files/lightning_badTZ.ics', 'r');
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
        $event = $this->_converter->toTine20Model($vcalendarStream);
        
        $this->assertEquals('Europe/Berlin', $event->originator_tz);
    }

    /**
     * test converting vcard from lighting to Calendar_Model_Event (with exotic timezone: Asia/Tehran)
     */
    public function testConvertToTine20ModelWithTehranTZ()
    {
        $vcalendarStream = Calendar_Frontend_WebDAV_EventTest::getVCalendar(dirname(__FILE__) . '/../../../Import/files/lightning_TehranTZ.ics', 'r');
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
        $event = $this->_converter->toTine20Model($vcalendarStream);

        $this->assertEquals('Asia/Tehran', $event->originator_tz);
    }

    /**
     * test converting vcard from lighting to Calendar_Model_Event
     *
     * @return Calendar_Model_Event
     */
    public function testConvertToTine20ModelWithGroupInvitation()
    {
        $smtpConfig = Tinebase_Config::getInstance()->get(Tinebase_Config::SMTP, new Tinebase_Config_Struct())->toArray();
        if (!isset($smtpConfig['primarydomain'])) {
            $this->markTestSkipped('no primary smtp domain configured');
        }
        
        $vcalendar = Calendar_Frontend_WebDAV_EventTest::getVCalendar(dirname(__FILE__) . '/../../../Import/files/lightning.ics');
    
        $vcalendar = preg_replace('/lars@kneschke.de/', 'Users@' . $smtpConfig['primarydomain'], $vcalendar);
    
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
        $event = $this->_converter->toTine20Model($vcalendar);
    
        //var_dump($event->attendee->toArray());
    
        $this->assertEquals(2, count($event->attendee));
        $this->assertContains('group', $event->attendee->user_type);
    
        return $event;
    }
    
   /**
    * test converting vcard with status
    */
    public function testConvertToTine20ModelWithStatus()
    {
        $vcalendar = Calendar_Frontend_WebDAV_EventTest::getVCalendar(dirname(__FILE__) . '/../../../Import/files/lightning.ics', 'r');
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
        
        $vcalendar = str_replace('LOCATION:Hamburg', 'STATUS:CONFIRMED', $vcalendar);
        $event = $this->_converter->toTine20Model($vcalendar);
        $this->assertEquals(Calendar_Model_Event::STATUS_CONFIRMED, $event->status);
        
        $vcalendar = str_replace('STATUS:CONFIRMED', 'STATUS:TENTATIVE', $vcalendar);
        $event = $this->_converter->toTine20Model($vcalendar);
        $this->assertEquals(Calendar_Model_Event::STATUS_TENTATIVE, $event->status);
        
        $vcalendar = str_replace('STATUS:TENTATIVE', 'STATUS:CANCELED', $vcalendar);
        $event = $this->_converter->toTine20Model($vcalendar);
        $this->assertEquals(Calendar_Model_Event::STATUS_CANCELED, $event->status);

        $vcalendar = str_replace('STATUS:CANCELED', 'STATUS:CANCELLED', $vcalendar);
        $event = $this->_converter->toTine20Model($vcalendar);
        $this->assertEquals(Calendar_Model_Event::STATUS_CANCELED, $event->status);
    }
    
    /**
     * test converting vcard from sogo connector to Calendar_Model_Event
     * @return Calendar_Model_Event
     */
    public function _testConvertFromIcalToTine20Model()
    {
        $vcalendarStream = Calendar_Frontend_WebDAV_EventTest::getVCalendar(dirname(__FILE__) . '/../../../Import/files/lightning.ics', 'r');
    
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
    
        $event = $this->_converter->toTine20Model($vcalendarStream);
    
        #var_dump($event->toArray());
    
        $this->assertEquals(Calendar_Model_Event::CLASS_PRIVATE, $event->class);
        $this->assertEquals('Hamburg',                           $event->location);
        $this->assertEquals('Europe/Berlin',                     $event->originator_tz);
        $this->assertEquals("2011-10-04 10:00:00",               (string)$event->dtend);
        $this->assertEquals("2011-10-04 08:00:00",               (string)$event->dtstart);
        $this->assertEquals("2011-10-04 06:45:00",               (string)$event->alarms[0]->alarm_time);
        $this->assertEquals("75",                                (string)$event->alarms[0]->minutes_before);
    
        return $event;
    }
    
    /**
     * test converting vcard from sogo connector to Calendar_Model_Event
     * @return Calendar_Model_Event
     */
    public function testConvertAllDayEventToTine20Model()
    {
        $vcalendarStream = Calendar_Frontend_WebDAV_EventTest::getVCalendar(dirname(__FILE__) . '/../../../Import/files/lightning_allday.ics', 'r');
    
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
    
        $event = $this->_converter->toTine20Model($vcalendarStream);
        
        #var_dump($event->toArray());
        #var_dump($event->dtend);
        
        $this->assertEquals(Calendar_Model_Event::CLASS_PRIVATE, $event->class);
        $this->assertEquals('Hamburg',                           $event->location);
        $this->assertEquals("2011-10-19 21:59:59",               (string)$event->dtend   , 'DTEND mismatch');
        $this->assertEquals("2011-10-18 22:00:00",               (string)$event->dtstart , 'DTSTART mismatch');
        $this->assertTrue($event->is_all_day_event , 'All day event mismatch');
        $this->assertEquals("2011-10-19 00:00:00",               (string)$event->alarms[0]->alarm_time);
    
        return $event;
    }
    
    /**
     * test converting vcard with daily repeating event to Calendar_Model_Event
     * @return Calendar_Model_Event
     */
    public function testConvertRepeatingDailyEventToTine20Model()
    {
        $vcalendarStream = Calendar_Frontend_WebDAV_EventTest::getVCalendar(dirname(__FILE__) . '/../../../Import/files/lightning_repeating_daily.ics', 'r');
    
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
    
        $event = $this->_converter->toTine20Model($vcalendarStream);
    
        #var_dump($event->exdate[3]->recurid->format('hm'));
        #var_dump($event->dtstart->format('hm'));
    
        $this->assertEquals('FREQ=DAILY;UNTIL=2011-10-30 06:00:00', $event->rrule);
        $this->assertEquals(4, count($event->exdate));
        $this->assertEquals($event->uid,            $event->exdate[3]->uid);
        $this->assertEquals("2011-10-08 13:00:00",  (string)$event->exdate[3]->dtend   , 'DTEND mismatch');
        $this->assertEquals("2011-10-08 11:00:00",  (string)$event->exdate[3]->dtstart , 'DTSTART mismatch');
        $this->assertEquals($event->uid . '-' . $event->exdate[3]->dtstart->format('Y-m-d ') . $event->dtstart->format('H:i:s'),  $event->exdate[3]->recurid , 'Recurid mismatch');
        
        return $event;
    }
    
    /**
     * test converting vcard with daily repeating event to Calendar_Model_Event
     * @return Calendar_Model_Event
     */
    public function testConvertRepeatingAllDayDailyEventToTine20Model()
    {
        $vcalendarStream = Calendar_Frontend_WebDAV_EventTest::getVCalendar(dirname(__FILE__) . '/../../../Import/files/apple_caldendar_repeating_allday.ics', 'r');
    
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
    
        $event = $this->_converter->toTine20Model($vcalendarStream);
    
        #var_dump($event->exdate->toArray());
        #var_dump($event->dtstart->format('hm'));
        
        $this->assertEquals('FREQ=DAILY;INTERVAL=1;UNTIL=2011-11-11 23:00:00', $event->rrule, 'until must be converted');
        $this->assertEquals(TRUE, $event->is_all_day_event);
        $this->assertEquals('TRANSPARENT', $event->transp);
        $this->assertEquals('PUBLIC', $event->class);
        $this->assertEquals("2011-11-07 23:00:00", (string) $event->dtstart, 'DTEND mismatch');
        $this->assertEquals("2011-11-08 22:59:59", (string) $event->dtend,   'DTSTART mismatch');
        $this->assertEquals($event->uid . "-2011-11-10 23:00:00", (string) $event->exdate[0]->recurid, 'RECURID fallout mismatch');
        $this->assertEquals($event->uid . "-2011-11-08 23:00:00", (string) $event->exdate[1]->recurid, 'RECURID exdate mismatch');
        
        return $event;
    }
    
    /**
     * test converting vcard with daily repeating event to Calendar_Model_Event
     * @return Calendar_Model_Event
     */
    public function testConvertRepeatingAllDayDailyEventFromTine20Model()
    {
        $event = $this->testConvertRepeatingAllDayDailyEventToTine20Model();
        unset($event->xprops()['imipProperties']);
        foreach(array($event, $event->exdate[1]) as $raw) {
            $raw->creation_time      = new Tinebase_DateTime('2011-11-11 11:11', 'UTC');
            $raw->last_modified_time = new Tinebase_DateTime('2011-11-11 12:12', 'UTC');
            $raw->organizer          = Tinebase_Core::getUser()->contact_id;
        }
        
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
        
        $vevent = $this->_converter->fromTine20Model($event)->serialize();
        
        $this->assertStringContainsString('VERSION:2.0',                                    $vevent, $vevent);
        $this->_assertProdId($vevent);
        $this->assertStringContainsString('CREATED:20111111T111100Z',                       $vevent, $vevent);
        $this->assertStringContainsString('LAST-MODIFIED:20111111T121200Z',                 $vevent, $vevent);
        $this->assertStringContainsString('DTSTAMP:',                                       $vevent, $vevent);
        $this->assertStringContainsString('RRULE:FREQ=DAILY;INTERVAL=1;UNTIL=20111112',     $vevent, $vevent);
        $this->assertStringContainsString('EXDATE;VALUE=DATE:20111111',                     $vevent, $vevent);
        $this->assertStringContainsString('ORGANIZER;CN=', $vevent, $vevent);
    }
    
    /**
     * test converting vcard with daily repeating event to Calendar_Model_Event
     * and merge with existing event
     * @return Calendar_Model_Event
     */
    public function disabled_testConvertRepeatingDailyEventToTine20ModelWithMerge()
    {
        $event = $this->testConvertRepeatingDailyEventToTine20Model();
        
        $vcalendarStream = Calendar_Frontend_WebDAV_EventTest::getVCalendar(dirname(__FILE__) . '/../../../Import/files/lightning_repeating_daily.ics', 'r');
    
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
        
        $event->exdate[3]->attendee[0]->status_authkey = 'TestMe';
        
        $updatedEvent = $this->_converter->toTine20Model($vcalendarStream, clone $event);
    
        $this->assertTrue(! empty($updatedEvent->exdate[3]->attendee[0]->status_authkey));
        $this->assertEquals($event->exdate[3]->attendee[0]->status_authkey, $updatedEvent->exdate[3]->attendee[0]->status_authkey);
    
        return $event;
    }
    
    /**
     * test converting vcard from sogo connector to Calendar_Model_Event 
     */
    public function testConvertToTine20ModelWithUpdate()
    {
        $vcalendarStream = Calendar_Frontend_WebDAV_EventTest::getVCalendar(dirname(__FILE__) . '/../../../Import/files/lightning.ics', 'r');
        
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
        
        $event = $this->_converter->toTine20Model($vcalendarStream);
        
        // status_authkey must be kept after second convert
        $event->attendee[0]->quantity = 10;
        
        $vcalendar = Calendar_Frontend_WebDAV_EventTest::getVCalendar(dirname(__FILE__) . '/../../../Import/files/lightning.ics');
        
        // remove alarm part from vcalendar
        $vcalendar = preg_replace('/BEGIN:VALARM.*END:VALARM(\n|\r\n)/s', '', $vcalendar);
        
        // add a sequence
        $vcalendar = preg_replace('/DTSTAMP:20111007T160719Z(\n|\r\n)/s', "DTSTAMP:20121007T160719Z\nSEQUENCE:5\n", $vcalendar);
        
        $event = $this->_converter->toTine20Model($vcalendar, $event, array(
            Calendar_Convert_Event_VCalendar_Abstract::OPTION_USE_SERVER_MODLOG => true
        ));
        
        $this->assertEquals(10, $event->attendee[0]->quantity);
        $this->assertTrue($event->alarms instanceof Tinebase_Record_RecordSet);
        $this->assertEquals(0, count($event->alarms));
        $this->assertEquals(1, $event->seq, 'seq should be preserved');
        $this->assertEquals('2011-10-07 16:07:19', $event->last_modified_time->toString(), 'last_modified_time should be preserved');
    }

    #[\PHPUnit\Framework\Attributes\Depends('testConvertToTine20Model')]
    public function testConvertFromTine20Model()
    {
        $event = $this->testConvertToTine20Model();
        $event->creation_time      = new Tinebase_DateTime('2011-11-11 11:11', 'UTC');
        $event->last_modified_time = new Tinebase_DateTime('2011-11-11 12:12', 'UTC');
        $event->attendee = new Tinebase_Record_RecordSet('Calendar_Model_Attender');
        
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
        
        $vevent = $this->_converter->fromTine20Model($event)->serialize();
        $this->_assertProdId($vevent);
        $this->assertStringContainsString('VERSION:2.0',                      $vevent, $vevent);
        $this->assertStringContainsString('CREATED:20111111T111100Z',         $vevent, $vevent);
        $this->assertStringContainsString('LAST-MODIFIED:20111111T121200Z',   $vevent, $vevent);
        $this->assertStringContainsString('DTSTAMP:',                         $vevent, $vevent);
        $this->assertStringContainsString('TZID:Europe/Berlin',               $vevent, $vevent);
        $this->assertStringContainsString('UID:' . $event->uid,               $vevent, $vevent);
        $this->assertStringContainsString('LOCATION:' . $event->location,     $vevent, $vevent);
        $this->assertStringContainsString('CLASS:PRIVATE',                    $vevent, $vevent);
        $this->assertStringContainsString('TZOFFSETFROM:+0100',  $vevent, $vevent);
        $this->assertStringContainsString('TZOFFSETTO:+0200',    $vevent, $vevent);
        $this->assertStringContainsString('TZNAME:CEST',         $vevent, $vevent);
        $this->assertStringContainsString('TZOFFSETFROM:+0200',  $vevent, $vevent);
        $this->assertStringContainsString('TZOFFSETTO:+0100',    $vevent, $vevent);
        $this->assertStringContainsString('TZNAME:CET',          $vevent, $vevent);
        $this->assertStringContainsString('CATEGORIES:CATEGORY 1,CATEGORY 2', $vevent, $vevent);
        $this->assertStringNotContainsString('X-MOZ-LASTACK', $vevent, $vevent);
    }

    protected function _assertProdId(string $vevent)
    {
        $this->assertStringContainsString('PRODID:-//'
            . Tinebase_Config::getInstance()->get(Tinebase_Config::BRANDING_TITLE)
            . '//Calendar V', $vevent, $vevent);
    }
    
    #[\PHPUnit\Framework\Attributes\Depends('testConvertToTine20Model')]
    public function testConvertFromTine20ModelWithCurrentUserAsAttendee()
    {
        $event = $this->testConvertToTine20Model();
        $event->creation_time      = new Tinebase_DateTime('2011-11-11 11:11', 'UTC');
        $event->last_modified_time = new Tinebase_DateTime('2011-11-11 12:12', 'UTC');
        $event->attendee->addRecord(new Calendar_Model_Attender(array(
            'user_id'   => Tinebase_Core::getUser()->contact_id,
            'user_type' => Calendar_Model_Attender::USERTYPE_USER,
            'role'      => Calendar_Model_Attender::ROLE_REQUIRED,
            'status'    => Calendar_Model_Attender::STATUS_ACCEPTED
        )));
        
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
        
        $vevent = $this->_converter->fromTine20Model($event)->serialize();
        // var_dump($vevent);
        // required fields
        $this->assertStringContainsString('VERSION:2.0',                               $vevent, $vevent);
        $this->_assertProdId($vevent);
        $this->assertStringContainsString('CREATED:20111111T111100Z',                  $vevent, $vevent);
        $this->assertStringContainsString('LAST-MODIFIED:20111111T121200Z',            $vevent, $vevent);
        $this->assertStringContainsString('DTSTAMP:',                                  $vevent, $vevent);
        $this->assertStringContainsString('TZID:Europe/Berlin',               $vevent, $vevent);
        $this->assertStringContainsString('UID:' . $event->uid,               $vevent, $vevent);
        $this->assertStringContainsString('LOCATION:' . $event->location,     $vevent, $vevent);
        $this->assertStringContainsString('CLASS:PRIVATE',                    $vevent, $vevent);
        $this->assertStringContainsString('TRIGGER;VALUE=DURATION:-PT1H15M',  $vevent, $vevent);
        $this->assertStringContainsString('TZOFFSETFROM:+0100',  $vevent, $vevent);
        $this->assertStringContainsString('TZOFFSETTO:+0200',  $vevent, $vevent);
        $this->assertStringContainsString('TZNAME:CEST',  $vevent, $vevent);
        $this->assertStringContainsString('TZOFFSETFROM:+0200',  $vevent, $vevent);
        $this->assertStringContainsString('TZOFFSETTO:+0100',  $vevent, $vevent);
        $this->assertStringContainsString('TZNAME:CET',  $vevent, $vevent);
        
    }
    
    #[\PHPUnit\Framework\Attributes\Depends('testConvertAllDayEventToTine20Model')]
    public function testConvertFromAllDayEventTine20Model()
    {
        $event = $this->testConvertAllDayEventToTine20Model();
        $event->creation_time      = new Tinebase_DateTime('2011-11-11 11:11', 'UTC');
        $event->last_modified_time = new Tinebase_DateTime('2011-11-11 12:12', 'UTC');
        $event->attendee->addRecord(new Calendar_Model_Attender(array(
            'user_id'   => Tinebase_Core::getUser()->contact_id,
            'user_type' => Calendar_Model_Attender::USERTYPE_USER,
            'role'      => Calendar_Model_Attender::ROLE_REQUIRED,
            'status'    => Calendar_Model_Attender::STATUS_ACCEPTED
        )));
        
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
        
        $vevent = $this->_converter->fromTine20Model($event)->serialize();
        // var_dump($vevent);
        // required fields
        $this->assertStringContainsString('VERSION:2.0',                                    $vevent, $vevent);
        $this->_assertProdId($vevent);
        $this->assertStringContainsString('CREATED:20111111T111100Z',         $vevent, $vevent);
        $this->assertStringContainsString('LAST-MODIFIED:20111020T144539Z',   $vevent, $vevent);
        $this->assertStringContainsString('DTSTAMP:20111020T144539Z',         $vevent, $vevent);
        $this->assertStringContainsString('DTSTART;VALUE=DATE:20111019',      $vevent, $vevent);
        $this->assertStringContainsString('DTEND;VALUE=DATE:20111020',        $vevent, $vevent);
        $this->assertStringContainsString('TZID:Europe/Berlin',               $vevent, $vevent);
        $this->assertStringContainsString('UID:' . $event->uid,               $vevent, $vevent);
        $this->assertStringContainsString('LOCATION:' . $event->location,     $vevent, $vevent);
        $this->assertStringContainsString('CLASS:PRIVATE',                    $vevent, $vevent);
        $this->assertStringContainsString('TRIGGER;VALUE=DATE-TIME:20111019T000000Z',  $vevent, $vevent);
        $this->assertStringContainsString('TZOFFSETFROM:+0100',  $vevent, $vevent);
        $this->assertStringContainsString('TZOFFSETTO:+0200',    $vevent, $vevent);
        $this->assertStringContainsString('TZNAME:CEST',         $vevent, $vevent);
        $this->assertStringContainsString('TZOFFSETFROM:+0200',  $vevent, $vevent);
        $this->assertStringContainsString('TZOFFSETTO:+0100',    $vevent, $vevent);
        $this->assertStringContainsString('TZNAME:CET',          $vevent, $vevent);
        
    }

    #[\PHPUnit\Framework\Attributes\Depends('testConvertToTine20Model')]
    public function testConvertRepeatingEventFromTine20Model()
    {
        $event = $this->testConvertRepeatingDailyEventToTine20Model();
        $event->creation_time          = new Tinebase_DateTime('2011-11-11 11:11', 'UTC');
        $event->last_modified_time     = new Tinebase_DateTime('2011-11-11 12:12', 'UTC');
        $event->exdate->creation_time  = new Tinebase_DateTime('2011-11-11 11:11', 'UTC');
        
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
        
        $vevent = $this->_converter->fromTine20Model($event)->serialize();
        $this->assertStringContainsString('VERSION:2.0', $vevent, $vevent);
        $this->_assertProdId($vevent);
        $this->assertStringContainsString('CREATED:20111111T111100Z',                  $vevent, $vevent);
        $this->assertStringContainsString('LAST-MODIFIED:20111111T121200Z',            $vevent, $vevent);
        $this->assertStringContainsString('DTSTAMP:',                                  $vevent, $vevent);
        $this->assertStringContainsString('RRULE:FREQ=DAILY;UNTIL=20111030T060000Z',   $vevent, $vevent);
        $this->assertStringContainsString('EXDATE:20111005T080000Z',      $vevent, $vevent);
        $this->assertStringContainsString('EXDATE:20111006T080000Z',      $vevent, $vevent);
        $this->assertStringContainsString('EXDATE:20111007T080000Z',      $vevent, $vevent);
        $this->assertStringContainsString('TZID:Europe/Berlin',           $vevent, $vevent);
        $this->assertStringContainsString('UID:' . $event->uid,           $vevent, $vevent);
        $this->assertStringContainsString('LOCATION:' . $event->location, $vevent, $vevent);
        $this->assertStringContainsString('CLASS:PRIVATE',                $vevent, $vevent);
    }
    
    public function testConvertFromTine20ModelWithCustomAlarm()
    {
        $event = $this->testConvertToTine20Model();
        $event->creation_time      = new Tinebase_DateTime('2011-11-11 11:11', 'UTC');
        $event->last_modified_time = new Tinebase_DateTime('2011-11-11 12:12', 'UTC');
        $event->organizer          = Tinebase_Core::getUser()->contact_id;
        
        $event->alarms = new Tinebase_Record_RecordSet('Tinebase_Model_Alarm', array(array(
            'model'            => 'Calendar_Model_Event',
            'alarm_time'       => '2011-10-04 07:10:00',
            'minutes_before'   => Tinebase_Model_Alarm::OPTION_CUSTOM
        )));
        
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
        
        $vevent = $this->_converter->fromTine20Model($event)->serialize();
        #var_dump($vevent);
        $this->assertStringContainsString('TRIGGER;VALUE=DATE-TIME:20111004T071000Z',        $vevent, $vevent);
    }
    
    public function testConvertFromTine20ModelWithStatus()
    {
        $event = $this->testConvertToTine20Model();
        $event->creation_time      = new Tinebase_DateTime('2011-11-11 11:11', 'UTC');
        $event->last_modified_time = new Tinebase_DateTime('2011-11-11 12:12', 'UTC');
        $event->organizer          = Tinebase_Core::getUser()->contact_id;
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
        
        $event->status = Calendar_Model_Event::STATUS_CONFIRMED;
        $vevent = $this->_converter->fromTine20Model($event)->serialize();
        #var_dump($vevent);
        $this->assertStringContainsString('STATUS:CONFIRMED',        $vevent, $vevent);
        
        $event->is_deleted = 1;
        $vevent = $this->_converter->fromTine20Model($event)->serialize();
        #var_dump($vevent);
        $this->assertStringContainsString('STATUS:CANCELLED',        $vevent, $vevent);
    }
    
    public function testConvertToTine20ModelWithCustomAlarm()
    {
        $vcalendar = Calendar_Frontend_WebDAV_EventTest::getVCalendar(dirname(__FILE__) . '/../../../Import/files/event_with_custom_alarm.ics');
        
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
        
        $event = $this->_converter->toTine20Model($vcalendar);
        
        $this->assertTrue($event->alarms instanceof Tinebase_Record_RecordSet);
        $this->assertEquals(1, count($event->alarms));
        
        $alarm = $event->alarms->getFirstRecord();
        
        $this->assertEquals(Tinebase_Model_Alarm::OPTION_CUSTOM, $alarm->minutes_before);
        $this->assertEquals('2012-02-14 17:00:00', $alarm->alarm_time->toString());
    }
    
    /**
     * testConvertFromGoogleToTine20Model
     * 
     * @see 0006110: handle iMIP messages from outlook
     */
    public function testConvertFromGoogleToTine20Model()
    {
        $event = $this->_convertHelper(dirname(__FILE__) . '/../../../Import/files/invite_google.ics');
        
        $this->assertEquals('133st5tjius426l9n1k1sil5rk@google.com', $event->uid);
        $this->assertEquals('Test-Termin aus Google an Tine20', $event->summary);
        $this->assertEquals('REQUEST', $this->_converter->getMethod());
    }

    /**
     * testConvertExdateRequest
     * 
     * @see 0009598: imip invitation mails show js error (in Felamimail)
     */
    public function testConvertExdateRequest()
    {
        $vcalendarStream = Calendar_Frontend_WebDAV_EventTest::getVCalendar(dirname(__FILE__) . '/../../../Import/files/request_exdate.ics', 'r');
        
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
        
        $event = $this->_converter->toTine20Model($vcalendarStream);
        
        $this->assertEquals('meeting Philipp / Lars', $event->summary, print_r($event->toArray(), true));
    }

    /**
     * testConvertWithInvalidAlarmTime
     * 
     * @see 0010058: vevent with lots of exdates leads alarm saving failure
     */
    public function testConvertWithInvalidAlarmTime()
    {
        $savedEvent = $this->_saveIcsEvent('invalid_alarm_time.ics');
        $this->assertEquals(104, count($savedEvent->exdate), print_r($savedEvent->toArray(), true));
        $this->assertEquals(2, count($savedEvent->alarms), print_r($savedEvent->toArray(), true));
    }
    
    /**
     * save ics test event
     * 
     * @param string $filename
     * @param string $client
     * @return Calendar_Model_Event
     */
    protected function _saveIcsEvent($filename, $client = Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC)
    {
        $vcalendarStream = Calendar_Frontend_WebDAV_EventTest::getVCalendar(dirname(__FILE__) . '/../../../Import/files/' . $filename, 'r');
        
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory($client);
        
        $event = $this->_converter->toTine20Model($vcalendarStream);
        
        return Calendar_Controller_MSEventFacade::getInstance()->create($event);
    }

    /**
     * testRruleWithBysetpos
     * 
     * @see 0010058: vevent with lots of exdates leads alarm saving failure
     */
    public function testRruleWithBysetpos()
    {
        $savedEvent = $this->_saveIcsEvent('outlook_bysetpos.ics');
        
        $this->assertEquals(1, $savedEvent->rrule->bymonthday, print_r($savedEvent->toArray(), true));
        $this->assertTrue(! isset($savedEvent->rrule->byday), print_r($savedEvent->toArray(), true));
    }
    
    /**
     * testLongSummary
     * 
     * @see 0010120: shorten long event summaries
     */
    public function testLongSummary()
    {
        $savedEvent = $this->_saveIcsEvent('iphone_longsummary.ics');
        
        $this->assertStringContainsString("immer im Voraus vereinbart.\nBezahlt haben sie letztes mal",
            $savedEvent->summary, print_r($savedEvent->toArray(), true));
        $this->assertTrue(empty($savedEvent->description), print_r($savedEvent->toArray(), true));
    }
    
    /**
     * testRruleUntilAtDtstartForAllDayEvent
     */
    public function testRruleUntilAtDtstartForAllDayEvent()
    {
        $savedEvent = $this->_saveIcsEvent('rrule_until_at_dtstart_allday.ics');
        
        $this->assertTrue(true, 'no exception should be thrown ;-)');
    }
    
    /**
     * testInvalidUtf8
     */
    public function testInvalidUtf8()
    {
        $savedEvent = $this->_saveIcsEvent('invalid_utf8.ics');
        $this->assertStringContainsString('Hoppegarten Day', $savedEvent->summary);
    }
    
    /**
     * testLongLocation
     */
    public function testLongLocation()
    {
        $savedEvent = $this->_saveIcsEvent('iphone_longlocation.ics');
        
        $this->assertStringContainsString('1. Rufen Sie folgende Seite auf: https://xxxxxxxxxxxxxx.webex.',
            $savedEvent->location, print_r($savedEvent->toArray(), true));
        $this->assertStringContainsString("und Ihre E-Mail-Adresse ein.; geben Sie das Meeting-Passwort ein: xxxx",
            $savedEvent->location, print_r($savedEvent->toArray(), true));
    }

    /**
     * test4ByteUTF8Summary
     */
    public function test4ByteUTF8Summary()
    {
        $savedEvent = $this->_saveIcsEvent('utf8mb4_summary.ics');
        
        $this->assertStringContainsString('Mail an Frau LaLiLoLu ging am 4.11 raus, dass du später zur Ralf Sitzung kommst (joda)', $savedEvent->summary);
    }

    /**
     * testEmptyCategories
     */
    public function testEmptyCategories()
    {
        $savedEvent = $this->_saveIcsEvent('empty_categories.ics', Calendar_Convert_Event_VCalendar_Factory::CLIENT_MACOSX);
        
        $this->assertEquals('Flug nach Hamburg', $savedEvent->summary);
    }
    
    /**
     * testEmptyAttenderNameAndBrokenEmail
     */
    public function testEmptyAttenderNameAndBrokenEmail()
    {
        $savedEvent = $this->_saveIcsEvent('attender_empty_name.ics', Calendar_Convert_Event_VCalendar_Factory::CLIENT_MACOSX);
        
        $this->assertEquals('Telko axel', $savedEvent->summary);
    }

    /**
     * @see 0011130: handle bad originator timzone in VCALENDAR converter
     */
    public function testBrokenTimezoneInTineEvent()
    {
        $event = $this->testConvertRepeatingAllDayDailyEventToTine20Model();
        $event->originator_tz = 'AWSTTTT'; // Australian Western Standard Time TTT

        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);

        $vevent = $this->_converter->fromTine20Model($event)->serialize();
        self::assertStringContainsString('TZID:' . Tinebase_Core::getUserTimezone(), $vevent);
    }

    /**
     * testConvertWithAtInUid
     */
    public function testConvertWithAtInUid()
    {
        $savedEvent = $this->_saveIcsEvent('simple_at_in_id.ics', Calendar_Convert_Event_VCalendar_Factory::CLIENT_THUNDERBIRD);

        $ics = $this->_converter->fromTine20Model($savedEvent);
        self::assertStringContainsString('UID:5aaratdeecgjat4cbjpif5dvms@google', $ics->serialize());
    }

    public function testExternalInvitationSeqBeforeOrganizer()
    {
        $event = $this->_convertHelper(__DIR__ . '/../../../Frontend/files/external_invitation_seq_before_organizer.ics');
        $this->assertEquals(2, $event->external_seq);
    }

    /**
     * online meetings of an invitation: CONFERENCE (RFC 7986) and the meeting link of Teams invitations
     */
    public function testConvertConferenceToTine20Model(): Calendar_Model_Event
    {
        $ics = implode("\r\n", [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//tine//conference test//EN',
            'BEGIN:VEVENT',
            'UID:conference-test-' . Tinebase_Record_Abstract::generateUID(8),
            'DTSTAMP:20261207T100000Z',
            'DTSTART:20261208T100000Z',
            'DTEND:20261208T110000Z',
            'SUMMARY:online meeting',
            'CONFERENCE;VALUE=URI;FEATURE=VIDEO;LABEL=Join meeting:https://meet.example.org/abc-defg-hij',
            'CONFERENCE;VALUE=URI;FEATURE=PHONE,AUDIO;LABEL=Dial-in:tel:+49-40-123456',
            // the same link twice: only once
            'CONFERENCE;VALUE=URI;FEATURE=VIDEO:https://meet.example.org/abc-defg-hij',
            'X-MICROSOFT-SKYPETEAMSMEETINGURL:https://teams.microsoft.com/l/meetup-join/19%3ameeting_abc/0',
            'END:VEVENT',
            'END:VCALENDAR',
            '',
        ]);
        $this->_converter = Calendar_Convert_Event_VCalendar_Factory::factory(
            Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
        $event = $this->_converter->toTine20Model($ics);

        $this->assertSame([
            ['uri' => 'https://meet.example.org/abc-defg-hij', 'label' => 'Join meeting', 'type' => 'video'],
            ['uri' => 'tel:+49-40-123456', 'label' => 'Dial-in', 'type' => 'phone'],
            ['uri' => 'https://teams.microsoft.com/l/meetup-join/19%3ameeting_abc/0', 'label' => 'Microsoft Teams',
                'type' => 'video'],
        ], $event->{Calendar_Model_Event::FLD_CONFERENCE});

        return $event;
    }

    public function testConvertConferenceFromTine20Model(): void
    {
        $event = $this->testConvertConferenceToTine20Model();
        $event->creation_time = new Tinebase_DateTime('2026-12-07 10:00', 'UTC');
        $event->last_modified_time = new Tinebase_DateTime('2026-12-07 10:00', 'UTC');
        $event->attendee = new Tinebase_Record_RecordSet(Calendar_Model_Attender::class);

        $vevent = $this->_converter->fromTine20Model($event)->serialize();
        // unfold the lines
        $vevent = str_replace("\r\n ", '', $vevent);

        $this->assertStringContainsString(
            'CONFERENCE;VALUE=URI;FEATURE=VIDEO;LABEL=Join meeting:https://meet.example.org/abc-defg-hij', $vevent);
        $this->assertStringContainsString('CONFERENCE;VALUE=URI;FEATURE=PHONE;LABEL=Dial-in:tel:+49-40-123456', $vevent);
        $this->assertStringContainsString('CONFERENCE;VALUE=URI;FEATURE=VIDEO;LABEL=Microsoft Teams:'
            . 'https://teams.microsoft.com/l/meetup-join/19%3ameeting_abc/0', $vevent);
        $this->assertSame(3, substr_count($vevent, 'CONFERENCE;'), $vevent);
        // the property of the invitation is kept (iMIP reply)
        $this->assertSame(1, substr_count($vevent, 'X-MICROSOFT-SKYPETEAMSMEETINGURL:'), $vevent);
    }

    public function testConvertConferenceKeptWithoutConferenceProperty(): void
    {
        $event = $this->testConvertConferenceToTine20Model();
        // e.g. a CalDAV client without CONFERENCE support sends the event back
        $ics = implode("\r\n", [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//tine//conference test//EN',
            'BEGIN:VEVENT',
            'UID:' . $event->uid,
            'DTSTAMP:20261207T100000Z',
            'DTSTART:20261208T100000Z',
            'DTEND:20261208T110000Z',
            'SUMMARY:online meeting',
            'END:VEVENT',
            'END:VCALENDAR',
            '',
        ]);
        $updated = $this->_converter->toTine20Model($ics, clone $event);

        $this->assertSame($event->{Calendar_Model_Event::FLD_CONFERENCE},
            $updated->{Calendar_Model_Event::FLD_CONFERENCE});
    }
}
