<?php
/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     Calendar
 * @license     https://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2011-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 *
 * @todo        add test testOrganizerSendBy
 * @todo extend Calendar_TestCase
 */

/**
 * Test class for Calendar_Frontend_iMIP
 */
class Calendar_Frontend_iMIPTest extends TestCase
{
    /**
     * iMIP frontent to be tested
     * 
     * @var Calendar_Frontend_iMIP
     */
    protected $_iMIPFrontend = NULL;
    
    /**
    * email test class
    *
    * @var Felamimail_Controller_MessageTest
    */
    protected $_emailTestClass;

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

        Calendar_Controller_Event::getInstance()->sendNotifications(true);
        
        Calendar_Config::getInstance()->set(Calendar_Config::DISABLE_EXTERNAL_IMIP, false);

        $this->_iMIPFrontend = new Calendar_Frontend_iMIP();
        Calendar_Frontend_iMIP::$doIMIPSpoofProtection = false;
        
        try {
            $this->_emailTestClass = new Felamimail_Controller_MessageTest('setUp');
            $this->_emailTestClass->setup();
        } catch (Exception $e) {
            // do nothing
        }

        parent::setUp();
    }

    /**
     * Tears down the fixture
     * This method is called after a test is executed.
     *
     * @access protected
     */
    protected function tearDown(): void
    {
        Calendar_Frontend_iMIP::$doIMIPSpoofProtection = true;

        Calendar_Controller_Event::getInstance()->sendNotifications(false);
        
        if ($this->_emailTestClass instanceof Felamimail_Controller_MessageTest) {
            $this->_emailTestClass->tearDown();
        }

        parent::tearDown();

        // remove instance to prevent acl pollution
        Admin_Controller_EmailAccount::destroyInstance();
        Calendar_Controller_Event::unsetInstance();
        // tests switch the user: the facade keeps the calendar user (and the event controller) of its creation
        Calendar_Controller_MSEventFacade::unsetInstance();
    }

    public function testInviteExceptionThenSeries()
    {
        $sharedContainer = $this->_getTestContainer('Calendar', Calendar_Model_Event::class, true);
        $event = $this->_getEvent();
        $event->organizer = null;
        $event->organizer_email = 'l.kneschke@caldav.org';
        $event->organizer_type = Calendar_Model_Event::ORGANIZER_TYPE_EMAIL;
        $event->dtstart = Tinebase_DateTime::now()->setTime(10, 0);
        $event->dtend = $event->dtstart->getClone()->setTime(11, 0);
        $event->rrule = 'FREQ=DAILY;INTERVAL=1;UNTIL=' . $event->dtend->getClone()->addDay(5)->toString();
        $event->container_id = $sharedContainer;
        $event->attendee->removeRecord($event->attendee->find('user_id', Tinebase_Core::getUser()->contact_id));
        $attendee = $event->attendee->find('user_id', $this->_personas['sclever']->contact_id);
        $event->attendee->removeRecord($attendee);

        $calCtrl = Calendar_Controller_Event::getInstance();
        $calCtrl->getBackend()->externalOrganizerEventsSkipAclCheck(true);
        $this->_addCleanup(fn() =>  $calCtrl->getBackend()->externalOrganizerEventsSkipAclCheck(false));
        $calCtrl->sendNotifications(false);

        $createdEvent = $calCtrl->create($event);

        $exceptions = new Tinebase_Record_RecordSet(Calendar_Model_Event::class);
        $nextOccurance = Calendar_Model_Rrule::computeNextOccurrence($createdEvent, $exceptions, $createdEvent->dtend->getClone());
        $nextOccurance->dtstart->addMinute(30);
        $nextOccurance->dtend->addMinute(30);
        $nextOccurance->attendee->addRecord($attendee);
        $exception1 = $calCtrl->createRecurException($nextOccurance);
        $exceptions->addRecord($exception1);

        $refMeth = new ReflectionMethod(Calendar_Controller_EventNotifications::class, '_createVCalendar');
        // be aware of $component->{'ORGANIZER'}->add('SENT-BY', 'mailto:' . $updater->accountEmailAddress); .... relevant?
        // exception1
        $vcalendar = $refMeth->invoke(Calendar_Controller_EventNotifications::getInstance(), $calCtrl->get($exception1->getId()), Calendar_Model_iMIP::METHOD_REQUEST, Tinebase_Core::getUser(), $attendee)->serialize();

        $createdEvent = $calCtrl->get($createdEvent->getId());
        $nextOccurance = Calendar_Model_Rrule::computeNextOccurrence($createdEvent, $exceptions, $exception1->dtend->getClone());
        $nextOccurance->dtstart->addMinute(45);
        $nextOccurance->dtend->addMinute(45);
        $nextOccurance->attendee->addRecord($attendee);
        $exception2 = $calCtrl->createRecurException($nextOccurance);

        // exception2
        $vcalendar1 = $refMeth->invoke(Calendar_Controller_EventNotifications::getInstance(), $calCtrl->get($exception2->getId()), Calendar_Model_iMIP::METHOD_REQUEST, Tinebase_Core::getUser(), $attendee)->serialize();

        $createdEvent->attendee->addRecord($attendee);
        $createdEvent = $calCtrl->update($createdEvent);
        // whole series
        $vcalendar2 = $refMeth->invoke(Calendar_Controller_EventNotifications::getInstance(), $createdEvent, Calendar_Model_iMIP::METHOD_REQUEST, Tinebase_Core::getUser(), $attendee)->serialize();

        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(false);
        Tinebase_TransactionManager::getInstance()->rollBack();
        $this->_transactionId = Tinebase_TransactionManager::getInstance()->startTransaction(Tinebase_Core::getDb());

        Tinebase_Core::set(Tinebase_Core::USER, $this->_personas['sclever']);
        $iMIP = new Calendar_Model_iMIP([
            'id'             => Tinebase_Record_Abstract::generateUID(),
            'ics'            => (string)$vcalendar,
            'method'         => 'REQUEST',
            'originator'     => 'l.kneschke@caldav.org',
        ]);
        $this->_iMIPFrontend->process($iMIP);
        $firstEvent = $calCtrl->get($iMIP->events->getFirstRecord()->getId());

        $this->assertSame($exception1->dtstart->toString(), $firstEvent->dtstart->toString());
        $this->assertTrue($firstEvent->isRecurException());
        $this->assertSame($exception1->recurid, $firstEvent->recurid);
        $this->assertSame($exception1->uid, $firstEvent->uid);
        $this->assertNull($firstEvent->base_event_id);

        $iMIP = new Calendar_Model_iMIP([
            'id'             => Tinebase_Record_Abstract::generateUID(),
            'ics'            => (string)$vcalendar1,
            'method'         => 'REQUEST',
            'originator'     => 'l.kneschke@caldav.org',
        ]);
        $this->_iMIPFrontend->process($iMIP);
        $secondEvent = $calCtrl->get($iMIP->events->getFirstRecord()->getId());

        $this->assertSame($exception2->dtstart->toString(), $secondEvent->dtstart->toString());
        $this->assertSame($exception2->recurid, $secondEvent->recurid);
        $this->assertSame($exception2->uid, $secondEvent->uid);
        $this->assertTrue($secondEvent->isRecurException());
        $this->assertNull($secondEvent->base_event_id);


        $firstEvent = $calCtrl->get($firstEvent->getId());
        $this->assertSame($secondEvent->uid, $firstEvent->uid);
        $this->assertNotSame($secondEvent->getId(), $firstEvent->getId());
        $this->assertNotSame($secondEvent->dtstart->toString(), $firstEvent->dtstart->toString());
        $this->assertNotSame($secondEvent->recurid, $firstEvent->recurid);


        $iMIP = new Calendar_Model_iMIP([
            'id'             => Tinebase_Record_Abstract::generateUID(),
            'ics'            => (string)$vcalendar2,
            'method'         => 'REQUEST',
            'originator'     => 'l.kneschke@caldav.org',
        ]);
        $this->_iMIPFrontend->process($iMIP);
        $this->assertSame(1, $iMIP->events->count());
        $iMIPEvent = $iMIP->getExistingEvent($iMIP->getEvents()->getFirstRecord());
        $this->assertSame(2, $iMIPEvent->exdate->count());
        $iMIPException1 = $calCtrl->get($iMIPEvent->exdate->getFirstRecord()->getId());
        $iMIPException2 = $calCtrl->get($iMIPEvent->exdate->getLastRecord()->getId());

        $this->assertSame($createdEvent->dtstart->toString(), $iMIPEvent->dtstart->toString());
        $this->assertSame($firstEvent->dtstart->toString(), $iMIPException1->dtstart->toString());
        $this->assertSame($firstEvent->getId(), $iMIPException1->getId());
        $this->assertSame($secondEvent->dtstart->toString(), $iMIPException2->dtstart->toString());
        $this->assertSame($secondEvent->getId(), $iMIPException2->getId());
    }

    public function testExternalIMIPViews()
    {
        $externalContact = Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
            'email' => 'external@domain.tld',
        ]));
        $externalContact1 = Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
            'email' => 'external1@domain.tld',
        ]));
        $sharedContainer = $this->_getTestContainer('Calendar', Calendar_Model_Event::class, true);
        $event = $this->_getEvent();
        $event->dtstart = Tinebase_DateTime::now()->setTime(10, 0);
        $event->dtend = $event->dtstart->getClone()->setTime(11, 0);
        $event->rrule = 'FREQ=DAILY;INTERVAL=1;UNTIL=' . $event->dtend->getClone()->addDay(5)->toString();
        $event->container_id = $sharedContainer;
        $event->attendee->addRecord(new Calendar_Model_Attender([
            'user_id'        => $externalContact1->getId(),
            'user_type'      => Calendar_Model_Attender::USERTYPE_USER,
            'role'           => Calendar_Model_Attender::ROLE_REQUIRED,
        ]));

        $calCtrl = Calendar_Controller_Event::getInstance();
        $calCtrl->sendNotifications(false);
        $createdEvent = $calCtrl->create($event);
        $attendee = $createdEvent->attendee->find('user_id', $externalContact1->getId());

        $exceptions = new Tinebase_Record_RecordSet(Calendar_Model_Event::class);
        $nextOccurance = Calendar_Model_Rrule::computeNextOccurrence($createdEvent, $exceptions, $createdEvent->dtend->getClone());
        $nextOccurance->attendee->addRecord(new Calendar_Model_Attender([
            'user_id'        => $externalContact->getId(),
            'user_type'      => Calendar_Model_Attender::USERTYPE_USER,
            'role'           => Calendar_Model_Attender::ROLE_REQUIRED,
        ]));
        $exception1 = $calCtrl->createRecurException($nextOccurance);
        $exceptions->addRecord($exception1);

        $nextOccurance = Calendar_Model_Rrule::computeNextOccurrence($calCtrl->get($createdEvent->getId()), $exceptions, $nextOccurance->dtend->getClone());
        $nextOccurance->attendee->addRecord(new Calendar_Model_Attender([
            'user_id'        => $externalContact->getId(),
            'user_type'      => Calendar_Model_Attender::USERTYPE_USER,
            'role'           => Calendar_Model_Attender::ROLE_REQUIRED,
        ]));
        $exception2 = $calCtrl->createRecurException($nextOccurance);

        $refMeth = new ReflectionMethod(Calendar_Controller_EventNotifications::class, '_createVCalendar');
        $vcalendar = $refMeth->invoke(Calendar_Controller_EventNotifications::getInstance(), $calCtrl->get($createdEvent->getId()), Calendar_Model_iMIP::METHOD_REQUEST, Tinebase_Core::getUser(), $attendee)->serialize();

        $converter = new Calendar_Convert_Event_VCalendar2_Abstract();
        $imipEvent = $converter->toTine20Models($vcalendar)->getFirstRecord();
        $this->assertSame($createdEvent->uid, $imipEvent->uid);
        $this->assertSame($createdEvent->dtstart->toString(), $imipEvent->dtstart->toString());
        $this->assertSame(2, $imipEvent->exdate->count());

        $exception1Attendee = $exception1->attendee->find('user_id', $externalContact->getId());
        $vcalendarEx1 = $refMeth->invoke(Calendar_Controller_EventNotifications::getInstance(),$exception1, Calendar_Model_iMIP::METHOD_REQUEST, Tinebase_Core::getUser(), $exception1Attendee)->serialize();

        $imipEvent = $converter->toTine20Models($vcalendarEx1)->getFirstRecord();
        $this->assertSame($exception1->uid, $imipEvent->uid);
        $this->assertSame($exception1->dtstart->toString(), $imipEvent->dtstart->toString());
        $this->assertEmpty($imipEvent->exdate);

        $exception2Attendee = $exception2->attendee->find('user_id', $externalContact->getId());
        $vcalendarEx2 = $refMeth->invoke(Calendar_Controller_EventNotifications::getInstance(),$exception2, Calendar_Model_iMIP::METHOD_REQUEST, Tinebase_Core::getUser(), $exception2Attendee)->serialize();

        $imipEvent = $converter->toTine20Models($vcalendarEx2)->getFirstRecord();
        $this->assertSame($exception2->uid, $imipEvent->uid);
        $this->assertSame($exception2->dtstart->toString(), $imipEvent->dtstart->toString());
        $this->assertEmpty($imipEvent->exdate);
    }

    /**
     * exdate is a legacy field and may hold a plain array (of events or
     * datetimes) instead of a Tinebase_Record_RecordSet. prepareComponent()
     * and process() must not fail with "Call to a member function getClone()
     * on array" in that case.
     */
    public function testPrepareAndProcessWithArrayExdate(): void
    {
        $ownEmail = Tinebase_Core::getUser()->accountEmailAddress;
        $ics = "BEGIN:VCALENDAR\nMETHOD:REQUEST\nVERSION:2.0\nBEGIN:VEVENT\n"
            . "UID:uid-array-exdate\nSUMMARY:ArrayExdate\n"
            . "DTSTART;TZID=Europe/Berlin:20240612T081500\nDTEND;TZID=Europe/Berlin:20240612T084500\n"
            . "RRULE:FREQ=DAILY;COUNT=5\n"
            . "ORGANIZER;CN=Ext:mailto:ext@example.org\n"
            . "ATTENDEE;CN=Me:mailto:" . $ownEmail . "\n"
            . "DTSTAMP:20240613T160311Z\nEND:VEVENT\n"
            . "BEGIN:VEVENT\n"
            . "UID:uid-array-exdate\nSUMMARY:ArrayExdate\n"
            . "RECURRENCE-ID;TZID=Europe/Berlin:20240613T081500\n"
            . "DTSTART;TZID=Europe/Berlin:20240613T091500\nDTEND;TZID=Europe/Berlin:20240613T094500\n"
            . "ORGANIZER;CN=Ext:mailto:ext@example.org\n"
            . "ATTENDEE;CN=Me:mailto:" . $ownEmail . "\n"
            . "DTSTAMP:20240613T160311Z\nEND:VEVENT\nEND:VCALENDAR";

        $iMIP = new Calendar_Model_iMIP([
            'id'         => Tinebase_Record_Abstract::generateUID(),
            'ics'        => $ics,
            'method'     => Calendar_Model_iMIP::METHOD_REQUEST,
            'originator' => 'ext@example.org',
        ]);

        // the converter normally yields a RecordSet; resolve related data (own attender)
        // so the iMIP preconditions pass, then simulate the legacy array representation
        $imipEvent = $iMIP->getEvents()->getFirstRecord();
        $this->assertInstanceOf(Tinebase_Record_RecordSet::class, $imipEvent->exdate);
        Calendar_Convert_Event_Json::resolveRelatedData($imipEvent);
        foreach ($imipEvent->exdate as $exdateEvent) {
            Calendar_Convert_Event_Json::resolveRelatedData($exdateEvent);
        }
        $imipEvent->exdate = $imipEvent->exdate->asArray();
        $this->assertIsArray($imipEvent->exdate);

        $this->_iMIPFrontend->prepareComponent($iMIP);
        $this->assertNotNull($iMIP->event);

        // process() must work with the (valid) array exdate
        $imipEvent = $iMIP->getEvents()->getFirstRecord();
        $imipEvent->exdate = $imipEvent->exdate instanceof Tinebase_Record_RecordSet
            ? $imipEvent->exdate->asArray() : $imipEvent->exdate;
        $this->_iMIPFrontend->process($iMIP);
        $event = $iMIP->getExistingEvent($iMIP->getEvents()->getFirstRecord(), true);
        $this->assertNotNull($event, 'process() should have created the event');
    }

    protected function _prepCounterIMIP(?string $externalEmail, ?Calendar_Model_Event &$event = null): Calendar_Model_iMIP
    {
        if (null === $event) {
            $event = $this->_getEvent();
            $event->attendee->addRecord(new Calendar_Model_Attender([
                'user_email' => $externalEmail,
                'user_type' => Calendar_Model_Attender::USERTYPE_EMAIL,
                'role' => Calendar_Model_Attender::ROLE_REQUIRED,
            ]));

            $oldSend = Calendar_Controller_Event::getInstance()->sendNotifications(false);
            try {
                $event = Calendar_Controller_Event::getInstance()->create($event);
            } finally {
                Calendar_Controller_Event::getInstance()->sendNotifications($oldSend);
            }
        }

        $counterEvent = clone $event;
        $counterEvent->summary = 'counter!';
        $counterEvent->dtstart->addHour(1);
        $counterEvent->dtend->addHour(1);

        return new Calendar_Model_iMIP(array(
            'id'             => Tinebase_Record_Abstract::generateUID(),
            'ics'            => (new Calendar_Convert_Event_VCalendar_Generic)->fromTine20Model($counterEvent)->serialize(),
            'method'         => 'COUNTER',
            'originator'     => $externalEmail,
        ));
    }

    public function testAcceptCounter(): void
    {
        $event = null;
        $iMIP = $this->_prepCounterIMIP($externalEmail = 'a@bcd.ef', $event);
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);

        $updatedEvent = Calendar_Controller_Event::getInstance()->get($event->getId());

        $this->assertSame($updatedEvent->dtstart->toString(), $event->dtstart->getClone()->addHour(1)->toString());
    }

    public function testDeclineCounter(): void
    {
        $iMIP = $this->_prepCounterIMIP($externalEmail = 'a@bcd.ef');

        Calendar_Controller_EventNotificationsTests::flushMailer();
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_DECLINED);

        $msgs = Calendar_Controller_EventNotificationsTests::getMessages();
        $this->assertCount(1, $msgs);
        /** @var Tinebase_Mail $msg */
        $msg = $msgs[0];
        $this->assertCount(1, $msg->getRecipients());
        $this->assertSame($externalEmail, current($msg->getRecipients()));
        $this->assertStringContainsString('Proposed changes for event',  $msg->getSubject());
        $this->assertStringContainsString('declined',  $msg->getSubject());
        $this->assertStringContainsString('METHOD:DECLINECOUNTER',  $msg->getPartContent(0));
    }

    public function testAutoProcessCounter(): void
    {
        $iMIP = $this->_prepCounterIMIP($externalEmail = 'a@bcd.ef');

        $this->_iMIPFrontend->prepareComponent($iMIP);
        $this->assertArrayHasKey('counterDiff', $iMIP->xprops());
        $counterDiff = $iMIP->xprops()['counterDiff'];
        sort($counterDiff);
        $counterDiffLog = print_r($counterDiff, true);
        $this->assertCount(3, $iMIP->xprops()['counterDiff'], $counterDiffLog);
        $this->assertSame(['dtend', 'dtstart', 'summary'], $counterDiff, $counterDiffLog);
    }

    public function testExternalInvitationToOneOfARecurSeries()
    {
        $ics = Calendar_Frontend_WebDAV_EventTest::getVCalendar(dirname(__FILE__) .
            '/files/exchange_external_reoccuring_onlyone.ics');
        $iMIP = new Calendar_Model_iMIP(array(
            'id'             => Tinebase_Record_Abstract::generateUID(),
            'ics'            => $ics,
            'method'         => 'REQUEST',
            'originator'     => 'l.kneschke@caldav.org',
        ));

        Tinebase_Core::set(Tinebase_Core::USER, $this->_personas['sclever']);
        $this->_iMIPFrontend->process($iMIP);

        static::assertTrue($iMIP->events->getFirstRecord() instanceof Calendar_Model_Event, 'imips event not set');
        static::assertEquals(1, count($iMIP->events->getFirstRecord()->attendee));
        static::assertEquals('Daily Call', $iMIP->events->getFirstRecord()->summary);
        static::assertEquals('RECURRENCE-ID;TZID=W. Europe Standard Time:20180906T110000',
            $iMIP->events->getFirstRecord()->xprops()[Calendar_Model_Event::XPROPS_IMIP_PROPERTIES]['RECURRENCE-ID']);
        static::assertEquals('X-MICROSOFT-CDO-OWNERAPPTID:1983350753',
            $iMIP->events->getFirstRecord()->xprops()[Calendar_Model_Event::XPROPS_IMIP_PROPERTIES]['X-MICROSOFT-CDO-OWNERAPPTID']);
        $this->assertSame('X-MICROSOFT-SKYPETEAMSPROPERTIES:{"cid":"19:meeting_YmYwMzdhNTktOTQxMy00MmN' . "\r\n" .
' kLWE1ZDAtOTliYmIwZDQxMDIz@thread.v2"\,"private":true\,"type":0\,"mid":0\,"' . "\r\n" .
' rid":0\,"uid":null}',
            $iMIP->events->getFirstRecord()->xprops()[Calendar_Model_Event::XPROPS_IMIP_PROPERTIES]['X-MICROSOFT-SKYPETEAMSPROPERTIES']);

        // TODO test that msg send to external server contains proper recurid
        $iMIP->preconditionsChecked = [$iMIP->events->getFirstRecord()->getRecurIdOrUid() => true];
        $this->_iMIPFrontend->prepareComponent($iMIP);
        /** @var \Tine20\VObject\Component\VCalendar $vcalendar */
        $vcalendar = Calendar_Convert_Event_VCalendar_Factory::factory('')->fromTine20Model($iMIP->getEvents()->getFirstRecord());
        $vCalBlob = $vcalendar->serialize();
        static::assertStringContainsString('RECURRENCE-ID;TZID=W. Europe Standard Time:20180906T110000', $vCalBlob);
        static::assertStringContainsString('X-MICROSOFT-CDO-OWNERAPPTID:1983350753', $vCalBlob);
        static::assertStringContainsString('X-MICROSOFT-SKYPETEAMSPROPERTIES:{"cid":"19:meeting_YmYwMzdhNTktOTQxMy00MmN', $vCalBlob);
    }

    /**
     * testExternalInvitationRequestAutoProcess
     */
    public function testExternalInvitationRequestAutoProcess($_doAssertation = true, $_doAutoProcess = true)
    {
        return $this->_testExternalImap('invitation_request_external.ics', 5, 'test mit extern', $_doAssertation,
            $_doAutoProcess);
    }

    public function testExternalInvitationInternalContactEmailChange()
    {
        $contact = Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
            'email' => 'j.loew@caldav.org',
        ], true));
        $iMIP = $this->_testExternalImap('invitation_request_external.ics', 5, 'test mit extern');

        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_TENTATIVE);
        Calendar_Controller_EventNotificationsTests::flushMailer();

        $updatedEvent = $iMIP->getExistingEvent($iMIP->getEvents()->getFirstRecord(), true);
        $jloew = $updatedEvent->attendee->find('user_email', 'j.loew@caldav.org');
        $this->assertNotNull($jloew?->user_id);
        $this->assertNull($jloew->user_id->account_id);

        $contact->email = 'jlowe@caldav.net';
        Addressbook_Controller_Contact::getInstance()->update($contact);

        $attendee = Calendar_Model_Attender::getOwnAttender($updatedEvent->attendee);
        $attendee->status = Calendar_Model_Attender::STATUS_ACCEPTED;
        Calendar_Controller_Event::getInstance()->update($updatedEvent);

        $messages = Calendar_Controller_EventNotificationsTests::getMessages();
        $this->assertCount(1, $messages);
        $message = $messages[0]->getParts()[0]->getContent();

        $this->assertStringContainsString('j.loew@caldav.org', $message);
    }

    /**
     * testExternalInvitationRequestAutoProcess
     */
    public function testBadTZ()
    {
        $iMIP = $this->_testExternalImap('invitation_bad_tz.ics', 2, 'test');
        $event = $iMIP->getEvents()->getFirstRecord();

        // VCalendar will default to UTC on broken / bad TZ (like BRT), that them somehow defaults to UserTZ!
        // if that is such a good idea?
        static::assertEquals(Tinebase_Core::getUserTimezone(), $event->originator_tz);
    }

    public function testExternalInvitationRequestMultiImport()
    {
        if (Tinebase_Core::getUser()->accountLoginName === 'github') {
            static::markTestSkipped('FIXME on github-ci');
        }

        $firstIMIP = $this->testExternalInvitationRequestAutoProcess();
        $this->_iMIPFrontend->process($firstIMIP, Calendar_Model_Attender::STATUS_ACCEPTED);

        Tinebase_Core::set(Tinebase_Core::USER, $this->_personas['sclever']);
        Calendar_Model_Attender::clearCache();

        $secondIMIP = $this->testExternalInvitationRequestAutoProcess(false, false);

        static::assertIsArray($secondIMIP->preconditionsChecked, 'preconditions have not been checked');
        static::assertTrue(current($secondIMIP->preconditionsChecked), 'preconditions have not been checked');
        static::assertSame(1, count($secondIMIP->existing_events), 'there should be an existing event');
        static::assertEmpty($secondIMIP->preconditions, 'no preconditions should be raised');
        static::assertEquals($secondIMIP->event->organizer_email, $secondIMIP->existing_event->organizer_email,
            'organizer mismatch');
        static::assertEquals(4, count($secondIMIP->events->getFirstRecord()->attendee));
        static::assertEquals(5, count(current($secondIMIP->existing_events)->attendee));
        static::assertEquals(2, current($secondIMIP->existing_events)->attendee->filter('status',
            Calendar_Model_Attender::STATUS_ACCEPTED)->count(), 'organizer and vagrant should have accepted');
        $this->_iMIPFrontend->process($secondIMIP, Calendar_Model_Attender::STATUS_ACCEPTED);
        $event = Calendar_Controller_Event::getInstance()->get($firstIMIP->events->getFirstRecord()->getId());
        static::assertEquals(3, $event->attendee->filter('status', Calendar_Model_Attender::STATUS_ACCEPTED)->count(),
            'organizer, vagrant and sclever should have accepted');
    }

    /**
     * @param $icsFilename
     * @param $numAttendee
     * @param $summary
     * @param bool $_doAssertation
     * @param bool $_doAutoProcess
     * @return Calendar_Model_iMIP
     * @throws Tinebase_Exception_Record_DefinitionFailure
     * @throws Tinebase_Exception_Record_Validation
     * @throws Zend_Db_Statement_Exception
     */
    protected function _testExternalImap($icsFilename, $numAttendee, $summary, $_doAssertation = true,
        $_doAutoProcess = true)
    {
        $ics = Calendar_Frontend_WebDAV_EventTest::getVCalendar(dirname(__FILE__) . '/files/' . $icsFilename);
        $ics = preg_replace('#\d{8}T#', Tinebase_DateTime::now()->addDay(1)->format('Ymd') . 'T', $ics);

        $iMIP = new Calendar_Model_iMIP(array(
            'id'             => Tinebase_Record_Abstract::generateUID(),
            'ics'            => $ics,
            'method'         => 'REQUEST',
            'originator'     => 'l.Kneschke@caldav.org',
        ));

        if ($_doAutoProcess) {
            $this->_iMIPFrontend->autoProcess($iMIP);
        }
        $this->_iMIPFrontend->prepareComponent($iMIP);

        if ($_doAssertation) {
            $this->assertEmpty($iMIP->preconditions, 'no preconditions should be raised');
            $this->assertEquals($numAttendee, count($iMIP->events->getFirstRecord()->attendee));
            $this->assertEquals($summary, $iMIP->events->getFirstRecord()->summary);
        }

        return $iMIP;
    }

    /**
     * testExternalInvitationRequestAutoProcessMozilla
     */
    public function testExternalInvitationRequestAutoProcessMozilla()
    {
        $this->_testExternalImap('invitation_request_external_mozilla.ics', 2, 'Input Plakat für Veranstaltung am 19.10.');
    }

    /**
     * testSearchSharedCalendarsForExternalEvents
     *
     * @see 0011024: don't show external imip events in shared calendars
     */
    public function testSearchSharedCalendarsForExternalEvents()
    {
        $iMIP = $this->testExternalInvitationRequestAutoProcess();
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);

        $filter = new Calendar_Model_EventFilter(array(
            array('field' => 'container_id', 'operator' => 'equals', 'value' => '/shared')
        ));
        $eventsInShared = Calendar_Controller_Event::getInstance()->search($filter);

        $this->assertFalse(in_array($iMIP->events->getFirstRecord()->getId(), $eventsInShared->getArrayOfIds()),
            'found event in shared calendar: ' . print_r($iMIP->events->toArray(), true));
    }

    /**
    * testSupportedPrecondition
    */
    public function testUnsupportedPrecondition()
    {
        $iMIP = $this->_getiMIP('PUBLISH');
            
        $this->_iMIPFrontend->prepareComponent($iMIP);
        $key = $iMIP->getEvents()->getFirstRecord()->getRecurIdOrUid();
    
        $this->assertEquals(1, count($iMIP->preconditions));
        $this->assertEquals('processing published events is not supported yet', $iMIP->preconditions[$key][Calendar_Model_iMIP::PRECONDITION_SUPPORTED][0]['message']);
        $this->assertFalse($iMIP->preconditions[$key][Calendar_Model_iMIP::PRECONDITION_SUPPORTED][0]['check']);
    }
    
    /**
     * get iMIP record from internal event
     * 
     * @param string $_method
     * @param boolean $_addEventToiMIP
     * @return Calendar_Model_iMIP
     */
    protected function _getiMIP($_method, $_addEventToiMIP = FALSE, $_testEmptyMethod = FALSE)
    {
        $email = $this->_getEmailAddress();
        
        $event = $this->_getEvent();
        $event = Calendar_Controller_Event::getInstance()->create($event);
        
        if ($_method == 'REPLY') {
            $personas = Zend_Registry::get('personas');
            $sclever = $personas['sclever'];
            
            $scleverAttendee = $event->attendee
                ->filter('status', Calendar_Model_Attender::STATUS_NEEDSACTION)
                ->getFirstRecord();
            
            $scleverAttendee->status = Calendar_Model_Attender::STATUS_ACCEPTED;
            Calendar_Controller_Event::getInstance()->attenderStatusUpdate($event, $scleverAttendee, $scleverAttendee->status_authkey);
            $event = Calendar_Controller_Event::getInstance()->get($event->getId());
            $email = $sclever->accountEmailAddress;
        }
        
        // get iMIP invitation for event
        $converter = Calendar_Convert_Event_VCalendar_Factory::factory(Calendar_Convert_Event_VCalendar_Factory::CLIENT_GENERIC);
        $vevent = $converter->fromTine20Model($event);
        $vevent->METHOD = $_method;
        $ics = $vevent->serialize();
        
        $iMIP = new Calendar_Model_iMIP(array(
            'id'             => Tinebase_Record_Abstract::generateUID(),
            'ics'            => $ics,
            'method'         => ($_testEmptyMethod) ? NULL : $_method,
            'originator'     => $email,
        ));
        
        if ($_addEventToiMIP) {
            $iMIP->events = new Tinebase_Record_RecordSet(Calendar_Model_Event::class, [$event]);
        }
        
        return $iMIP;
    }
    
    /**
     * testInternalInvitationRequestAutoProcess
     */
    public function testInternalInvitationRequestAutoProcess()
    {
        $iMIP = $this->_getiMIP('REQUEST');

        Tinebase_Core::setUser($this->_personas['sclever']);

        $this->_iMIPFrontend->autoProcess($iMIP);
        $this->_iMIPFrontend->prepareComponent($iMIP);
        
        $this->assertEquals(2, count($iMIP->events->getFirstRecord()->attendee), 'expected 2 attendee');
        $this->assertEquals('Sleep very long', $iMIP->events->getFirstRecord()->summary);
        $this->assertTrue(empty($iMIP->preconditions));
    }

    /**
    * testInternalInvitationRequestAutoProcessOwnStatusAlreadySet
    */
    public function testInternalInvitationRequestPreconditionOwnStatusAlreadySet()
    {
        $iMIP = $this->_getiMIP('REQUEST', TRUE);

        Tinebase_Core::setUser($this->_personas['sclever']);
        
        // set own status
        $ownAttender = Calendar_Model_Attender::getOwnAttender($iMIP->getEvents()->getFirstRecord()->attendee);
        $ownAttender->status = Calendar_Model_Attender::STATUS_TENTATIVE;
        Calendar_Controller_Event::getInstance()->attenderStatusUpdate($iMIP->getEvents()->getFirstRecord(), $ownAttender, $ownAttender->status_authkey);
        
        $this->_iMIPFrontend->prepareComponent($iMIP);
        $this->assertTrue(empty($iMIP->preconditions), "it's ok to reanswer without reschedule!");

        Tinebase_Core::setUser($this->_originalTestUser);

        // reschedule
        $event = Calendar_Controller_Event::getInstance()->get(current($iMIP->existing_events)->getId());
        $event->dtstart->addHour(2);
        $event->dtend->addHour(2);
        Calendar_Controller_Event::getInstance()->update($event, false);

        Tinebase_Core::setUser($this->_personas['sclever']);

        $iMIP->getExistingEvent($iMIP->getEvents()->getFirstRecord(), true);
        $iMIP->preconditionsChecked = [];
        $this->_iMIPFrontend->prepareComponent($iMIP);
        $key = $iMIP->events->getFirstRecord()->getRecurIdOrUid();
        
        $this->assertFalse(empty($iMIP->preconditions), 'do not accept this iMIP after reshedule');
        $this->assertTrue(isset($iMIP->preconditions[$key][Calendar_Model_iMIP::PRECONDITION_RECENT]));
    }
    
    /**
     * returns a simple event
     *
     * @return Calendar_Model_Event
     * @param bool $_now
     * @param bool $mute
     * @todo replace with TestCase::_getEvent
     */
    protected function _getEvent($now = FALSE, $mute = NULL)
    {
        return new Calendar_Model_Event(array(
            'summary'     => 'Sleep very long',
            'dtstart'     => '2012-03-25 01:00:00',
            'dtend'       => '2012-03-25 11:15:00',
            'description' => 'Early to bed and early to rise, makes a men healthy, wealthy and wise ... not.',
            'attendee'    => $this->_getAttendee(),
            'organizer'   => Tinebase_Core::getUser()->contact_id,
            'uid'         => Calendar_Model_Event::generateUID(),
        ));
    }
    
    /**
     * get test attendee
     *
     * @return Tinebase_Record_RecordSet
     */
    protected function _getAttendee()
    {
        $personas = Zend_Registry::get('personas');
        $sclever = $personas['sclever'];
        
        return new Tinebase_Record_RecordSet('Calendar_Model_Attender', array(
            array(
                'user_id'        => Tinebase_Core::getUser()->contact_id,
                'user_type'      => Calendar_Model_Attender::USERTYPE_USER,
                'role'           => Calendar_Model_Attender::ROLE_REQUIRED,
                'status'         => Calendar_Model_Attender::STATUS_ACCEPTED,
                'status_authkey' => Tinebase_Record_Abstract::generateUID(),
            ),
            array(
                'user_id'        => $sclever->contact_id,
                'user_type'      => Calendar_Model_Attender::USERTYPE_USER,
                'role'           => Calendar_Model_Attender::ROLE_REQUIRED,
                'status_authkey' => Tinebase_Record_Abstract::generateUID(),
            ),
        ));
    }

    /**
     * testExternalInvitationRequestProcess
     */
    public function testExternalInvitationRequestProcess()
    {
        // TODO should not depend on IMAP/SMTP config ...
        $this->_checkIMAPConfig();

        $ics = Calendar_Frontend_WebDAV_EventTest::getVCalendar(dirname(__FILE__) . '/files/invitation_request_external.ics' );
        $ics = preg_replace('#DTSTART;VALUE=DATE-TIME;TZID=Europe/Berlin:20111121T130000#', 'DTSTART;VALUE=DATE-TIME;TZID=Europe/Berlin:' . Tinebase_DateTime::now()->addHour(1)->format('Ymd\THis'), $ics);
        $ics = preg_replace('#DTEND;VALUE=DATE-TIME;TZID=Europe/Berlin:20111121T140000#', 'DTEND;VALUE=DATE-TIME;TZID=Europe/Berlin:' . Tinebase_DateTime::now()->addHour(2)->format('Ymd\THis'), $ics);
        
        $iMIP = new Calendar_Model_iMIP(array(
                'id'             => Tinebase_Record_Abstract::generateUID(),
                'ics'            => $ics,
                'method'         => 'REQUEST',
                'originator'     => 'l.Kneschke@caldav.org',
        ));
        
        Calendar_Controller_EventNotificationsTests::flushMailer();
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);
        
        $event = $iMIP->getExistingEvent($iMIP->getEvents()->getFirstRecord(), true);
        // assert external organizer
        $this->assertEquals('l.kneschke@caldav.org', $event->organizer_email, 'wrong organizer');
        $this->assertTrue(empty($event->organizer->account_id), 'organizer must not have an account');
        
        // assert attendee
        $ownAttendee = Calendar_Model_Attender::getOwnAttender($event->attendee);
        $this->assertTrue(!! $ownAttendee, 'own attendee missing');
        $this->assertEquals(5, count($event->attendee), 'all attendee must be keeped');
        $this->assertEquals(Calendar_Model_Attender::STATUS_ACCEPTED, $ownAttendee->status, 'must be ACCEPTED');

        // assert no status authkey for external attendee
        foreach($event->attendee as $attendee) {
            if (!$attendee->user_id?->account_id) {
                $this->assertFalse(!!$attendee->user_id?->status_authkey, 'authkey should be skipped');
            }
        }
        
        // assert REPLY message to organizer only
        $messages = Calendar_Controller_EventNotificationsTests::getMessages();
        $this->assertEquals(1, count($messages), 'exactly one mail should be send');
        $this->assertTrue(in_array('l.kneschke@caldav.org', $messages[0]->getRecipients()), 'organizer is not a receipient');
        $this->assertStringContainsString('accepted', $messages[0]->getSubject(), 'wrong subject');
        $this->assertStringContainsString('METHOD:REPLY', var_export($messages[0], TRUE), 'method missing');
        $this->assertStringContainsString('SEQUENCE:0', var_export($messages[0], TRUE), 'external sequence has not been keepted');
    }
    
    /**
     * external organizer container should not be visible
     */
    public function testExternalContactContainer()
    {
        $this->testExternalInvitationRequestProcess();
        $containerFrontend = new Tinebase_Frontend_Json_Container();
        $result = $containerFrontend->getContainer(Calendar_Model_Event::class, Tinebase_Model_Container::TYPE_SHARED, null, null);
        
        foreach ($result as $container) {
            if ($container['name'] === 'l.kneschke@caldav.org') {
                $this->fail('found external organizer container: ' . print_r($container, true));
            }
        }
    }
    
    /**
     * adds new imip message to Felamimail cache
     * 
     * @return Felamimail_Model_Message
     */
    protected function _addImipMessageToEmailCache()
    {
        $this->_checkIMAPConfig();
        
        // handle message with fmail (add to cache)
        $message = $this->_emailTestClass->messageTestHelper('calendar_request.eml', NULL, NULL, array('unittest@tine20.org', $this->_getEmailAddress()));
        return Felamimail_Controller_Message::getInstance()->getCompleteMessage($message);
    }
    
    /**
     * testDisabledExternalImip
     */
    public function testDisabledExternalImip()
    {
        Calendar_Config::getInstance()->set(Calendar_Config::DISABLE_EXTERNAL_IMIP, true);
        $complete = $this->_addImipMessageToEmailCache();
        $fmailJson = new Felamimail_Frontend_Json();
        $jsonMessage = $fmailJson->getMessage($complete->getId());
        Calendar_Config::getInstance()->set(Calendar_Config::DISABLE_EXTERNAL_IMIP, false);
        $this->assertFalse(empty($jsonMessage['preparedParts']));
        static::assertTrue(isset($jsonMessage['preparedParts'][0]['preparedData']['preconditions']) &&
            !empty($jsonMessage['preparedParts'][0]['preparedData']['preconditions']));
    }

    /**
     * check IMAP config and marks test as skipped if no IMAP backend is configured
     */
    protected function _checkIMAPConfig()
    {
        $imapConfig = Tinebase_Config::getInstance()->get(Tinebase_Config::IMAP);
        if (! $imapConfig || ! isset($imapConfig->useSystemAccount)
            || $imapConfig->useSystemAccount != TRUE
            || ! $this->_emailTestClass instanceof Felamimail_Controller_MessageTest
        ) {
            $this->markTestSkipped('IMAP backend not configured');
        }
    }

    /**
     * testExternalPublishProcess
     * - uses felamimail to cache external publish message
     * 
     * NOTE: meetup sends REQUEST w.o. attendee. We might think of autoconvert this to PUBLISH
     */
    public function testExternalPublishProcess()
    {
        $this->_checkIMAPConfig();
        
        // handle message with fmail (add to cache)
        $message = $this->_emailTestClass->messageTestHelper('meetup.eml');
        $complete = Felamimail_Controller_Message::getInstance()->getCompleteMessage($message);

        self::assertGreaterThan(0, count($complete->preparedParts), 'no prepared parts found');
        $iMIP = $complete->preparedParts->getFirstRecord()->preparedData;
        
        $this->expectException('Calendar_Exception_iMIP');
        $this->expectExceptionMessageMatches('/iMIP preconditions failed: SUPPORTED/');
        $this->_iMIPFrontend->process($iMIP);
    }

    /**
     * testInternalInvitationRequestProcess
     */
    public function testInternalInvitationRequestProcess()
    {
        $iMIP = $this->_getiMIP('REQUEST');

        Tinebase_Core::setUser($this->_personas['sclever']);

        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_TENTATIVE);

        $event = $iMIP->getExistingEvent($iMIP->getEvents()->getFirstRecord(), true);

        $attender = Calendar_Model_Attender::getOwnAttender($event->attendee);
        $this->assertEquals(Calendar_Model_Attender::STATUS_TENTATIVE, $attender->status);
    }

    /**
     * testInternalInvitationRequestProcess
     */
    public function testInternalInvitationRequestProcessUpdateOtherAttendee()
    {
        $iMIP = $this->_getiMIP('REQUEST');

        Tinebase_Core::setUser($this->_personas['sclever']);

        $personalCal = Tinebase_Container::getInstance()->getPersonalContainer(Tinebase_Core::getUser(),
            Calendar_Model_Event::class, Tinebase_Core::getUser())->getFirstRecord();
        Tinebase_Container::getInstance()->addGrants($personalCal, Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            $this->_personas['pwulf'], [Tinebase_Model_Grants::GRANT_EDIT]);

        Tinebase_Core::setUser($this->_personas['pwulf']);

        $this->_iMIPFrontend->prepareComponent($iMIP);
        $event = $iMIP->getEvents()->getFirstRecord();

        $attender = Calendar_Model_Attender::getAttendeeByEmail($event->attendee, 'sclever@mail.test');
        $attender->status = Calendar_Model_Attender::STATUS_ACCEPTED;
        $this->_iMIPFrontend->process($iMIP, $attender);

        $attender = Calendar_Model_Attender::getAttendeeByEmail($event->attendee, 'sclever@mail.test');
        $this->assertEquals(Calendar_Model_Attender::STATUS_ACCEPTED, $attender->status);
    }

    /**
     * testEmptyMethod
     */
    public function testEmptyMethod()
    {
        $iMIP = $this->_getiMIP('REQUEST', FALSE, TRUE);
        
        $this->assertEquals('REQUEST', $iMIP->method);
    }
    
    /**
     * testInternalInvitationReplyPreconditions
     * 
     * an internal reply does not need to be processed of course
     */
    public function testInternalInvitationReplyPreconditions()
    {
        $iMIP = $this->_getiMIP('REPLY');
        $this->_iMIPFrontend->prepareComponent($iMIP);
        $key = $iMIP->events->getFirstRecord()->getRecurIdOrUid();
        
        $this->assertFalse(empty($iMIP->preconditions), 'empty preconditions');
        $this->assertTrue(isset($iMIP->preconditions[$key][Calendar_Model_iMIP::PRECONDITION_TOPROCESS]), 'missing PRECONDITION_TOPROCESS');
    }
    
    /**
     * testInternalInvitationReplyAutoProcess
     * 
     * an internal reply does not need to be processed of course
     *        fails with:
     * Tinebase_Exception_NotFound: Tinebase_Model_Tree_Node record with id = b4ab92dd51c4c7ff7efdbd4cf86d1efe935c3309 not found!
     */
    #[\PHPUnit\Framework\Attributes\Group('nodockerci')]
    public function testInternalInvitationReplyAutoProcess()
    {
        // flush mailer
        if (isset(Tinebase_Core::getConfig()->actionqueue)) {
            Tinebase_ActionQueue::getInstance()->processQueue(10000);
        }
        Tinebase_Smtp::getDefaultTransport()->flush();
        
        $iMIP = $this->_getiMIP('REPLY', TRUE);
        $event = $iMIP->getEvents()->getFirstRecord();
        
        try {
            $this->_iMIPFrontend->autoProcess($iMIP);
        } catch (Exception $e) {
            $this->assertStringContainsString('TOPROCESS', $e->getMessage());
            return;
        }
        
        $this->fail("autoProcess did not throw TOPROCESS Exception");
    }

    public function testGoogleExternalInviteAddAttenderAutoProcess()
    {
        // test external invite
        $iMIP = $this->_createiMIPFromFile('google_external_invite.ics');
        $iMIP->originator = $iMIP->getEvents()->getFirstRecord()->organizer_email;
        $iMIP->method = 'REQUEST';
        $this->_iMIPFrontend->prepareComponent($iMIP);
        /** @var Calendar_Model_iMIP $processedIMIP */
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);

        $createdEvent = Calendar_Controller_Event::getInstance()->get($iMIP->getEvents()->getFirstRecord()->getId());
        static::assertSame('test', $createdEvent->summary);
        $unitAttender = Calendar_Model_Attender::getOwnAttender($createdEvent->attendee);
        static::assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $unitAttender->status);


        // test external invite update
        $iMIP = $this->_createiMIPFromFile('google_external_invite_addAttender.ics');

        Tinebase_Core::set(Tinebase_Core::USER, $this->_personas['sclever']);
        Calendar_Controller_MSEventFacade::unsetInstance();
        
        $iMIP->originator = $iMIP->getEvents()->getFirstRecord()->organizer_email;
        $iMIP->method = 'REQUEST';

        $this->_iMIPFrontend->autoProcess($iMIP);
        $notUpdatedEvent = Calendar_Controller_Event::getInstance()->get($createdEvent);
        static::assertSame($createdEvent->seq, $notUpdatedEvent->seq);
    }

    protected function _smtpConfigReadyForIMIPTest()
    {
        $smtpConfig = Tinebase_Config::getInstance()->get(Tinebase_Config::SMTP, new Tinebase_Config_Struct())->toArray();
        if (!isset($smtpConfig['primarydomain'])) {
            return false;
        }
        return true;
    }

    public function testGoogleExternalInviteAddAttenderConcurrencyHandlingWebDAV()
    {
        // test external invite
        $iMIP = $this->_createiMIPFromFile('google_external_invite.ics');
        $iMIP->originator = $iMIP->getEvents()->getFirstRecord()->organizer_email;
        $iMIP->method = 'REQUEST';
        $this->_iMIPFrontend->prepareComponent($iMIP);
        /** @var Calendar_Model_iMIP $processedIMIP */
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);

        $createdEvent = Calendar_Controller_Event::getInstance()->get($iMIP->getEvents()->getFirstRecord()->getId());
        static::assertSame('test', $createdEvent->summary);
        $unitAttender = Calendar_Model_Attender::getOwnAttender($createdEvent->attendee);
        static::assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $unitAttender->status);

        $createdEvent->summary = 'shooohoho';
        Calendar_Controller_Event::getInstance()->update($createdEvent);


        $oldHTTPAgent = $_SERVER['HTTP_USER_AGENT'];
        $_SERVER['HTTP_USER_AGENT'] = 'CalendarStore/5.0 (1127); iCal/5.0 (1535); Mac OS X/10.7.1 (11B26)';

        try {
            $vcalendar = Calendar_Frontend_WebDAV_EventTest::getVCalendar(dirname(__FILE__) .
                '/files/google_external_invite_addAttender.ics');

            Tinebase_Core::set(Tinebase_Core::USER, $this->_personas['sclever']);
            Calendar_Controller_MSEventFacade::unsetInstance();

            $id = '3evgs2i0jdkofmibc9u5cah0a9@googlePcomffffffffffffffff';
            $event = Calendar_Frontend_WebDAV_Event::create(Tinebase_Container::getInstance()->getPersonalContainer(
                $this->_personas['sclever'], Calendar_Model_Event::class,
                $this->_personas['sclever'])->getFirstRecord(),
                "$id.ics", $vcalendar);
            $record = $event->getRecord();

            static::assertSame($createdEvent->uid, $record->uid, 'uid does not match');
            static::assertSame($createdEvent->getId(), $record->getId());

            Tinebase_Core::set(Tinebase_Core::USER, $this->_originalTestUser);

            $events = Calendar_Controller_Event::getInstance()->search(new Calendar_Model_EventFilter([
                ['field' => 'dtstart', 'operator' => 'equals', 'value' => $createdEvent->dtstart]
            ]));

            static::assertEquals(1, $events->count());
            $ownAttender = Calendar_Model_Attender::getOwnAttender($events->getFirstRecord()->attendee);
            static::assertNotNull($ownAttender, 'lost own attendee');
            static::assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $ownAttender->status);
        } finally {
            $_SERVER['HTTP_USER_AGENT'] = $oldHTTPAgent;
        }
    }

    public function testGoogleExternalInviteMultipleAttendeeConcurrencyHandlingWebDAV()
    {
        // test external invite
        $iMIP = $this->_createiMIPFromFile('google_external_invite_addAttender.ics');
        $iMIP->originator = $iMIP->getEvents()->getFirstRecord()->organizer_email;
        $iMIP->method = 'REQUEST';
        $this->_iMIPFrontend->prepareComponent($iMIP);
        /** @var Calendar_Model_iMIP $processedIMIP */
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);

        $createdEvent = Calendar_Controller_Event::getInstance()->get($iMIP->getEvents()->getFirstRecord()->getId());
        $unitAttender = Calendar_Model_Attender::getOwnAttender($createdEvent->attendee);
        static::assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $unitAttender->status);

        $personalCal = Tinebase_Container::getInstance()->getPersonalContainer(Tinebase_Core::getUser(),
            Calendar_Model_Event::class, Tinebase_Core::getUser())->getFirstRecord();
        Tinebase_Container::getInstance()->addGrants($personalCal, Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            $this->_personas['sclever'], [Tinebase_Model_Grants::GRANT_EDIT]);

        $oldHTTPAgent = $_SERVER['HTTP_USER_AGENT'];
        $_SERVER['HTTP_USER_AGENT'] = 'CalendarStore/5.0 (1127); iCal/5.0 (1535); Mac OS X/10.7.1 (11B26)';

        try {
            $vcalendar = Calendar_Frontend_WebDAV_EventTest::getVCalendar(dirname(__FILE__) .
                '/files/google_external_invite_addAttender.ics');
            $vcalendar = str_replace('PARTSTAT=NEEDS-ACTION;RSVP=
  TRUE;CN=sclever', 'PARTSTAT=ACCEPTED;RSVP=
  TRUE;CN=sclever', $vcalendar);

            Tinebase_Core::set(Tinebase_Core::USER, $this->_personas['sclever']);
            Calendar_Controller_MSEventFacade::unsetInstance();

            $id = '3evgs2i0jdkofmibc9u5cah0a9@googlePcomffffffffffffffff';
            $event = Calendar_Frontend_WebDAV_Event::create(Tinebase_Container::getInstance()->getPersonalContainer(
                $this->_personas['sclever'], Calendar_Model_Event::class,
                $this->_personas['sclever'])->getFirstRecord(),
                "$id.ics", $vcalendar);
            $record = $event->getRecord();

            static::assertSame($createdEvent->uid, $record->uid, 'uid does not match');
            static::assertSame($createdEvent->getId(), $record->getId());
            $scleverAttender = Calendar_Model_Attender::getOwnAttender($record->attendee);
            static::assertNotNull($scleverAttender, 'lost own attendee');
            static::assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $scleverAttender->status);

            Tinebase_Core::set(Tinebase_Core::USER, $this->_originalTestUser);

            $events = Calendar_Controller_Event::getInstance()->search(new Calendar_Model_EventFilter([
                ['field' => 'dtstart', 'operator' => 'equals', 'value' => $createdEvent->dtstart]
            ]));

            static::assertEquals(1, $events->count());
            $ownAttender = Calendar_Model_Attender::getOwnAttender($events->getFirstRecord()->attendee);
            static::assertNotNull($ownAttender, 'lost own attendee');
            static::assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $ownAttender->status);
            $scleverAttender = $events->getFirstRecord()->attendee->find('user_id', $scleverAttender->user_id);
            static::assertNotNull($scleverAttender, 'lost sclever attendee');
            static::assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $scleverAttender->status);
        } finally {
            $_SERVER['HTTP_USER_AGENT'] = $oldHTTPAgent;
        }
    }

    public function testGoogleExternalInviteMultipleAttendeeConcurrencyHandling()
    {
        // test external invite
        $iMIP = $this->_createiMIPFromFile('google_external_invite_addAttender.ics');
        $iMIP->originator = $iMIP->getEvents()->getFirstRecord()->organizer_email;
        $iMIP->method = 'REQUEST';
        $this->_iMIPFrontend->prepareComponent($iMIP);
        /** @var Calendar_Model_iMIP $processedIMIP */
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);

        $createdEvent = Calendar_Controller_Event::getInstance()->get($iMIP->getEvents()->getFirstRecord()->getId());
        $unitAttender = Calendar_Model_Attender::getOwnAttender($createdEvent->attendee);
        static::assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $unitAttender->status);

        // test external invite 2nd user
        $iMIP = $this->_createiMIPFromFile('google_external_invite_addAttender.ics');

        Tinebase_Core::set(Tinebase_Core::USER, $this->_personas['sclever']);
        Calendar_Controller_MSEventFacade::unsetInstance();

        $iMIP->originator = $iMIP->getEvents()->getFirstRecord()->organizer_email;
        $iMIP->method = 'REQUEST';
        $this->_iMIPFrontend->prepareComponent($iMIP);
        /** @var Calendar_Model_iMIP $processedIMIP */
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);

        $updatedEvent = Calendar_Controller_Event::getInstance()->get($createdEvent->getId());
        static::assertSame(3, $updatedEvent->attendee->count(), 'attendee count mismatch');
        $scleverAttender = Calendar_Model_Attender::getOwnAttender($updatedEvent->attendee);
        static::assertNotNull($scleverAttender, 'sclever attender not found');
        static::assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $scleverAttender->status);
        $unitAttender = $updatedEvent->attendee->find('user_id', $unitAttender->user_id);
        static::assertNotNull($unitAttender, 'unit attender not found');
        static::assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $unitAttender->status);

        Tinebase_Core::set(Tinebase_Core::USER, $this->_originalTestUser);
        $events = Calendar_Controller_Event::getInstance()->search(new Calendar_Model_EventFilter([
            ['field' => 'dtstart', 'operator' => 'equals', 'value' => $createdEvent->dtstart]
        ]));

        static::assertEquals(1, $events->count());
        $ownAttender = Calendar_Model_Attender::getOwnAttender($events->getFirstRecord()->attendee);
        static::assertNotNull($ownAttender, 'lost own attendee');
        static::assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $ownAttender->status);
    }

    public function testGoogleExternalInviteAddAttender()
    {

        // test external invite
        $iMIP = $this->_createiMIPFromFile('google_external_invite.ics');
        $iMIP->originator = $iMIP->getEvents()->getFirstRecord()->organizer_email;
        $iMIP->method = 'REQUEST';

        $this->_iMIPFrontend->prepareComponent($iMIP);
        /** @var Calendar_Model_iMIP $processedIMIP */
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);

        $createdEvent = Calendar_Controller_Event::getInstance()->get($iMIP->getEvents()->getFirstRecord()->getId());
        static::assertSame('test', $createdEvent->summary);
        $ownAttender = Calendar_Model_Attender::getOwnAttender($createdEvent->attendee);
        static::assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $ownAttender->status);


        // test external invite update
        $iMIP = $this->_createiMIPFromFile('google_external_invite_addAttender.ics');

        Tinebase_Core::set(Tinebase_Core::USER, $this->_personas['sclever']);
        Calendar_Controller_MSEventFacade::unsetInstance();

        $iMIP->originator = $iMIP->getEvents()->getFirstRecord()->organizer_email;
        $iMIP->method = 'REQUEST';
        $this->_iMIPFrontend->prepareComponent($iMIP);
        /** @var Calendar_Model_iMIP $processedIMIP */
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);

        $updatedEvent = Calendar_Controller_Event::getInstance()->get($createdEvent->getId());
        static::assertSame('test update', $updatedEvent->summary);
        $ownAttender = Calendar_Model_Attender::getOwnAttender($updatedEvent->attendee);
        static::assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $ownAttender->status);


        Tinebase_Core::set(Tinebase_Core::USER, $this->_originalTestUser);
        $events = Calendar_Controller_Event::getInstance()->search(new Calendar_Model_EventFilter([
            ['field' => 'dtstart', 'operator' => 'equals', 'value' => $updatedEvent->dtstart]
        ]));

        static::assertEquals(1, $events->count());
        $ownAttender = Calendar_Model_Attender::getOwnAttender($events->getFirstRecord()->attendee);
        static::assertNotNull($ownAttender, 'lost own attendee');
        static::assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $ownAttender->status);
    }

    public function testInvitationSeriesExceptionForDifferentAttendees(): void
    {
        Tinebase_Core::setUser($this->_personas['rwright']);
        $iMIP = $this->_createiMIPFromFile('invitationICALseriesNoException.ics');
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);

        $eventSeries = $iMIP->getExistingEvent($iMIP->getEvents()->getFirstRecord());
        $this->assertNull($eventSeries->organizer);
        $this->assertNotNull($eventSeries->organizer_email);
        $this->assertSame(Calendar_Model_Event::ORGANIZER_TYPE_EMAIL, $eventSeries->organizer_type);
        $this->assertSame(Calendar_Controller::getInstance()->getInvitationContainer(null, $eventSeries->organizer_email)->getId(),
            $eventSeries->container_id);
        $this->assertNotNull($rwrightAttendee = Calendar_Model_Attender::getOwnAttender($eventSeries->attendee));
        $this->assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $rwrightAttendee->status);

        Tinebase_Core::setUser($this->_personas['pwulf']);
        Calendar_Controller_MSEventFacade::unsetInstance();
        Calendar_Controller_Event::unsetInstance();

        $iMIP = $this->_createiMIPFromFile('invitationICALexception1.ics');
        $iMIP->ics = str_replace('CREATED:20240613T160230Z', 'ATTENDEE;CN=Paul Mehrer;CUTYPE=INDIVIDUAL;EMAIL=' . $this->_personas['rwright']->accountEmailAddress . ';PART
 STAT=NEEDS-ACTION:mailto:' . $this->_personas['rwright']->accountEmailAddress . '
CREATED:20240613T160230Z', $iMIP->ics);
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);
        $exception = $iMIP->getExistingEvent($iMIP->getEvents()->getFirstRecord());
        $this->assertNull($exception->organizer);
        $this->assertNotNull($exception->organizer_email);
        $this->assertSame(Calendar_Model_Event::ORGANIZER_TYPE_EMAIL, $exception->organizer_type);
        $this->assertSame($eventSeries->container_id, $exception->container_id);
        $this->assertNotNull($pwulfAttendee = Calendar_Model_Attender::getOwnAttender($exception->attendee));
        $this->assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $pwulfAttendee->status);

        $this->assertSame($eventSeries->getId(), $exception->base_event_id);
        $this->assertNotNull($rwrightExAttendee = $exception->attendee->find('user_id', $rwrightAttendee->user_id));
        $this->assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $rwrightExAttendee->status);
    }

    public function testInvitationSeriesExceptionRescheduledForDifferentAttendees(): void
    {
        Tinebase_Core::setUser($this->_personas['rwright']);
        $iMIP = $this->_createiMIPFromFile('invitationICALseriesNoException.ics');
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);

        $eventSeries = $iMIP->getExistingEvent($iMIP->getEvents()->getFirstRecord());
        $this->assertNull($eventSeries->organizer);
        $this->assertNotNull($eventSeries->organizer_email);
        $this->assertSame(Calendar_Model_Event::ORGANIZER_TYPE_EMAIL, $eventSeries->organizer_type);
        $this->assertSame(Calendar_Controller::getInstance()->getInvitationContainer(null, $eventSeries->organizer_email)->getId(),
            $eventSeries->container_id);
        $this->assertNotNull($rwrightAttendee = Calendar_Model_Attender::getOwnAttender($eventSeries->attendee));
        $this->assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $rwrightAttendee->status);

        Tinebase_Core::setUser($this->_personas['pwulf']);
        Calendar_Controller_MSEventFacade::unsetInstance();
        Calendar_Controller_Event::unsetInstance();

        $iMIP = $this->_createiMIPFromFile('invitationICALexception1.ics');
        $iMIP->ics = str_replace([
                'CREATED:20240613T160230Z',
                'DTEND;TZID=Europe/Berlin:20240613T084500',
            ], [
                'ATTENDEE;CN=Paul Mehrer;CUTYPE=INDIVIDUAL;EMAIL=' . $this->_personas['rwright']->accountEmailAddress . ';PART
 STAT=NEEDS-ACTION:mailto:' . $this->_personas['rwright']->accountEmailAddress . '
CREATED:20240613T160230Z',
            'DTEND;TZID=Europe/Berlin:20240613T084400',
            ], $iMIP->ics);
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);
        $exception = $iMIP->getExistingEvent($iMIP->getEvents()->getFirstRecord());
        $this->assertNull($exception->organizer);
        $this->assertNotNull($exception->organizer_email);
        $this->assertSame(Calendar_Model_Event::ORGANIZER_TYPE_EMAIL, $exception->organizer_type);
        $this->assertSame($eventSeries->container_id, $exception->container_id);
        $this->assertNotNull($pwulfAttendee = Calendar_Model_Attender::getOwnAttender($exception->attendee));
        $this->assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $pwulfAttendee->status);

        $this->assertSame($eventSeries->getId(), $exception->base_event_id);
        $this->assertNotNull($rwrightExAttendee = $exception->attendee->find('user_id', $rwrightAttendee->user_id));
        $this->assertSame(Calendar_Model_Attender::STATUS_NEEDSACTION, $rwrightExAttendee->status);
    }

    public function testInvitationExceptionSeriesForDifferentAttendees(): void
    {
        Tinebase_Core::setUser($this->_personas['pwulf']);
        $iMIP = $this->_createiMIPFromFile('invitationICALexception1.ics');
        $iMIP->ics = str_replace('CREATED:20240613T160230Z', 'ATTENDEE;CN=Paul Mehrer;CUTYPE=INDIVIDUAL;EMAIL=' . $this->_personas['rwright']->accountEmailAddress . ';PART
 STAT=NEEDS-ACTION:mailto:' . $this->_personas['rwright']->accountEmailAddress . '
CREATED:20240613T160230Z', $iMIP->ics);
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);
        $exception = $iMIP->getExistingEvent($iMIP->getEvents()->getFirstRecord());
        $this->assertNull($exception->organizer);
        $this->assertNotNull($exception->organizer_email);
        $this->assertSame(Calendar_Model_Event::ORGANIZER_TYPE_EMAIL, $exception->organizer_type);
        $this->assertNotNull($pwulfAttendee = Calendar_Model_Attender::getOwnAttender($exception->attendee));
        $this->assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $pwulfAttendee->status);

        Tinebase_Core::setUser($this->_personas['rwright']);
        Calendar_Controller_MSEventFacade::unsetInstance();
        Calendar_Controller_Event::unsetInstance();

        $iMIP = $this->_createiMIPFromFile('invitationICALseriesNoException.ics');
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);

        $eventSeries = $iMIP->getExistingEvent($iMIP->getEvents()->getFirstRecord());
        $exception = Calendar_Controller_MSEventFacade::getInstance()->get($exception->getId());
        $this->assertNull($eventSeries->organizer);
        $this->assertNotNull($eventSeries->organizer_email);
        $this->assertSame(Calendar_Model_Event::ORGANIZER_TYPE_EMAIL, $eventSeries->organizer_type);
        $this->assertSame(Calendar_Controller::getInstance()->getInvitationContainer(null, $eventSeries->organizer_email)->getId(),
            $eventSeries->container_id);
        $this->assertNotNull($rwrightAttendee = Calendar_Model_Attender::getOwnAttender($eventSeries->attendee));
        $this->assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $rwrightAttendee->status);
        $this->assertSame($eventSeries->container_id, $exception->container_id);
        $this->assertSame($eventSeries->getId(), $exception->base_event_id);
        $this->assertNull($exception->attendee->find('user_id', $rwrightAttendee->user_id));
    }

    public function testInvitationExternalReplyRecurInstance(): void
    {
        // force creation of external attendee
        $externalAttendee = new Calendar_Model_Attender(array(
            'user_type' => Calendar_Model_Attender::USERTYPE_EMAIL,
            'user_email' => 'mail@corneliusweiss.de',
            'status' => Calendar_Model_Attender::STATUS_NEEDSACTION,
        ));

        // create matching event
        $event = new Calendar_Model_Event(array(
            'summary' => 'TEST7',
            'dtstart' => '2011-11-30 14:00:00',
            'dtend' => '2011-11-30 15:00:00',
            'originator_tz' => 'Europe/Berlin',
            'description' => 'Early to bed and early to rise, makes a men healthy, wealthy and wise ...',
            'attendee' => $this->_getAttendee(),
            'organizer' => Tinebase_Core::getUser()->contact_id,
            'uid' => 'a8d10369e051094ae9322bd65e8afecac010bfc8',
            'rrule' => 'FREQ=DAILY;INTERVAL=1;COUNT=3',
        ));
        $event->attendee->addRecord($externalAttendee);
        $event = Calendar_Controller_Event::getInstance()->create($event);

        $iMIP = $this->_createiMIPFromFile('invitation_reply_external_accepted.ics');
        $iMIP->ics = str_replace([
            'BEGIN:VEVENT',
            'DTEND;TZID=Europe/Berlin:20111130T160000',
            'DTSTART;TZID=Europe/Berlin:20111130T150000',
        ], [
            "BEGIN:VEVENT\nRECURRENCE-ID;TZID=Europe/Berlin:20111201T150000",
            'DTEND;TZID=Europe/Berlin:20111201T160000',
            'DTSTART;TZID=Europe/Berlin:20111201T150000',
        ], $iMIP->ics);

        // TEST NORMAL REPLY
        try {
            //$this->_iMIPFrontend->autoProcess($iMIP);
            $this->_iMIPFrontend->process($iMIP);
        } catch (Exception $e) {
            $this->fail('TEST NORMAL REPLY autoProcess throws Exception: ' . $e);
        }

        $newEvent = $iMIP->getExistingEvent($iMIP->getEvents()->getFirstRecord());
        $this->assertSame($event->getId(), $newEvent->base_event_id);
    }

    public function testInvitationRecureExceptionThenSeries(): void
    {
        $iMIP = $this->_createiMIPFromFile('invitationICALexception1.ics');
        $iMIP->originator = $iMIP->getEvents()->getFirstRecord()->organizer_email;
        $iMIP->method = 'REQUEST';

        $this->_iMIPFrontend->prepareComponent($iMIP);
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);

        $createdException1 = Calendar_Controller_Event::getInstance()->get($iMIP->getEvents()->getFirstRecord()->getId());
        $this->assertSame('TEST', $createdException1->summary);
        $this->assertSame('13', $createdException1->dtstart->format('d'));
        $ownAttender = Calendar_Model_Attender::getOwnAttender($createdException1->attendee);
        $this->assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $ownAttender->status);


        $iMIP = $this->_createiMIPFromFile('invitationICALexception2.ics');
        $iMIP->originator = $iMIP->getEvents()->getFirstRecord()->organizer_email;
        $iMIP->method = 'REQUEST';

        $this->_iMIPFrontend->prepareComponent($iMIP);
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);

        $createdException2 = Calendar_Controller_Event::getInstance()->get($iMIP->getEvents()->getLastRecord()->getId());
        $this->assertSame('TEST', $createdException2->summary);
        $this->assertSame('14', $createdException2->dtstart->format('d'));
        $ownAttender = Calendar_Model_Attender::getOwnAttender($createdException2->attendee);
        $this->assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $ownAttender->status);


        $iMIP = $this->_createiMIPFromFile('invitationICALseries.ics');
        $iMIP->originator = $iMIP->getEvents()->getFirstRecord()->organizer_email;
        $iMIP->method = 'REQUEST';

        $this->_iMIPFrontend->prepareComponent($iMIP);
        /** @var Calendar_Model_iMIP $processedIMIP */
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);

        $createdSeries = Calendar_Controller_MSEventFacade::getInstance()->get($iMIP->getEvents()->getFirstRecord()->getId());
        $this->assertSame('TEST', $createdSeries->summary);
        $this->assertSame('12', $createdSeries->dtstart->format('d'));
        $this->assertFalse($createdSeries->isRecurException());
        $ownAttender = Calendar_Model_Attender::getOwnAttender($createdSeries->attendee);
        $this->assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $ownAttender->status);
        $this->assertNotFalse($createdSeries->exdate->getById($createdException1->getId()));
        $this->assertNotFalse($createdSeries->exdate->getById($createdException2->getId()));

        $updateException1 = Calendar_Controller_Event::getInstance()->get($createdException1->getId());
        $updateException2 = Calendar_Controller_Event::getInstance()->get($createdException2->getId());
        $this->assertSame($createdSeries->getId(), $updateException1->base_event_id);
        $this->assertSame($createdSeries->getId(), $updateException2->base_event_id);
        $this->assertSame($createdSeries->uid, $updateException1->uid);
        $this->assertSame($createdSeries->uid, $updateException2->uid);
    }

    /**
     * A recurring invitation from an external organizer whose email address is
     * also listed on the current user's contact must still be processed as an
     * external invitation.
     *
    public function testRecurringRequestFromOrganizerWithOwnContactEmail(): void
    {
        // add email address 'X' to the current user's contact
        $organizerEmail = 'external.organizer@example.org';
        $contact = Addressbook_Controller_Contact::getInstance()->get(Tinebase_Core::getUser()->contact_id);
        $contact->email_home = $organizerEmail;
        $contact = Addressbook_Controller_Contact::getInstance()->update($contact);
        $this->assertSame($organizerEmail, $contact->email_home);

        // iMIP: a simple recurring event with an external organizer using email
        // 'X' and the current user's contact email address as attendee
        $event = new Calendar_Model_Event([
            'summary'               => 'Recurring external event',
            'dtstart'               => Tinebase_DateTime::now()->setTime(10, 0),
            'dtend'                 => Tinebase_DateTime::now()->setTime(11, 0),
            'creation_time'         => Tinebase_DateTime::now(),
            'rrule'                 => 'FREQ=DAILY;INTERVAL=1;COUNT=3',
            'uid'                   => Tinebase_Record_Abstract::generateUID(),
            'organizer_email'       => $organizerEmail,
            'organizer_type'        => Calendar_Model_Event::ORGANIZER_TYPE_EMAIL,
            'organizer_displayname' => 'External Organizer',
            'attendee'              => new Tinebase_Record_RecordSet(Calendar_Model_Attender::class, [[
                'user_email' => Tinebase_Core::getUser()->accountEmailAddress,
                'user_type'  => Calendar_Model_Attender::USERTYPE_EMAIL,
                'role'       => Calendar_Model_Attender::ROLE_REQUIRED,
            ]]),
        ]);
        $ics = (new Calendar_Convert_Event_VCalendar_Generic())->fromTine20Model($event)->serialize();

        $iMIP = new Calendar_Model_iMIP([
            'id'         => Tinebase_Record_Abstract::generateUID(),
            'ics'        => $ics,
            'method'     => Calendar_Model_iMIP::METHOD_REQUEST,
            'originator' => $organizerEmail,
        ]);

        $this->_iMIPFrontend->process($iMIP);

        $this->assertEmpty($iMIP->preconditions, 'no preconditions should be raised');

        $imipEvent = $iMIP->getEvents()->getFirstRecord();
        $this->assertNotEmpty($imipEvent->rrule, 'event must be recurring');

        $createdEvent = Calendar_Controller_Event::getInstance()->get($imipEvent->getId());
        $this->assertSame($organizerEmail, $createdEvent->organizer_email);
        $this->assertTrue($createdEvent->hasExternalOrganizer(), 'organizer must be treated as external');
        $this->assertSame(Calendar_Controller::getInstance()->getInvitationContainer(null, $organizerEmail)->getId(),
            $createdEvent->container_id);

        $ownAttender = Calendar_Model_Attender::getOwnAttender($createdEvent->attendee);
        $this->assertNotNull($ownAttender, 'own attender missing');
        $this->assertSame(Calendar_Model_Attender::STATUS_NEEDSACTION, $ownAttender->status);
    }

    /**
     * A recurring invitation from an external organizer whose email address is
     * listed on a contact in another user's personal addressbook (which the
     * importer has no access to) must still be processed as an external
     * invitation without resolving the organizer to that inaccessible contact.
     *
    public function testRecurringRequestFromOrganizerWithEmailInOtherUsersAddressbook(): void
    {
        $organizerEmail = 'external.organizer@example.org';

        // add email address 'X' to a contact in sclever's personal addressbook
        Tinebase_Core::setUser($this->_personas['sclever']);
        Calendar_Controller_MSEventFacade::unsetInstance();
        $personalAdressbook = Tinebase_Container::getInstance()->getPersonalContainer($this->_personas['sclever'],
            Addressbook_Model_Contact::class, $this->_personas['sclever'])->getFirstRecord();
        $hiddenContact = Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
            'container_id' => $personalAdressbook->getId(),
            'email'        => $organizerEmail,
        ]), true);

        // process the iMIP as pwulf, who has no access to sclever's personal addressbook
        Tinebase_Core::setUser($this->_personas['pwulf']);
        Calendar_Controller_MSEventFacade::unsetInstance();
        Calendar_Controller_Event::unsetInstance();

        try {
            Addressbook_Controller_Contact::getInstance()->get($hiddenContact->getId());
            $this->fail('importer must not have access to the contact in the other users personal addressbook');
        } catch (Tinebase_Exception_AccessDenied $e) {
        }

        // iMIP: a simple recurring event with an external organizer using email
        // 'X' and the current user's contact email address as attendee
        $event = new Calendar_Model_Event([
            'summary'               => 'Recurring external event',
            'dtstart'               => Tinebase_DateTime::now()->setTime(10, 0),
            'dtend'                 => Tinebase_DateTime::now()->setTime(11, 0),
            'creation_time'         => Tinebase_DateTime::now(),
            'rrule'                 => 'FREQ=DAILY;INTERVAL=1;COUNT=3',
            'uid'                   => Tinebase_Record_Abstract::generateUID(),
            'organizer_email'       => $organizerEmail,
            'organizer_type'        => Calendar_Model_Event::ORGANIZER_TYPE_EMAIL,
            'organizer_displayname' => 'External Organizer',
            'attendee'              => new Tinebase_Record_RecordSet(Calendar_Model_Attender::class, [[
                'user_email' => Tinebase_Core::getUser()->accountEmailAddress,
                'user_type'  => Calendar_Model_Attender::USERTYPE_EMAIL,
                'role'       => Calendar_Model_Attender::ROLE_REQUIRED,
            ]]),
        ]);
        $ics = (new Calendar_Convert_Event_VCalendar_Generic())->fromTine20Model($event)->serialize();

        $iMIP = new Calendar_Model_iMIP([
            'id'         => Tinebase_Record_Abstract::generateUID(),
            'ics'        => $ics,
            'method'     => Calendar_Model_iMIP::METHOD_REQUEST,
            'originator' => $organizerEmail,
        ]);

        $this->_iMIPFrontend->process($iMIP);

        $this->assertEmpty($iMIP->preconditions, 'no preconditions should be raised');

        $imipEvent = $iMIP->getEvents()->getFirstRecord();
        $this->assertNotEmpty($imipEvent->rrule, 'event must be recurring');

        $createdEvent = Calendar_Controller_Event::getInstance()->get($imipEvent->getId());
        $createdOrganizerId = $createdEvent->organizer instanceof Tinebase_Record_Interface
            ? $createdEvent->organizer->getId()
            : $createdEvent->organizer;
        $this->assertSame($organizerEmail, $createdEvent->organizer_email);
        $this->assertNotSame($hiddenContact->getId(), $createdOrganizerId,
            'organizer must not be resolved to a contact the importer has no access to');
        $this->assertTrue($createdEvent->hasExternalOrganizer(), 'organizer must be treated as external');
        $this->assertSame(Calendar_Controller::getInstance()->getInvitationContainer(null, $organizerEmail)->getId(),
            $createdEvent->container_id);

        $ownAttender = Calendar_Model_Attender::getOwnAttender($createdEvent->attendee);
        $this->assertNotNull($ownAttender, 'own attender missing');
        $this->assertSame(Calendar_Model_Attender::STATUS_NEEDSACTION, $ownAttender->status);
    } */

    /**
     * external organizer moves a single event of an accepted recurring series by one hour.
     * we only auto process the update, we do not accept it yet:
     *  - a local event exception must have been created
     *  - our attendance status for the moved event must be NEEDS-ACTION instead of ACCEPTED
     */
    public function testAutoProcessRequestWithRecurExceptionFromExternalOrganizer(): void
    {
        $organizerEmail = 'external.organizer@example.org';
        $uid = Tinebase_Record_Abstract::generateUID();

        // iMIP: a recurring event from an external organizer, the current user is invited
        $event = new Calendar_Model_Event([
            'summary'               => 'Recurring external event',
            'dtstart'               => Tinebase_DateTime::now()->setTime(10, 0),
            'dtend'                 => Tinebase_DateTime::now()->setTime(11, 0),
            'creation_time'         => Tinebase_DateTime::now(),
            'rrule'                 => 'FREQ=DAILY;INTERVAL=1;COUNT=3',
            'uid'                   => $uid,
            'external_seq'          => 1,
            'organizer_email'       => $organizerEmail,
            'organizer_type'        => Calendar_Model_Event::ORGANIZER_TYPE_EMAIL,
            'organizer_displayname' => 'External Organizer',
            'attendee'              => new Tinebase_Record_RecordSet(Calendar_Model_Attender::class, [[
                'user_email' => Tinebase_Core::getUser()->accountEmailAddress,
                'user_type'  => Calendar_Model_Attender::USERTYPE_EMAIL,
                'role'       => Calendar_Model_Attender::ROLE_REQUIRED,
            ]]),
        ]);
        $ics = (new Calendar_Convert_Event_VCalendar_Generic())->fromTine20Model($event)->serialize();

        $iMIP = new Calendar_Model_iMIP([
            'id'         => Tinebase_Record_Abstract::generateUID(),
            'ics'        => $ics,
            'method'     => Calendar_Model_iMIP::METHOD_REQUEST,
            'originator' => $organizerEmail,
        ]);

        // we process and accept the invitation
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);

        $this->assertEmpty($iMIP->preconditions, 'no preconditions should be raised');
        $invitation = Calendar_Controller_Event::getInstance()->get($iMIP->getEvents()->getFirstRecord()->getId());
        $this->assertNotEmpty($invitation->rrule, 'event must be recurring');
        $ownAttender = Calendar_Model_Attender::getOwnAttender($invitation->attendee);
        $this->assertNotNull($ownAttender, 'own attender missing');
        $this->assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $ownAttender->status,
            'invitation must be accepted');

        // the external organizer moves the second occurrence of the series by one hour
        $originalDtstart = $invitation->dtstart->getClone()->addDay(1);
        $exceptionEvent = new Calendar_Model_Event([
            'summary'               => 'Recurring external event',
            'dtstart'               => $originalDtstart->getClone()->addHour(1),
            'dtend'                 => $originalDtstart->getClone()->addHour(2),
            'creation_time'         => Tinebase_DateTime::now(),
            'recurid'               => $originalDtstart,
            'uid'                   => $uid,
            'external_seq'          => 2,
            'organizer_email'       => $organizerEmail,
            'organizer_type'        => Calendar_Model_Event::ORGANIZER_TYPE_EMAIL,
            'organizer_displayname' => 'External Organizer',
            'attendee'              => new Tinebase_Record_RecordSet(Calendar_Model_Attender::class, [[
                'user_email' => Tinebase_Core::getUser()->accountEmailAddress,
                'user_type'  => Calendar_Model_Attender::USERTYPE_EMAIL,
                'role'       => Calendar_Model_Attender::ROLE_REQUIRED,
            ]]),
        ]);
        $ics = (new Calendar_Convert_Event_VCalendar_Generic())->fromTine20Model($exceptionEvent)->serialize();

        $iMIP = new Calendar_Model_iMIP([
            'id'         => Tinebase_Record_Abstract::generateUID(),
            'ics'        => $ics,
            'method'     => Calendar_Model_iMIP::METHOD_REQUEST,
            'originator' => $organizerEmail,
        ]);

        // we only auto process the update, we do not accept it yet
        $this->_iMIPFrontend->autoProcess($iMIP);

        $this->assertEmpty($iMIP->preconditions, 'no preconditions should be raised');

        // a local event exception for the moved occurrence must have been created
        $exceptions = Calendar_Controller_Event::getInstance()->search(new Calendar_Model_EventFilter([
            ['field' => 'uid', 'operator' => 'equals', 'value' => $uid],
            ['field' => 'base_event_id', 'operator' => 'equals', 'value' => $invitation->getId()],
        ]));
        $this->assertCount(1, $exceptions, 'a local event exception must have been created');

        $localException = Calendar_Controller_Event::getInstance()->get($exceptions->getFirstRecord()->getId());
        $this->assertTrue($localException->isRecurException(), 'local event must be an event exception');
        $expectedDtstart = $invitation->dtstart->getClone()->addDay(1)->addHour(1);
        $this->assertTrue($localException->dtstart->equals($expectedDtstart),
            'event exception must be moved by one hour');
        $this->assertSame(Calendar_Controller::getInstance()->getInvitationContainer(null, $organizerEmail)->getId(),
            $localException->container_id, 'event exception must be in the invitation container');

        // our attendance status for the moved event must be NEEDS-ACTION, not ACCEPTED
        $exceptionOwnAttender = Calendar_Model_Attender::getOwnAttender($localException->attendee);
        $this->assertNotNull($exceptionOwnAttender, 'own attender missing on event exception');
        $this->assertSame(Calendar_Model_Attender::STATUS_NEEDSACTION, $exceptionOwnAttender->status,
            'attendance status of the moved event must be NEEDS-ACTION, not ACCEPTED');


        $invitation = Calendar_Controller_Event::getInstance()->get($invitation->getId());
        $ownAttender = Calendar_Model_Attender::getOwnAttender($invitation->attendee);
        $this->assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $ownAttender?->status,
            'invitation must be accepted');
    }

    /**
     * external organizer cancels the whole series of a recurring invitation that has one exception.
     * the cancelation iMIP contains the base event and the exception.
     * we only auto process the cancelation:
     *  - the base event and the exception must be canceled
     */
    public function testAutoProcessCancelWithRecurExceptionFromExternalOrganizer(): void
    {
        $organizerEmail = 'external.organizer@example.org';
        $uid = Tinebase_Record_Abstract::generateUID();
        $getAttendees = function() {
            return new Tinebase_Record_RecordSet(Calendar_Model_Attender::class, [[
                'user_email' => Tinebase_Core::getUser()->accountEmailAddress,
                'user_type'  => Calendar_Model_Attender::USERTYPE_EMAIL,
                'role'       => Calendar_Model_Attender::ROLE_REQUIRED,
            ]]);
        };

        // iMIP: a recurring event with one exception from an external organizer
        $dtstart = Tinebase_DateTime::now()->setTime(10, 0);
        $exceptionRecurid = $dtstart->getClone()->addDay(1);
        $baseEvent = new Calendar_Model_Event([
            'summary'               => 'Recurring external event',
            'dtstart'               => $dtstart->getClone(),
            'dtend'                 => $dtstart->getClone()->addHour(1),
            'creation_time'         => Tinebase_DateTime::now(),
            'rrule'                 => 'FREQ=DAILY;INTERVAL=1;COUNT=3',
            'uid'                   => $uid,
            'external_seq'          => 1,
            'organizer_email'       => $organizerEmail,
            'organizer_type'        => Calendar_Model_Event::ORGANIZER_TYPE_EMAIL,
            'organizer_displayname' => 'External Organizer',
            'attendee'              => $getAttendees(),
        ]);
        $exceptionEvent = new Calendar_Model_Event([
            'summary'               => 'Recurring external event',
            'dtstart'               => $exceptionRecurid->getClone()->addHour(1),
            'dtend'                 => $exceptionRecurid->getClone()->addHour(2),
            'creation_time'         => Tinebase_DateTime::now(),
            'recurid'               => $exceptionRecurid,
            'uid'                   => $uid,
            'external_seq'          => 1,
            'organizer_email'       => $organizerEmail,
            'organizer_type'        => Calendar_Model_Event::ORGANIZER_TYPE_EMAIL,
            'organizer_displayname' => 'External Organizer',
            'attendee'              => $getAttendees(),
        ]);
        $ics = (new Calendar_Convert_Event_VCalendar_Generic())->fromTine20RecordSet(
            new Tinebase_Record_RecordSet(Calendar_Model_Event::class, [$baseEvent, $exceptionEvent], true, false)
        )->serialize();

        $iMIP = new Calendar_Model_iMIP([
            'id'         => Tinebase_Record_Abstract::generateUID(),
            'ics'        => $ics,
            'method'     => Calendar_Model_iMIP::METHOD_REQUEST,
            'originator' => $organizerEmail,
        ]);

        // we process the invitation
        $this->_iMIPFrontend->process($iMIP);

        $this->assertEmpty($iMIP->preconditions, 'no preconditions should be raised');

        $invitation = Calendar_Controller_Event::getInstance()->search(new Calendar_Model_EventFilter([
            ['field' => 'container_id', 'operator' => 'equals',
                'value' => Calendar_Controller::getInstance()->getInvitationContainer(null, $organizerEmail)->getId()],
            ['field' => 'uid', 'operator' => 'equals', 'value' => $uid],
            ['field' => 'recurid', 'operator' => 'isnull', 'value' => null],
        ]))->getFirstRecord();
        $this->assertNotNull($invitation, 'base event must have been created');
        $this->assertNotEmpty($invitation->rrule, 'base event must be recurring');
        $ownAttender = Calendar_Model_Attender::getOwnAttender($invitation->attendee);
        $this->assertNotNull($ownAttender, 'own attender missing on base event');
        $this->assertSame(Calendar_Model_Attender::STATUS_NEEDSACTION, $ownAttender->status,
            'attendance status of the base event must be NEEDS-ACTION');

        $localException = Calendar_Controller_Event::getInstance()->search(new Calendar_Model_EventFilter([
            ['field' => 'base_event_id', 'operator' => 'equals', 'value' => $invitation->getId()],
        ]))->getFirstRecord();
        $this->assertNotNull($localException, 'event exception must have been created');
        $exceptionOwnAttender = Calendar_Model_Attender::getOwnAttender($localException->attendee);
        $this->assertNotNull($exceptionOwnAttender, 'own attender missing on event exception');
        $this->assertSame(Calendar_Model_Attender::STATUS_NEEDSACTION, $exceptionOwnAttender->status,
            'attendance status of the event exception must be NEEDS-ACTION');

        // iMIP: the external organizer cancels the whole series,
        // the cancelation contains the base event and the exception
        $cancelBaseEvent = new Calendar_Model_Event([
            'summary'               => 'Recurring external event',
            'dtstart'               => $dtstart->getClone(),
            'dtend'                 => $dtstart->getClone()->addHour(1),
            'creation_time'         => Tinebase_DateTime::now(),
            'rrule'                 => 'FREQ=DAILY;INTERVAL=1;COUNT=3',
            'uid'                   => $uid,
            'external_seq'          => 2,
            'status'                => Calendar_Model_Event::STATUS_CANCELED,
            'organizer_email'       => $organizerEmail,
            'organizer_type'        => Calendar_Model_Event::ORGANIZER_TYPE_EMAIL,
            'organizer_displayname' => 'External Organizer',
            'attendee'              => $getAttendees(),
        ]);
        $cancelExceptionEvent = new Calendar_Model_Event([
            'summary'               => 'Recurring external event',
            'dtstart'               => $exceptionRecurid->getClone()->addHour(1),
            'dtend'                 => $exceptionRecurid->getClone()->addHour(2),
            'creation_time'         => Tinebase_DateTime::now(),
            'recurid'               => $exceptionRecurid,
            'uid'                   => $uid,
            'external_seq'          => 2,
            'status'                => Calendar_Model_Event::STATUS_CANCELED,
            'organizer_email'       => $organizerEmail,
            'organizer_type'        => Calendar_Model_Event::ORGANIZER_TYPE_EMAIL,
            'organizer_displayname' => 'External Organizer',
            'attendee'              => $getAttendees(),
        ]);
        $ics = (new Calendar_Convert_Event_VCalendar_Generic())->fromTine20RecordSet(
            new Tinebase_Record_RecordSet(Calendar_Model_Event::class, [$cancelBaseEvent, $cancelExceptionEvent], true, false)
        )->serialize();

        $iMIP = new Calendar_Model_iMIP([
            'id'         => Tinebase_Record_Abstract::generateUID(),
            'ics'        => $ics,
            'method'     => Calendar_Model_iMIP::METHOD_CANCEL,
            'originator' => $organizerEmail,
        ]);

        // we only auto process the cancelation
        $this->_iMIPFrontend->autoProcess($iMIP);

        $this->assertEmpty($iMIP->preconditions, 'no preconditions should be raised');

        $canceledInvitation = Calendar_Controller_Event::getInstance()->get($invitation->getId());
        $this->assertSame(Calendar_Model_Event::STATUS_CANCELED, $canceledInvitation->status,
            'base event must be canceled');
        $canceledException = Calendar_Controller_Event::getInstance()->get($localException->getId());
        $this->assertSame(Calendar_Model_Event::STATUS_CANCELED, $canceledException->status,
            'event exception must be canceled');
    }

    /**
     * recurring event series from an external organizer with three internal attendees
     * (current user, sclever, pwulf). The invitation is accepted.
     * The external organizer uninvites the attendees one after another via cancel iMIP messages
     * that are only auto processed:
     *  - the first attendee is uninvited from a single occurrence (new exception without him),
     *    he still attends the rest of the series
     *  - the second attendee is uninvited from the whole series (base event and exception)
     *  - the third attendee is uninvited from the series, but not from the exception
     */
    public function testAutoProcessUninviteAttendeeWithRecurException(): void
    {
        $organizerEmail = 'external.organizer@example.org';
        $uid = Tinebase_Record_Abstract::generateUID();
        $sclever = $this->_personas['sclever'];
        $pwulf = $this->_personas['pwulf'];
        $ownContactId = Tinebase_Core::getUser()->contact_id;
        $dtstart = Tinebase_DateTime::now()->setTime(10, 0);
        $calCtrl = Calendar_Controller_Event::getInstance();

        // a user that is no longer an attendee of an event only gets its free/busy information
        // -> disable acl checks to assert the actual attendee state of such events
        $readWithoutAclCheck = function (callable $fn) use ($calCtrl) {
            $oldAclCheck = $calCtrl->doContainerACLChecks(false);
            try {
                return $fn();
            } finally {
                $calCtrl->doContainerACLChecks($oldAclCheck);
            }
        };

        $getAttendees = function (array $contactIds) {
            $attendees = new Tinebase_Record_RecordSet(Calendar_Model_Attender::class);
            foreach ($contactIds as $contactId) {
                $attendees->addRecord(new Calendar_Model_Attender([
                    'user_id'   => $contactId,
                    'user_type' => Calendar_Model_Attender::USERTYPE_USER,
                    'role'      => Calendar_Model_Attender::ROLE_REQUIRED,
                ]));
            }
            return $attendees;
        };

        $getEvent = function (array $overrides) use ($organizerEmail, $uid) {
            return new Calendar_Model_Event(array_merge([
                'summary'               => 'Recurring external event',
                'creation_time'         => Tinebase_DateTime::now(),
                'uid'                   => $uid,
                'organizer_email'       => $organizerEmail,
                'organizer_type'        => Calendar_Model_Event::ORGANIZER_TYPE_EMAIL,
                'organizer_displayname' => 'External Organizer',
            ], $overrides));
        };

        // iMIP: a recurring event from an external organizer with three internal attendees
        $baseEvent = $getEvent([
            'dtstart'      => $dtstart->getClone(),
            'dtend'        => $dtstart->getClone()->addHour(1),
            'rrule'        => 'FREQ=DAILY;INTERVAL=1;COUNT=3',
            'external_seq' => 1,
            'attendee'     => $getAttendees([$ownContactId, $sclever->contact_id, $pwulf->contact_id]),
        ]);
        $ics = (new Calendar_Convert_Event_VCalendar_Generic())->fromTine20Model($baseEvent)->serialize();
        $iMIP = new Calendar_Model_iMIP([
            'id'         => Tinebase_Record_Abstract::generateUID(),
            'ics'        => $ics,
            'method'     => Calendar_Model_iMIP::METHOD_REQUEST,
            'originator' => $organizerEmail,
        ]);

        // we process and accept the invitation
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);
        $this->assertEmpty($iMIP->preconditions, 'no preconditions should be raised');

        $invitation = Calendar_Controller_Event::getInstance()->search(new Calendar_Model_EventFilter([
            ['field' => 'container_id', 'operator' => 'equals',
                'value' => Calendar_Controller::getInstance()->getInvitationContainer(null, $organizerEmail)->getId()],
            ['field' => 'uid', 'operator' => 'equals', 'value' => $uid],
            ['field' => 'recurid', 'operator' => 'isnull', 'value' => null],
        ]))->getFirstRecord();
        $this->assertNotNull($invitation, 'base event must have been created');
        $this->assertCount(3, $invitation->attendee, 'all three internal attendees must be invited');
        $ownAttender = Calendar_Model_Attender::getOwnAttender($invitation->attendee);
        $this->assertNotNull($ownAttender, 'own attender missing on base event');
        $this->assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $ownAttender->status,
            'invitation must be accepted');

        // the external organizer uninvites the first internal attendee from the first occurrence only:
        // a cancel iMIP containing the exception without the first attendee
        $cancelExceptionEvent = $getEvent([
            'dtstart'      => $dtstart->getClone(),
            'dtend'        => $dtstart->getClone()->addHour(1),
            'recurid'      => $dtstart->getClone(),
            'external_seq' => 2,
            'attendee'     => $getAttendees([$sclever->contact_id, $pwulf->contact_id]),
        ]);
        $ics = (new Calendar_Convert_Event_VCalendar_Generic())->fromTine20Model($cancelExceptionEvent)->serialize();
        $iMIP = new Calendar_Model_iMIP([
            'id'         => Tinebase_Record_Abstract::generateUID(),
            'ics'        => $ics,
            'method'     => Calendar_Model_iMIP::METHOD_CANCEL,
            'originator' => $organizerEmail,
        ]);

        // we only auto process the cancelation
        $this->_iMIPFrontend->autoProcess($iMIP);
        $this->assertEmpty($iMIP->preconditions, 'no preconditions should be raised');

        $localException = $calCtrl->search(new Calendar_Model_EventFilter([
            ['field' => 'base_event_id', 'operator' => 'equals', 'value' => $invitation->getId()],
        ]))->getFirstRecord();
        $this->assertNotNull($localException, 'event exception must have been created');
        $localException = $readWithoutAclCheck(fn() => $calCtrl->get($localException->getId()));
        $this->assertCount(2, $localException->attendee, 'exception must only have the remaining attendees');
        $this->assertNull(Calendar_Model_Attender::getOwnAttender($localException->attendee),
            'first attendee must be uninvited from the exception');

        $invitation = $calCtrl->get($invitation->getId());
        $this->assertNotNull(Calendar_Model_Attender::getOwnAttender($invitation->attendee),
            'first attendee must still attend the rest of the series');

        // the external organizer uninvites the second internal attendee from the whole series:
        // a cancel iMIP containing base event and exception without the second attendee
        Tinebase_Core::setUser($sclever);
        try {
            $cancelBaseEvent = $getEvent([
                'dtstart'      => $dtstart->getClone(),
                'dtend'        => $dtstart->getClone()->addHour(1),
                'rrule'        => 'FREQ=DAILY;INTERVAL=1;COUNT=3',
                'external_seq' => 3,
                'attendee'     => $getAttendees([$ownContactId, $pwulf->contact_id]),
            ]);
            $cancelExceptionEvent = $getEvent([
                'dtstart'      => $dtstart->getClone(),
                'dtend'        => $dtstart->getClone()->addHour(1),
                'recurid'      => $dtstart->getClone(),
                'external_seq' => 3,
                'attendee'     => $getAttendees([$pwulf->contact_id]),
            ]);
            $ics = (new Calendar_Convert_Event_VCalendar_Generic())->fromTine20RecordSet(
                new Tinebase_Record_RecordSet(Calendar_Model_Event::class, [$cancelBaseEvent, $cancelExceptionEvent], true, false)
            )->serialize();
            $iMIP = new Calendar_Model_iMIP([
                'id'         => Tinebase_Record_Abstract::generateUID(),
                'ics'        => $ics,
                'method'     => Calendar_Model_iMIP::METHOD_CANCEL,
                'originator' => $organizerEmail,
            ]);

            // we only auto process the cancelation
            $this->_iMIPFrontend->autoProcess($iMIP);
            $this->assertEmpty($iMIP->preconditions, 'no preconditions should be raised');
        } finally {
            Tinebase_Core::setUser($this->_originalTestUser);
        }

        $scleverAttender = new Calendar_Model_Attender([
            'user_id'   => $sclever->contact_id,
            'user_type' => Calendar_Model_Attender::USERTYPE_USER,
        ]);
        $this->assertNull(Calendar_Model_Attender::getAttendee(
            $calCtrl->get($invitation->getId())->attendee, $scleverAttender),
            'second attendee must be uninvited from the base event');
        $this->assertNull(Calendar_Model_Attender::getAttendee(
            $readWithoutAclCheck(fn() => $calCtrl->get($localException->getId()))->attendee, $scleverAttender),
            'second attendee must be uninvited from the exception');

        // the external organizer uninvites the third internal attendee from the series,
        // but not from the previously created exception:
        // a cancel iMIP containing the base event without the third attendee
        // and the exception with the third attendee
        Tinebase_Core::setUser($pwulf);
        try {
            $cancelBaseEvent = $getEvent([
                'dtstart'      => $dtstart->getClone(),
                'dtend'        => $dtstart->getClone()->addHour(1),
                'rrule'        => 'FREQ=DAILY;INTERVAL=1;COUNT=3',
                'external_seq' => 4,
                'attendee'     => $getAttendees([$ownContactId]),
            ]);
            $cancelExceptionEvent = $getEvent([
                'dtstart'      => $dtstart->getClone(),
                'dtend'        => $dtstart->getClone()->addHour(1),
                'recurid'      => $dtstart->getClone(),
                'external_seq' => 4,
                'attendee'     => $getAttendees([$pwulf->contact_id]),
            ]);
            $ics = (new Calendar_Convert_Event_VCalendar_Generic())->fromTine20RecordSet(
                new Tinebase_Record_RecordSet(Calendar_Model_Event::class, [$cancelBaseEvent, $cancelExceptionEvent], true, false)
            )->serialize();
            $iMIP = new Calendar_Model_iMIP([
                'id'         => Tinebase_Record_Abstract::generateUID(),
                'ics'        => $ics,
                'method'     => Calendar_Model_iMIP::METHOD_CANCEL,
                'originator' => $organizerEmail,
            ]);

            // we only auto process the cancelation
            $this->_iMIPFrontend->autoProcess($iMIP);
            $this->assertEmpty($iMIP->preconditions, 'no preconditions should be raised');
        } finally {
            Tinebase_Core::setUser($this->_originalTestUser);
        }

        $finalBaseEvent = $calCtrl->get($invitation->getId());
        $finalException = $readWithoutAclCheck(fn() => $calCtrl->get($localException->getId()));
        $pwulfAttender = new Calendar_Model_Attender([
            'user_id'   => $pwulf->contact_id,
            'user_type' => Calendar_Model_Attender::USERTYPE_USER,
        ]);

        // the base event must only have the first attendee left
        $this->assertCount(1, $finalBaseEvent->attendee, 'base event must only have the first attendee');
        $this->assertNotNull(Calendar_Model_Attender::getOwnAttender($finalBaseEvent->attendee),
            'first attendee must still attend the series');
        $this->assertNull(Calendar_Model_Attender::getAttendee($finalBaseEvent->attendee, $pwulfAttender),
            'third attendee must be uninvited from the base event');

        // the exception must only have the third attendee left
        $this->assertCount(1, $finalException->attendee, 'exception must only have the third attendee');
        $this->assertNull(Calendar_Model_Attender::getOwnAttender($finalException->attendee),
            'first attendee must be uninvited from the exception');
        $this->assertNotNull(Calendar_Model_Attender::getAttendee($finalException->attendee, $pwulfAttender),
            'third attendee must still attend the exception');
    }

    /**
     * the external organizer splits a daily series at its 6th occurrence ("this and following events"). Hardly any
     * client sends RECURRENCE-ID;RANGE=THISANDFUTURE for this - the organizer sends two separate REQUESTs instead:
     *  - the old series: same UID, higher SEQUENCE, RRULE with UNTIL before the split - its exceptions after the split
     *    are dropped
     *  - the new series: a new UID (Google: <old UID>_R<start of the split>) with its own RRULE
     * the old series must end before the split - no occurrence and no exception after it - so that the new series
     * doesn't duplicate occurrences, whichever of the two messages arrives first
     */
    public function testSeriesSplitByExternalOrganizer(): void
    {
        $this->_testSeriesSplitByExternalOrganizer(newSeriesFirst: false);
    }

    /**
     * like testSeriesSplitByExternalOrganizer, but the new series arrives before the truncated old series: until the
     * old series is truncated, the occurrences after the split are there twice
     */
    public function testSeriesSplitByExternalOrganizerNewSeriesFirst(): void
    {
        $this->_testSeriesSplitByExternalOrganizer(newSeriesFirst: true);
    }

    protected function _testSeriesSplitByExternalOrganizer(bool $newSeriesFirst): void
    {
        $uid = Tinebase_Record_Abstract::generateUID();
        $day = $this->_getExternalSeriesDayFn();
        $splitDay = 5;
        $this->_createAcceptedExternalSeries($uid);

        // the old series ends one second before the split (like Google does it), the exception after the split is
        // dropped, the one before the split is sent again
        $truncateIMIP = $this->_getExternalSeriesIMIP(Calendar_Model_iMIP::METHOD_REQUEST, [
            $this->_getExternalSeriesVevent($uid, 1, $day(0), ['RRULE:FREQ=DAILY;UNTIL='
                . $this->_toIcsUtc($day($splitDay)->subSecond(1))], 'ACCEPTED'),
            $this->_getExternalSeriesVevent($uid, 1, $day(2, 10), ['RECURRENCE-ID:' . $this->_toIcsUtc($day(2))],
                'ACCEPTED'),
        ]);
        // the new series starts at the split, 5 hours later
        $newUid = $uid . '_R' . $day($splitDay)->format('Ymd\THis');
        $newSeriesIMIP = $this->_getExternalSeriesIMIP(Calendar_Model_iMIP::METHOD_REQUEST, [
            $this->_getExternalSeriesVevent($newUid, 0, $day($splitDay, 14), ['RRULE:FREQ=DAILY;COUNT=5']),
        ]);
        $processNewSeries = function () use ($newSeriesIMIP) {
            // a new invitation: not auto processed, the user accepts it
            $this->_iMIPFrontend->autoProcess($newSeriesIMIP);
            $this->_iMIPFrontend->process($newSeriesIMIP, Calendar_Model_Attender::STATUS_ACCEPTED);
            $this->assertEmpty($newSeriesIMIP->preconditions, 'no preconditions expected for the new series');
        };

        if ($newSeriesFirst) {
            $processNewSeries();
            $this->assertCount(15, $this->_getExternalSeriesOccurrences(),
                'until the old series is truncated, the occurrences after the split are there twice');
        }
        $this->_iMIPFrontend->autoProcess($truncateIMIP);
        $this->assertEmpty($truncateIMIP->preconditions, 'no preconditions expected for the truncated series');
        if (! $newSeriesFirst) {
            $processNewSeries();
        }

        $expected = [];
        for ($i = 0; $i < 10; $i++) {
            $expected[$day($i)->format('Y-m-d')] = [$i >= $splitDay ? '14:00' : (2 === $i ? '10:00' : '09:00')];
        }
        $this->assertSame($expected, $this->_getExternalSeriesOccurrencesByDay(),
            'old series until the split (with its exception on the 3rd day), new series from the split on');

        $oldSeries = $this->_getExternalSeriesEvents($uid);
        $this->assertCount(2, $oldSeries, 'base event and the exception before the split expected'
            . ' - the exception after the split must be deleted');
        $oldBaseEvent = $oldSeries->find('recurid', null);
        $this->assertStringContainsString('UNTIL=', $oldBaseEvent->rrule);
        $this->assertSame(Calendar_Model_Attender::STATUS_ACCEPTED,
            Calendar_Model_Attender::getOwnAttender($oldBaseEvent->attendee)?->status,
            'the attendance of the old series must be kept');

        $newSeries = $this->_getExternalSeriesEvents($newUid);
        $this->assertCount(1, $newSeries);
        $this->assertSame(Calendar_Model_Attender::STATUS_ACCEPTED,
            Calendar_Model_Attender::getOwnAttender($newSeries->getFirstRecord()->attendee)?->status);
    }

    /**
     * some organizers don't truncate the old series when they split it, but cancel its occurrences after the split one
     * by one (CANCEL with RECURRENCE-ID): they must no longer take place - also the one with an exception
     */
    public function testCancelOccurrencesByExternalOrganizer(): void
    {
        $uid = Tinebase_Record_Abstract::generateUID();
        $day = $this->_getExternalSeriesDayFn();
        $this->_createAcceptedExternalSeries($uid);

        $vevents = [];
        for ($i = 5; $i < 10; $i++) {
            $vevents[] = $this->_getExternalSeriesVevent($uid, 1, $day($i, 7 === $i ? 10 : 9),
                ['RECURRENCE-ID:' . $this->_toIcsUtc($day($i)), 'STATUS:CANCELLED'], 'ACCEPTED');
        }
        $cancelIMIP = $this->_getExternalSeriesIMIP(Calendar_Model_iMIP::METHOD_CANCEL, $vevents);
        $this->_iMIPFrontend->autoProcess($cancelIMIP);
        $this->assertEmpty($cancelIMIP->preconditions, 'no preconditions expected');

        $expected = [];
        for ($i = 0; $i < 5; $i++) {
            $expected[$day($i)->format('Y-m-d')] = [2 === $i ? '10:00' : '09:00'];
        }
        $this->assertSame($expected, $this->_getExternalSeriesOccurrencesByDay(),
            'the cancelled occurrences must no longer take place');
    }

    /**
     * CANCEL with RECURRENCE-ID;RANGE=THISANDFUTURE (RFC 5545 3.2.13): the occurrence and all following ones are
     * cancelled
     */
    public function testCancelThisAndFutureByExternalOrganizer(): void
    {
        $uid = Tinebase_Record_Abstract::generateUID();
        $day = $this->_getExternalSeriesDayFn();
        // a colleague attends the series, too
        $sclever = $this->_personas['sclever'];
        $scleverAttendee = 'ATTENDEE;ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED:mailto:' . $sclever->accountEmailAddress;
        $this->_createAcceptedExternalSeries($uid, [$scleverAttendee]);
        $calCtrl = Calendar_Controller_Event::getInstance();
        $scleverAttendeeFilter = new Calendar_Model_Attender(['user_type' => Calendar_Model_Attender::USERTYPE_USER,
            'user_id' => $sclever->contact_id]);
        $series = $calCtrl->get($this->_getExternalSeriesEvents($uid)->find('recurid', null)->getId());
        $scleverSeriesAttendee = Calendar_Model_Attender::getAttendee($series->attendee, $scleverAttendeeFilter);
        $scleverSeriesAttendee->status = Calendar_Model_Attender::STATUS_ACCEPTED;
        $calCtrl->attenderStatusUpdate($series, $scleverSeriesAttendee, $scleverSeriesAttendee->status_authkey);
        $this->assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, Calendar_Model_Attender::getAttendee(
            $calCtrl->get($series->getId())->attendee, $scleverAttendeeFilter)?->status);

        $cancelIMIP = $this->_getExternalSeriesIMIP(Calendar_Model_iMIP::METHOD_CANCEL, [
            $this->_getExternalSeriesVevent($uid, 1, $day(5), ['RECURRENCE-ID;RANGE=THISANDFUTURE:'
                . $this->_toIcsUtc($day(5)), 'STATUS:CANCELLED', $scleverAttendee], 'ACCEPTED'),
        ]);
        $this->_iMIPFrontend->autoProcess($cancelIMIP);
        $this->assertEmpty($cancelIMIP->preconditions, 'no preconditions expected');

        $expected = [];
        for ($i = 0; $i < 5; $i++) {
            $expected[$day($i)->format('Y-m-d')] = [2 === $i ? '10:00' : '09:00'];
        }
        $this->assertSame($expected, $this->_getExternalSeriesOccurrencesByDay(),
            'the occurrence and all following ones must be cancelled');

        // the remaining occurrences are unchanged: the attendees don't need to answer again
        $series = $this->_getExternalSeriesEvents($uid)->find('recurid', null);
        $this->assertSame(Calendar_Model_Attender::STATUS_ACCEPTED,
            Calendar_Model_Attender::getOwnAttender($series->attendee)?->status);
        $this->assertSame(Calendar_Model_Attender::STATUS_ACCEPTED,
            Calendar_Model_Attender::getAttendee($series->attendee, $scleverAttendeeFilter)?->status);
    }

    /**
     * REQUEST with RECURRENCE-ID;RANGE=THISANDFUTURE (RFC 5545 3.2.13): the change applies to the occurrence and all
     * following ones. This is not supported (it needs a split of the series that keeps the UID of the organizer): the
     * message is rejected as unsupported instead of applying the change to the occurrence only
     */
    public function testRequestThisAndFutureByExternalOrganizer(): void
    {
        $uid = Tinebase_Record_Abstract::generateUID();
        $day = $this->_getExternalSeriesDayFn();
        $this->_createAcceptedExternalSeries($uid);

        // the occurrences from the 6th on take place 5 hours later
        $requestIMIP = $this->_getExternalSeriesIMIP(Calendar_Model_iMIP::METHOD_REQUEST, [
            $this->_getExternalSeriesVevent($uid, 1, $day(5, 14), [
                'RECURRENCE-ID;RANGE=THISANDFUTURE:' . $this->_toIcsUtc($day(5))], 'ACCEPTED'),
        ]);
        $this->_iMIPFrontend->prepareComponent($requestIMIP);
        $this->assertSame([Calendar_Model_iMIP::PRECONDITION_SUPPORTED],
            array_keys(current($requestIMIP->preconditions) ?: []), print_r($requestIMIP->preconditions, true));

        try {
            $this->_iMIPFrontend->autoProcess($requestIMIP);
            $this->fail('the message must be rejected');
        } catch (Calendar_Exception_iMIP) {
            $this->addToAssertionCount(1);
        }

        $expected = [];
        for ($i = 0; $i < 10; $i++) {
            $expected[$day($i)->format('Y-m-d')] = [in_array($i, [2, 7]) ? '10:00' : '09:00'];
        }
        $this->assertSame($expected, $this->_getExternalSeriesOccurrencesByDay(), 'the series must be unchanged');
    }

    protected const EXTERNAL_SERIES_ORGANIZER = 'series.organizer@example.org';

    /**
     * @return Closure(int, int=): Tinebase_DateTime the start of the occurrence of the given day of the test series
     */
    protected function _getExternalSeriesDayFn(): Closure
    {
        $dtstart = Tinebase_DateTime::now()->setTimezone('UTC')->addDay(1)->setTime(9, 0);
        return fn(int $n, int $hour = 9) => $dtstart->getClone()->addDay($n)->setTime($hour, 0);
    }

    /**
     * a daily series of 10 occurrences from the external organizer, accepted by the current user, with two exceptions
     * (one hour later): on the 3rd and the 8th day
     *
     * @param string[] $props further properties of the VEVENTs, e.g. ATTENDEE
     */
    protected function _createAcceptedExternalSeries(string $uid, array $props = []): void
    {
        $day = $this->_getExternalSeriesDayFn();
        $iMIP = $this->_getExternalSeriesIMIP(Calendar_Model_iMIP::METHOD_REQUEST, [
            $this->_getExternalSeriesVevent($uid, 0, $day(0), array_merge(['RRULE:FREQ=DAILY;COUNT=10'], $props)),
            $this->_getExternalSeriesVevent($uid, 0, $day(2, 10),
                array_merge(['RECURRENCE-ID:' . $this->_toIcsUtc($day(2))], $props)),
            $this->_getExternalSeriesVevent($uid, 0, $day(7, 10),
                array_merge(['RECURRENCE-ID:' . $this->_toIcsUtc($day(7))], $props)),
        ]);
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);
        $this->assertEmpty($iMIP->preconditions, 'no preconditions expected for the invitation');

        $expected = [];
        for ($i = 0; $i < 10; $i++) {
            $expected[$day($i)->format('Y-m-d')] = [in_array($i, [2, 7]) ? '10:00' : '09:00'];
        }
        $this->assertSame($expected, $this->_getExternalSeriesOccurrencesByDay());
        $this->assertCount(3, $this->_getExternalSeriesEvents($uid), 'base event and 2 exceptions expected');
    }

    protected function _toIcsUtc(Tinebase_DateTime $dt): string
    {
        return $dt->getClone()->setTimezone('UTC')->format('Ymd\THis\Z');
    }

    /**
     * @param string[] $props further properties, e.g. RRULE, RECURRENCE-ID, STATUS
     */
    protected function _getExternalSeriesVevent(string $uid, int $seq, Tinebase_DateTime $dtstart, array $props = [],
                                                string $ownPartstat = 'NEEDS-ACTION'): string
    {
        return implode("\r\n", array_merge([
            'BEGIN:VEVENT',
            'UID:' . $uid,
            'SEQUENCE:' . $seq,
            'DTSTAMP:' . $this->_toIcsUtc(Tinebase_DateTime::now()),
            'DTSTART:' . $this->_toIcsUtc($dtstart),
            'DTEND:' . $this->_toIcsUtc($dtstart->getClone()->addHour(1)),
            'SUMMARY:Daily sync',
            'ORGANIZER;CN=External Organizer:mailto:' . self::EXTERNAL_SERIES_ORGANIZER,
            'ATTENDEE;ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED;CN=External Organizer:mailto:'
                . self::EXTERNAL_SERIES_ORGANIZER,
            'ATTENDEE;ROLE=REQ-PARTICIPANT;PARTSTAT=' . $ownPartstat . ';RSVP=TRUE:mailto:'
                . Tinebase_Core::getUser()->accountEmailAddress,
        ], $props, ['END:VEVENT']));
    }

    /**
     * @param string[] $vevents
     */
    protected function _getExternalSeriesIMIP(string $method, array $vevents): Calendar_Model_iMIP
    {
        return new Calendar_Model_iMIP([
            'id'         => Tinebase_Record_Abstract::generateUID(),
            'ics'        => implode("\r\n", array_merge(['BEGIN:VCALENDAR', 'VERSION:2.0',
                'PRODID:-//tine//iMIP series test//EN', 'METHOD:' . $method], $vevents, ['END:VCALENDAR'])) . "\r\n",
            'method'     => $method,
            'originator' => self::EXTERNAL_SERIES_ORGANIZER,
        ]);
    }

    /**
     * @return Tinebase_Record_RecordSet<Calendar_Model_Event> base event and exceptions with the uid
     */
    protected function _getExternalSeriesEvents(string $uid): Tinebase_Record_RecordSet
    {
        return Calendar_Controller_Event::getInstance()->search(new Calendar_Model_EventFilter([
            ['field' => 'uid', 'operator' => 'equals', 'value' => $uid],
        ]));
    }

    /**
     * @return array<string, string[]> start times (H:i, UTC) of the occurrences of the next 12 days that take place
     *   (not cancelled), by day (Y-m-d, UTC)
     */
    protected function _getExternalSeriesOccurrencesByDay(): array
    {
        $result = [];
        foreach ($this->_getExternalSeriesOccurrences() as $occurrence) {
            $dtstart = $occurrence->dtstart->getClone()->setTimezone('UTC');
            $result[$dtstart->format('Y-m-d')][] = $dtstart->format('H:i');
        }
        ksort($result);
        foreach ($result as &$times) {
            sort($times);
        }
        return $result;
    }

    /**
     * @return Tinebase_Record_RecordSet<Calendar_Model_Event> occurrences of the next 12 days in the invitation
     *   container of the external organizer that take place (not cancelled)
     */
    protected function _getExternalSeriesOccurrences(): Tinebase_Record_RecordSet
    {
        $from = Tinebase_DateTime::now()->setTimezone('UTC')->setTime(0, 0);
        $until = $from->getClone()->addDay(12);
        $events = Calendar_Controller_Event::getInstance()->search(new Calendar_Model_EventFilter([
            ['field' => 'container_id', 'operator' => 'equals', 'value' => Calendar_Controller::getInstance()
                ->getInvitationContainer(null, self::EXTERNAL_SERIES_ORGANIZER)->getId()],
            ['field' => 'period', 'operator' => 'within', 'value' => ['from' => $from, 'until' => $until]],
        ]));
        Calendar_Model_Rrule::mergeRecurrenceSet($events, $from, $until);
        return $events->filter(fn(Calendar_Model_Event $event) => !$event->is_deleted
            && Calendar_Model_Event::STATUS_CANCELED !== $event->status);
    }

    /**
     * testInvitationExternalReply
     */
    public function testInvitationExternalReply()
    {
        $iMIP = $this->_createiMIPFromFile('invitation_reply_external_accepted.ics');

        // force creation of external attendee
        $externalAttendee = new Calendar_Model_Attender(array(
            'user_type'     => Calendar_Model_Attender::USERTYPE_EMAIL,
            'user_email'    => $iMIP->getEvents()->getFirstRecord()->attendee->getFirstRecord()->user_email,
            'status'        => Calendar_Model_Attender::STATUS_NEEDSACTION
        ));

        // create matching event
        $event = new Calendar_Model_Event(array(
            'summary'     => 'TEST7',
            'dtstart'     => '2011-11-30 14:00:00',
            'dtend'       => '2011-11-30 15:00:00',
            'description' => 'Early to bed and early to rise, makes a men healthy, wealthy and wise ...',
            'attendee'    => $this->_getAttendee(),
            'organizer'   => Tinebase_Core::getUser()->contact_id,
            'uid'         => 'a8d10369e051094ae9322bd65e8afecac010bfc8',
        ));
        $event->attendee->addRecord($externalAttendee);
        $event = Calendar_Controller_Event::getInstance()->create($event);
        
        // TEST NORMAL REPLY
        try {
            $this->_iMIPFrontend->autoProcess($iMIP);
        } catch (Exception $e) {
            $this->fail('TEST NORMAL REPLY autoProcess throws Exception: ' . $e);
        }
        unset($iMIP->existing_events);
        
        $updatedEvent = Calendar_Controller_Event::getInstance()->get($event->getId());
        $updatedExternalAttendee = Calendar_Model_Attender::getAttendee($updatedEvent->attendee, $externalAttendee);
        
        $this->assertEquals(3, count($updatedEvent->attendee));
        $this->assertEquals(Calendar_Model_Attender::STATUS_ACCEPTED, $updatedExternalAttendee->status, 'status not updated');
        $this->assertTrue(isset($updatedExternalAttendee->xprops()[Calendar_Model_Attender::XPROP_REPLY_DTSTAMP]) &&
            isset($updatedExternalAttendee->xprops()[Calendar_Model_Attender::XPROP_REPLY_SEQUENCE]),
            'xprops of attender not properly set: ' . print_r($updatedExternalAttendee->xprops(), true));
        $this->assertEquals($iMIP->getEvents()->getFirstRecord()->seq, $updatedExternalAttendee->xprops()[Calendar_Model_Attender::XPROP_REPLY_SEQUENCE]);
        $this->assertEquals($iMIP->getEvents()->getFirstRecord()->last_modified_time, $updatedExternalAttendee->xprops()[Calendar_Model_Attender::XPROP_REPLY_DTSTAMP]);
        
        // TEST NORMAL REPLY
        $updatedExternalAttendee->status = Calendar_Model_Attender::STATUS_NEEDSACTION;
        Calendar_Controller_Event::getInstance()->attenderStatusUpdate($updatedEvent, $updatedExternalAttendee, $updatedExternalAttendee->status_authkey);
        try {
            $iMIP->getEvents()->getFirstRecord()->seq = $iMIP->getEvents()->getFirstRecord()->seq + 1;
            $iMIP->preconditionsChecked = [];
            $this->_iMIPFrontend->autoProcess($iMIP);
        } catch (Exception $e) {
            $this->fail('TEST NORMAL REPLY autoProcess throws Exception: ' . $e);
        }
        unset($iMIP->existing_events);
        
        $updatedEvent = Calendar_Controller_Event::getInstance()->get($event->getId());
        $updatedExternalAttendee = Calendar_Model_Attender::getAttendee($updatedEvent->attendee, $externalAttendee);
        
        $this->assertEquals(3, count($updatedEvent->attendee));
        $this->assertEquals(Calendar_Model_Attender::STATUS_ACCEPTED, $updatedExternalAttendee->status, 'status not updated');
        $this->assertEquals($iMIP->getEvents()->getFirstRecord()->seq, $updatedExternalAttendee->xprops()[Calendar_Model_Attender::XPROP_REPLY_SEQUENCE]);
        $this->assertEquals($iMIP->getEvents()->getFirstRecord()->last_modified_time, $updatedExternalAttendee->xprops()[Calendar_Model_Attender::XPROP_REPLY_DTSTAMP]);
        
        // check if attendee are resolved
        $iMIP->getExistingEvent($iMIP->getEvents()->getFirstRecord(), true);
        $this->assertTrue(current($iMIP->existing_events)->attendee instanceof Tinebase_Record_RecordSet);
        $this->assertEquals(3, count(current($iMIP->existing_events)->attendee));
        
        // TEST NON RECENT REPLY (seq is the same as before)
        $iMIP->preconditionsChecked = [];
        try {
            $this->_iMIPFrontend->autoProcess($iMIP);
            $this->fail('autoProcess should throw Calendar_Exception_iMIP');
        } catch (Calendar_Exception_iMIP $cei) {
            $this->assertStringContainsString('iMIP preconditions failed: RECENT', $cei->getMessage());
        }
    }

    protected function _createiMIPFromFile($_filename): Calendar_Model_iMIP
    {
        $email = $this->_getEmailAddress();

        $ics = file_get_contents(dirname(__FILE__) . '/files/' . $_filename);
        $ics = preg_replace('/unittest@tine20\.org/', $email, $ics);
        $ics = preg_replace('/@tine20\.org/', '@' . TestServer::getPrimaryMailDomain(), $ics);

        $iMIP = new Calendar_Model_iMIP(array(
            'id'             => Tinebase_Record_Abstract::generateUID(),
            'ics'            => $ics,
            'method'         => 'REPLY',
            'originator'     => 'mail@Corneliusweiss.de',
        ));

        return $iMIP;
    }

    public function testExternalReplyFromGoogle()
    {
        $iMIP = $this->_createiMIPFromFile('google_confirm.ics');
        // force creation of external attendee
        $externalAttendee = new Calendar_Model_Attender(array(
            'user_type'     => Calendar_Model_Attender::USERTYPE_USER,
            'user_id'       => 'mail@cOrneliusweiss.de',
            'status'        => Calendar_Model_Attender::STATUS_NEEDSACTION
        ));

        // create matching event
        $event = new Calendar_Model_Event(array(
            'summary'     => 'testtermin google confirm',
            'dtstart'     => '2017-11-16 10:30:00',
            'dtend'       => '2017-11-16 11:30:00',
            'attendee'    => $this->_getAttendee(),
            'organizer'   => Tinebase_Core::getUser()->contact_id,
            'uid'         => '62050f080e53ca8e00353ff0a89c6c6aa4af3dec',
        ));
        $event->attendee->addRecord($externalAttendee);
        Calendar_Controller_Event::getInstance()->create($event);

        // TEST NORMAL REPLY
        try {
            $this->_iMIPFrontend->autoProcess($iMIP);
        } catch (Exception $e) {
            $this->fail('TEST NORMAL REPLY autoProcess throws Exception: ' . $e);
        }
    }

    /**
     * testExternalInvitationCancelProcessEvent
     *
     */
    public function testExternalInvitationCancelProcessEvent()
    {
        $iMIP = $this->testExternalInvitationRequestAutoProcess();
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);
        $existingEvent = $iMIP->getExistingEvent($iMIP->getEvents()->getFirstRecord(), true);
        $this->assertSame(Calendar_Model_Event::STATUS_CONFIRMED, $existingEvent->status);

        $ics = file_get_contents(dirname(__FILE__) . '/files/invitation_cancel.ics' );

        $iMIP = new Calendar_Model_iMIP(array(
            'id'             => Tinebase_Record_Abstract::generateUID(),
            'ics'            => $ics,
            'method'         => 'CANCEL',
            'originator'     => 'l.kneschke@calDav.org',
        ));

        // TEST CANCEL
        try {
            $this->_iMIPFrontend->process($iMIP);
        } catch (Exception $e) {
            $this->fail('TEST NORMAL CANCEL autoProcess throws Exception: ' . $e);
        }

        $existingEvent = $iMIP->getExistingEvent($iMIP->getEvents()->getFirstRecord(), true);
        $this->assertNotNull($existingEvent, 'event must not be deleted');
        $this->assertSame(Calendar_Model_Event::STATUS_CANCELED, $existingEvent->status);

        $ownAttender = Calendar_Model_Attender::getOwnAttender($existingEvent->attendee);
        static::assertNotNull($ownAttender, 'own attender must not be null');
        static::assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $ownAttender->status);
        $this->assertSame(Calendar_Model_Event::STATUS_CANCELED, $existingEvent->status);
    }

    /**
     * testExternalInvitationCancelProcessAttendee
     *
     */
    public function testExternalInvitationCancelProcessAttendee()
    {
        $iMIP = $this->testExternalInvitationRequestAutoProcess();
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);

        $ics = file_get_contents(dirname(__FILE__) . '/files/invitation_cancel.ics' );
        // set status to not cancelled, so that only attendees are removed from the event
        $ics = preg_replace('#STATUS:CANCELLED#', 'STATUS:CONFIRMED', $ics);

        $iMIP = new Calendar_Model_iMIP(array(
            'id'             => Tinebase_Record_Abstract::generateUID(),
            'ics'            => $ics,
            'method'         => 'CANCEL',
            'originator'     => 'l.kneschke@caldav.Org',
        ));

        // TEST CANCEL
        try {
            $this->_iMIPFrontend->process($iMIP);
        } catch (Exception $e) {
            $this->fail('TEST NORMAL CANCEL autoProcess throws Exception: ' . $e);
        }

        $updatedEvent = $iMIP->getExistingEvent($iMIP->getEvents()->getFirstRecord(), _refetch: true);
        $updatedEvent = Calendar_Controller_Event::getInstance()->get($updatedEvent->getId(), _aclProtect: false);
        $this->assertEquals(4, count($updatedEvent->attendee), 'attendee count must be 4');
    }

    /**
      * testInvitationCancel
      * 
      * @todo implement
      */
     public function testOrganizerSendBy()
     {
         $this->markTestIncomplete('implement me');
     }

    /**
     * testExternalInvitationRescheduleOutlook
     */
    public function testExternalInvitationRescheduleOutlook()
    {
        // TODO should not depend on IMAP/SMTP config ...
        $this->_checkIMAPConfig();

        // initial invitation
        $iMIP = $this->_testExternalImap('outlook_invitation.ics',
            3, 'Metaways Folgetermin ');
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);

        // reschedule/reply first user
        Calendar_Controller_EventNotificationsTests::flushMailer();
        $ics = Calendar_Frontend_WebDAV_EventTest::getVCalendar(dirname(__FILE__) . '/files/outlook_reschedule.ics');
        $ics = preg_replace('/20170816/', Tinebase_DateTime::now()->addDay(2)->format('Ymd'), $ics);
        $iMIP = new Calendar_Model_iMIP(array(
            'id' => Tinebase_Record_Abstract::generateUID(),
            'ics' => $ics,
            'method' => 'REQUEST',
            'originator' => 'l.kneschkE@caldav.org',
        ));
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_TENTATIVE);

        $updatedEvent = $iMIP->getExistingEvent($iMIP->getEvents()->getFirstRecord(), true);
        $this->assertEquals(Tinebase_DateTime::now()->addDay(2)->format('Y-m-d') . ' 11:00:00',
            $updatedEvent->dtstart->setTimezone($updatedEvent->originator_tz)->toString());
        
        $messages = Calendar_Controller_EventNotificationsTests::getMessages();
        $subject = quoted_printable_decode($messages[0]->getSubject());
        
        $this->assertEquals(1, count($messages), 'exactly one mail should be send');
        $this->assertTrue(in_array('l.kneschke@caldav.org', $messages[0]->getRecipients()), 'organizer is not a receipient');
        $this->assertStringContainsString('Tentative response', $subject, 'wrong subject');
        $this->assertStringContainsString('METHOD:REPLY', var_export($messages[0], TRUE), 'method missing');
        $this->assertStringContainsString('SEQUENCE:4', var_export($messages[0], TRUE), 'external sequence has not been keepted');


        // reply from second internal attendee
        Calendar_Controller_EventNotificationsTests::flushMailer();
        Tinebase_Core::set(Tinebase_Core::USER, $this->_personas['sclever']);
        Calendar_Model_Attender::clearCache();
        $iMIP = new Calendar_Model_iMIP(array(
            'id' => Tinebase_Record_Abstract::generateUID(),
            'ics' => $ics,
            'method' => 'REQUEST',
            'originator' => 'l.kNeschke@caldav.org',
        ));
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_DECLINED);
        $messages = Calendar_Controller_EventNotificationsTests::getMessages();
        $this->assertEquals(1, count($messages), 'exactly one mail should be send');
        $this->assertStringContainsString('Susan Clever declined event', $messages[0]->getSubject(), 'wrong subject');
        $this->assertStringContainsString('SEQUENCE:4', var_export($messages[0], TRUE), 'external sequence has not been keepted');

        // try outdated imip
        Tinebase_Core::set(Tinebase_Core::USER, $this->_personas['pwulf']);
        try {
            $iMIP = $this->_testExternalImap('outlook_invitation.ics',
                3, 'Metaways Folgetermin ', false, false);
        } catch (Calendar_Exception_iMIP $preconditionException) {}
        $this->assertIsArray($iMIP->preconditions);
        $this->assertIsArray(current($iMIP->preconditions));
        $this->assertArrayHasKey('RECENT', current($iMIP->preconditions));
    }

    public function testGoogleExternalInviteLongUID()
    {
        if (! $this->_smtpConfigReadyForIMIPTest()) {
            $this->markTestSkipped('smtp config not ready for test');
        }

        // test external invite
        $iMIP = $this->_createiMIPFromFile('google_external_inviteLongUID.ics');
        $iMIP->originator = $iMIP->getEvents()->getFirstRecord()->organizer_email;
        $iMIP->method = 'REQUEST';
        $this->_iMIPFrontend->prepareComponent($iMIP);
        /** @var Calendar_Model_iMIP $processedIMIP */
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);

        $createdEvent = Calendar_Controller_Event::getInstance()->get($iMIP->getEvents()->getFirstRecord()->getId());
        static::assertSame('test', $createdEvent->summary);
        static::assertSame('3evgs2i0jdkofmibc9u5cah0a9@googlePcomffffffffffffffff', $createdEvent->uid);
        $ownAttender = Calendar_Model_Attender::getOwnAttender($createdEvent->attendee);
        static::assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $ownAttender->status);

        // test external invite update
        $iMIP = $this->_createiMIPFromFile('google_external_inviteLongUID.ics');

        Tinebase_Core::set(Tinebase_Core::USER, $this->_personas['sclever']);

        $iMIP->originator = $iMIP->getEvents()->getFirstRecord()->organizer_email;
        $iMIP->method = 'REQUEST';

        $existingEvent = $iMIP->getExistingEvent($iMIP->getEvents()->getFirstRecord(), true);
        static::assertNotNull($existingEvent, 'can\'t get existing event');
        static::assertSame($createdEvent->uid, $existingEvent->uid, 'uid does not match');
        static::assertSame($createdEvent->getId(), $existingEvent->getId());

        $this->_iMIPFrontend->prepareComponent($iMIP);
        /** @var Calendar_Model_iMIP $processedIMIP */
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);

        $existingEvent = $iMIP->getExistingEvent($iMIP->getEvents()->getFirstRecord(), true);
        static::assertSame($createdEvent->uid, $existingEvent->uid, 'uid does not match');
        static::assertSame($createdEvent->getId(), $existingEvent->getId());
        $ownAttender = Calendar_Model_Attender::getOwnAttender($existingEvent->attendee);
        static::assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $ownAttender->status);

        Tinebase_Core::set(Tinebase_Core::USER, $this->_originalTestUser);
        $events = Calendar_Controller_Event::getInstance()->search(new Calendar_Model_EventFilter([
            ['field' => 'dtstart', 'operator' => 'equals', 'value' => $createdEvent->dtstart]
        ]));

        static::assertEquals(1, $events->count());
        $ownAttender = Calendar_Model_Attender::getOwnAttender($events->getFirstRecord()->attendee);
        static::assertNotNull($ownAttender, 'lost own attendee');
        static::assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $ownAttender->status);
    }

    /**
     * @return void
     * @throws Tinebase_Exception_InvalidArgument
     * @throws Tinebase_Exception_NotFound
     * @throws Tinebase_Exception_Record_NotDefined
     * @throws \Sabre\DAV\Exception\PreconditionFailed
     *        fails with:
     * Failed asserting that two strings are identical.
     * --- Expected
     * +++ Actual
     * @@ @@
     * -'a67943e2822b3efce064e4ae329409b0e9315c7a'
     * +'a39d587f3d28d79e78ac9e7387eb19c59470b1df'
     * /usr/share/tests/tine20/Calendar/Frontend/iMIPTest.php:1375
     * (static::assertSame($createdEvent->getId(), $record->getId());)
     *
     */
    #[\PHPUnit\Framework\Attributes\Group('nodockerci')]
    public function testGoogleExternalInviteLongUIDWebDAV()
    {
        // test external invite
        $iMIP = $this->_createiMIPFromFile('google_external_inviteLongUID.ics');
        $iMIP->originator = $iMIP->getEvents()->getFirstRecord()->organizer_email;
        $iMIP->method = 'REQUEST';
        $this->_iMIPFrontend->prepareComponent($iMIP);
        /** @var Calendar_Model_iMIP $processedIMIP */
        $this->_iMIPFrontend->process($iMIP, Calendar_Model_Attender::STATUS_ACCEPTED);

        $createdEvent = Calendar_Controller_Event::getInstance()->get($iMIP->getEvents()->getFirstRecord()->getId());
        static::assertSame('test', $createdEvent->summary);
        $ownAttender = Calendar_Model_Attender::getOwnAttender($createdEvent->attendee);
        static::assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $ownAttender->status);


        $oldHTTPAgent = $_SERVER['HTTP_USER_AGENT'];
        $_SERVER['HTTP_USER_AGENT'] = 'CalendarStore/5.0 (1127); iCal/5.0 (1535); Mac OS X/10.7.1 (11B26)';

        try {
            $vcalendar = Calendar_Frontend_WebDAV_EventTest::getVCalendar(dirname(__FILE__) .
                '/files/google_external_inviteLongUID.ics');

            Tinebase_Core::set(Tinebase_Core::USER, $this->_personas['sclever']);

            Tinebase_Container::getInstance()->resetClassCache();
            $id = '3evgs2i0jdkofmibc9u5cah0a9@googlePcomffffffffffffffff';
            $event = Calendar_Frontend_WebDAV_Event::create(Tinebase_Container::getInstance()->getPersonalContainer(
                $this->_personas['sclever'], Calendar_Model_Event::class,
                $this->_personas['sclever'])->getFirstRecord(),
                "$id.ics", $vcalendar);
            $record = $event->getRecord();

            static::assertSame($createdEvent->uid, $record->uid, 'uid does not match');
            static::assertSame($createdEvent->getId(), $record->getId());

            Tinebase_Core::set(Tinebase_Core::USER, $this->_originalTestUser);

            $events = Calendar_Controller_Event::getInstance()->search(new Calendar_Model_EventFilter([
                ['field' => 'dtstart', 'operator' => 'equals', 'value' => $createdEvent->dtstart]
            ]));

            static::assertEquals(1, $events->count());
            $ownAttender = Calendar_Model_Attender::getOwnAttender($events->getFirstRecord()->attendee);
            static::assertNotNull($ownAttender, 'lost own attendee');
            static::assertSame(Calendar_Model_Attender::STATUS_ACCEPTED, $ownAttender->status);
        } finally {
            $_SERVER['HTTP_USER_AGENT'] = $oldHTTPAgent;
        }
    }
}
