<?php
/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     EventManagers
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2025-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Tonia Wulff <t.leuschel@metaways.de>
 *
 */

/**
 * Test class for EventManagers_Json
 */
class EventManager_ControllerTest extends TestCase
{
    use EventManager_FormTestTrait;

    /**
     * set up tests
     */
    protected function setUp(): void
    {
        if (!Tinebase_Application::getInstance()->isInstalled('EventManager')) {
            self::markTestSkipped('App is not installed');
        }
        parent::setUp();
    }

    /**
     * the test changes configs of EventManager / Forms: clear their caches at the end of the test
     */
    protected bool $_clearConfigCaches = false;

    protected function tearDown(): void
    {
        parent::tearDown();

        // after the rollback of the test transaction: the tear down reads the configs before it, so caches cleared by
        // a cleanup of the test (_addCleanup()) would have the changed configs again - for all following tests
        if ($this->_clearConfigCaches) {
            Forms_Config::getInstance()->clearCache();
            EventManager_Config::getInstance()->clearCache();
        }
    }

    /**
     * try to add an event
     *
     */
    public function testAddEvent()
    {
        $event = $this->_getEvent();
        EventManager_Controller_Event::getInstance()->create($event);
        self::assertNotNull($event->getId());
    }

    /**
     * the event gets a form (Forms app) with its questions
     */
    public function testAddFormToEvent()
    {
        $event = $this->_createEventWithForm();
        $eventController = EventManager_Controller_Event::getInstance();

        $form = $eventController->getForm($event->getId());
        self::assertNotNull($form);
        self::assertSame(EventManager_Model_Event::class, $form->{Forms_Model_Form::FLD_OWNER_MODEL});
        self::assertSame($event->getId(), $form->{Forms_Model_Form::FLD_OWNER_ID});
        self::assertEqualsCanonicalizing(
            [$this->_formIds['extras'], $this->_formIds['arrival'], $this->_formIds['diet']],
            $form->{Forms_Model_Form::FLD_ITEMS}->getArrayOfIds()
        );
        $breakfast = $form->{Forms_Model_Form::FLD_ITEMS}->getById($this->_formIds['extras'])
            ->{Forms_Model_FormItem::FLD_CHOICES}->getById($this->_formIds['breakfast']);
        self::assertEquals(10, $breakfast->{Forms_Model_Choice::FLD_TOTAL_PLACES});

        // the json api returns the expanded form
        $jsonEvent = (new EventManager_Frontend_Json())->getEvent($event->getId());
        $jsonForm = $jsonEvent[EventManager_Model_Event::FLD_FORM] ?? null;
        self::assertSame($form->getId(), $jsonForm['id'] ?? null, print_r($jsonForm, true));
        self::assertCount(3, $jsonForm[Forms_Model_Form::FLD_ITEMS]);

        // saving the event without the form (null) keeps it
        $event = $eventController->get($event->getId());
        $event->{EventManager_Model_Event::FLD_FORM} = null;
        $eventController->update($event);
        self::assertSame($form->getId(), $eventController->getForm($event->getId())?->getId());

        // an event without form
        $other = $eventController->create($this->_getEvent());
        self::assertNull($eventController->getForm($other->getId()));
    }

    /**
     * the public rss feed lists only active events (like the public event list) and switches the acl checks of the
     * addressbook back on afterwards
     */
    public function testPublicRssFeed(): void
    {
        $eventCtrl = EventManager_Controller_Event::getInstance();
        $active = $eventCtrl->create($this->_getEvent());
        $draft = $this->_getEvent();
        $draft->status = EventManager_Config::getInstance()->get(EventManager_Config::EVENT_STATUS)->records
            ->getById('2');
        $draft = $eventCtrl->create($draft);

        $adbCtrl = Addressbook_Controller_Contact::getInstance();
        $aclChecks = $adbCtrl->doContainerACLChecks(true);
        $this->_addCleanup(fn () => $adbCtrl->doContainerACLChecks($aclChecks));

        $response = EventManager_Frontend_RssFeed::getInstance()->publicApiGetRssFeed();
        $this->assertSame(200, $response->getStatusCode());
        $xml = (string)$response->getBody();
        // the events by their links
        $this->assertStringContainsString('/EventManager/view/event/' . $active->getId(), $xml);
        $draftLink = '/EventManager/view/event/' . $draft->getId();
        $this->assertStringNotContainsString($draftLink, $xml, 'draft event in the public feed');
        $this->assertTrue($adbCtrl->doContainerACLChecks(), 'the acl checks of the addressbook are still off');
    }

    /**
     * try to add a registration to an event
     */
    public function testAddRegistrationToEvent()
    {
        $event = $this->_getEvent();
        EventManager_Controller_Event::getInstance()->create($event);
        $registration = $this->_getRegistration($event->getId());
        $created_registration = EventManager_Controller_Registration::getInstance()->create($registration);
        self::assertEquals(
            $registration->{EventManager_Model_Registration::FLD_EVENT_ID},
            $created_registration->{EventManager_Model_Registration::FLD_EVENT_ID}
        );
        $event = EventManager_Controller_Event::getInstance()->get($event->getId());
        self::assertCount(1, $event->{EventManager_Model_Event::FLD_REGISTRATIONS});

        $jsonEvent = (new EventManager_Frontend_Json)->getEvent($event->getId());
        $this->assertArrayHasKey('adr_one', $jsonEvent[EventManager_Model_Event::FLD_REGISTRATIONS][0][EventManager_Model_Registration::FLD_PARTICIPANT] ?? [], print_r($jsonEvent, true));
    }

    /**
     * try to add a registration to an event updating the event
     */
    public function testAddRegistrationToEventWithUpdate()
    {
        $event = $this->_getEvent();
        EventManager_Controller_Event::getInstance()->create($event);
        $registration = $this->_getRegistration($event->getId());
        $event->{EventManager_Model_Event::FLD_REGISTRATIONS} =
            new Tinebase_Record_RecordSet(EventManager_Model_Registration::class, [$registration]);
        $event = EventManager_Controller_Event::getInstance()->update($event);
        $updatedEvent = EventManager_Controller_Event::getInstance()->get($event->getId());
        self::assertCount(1, $updatedEvent->{EventManager_Model_Event::FLD_REGISTRATIONS});
        $registration = $updatedEvent->{EventManager_Model_Event::FLD_REGISTRATIONS}->getFirstRecord();
        self::assertNotNull($registration->{EventManager_Model_Registration::FLD_REGISTRANT});
    }

    /**
     * try to add a registrant to a registration different from participant
     */
    public function testAddRegistrantToRegistration()
    {
        $event = $this->_getEvent();
        EventManager_Controller_Event::getInstance()->create($event);
        $registration = $this->_getRegistration($event->getId(), null, true);
        $event->{EventManager_Model_Event::FLD_REGISTRATIONS} =
            new Tinebase_Record_RecordSet(EventManager_Model_Registration::class, [$registration]);
        self::assertNotEquals(
            $registration->{EventManager_Model_Registration::FLD_PARTICIPANT}->n_family,
            $registration->{EventManager_Model_Registration::FLD_REGISTRANT}->n_family
        );
        $event = EventManager_Controller_Event::getInstance()->update($event);
        $registration = $event->{EventManager_Model_Event::FLD_REGISTRATIONS}[0];
        self::assertNotEquals(
            $registration->{EventManager_Model_Registration::FLD_PARTICIPANT}->n_family,
            $registration->{EventManager_Model_Registration::FLD_REGISTRANT}->n_family
        );
    }

    /**
     * the registrant is denormalized per event: a contact registering several participants of an event (e.g. a mother
     * her children, and herself) is one register contact for all these registrations
     */
    public function testRegistrantIsSharedByTheRegistrationsOfAnEvent()
    {
        $eventCtrl = EventManager_Controller_Event::getInstance();
        $regCtrl = EventManager_Controller_Registration::getInstance();
        $event = $eventCtrl->create($this->_getEvent());
        $otherEvent = $eventCtrl->create($this->_getEvent());
        $mother = $this->_createContact('mother');

        $registrationIds = [];
        foreach ([$this->_createContact('kid1'), $this->_createContact('kid2'), $mother] as $participant) {
            $registrationIds[] = $regCtrl->create(
                $this->_getRegistrationOf($event->getId(), $participant, $mother)
            )->getId();
        }
        $otherRegistration = $regCtrl->create(
            $this->_getRegistrationOf($otherEvent->getId(), $this->_createContact('kid1'), $mother)
        );

        $registrantId = $regCtrl->get($registrationIds[0])->getIdFromProperty(
            EventManager_Model_Registration::FLD_REGISTRANT
        );
        foreach ($registrationIds as $registrationId) {
            $registration = $regCtrl->get($registrationId);
            self::assertSame($registrantId, $registration->getIdFromProperty(
                EventManager_Model_Registration::FLD_REGISTRANT
            ));
            self::assertInstanceOf(EventManager_Model_Register_Contact::class,
                $registration->{EventManager_Model_Registration::FLD_REGISTRANT});
        }
        self::assertNotSame($registrantId, $regCtrl->get($otherRegistration->getId())->getIdFromProperty(
            EventManager_Model_Registration::FLD_REGISTRANT
        ), 'registrant record is per event');

        $registrant = EventManager_Controller_Register_Contact::getInstance()->get($registrantId);
        self::assertSame($mother->getId(), $registrant->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID});
        self::assertSame($event->getId(), $registrant->{EventManager_Model_Register_Contact::FLD_EVENT_ID});
        self::assertEmpty($registrant->{EventManager_Model_Register_Contact::FLD_REGISTRATION_ID});
        self::assertSame(EventManager_Model_Registration::FLD_REGISTRANT,
            $registrant->{EventManager_Model_Register_Contact::FLD_REGISTRATION_TYPE});

        // the participant data of the mother's own registration is her registrant data in the event
        $ownRegistration = $regCtrl->get($registrationIds[2]);
        $ownRegistration->{EventManager_Model_Registration::FLD_PARTICIPANT}->tel_cell = '0170 1234567';
        $regCtrl->update($ownRegistration);
        self::assertSame('0170 1234567', $regCtrl->get($registrationIds[0])
            ->{EventManager_Model_Registration::FLD_REGISTRANT}->tel_cell);

        // the record is deleted with the last registration using it
        $rcCtrl = EventManager_Controller_Register_Contact::getInstance();
        $regCtrl->delete([$registrationIds[0], $registrationIds[1]]);
        self::assertSame($registrantId, $rcCtrl->get($registrantId)->getId());
        $regCtrl->delete([$registrationIds[2]]);
        try {
            $rcCtrl->get($registrantId);
            self::fail('registrant record of the event should be deleted with its last registration');
        } catch (Tinebase_Exception_NotFound) {
        }
    }

    /**
     * the client saves the registrations with the event: a contact picked as registrant comes as a new copy (new id,
     * original_id), the registrant of an existing registration as the register contact (maybe edited: "edit copy")
     */
    public function testRegistrantPerEventWithJsonFrontend()
    {
        $json = new EventManager_Frontend_Json();
        $event = EventManager_Controller_Event::getInstance()->create($this->_getEvent());
        $mother = $this->_createContact('mother');
        $defaults = EventManager_Controller_Registration::getInstance()->getDefaultRegistrationKeyFields();

        $eventData = $json->getEvent($event->getId());
        foreach ([$this->_createContact('kid1'), $this->_createContact('kid2')] as $kid) {
            $eventData[EventManager_Model_Event::FLD_REGISTRATIONS][] = [
                'event_id'       => $event->getId(),
                'participant'    => $this->_getPickedCopy($kid),
                'registrant'     => $this->_getPickedCopy($mother),
                'has_registrant' => true,
                'function'       => $defaults['function'],
                'source'         => $defaults['source'],
                'status'         => $defaults['status'],
            ];
        }
        $eventData = $json->saveEvent($eventData);
        $registrations = $eventData[EventManager_Model_Event::FLD_REGISTRATIONS];
        self::assertCount(2, $registrations);
        $registrantId = $registrations[0]['registrant']['id'];
        self::assertSame($registrantId, $registrations[1]['registrant']['id']);
        self::assertSame($mother->getId(), $this->_idOf($registrations[1]['registrant']['original_id']));

        // edit copy: changes the registrant of all registrations of the event
        $eventData[EventManager_Model_Event::FLD_REGISTRATIONS][0]['registrant']['tel_cell'] = '0170 7654321';
        $eventData = $json->saveEvent($eventData);
        $registrations = $eventData[EventManager_Model_Event::FLD_REGISTRATIONS];
        self::assertSame($registrantId, $registrations[1]['registrant']['id']);
        self::assertSame('0170 7654321', $registrations[1]['registrant']['tel_cell']);

        // another registrant for one registration: the other registration keeps the mother
        $father = $this->_createContact('father');
        $eventData[EventManager_Model_Event::FLD_REGISTRATIONS][1]['registrant'] = $this->_getPickedCopy($father);
        $eventData = $json->saveEvent($eventData);
        $registrantOriginals = [];
        foreach ($eventData[EventManager_Model_Event::FLD_REGISTRATIONS] as $registration) {
            $registrantOriginals[$registration['registrant']['id']] = $this->_idOf($registration['registrant']['original_id']);
        }
        self::assertCount(2, $registrantOriginals, print_r($registrantOriginals, true));
        self::assertSame($mother->getId(), $registrantOriginals[$registrantId] ?? null);
        self::assertContains($father->getId(), $registrantOriginals);

        // the mother's registration is removed: her registrant record of the event is deleted
        $eventData[EventManager_Model_Event::FLD_REGISTRATIONS] = array_values(array_filter(
            $eventData[EventManager_Model_Event::FLD_REGISTRATIONS],
            fn ($registration) => $registration['registrant']['id'] !== $registrantId
        ));
        $json->saveEvent($eventData);
        try {
            EventManager_Controller_Register_Contact::getInstance()->get($registrantId);
            self::fail('registrant record of the event should be deleted with its last registration');
        } catch (Tinebase_Exception_NotFound) {
        }
    }

    /**
     * the json api resolves record fields like original_id
     */
    protected function _idOf($value): ?string
    {
        return is_array($value) ? ($value['id'] ?? null) : $value;
    }

    /**
     * without duplicate check: the tests create contacts of the same name (e.g. a kid1 for each event), and the
     * duplicate check of the contacts depends on the installation
     */
    protected function _createContact(string $name): Addressbook_Model_Contact
    {
        return Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
            'n_given'  => $name,
            'n_family' => 'registrant test',
        ]), false);
    }

    /**
     * a contact as the record picker of the client sends it: a new copy with the original_id
     */
    protected function _getPickedCopy(Addressbook_Model_Contact $contact): array
    {
        return array_merge((new Addressbook_Frontend_Json())->getContact($contact->getId()), [
            'id'          => Tinebase_Record_Abstract::generateUID(),
            'original_id' => $contact->getId(),
        ]);
    }

    protected function _getRegistrationOf(
        string $eventId,
        Addressbook_Model_Contact $participant,
        Addressbook_Model_Contact $registrant
    ): EventManager_Model_Registration {
        $defaults = EventManager_Controller_Registration::getInstance()->getDefaultRegistrationKeyFields();
        return new EventManager_Model_Registration([
            'event_id'       => $eventId,
            'participant'    => $participant,
            'registrant'     => $registrant,
            'has_registrant' => $participant->getId() !== $registrant->getId(),
            'function'       => $defaults['function'],
            'source'         => $defaults['source'],
            'status'         => $defaults['status'],
        ], true);
    }

    /**
     * questions without answers can be removed from the form of the event, questions with answers can't
     */
    public function testDeleteFormItemFromEvent()
    {
        $event = $this->_createEventWithForm();
        $registration = EventManager_Controller_Registration::getInstance()->create($this->_getRegistration(
            $event->getId(),
            [$this->_answer('arrival', [Forms_Model_Answer::FLD_VALUE_TEXT => 'Monday'])]
        ));
        self::assertSame(
            'Monday',
            $this->_findAnswer($registration->getId(), 'arrival')?->{Forms_Model_Answer::FLD_VALUE_TEXT}
        );

        $eventController = EventManager_Controller_Event::getInstance();
        $event = $eventController->get($event->getId());
        $event->{EventManager_Model_Event::FLD_FORM} = $eventController->getForm($event->getId());
        $event->{EventManager_Model_Event::FLD_FORM}->{Forms_Model_Form::FLD_ITEMS}->removeById($this->_formIds['diet']);
        $eventController->update($event);
        $items = $eventController->getForm($event->getId())->{Forms_Model_Form::FLD_ITEMS};
        self::assertFalse((bool) $items->getById($this->_formIds['diet']), 'question was not deleted');
        self::assertCount(2, $items);

        // the question with answers stays (the expected error must not roll back the test transaction)
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);
        $event = $eventController->get($event->getId());
        $event->{EventManager_Model_Event::FLD_FORM} = $eventController->getForm($event->getId());
        $event->{EventManager_Model_Event::FLD_FORM}->{Forms_Model_Form::FLD_ITEMS}
            ->removeById($this->_formIds['arrival']);
        try {
            $eventController->update($event);
            self::fail('question with answers was deleted');
        } catch (Tinebase_Exception_SystemGeneric $e) {
            self::assertStringContainsString('Anreise', $e->getMessage());
        }
        self::assertTrue((bool) $eventController->getForm($event->getId())->{Forms_Model_Form::FLD_ITEMS}
            ->getById($this->_formIds['arrival']));
        self::assertNotNull($this->_findAnswer($registration->getId(), 'arrival'));
    }

    /**
     * the forms and answers have the grants of their event: without a grant of the folder of the event the generic
     * record api of Tinebase gets nothing of them, EventManager gets them with the registration / event
     */
    public function testAnswersOnlyThroughTheRegistration()
    {
        // expected errors must not roll back the test transaction
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);
        $nobody = $this->_createTestUser();
        $event = $this->_getEvent();
        $event->{EventManager_Model_Event::FLD_CONTAINER_ID} = $this->_createEventFolder()->getId();
        $event->{EventManager_Model_Event::FLD_FORM} = $this->_getFormData();
        $event = EventManager_Controller_Event::getInstance()->create($event);
        $registration = EventManager_Controller_Registration::getInstance()->create(
            $this->_getRegistration($event->getId(), [
                $this->_answer('arrival', [Forms_Model_Answer::FLD_VALUE_TEXT => 'secret-arrival']),
            ])
        );
        $answer = $this->_findAnswer($registration->getId(), 'arrival');
        self::assertNotNull($answer);

        $originalUser = Tinebase_Core::getUser();
        Tinebase_Core::setUser($nobody);
        try {
            $this->_assertNoGenericAccess($registration, $answer);
        } finally {
            Tinebase_Core::setUser($originalUser);
        }
        self::assertSame(
            'secret-arrival',
            $this->_findAnswer($registration->getId(), 'arrival')->{Forms_Model_Answer::FLD_VALUE_TEXT},
            'unchanged'
        );

        // EventManager gets the answers and the form with the registration / event
        $json = (new EventManager_Frontend_Json())->getRegistration($registration->getId());
        self::assertSame(
            'secret-arrival',
            $json[EventManager_Model_Registration::FLD_FORM_RESPONSE][Forms_Model_FormResponse::FLD_ANSWERS][0]
                [Forms_Model_Answer::FLD_VALUE_TEXT] ?? null,
            print_r($json[EventManager_Model_Registration::FLD_FORM_RESPONSE] ?? null, true)
        );
        $json = (new EventManager_Frontend_Json())->getEvent($event->getId());
        self::assertContains(
            $this->_formIds['arrival'],
            array_column($json[EventManager_Model_Event::FLD_FORM][Forms_Model_Form::FLD_ITEMS] ?? [], 'id')
        );
    }

    protected function _assertNoGenericAccess(
        EventManager_Model_Registration $registration,
        Forms_Model_Answer $answer
    ): void {
        $tinebaseJson = new Tinebase_Frontend_Json();
        $result = $tinebaseJson->autoComplete('Forms', 'Answer', 'value_text', 'secret');
        self::assertSame(0, $result['totalcount'], print_r($result, true));

        $result = $tinebaseJson->updateMultipleRecords('Forms', 'Answer', [
            ['name' => Forms_Model_Answer::FLD_VALUE_TEXT, 'value' => 'changed'],
        ], [
            ['field' => 'id', 'operator' => 'equals', 'value' => $answer->getId()],
        ]);
        self::assertSame(0, $result['totalcount'], print_r($result, true));

        try {
            Forms_Controller_Answer::getInstance()->get($answer->getId());
            self::fail('the answer must not be readable without a grant of the event');
        } catch (Tinebase_Exception_AccessDenied) {
        }
        self::assertCount(0, Forms_Controller_Answer::getInstance()->getMultiple([$answer->getId()]));
        try {
            (new EventManager_Frontend_Json())->getRegistration($registration->getId());
            self::fail('the registration must not be readable without a grant of the event');
        } catch (Tinebase_Exception_AccessDenied) {
        }
    }

    /**
     * the public pages, the folder name and the statistics don't load the registrations with their answers (an event
     * with many registrations: every page view and every registration would load all of them)
     */
    public function testInternalLoadsWithoutRegistrations()
    {
        $event = $this->_createEventWithForm();
        $controller = EventManager_Controller_Event::getInstance();
        for ($i = 0; $i < 3; $i++) {
            EventManager_Controller_Registration::getInstance()->create($this->_getRegistration(
                $event->getId(),
                [$this->_answer('arrival', [Forms_Model_Answer::FLD_VALUE_TEXT => 'by train'])]
            ));
        }

        $public = null;
        self::assertSame(0, $this->_countQueries(
            [EventManager_Model_Registration::TABLE_NAME, Forms_Model_Answer::TABLE_NAME],
            function () use ($controller, $event, &$public) {
                $public = $controller->getPublicEvent($event->getId());
            }
        ), 'public event');
        self::assertContains(
            $this->_formIds['arrival'],
            $public->{EventManager_Model_Event::FLD_FORM}->{Forms_Model_Form::FLD_ITEMS}->getArrayOfIds(),
            'the public event has its form'
        );
        self::assertNotEmpty($controller->getEventName($public));

        $folderName = null;
        self::assertSame(0, $this->_countQueries(
            [EventManager_Model_Registration::TABLE_NAME, Forms_Model_Answer::TABLE_NAME, Forms_Model_Form::TABLE_NAME],
            function () use ($controller, $event, &$folderName) {
                $folderName = $controller->getEventFolderName($event->getId());
            }
        ), 'folder name');
        self::assertSame($controller->getEventName($controller->get($event->getId())), $folderName);

        $seq = (int)$controller->get($event->getId(), null, false)->seq;
        self::assertSame(0, $this->_countQueries(
            [Forms_Model_Answer::TABLE_NAME],
            fn() => $controller->updateStatistics($event->getId())
        ), 'statistics');
        $updated = $controller->get($event->getId(), null, false);
        self::assertEquals(3, $updated->{EventManager_Model_Event::FLD_BOOKED_PLACES});
        self::assertEquals(
            (int)$updated->{EventManager_Model_Event::FLD_TOTAL_PLACES} - 3,
            $updated->{EventManager_Model_Event::FLD_AVAILABLE_PLACES}
        );
        self::assertSame($seq + 1, (int)$updated->seq, 'the statistics are an update with modlog');
    }

    /**
     * the number of SELECT queries on the given tables while $fn runs
     *
     * @param string[] $tables
     */
    protected function _countQueries(array $tables, callable $fn): int
    {
        return $this->_countQueriesOn($this->_profileQueries($fn), $tables);
    }

    /**
     * the queries while $fn runs
     *
     * @return Zend_Db_Profiler_Query[]
     */
    protected function _profileQueries(callable $fn): array
    {
        $profiler = Tinebase_Core::getDb()->getProfiler();
        $wasEnabled = $profiler->getEnabled();
        $profiler->setEnabled(true);
        $profiler->clear();
        try {
            $fn();
            return $profiler->getQueryProfiles(null, true) ?: [];
        } finally {
            $profiler->clear();
            $profiler->setEnabled($wasEnabled);
        }
    }

    /**
     * @param Zend_Db_Profiler_Query[] $queries
     * @param string[] $tables
     */
    protected function _countQueriesOn(array $queries, array $tables, int $queryType = Zend_Db_Profiler::SELECT): int
    {
        return count(array_filter($queries, function (Zend_Db_Profiler_Query $query) use ($tables, $queryType) {
            if ($query->getQueryType() !== $queryType) {
                return false;
            }
            foreach ($tables as $table) {
                if (str_contains($query->getQuery(), '`' . SQL_TABLE_PREFIX . $table . '`')) {
                    return true;
                }
            }
            return false;
        }));
    }

    /**
     * the answers of a registration book the places of the chosen choices, deleting the answers releases them
     */
    public function testAddAndDeleteAnswersOfRegistration()
    {
        $event = $this->_createEventWithForm();
        $controller = EventManager_Controller_Registration::getInstance();
        $registration = $controller->create($this->_getRegistration($event->getId(), [
            $this->_breakfastAnswer(),
            $this->_answer('arrival', [Forms_Model_Answer::FLD_VALUE_TEXT => 'Monday']),
        ]));

        // the answers belong to the form of the event, the place is booked
        $response = $this->_getFormResponse($registration->getId());
        self::assertNotNull($response);
        self::assertSame(
            EventManager_Controller_Event::getInstance()->getForm($event->getId())->getId(),
            $response->getIdFromProperty(Forms_Model_FormResponse::FLD_FORM_ID)
        );
        self::assertSame(EventManager_Model_Registration::class, $response->{Forms_Model_FormResponse::FLD_OWNER_MODEL});
        self::assertCount(2, $response->{Forms_Model_FormResponse::FLD_ANSWERS});
        self::assertSame(1, $this->_getBookedPlaces());
        self::assertSame(
            9,
            $this->_getChoice()->getAvailablePlaces()
        );

        // without form_response (null) the answers stay
        $registration = $controller->get($registration->getId());
        $registration->{EventManager_Model_Registration::FLD_FORM_RESPONSE} = null;
        $registration->{EventManager_Model_Registration::FLD_DESCRIPTION} = 'changed';
        $controller->update($registration);
        self::assertSame($response->getId(), $this->_getFormResponse($registration->getId())?->getId());
        self::assertSame(1, $this->_getBookedPlaces());

        // [] deletes the answers, the place is free again
        $registration = $controller->get($registration->getId());
        $registration->{EventManager_Model_Registration::FLD_FORM_RESPONSE} = [];
        $controller->update($registration);
        self::assertNull($this->_getFormResponse($registration->getId()));
        self::assertSame(0, $this->_getBookedPlaces());
    }

    /**
     * a choice not chosen any more releases its place, chosen again it is booked again
     */
    public function testUpdateAnswerOfRegistrationReleasesPlace()
    {
        $event = $this->_createEventWithForm();
        $controller = EventManager_Controller_Registration::getInstance();
        $registration = $controller->create($this->_getRegistration($event->getId(), [$this->_breakfastAnswer()]));
        self::assertSame(1, $this->_getBookedPlaces());

        // the stored response with a changed answer (like the admin edit dialog)
        $response = $this->_getFormResponse($registration->getId());
        $response->{Forms_Model_FormResponse::FLD_ANSWERS}->find(
            fn($answer) => $answer->getIdFromProperty(Forms_Model_Answer::FLD_ITEM_ID) === $this->_formIds['extras'],
            null
        )->{Forms_Model_Answer::FLD_VALUE_CHOICES} = [];
        $registration = $controller->get($registration->getId());
        $registration->{EventManager_Model_Registration::FLD_FORM_RESPONSE} = $response;
        $controller->update($registration);
        self::assertSame(0, $this->_getBookedPlaces());
        self::assertSame($response->getId(), $this->_getFormResponse($registration->getId())->getId());

        // the answers as array (json)
        $registration = $controller->get($registration->getId());
        $registration->{EventManager_Model_Registration::FLD_FORM_RESPONSE} = [
            Forms_Model_FormResponse::FLD_ANSWERS => [$this->_breakfastAnswer()],
        ];
        $controller->update($registration);
        self::assertSame(1, $this->_getBookedPlaces());
        self::assertSame($response->getId(), $this->_getFormResponse($registration->getId())->getId());
    }

    /**
     * the file to acknowledge of the form is stored in the folder "Form" of the event
     */
    public function testFileToAcknowledgeIsStoredInEventFolder()
    {
        $name = 'phpunit event ' . Tinebase_Record_Abstract::generateUID(8);
        $form = $this->_getFormData(true);
        $tempFileId = $form->{Forms_Model_Form::FLD_ITEMS}->getById($this->_formIds['ack'])
            ->{Forms_Model_FormItem::FLD_CONFIG}[Forms_ItemType_FileAck::CONFIG_NODE_ID];
        $event = $this->_getEvent($name);
        $event->{EventManager_Model_Event::FLD_FORM} = $form;
        $event = EventManager_Controller_Event::getInstance()->create($event);

        $nodeId = $this->_getAckNodeId($event->getId());
        self::assertNotEquals($tempFileId, $nodeId);
        self::assertSame($this->_getEventSubFolderPath($name, 'Form') . '/conditions.txt', $this->_getNodePath($nodeId));
        $item = EventManager_Controller_Event::getInstance()->getForm($event->getId())
            ->{Forms_Model_Form::FLD_ITEMS}->getById($this->_formIds['ack']);
        self::assertSame('conditions.txt', $item->{Forms_Model_FormItem::FLD_CONFIG}[Forms_ItemType_FileAck::CONFIG_FILE_NAME]);
    }

    /**
     * a copied event (e.g. "create event from template") gets an own copy of the file to acknowledge of its form in
     * its event folder - the form of the copy must not reference the file of the original event
     */
    public function testCopiedEventGetsOwnCopyOfFormFile()
    {
        $event = $this->_createEventWithForm(true);
        $eventController = EventManager_Controller_Event::getInstance();
        $originalNodeId = $this->_getAckNodeId($event->getId());
        $originalPath = $this->_getNodePath($originalNodeId);

        // like the edit dialog: copy without persisting, rename, save
        $copy = $eventController->copy($event->getId(), false);
        $copyName = 'phpunit event copy ' . Tinebase_Record_Abstract::generateUID(8);
        $copy->{EventManager_Model_Event::FLD_NAME}->getFirstRecord()
            ->{EventManager_Model_EventLocalization::FLD_TEXT} = $copyName;
        $copy = $eventController->get($eventController->create($copy)->getId());

        $copiedNodeId = $this->_getAckNodeId($copy->getId());
        self::assertNotEquals($originalNodeId, $copiedNodeId, 'the copy references the file of the original event');

        $fs = Tinebase_FileSystem::getInstance();
        $expectedPath = $this->_getEventSubFolderPath($copyName, 'Form') . '/' . basename($originalPath);
        self::assertEquals($expectedPath, $this->_getNodePath($copiedNodeId));
        self::assertEquals($fs->stat($originalPath)->hash, $fs->stat($expectedPath)->hash, 'content of the copied file');

        // the original is untouched
        self::assertEquals($originalPath, $this->_getNodePath($originalNodeId));

        // saving the form of the copy again keeps its file (no further copy)
        $form = $eventController->getForm($copy->getId());
        $form->{Forms_Model_Form::FLD_NAME} = 'phpunit form renamed';
        $copy->{EventManager_Model_Event::FLD_FORM} = $form;
        $eventController->update($copy);
        self::assertEquals($copiedNodeId, $this->_getAckNodeId($copy->getId()));
        self::assertSame('phpunit form renamed', $eventController->getForm($copy->getId())->{Forms_Model_Form::FLD_NAME});
    }

    /**
     * the copy of an event gets a copy of the form: new ids, the rules point to the copied questions / choices, no
     * booked places
     */
    public function testCopiedEventGetsCopyOfFormWithRemappedRules()
    {
        $event = $this->_createEventWithForm();
        EventManager_Controller_Registration::getInstance()->create(
            $this->_getRegistration($event->getId(), [$this->_breakfastAnswer()])
        );
        self::assertSame(1, $this->_getBookedPlaces());
        $eventController = EventManager_Controller_Event::getInstance();

        $copy = $eventController->copy($event->getId(), false);
        $copyForm = $copy->{EventManager_Model_Event::FLD_FORM};
        self::assertInstanceOf(Forms_Model_Form::class, $copyForm);
        self::assertNull($copyForm->getId(), 'the form of the copy is saved with the copy');
        $copy->{EventManager_Model_Event::FLD_NAME}->getFirstRecord()
            ->{EventManager_Model_EventLocalization::FLD_TEXT} = 'phpunit event copy ' . Tinebase_Record_Abstract::generateUID(8);
        $copy = $eventController->create($copy);

        $original = $eventController->getForm($event->getId());
        $form = $eventController->getForm($copy->getId());
        self::assertNotNull($form);
        self::assertNotSame($original->getId(), $form->getId());
        self::assertSame($copy->getId(), $form->{Forms_Model_Form::FLD_OWNER_ID});
        $items = $form->{Forms_Model_Form::FLD_ITEMS};
        self::assertCount(3, $items);
        self::assertCount(0, array_intersect($items->getArrayOfIds(), $original->{Forms_Model_Form::FLD_ITEMS}->getArrayOfIds()));

        $byLabel = fn(string $label) => $items->find(
            fn($item) => Forms_Controller::getLocalizedText($item->{Forms_Model_FormItem::FLD_LABEL}, 'de') === $label,
            null
        );
        $extras = $byLabel('Extras');
        $diet = $byLabel('Ernährung');
        self::assertNotNull($extras);
        self::assertNotNull($diet);
        $breakfast = $extras->{Forms_Model_FormItem::FLD_CHOICES}->getFirstRecord();
        self::assertNotSame($this->_formIds['breakfast'], $breakfast->getId());
        self::assertSame('Frühstück', Forms_Controller::getLocalizedText($breakfast->{Forms_Model_Choice::FLD_LABEL}, 'de'));
        self::assertEquals(10, $breakfast->{Forms_Model_Choice::FLD_TOTAL_PLACES});
        self::assertEquals(0, $breakfast->{Forms_Model_Choice::FLD_BOOKED_PLACES});

        $rule = $diet->{Forms_Model_FormItem::FLD_RULES}->getFirstRecord();
        self::assertSame($extras->getId(), $rule->{Forms_Model_Rule::FLD_ITEM_ID});
        self::assertSame($breakfast->getId(), $rule->{Forms_Model_Rule::FLD_CHOICE_ID});

        // the original is untouched
        self::assertSame(1, $this->_getBookedPlaces());
        self::assertSame(
            $this->_formIds['extras'],
            $original->{Forms_Model_Form::FLD_ITEMS}->getById($this->_formIds['diet'])
                ->{Forms_Model_FormItem::FLD_RULES}->getFirstRecord()->{Forms_Model_Rule::FLD_ITEM_ID}
        );
    }

    /**
     * renaming an event moves its folder - the file to acknowledge of its form stays the same (no copy)
     */
    public function testRenameEventKeepsFormFile()
    {
        $event = $this->_createEventWithForm(true);
        $eventController = EventManager_Controller_Event::getInstance();
        $event = $eventController->get($event->getId());
        $nodeId = $this->_getAckNodeId($event->getId());
        $fileName = basename($this->_getNodePath($nodeId));

        $newName = 'phpunit event renamed ' . Tinebase_Record_Abstract::generateUID(8);
        $event->{EventManager_Model_Event::FLD_NAME}->getFirstRecord()
            ->{EventManager_Model_EventLocalization::FLD_TEXT} = $newName;
        $eventController->update($event);

        self::assertEquals($nodeId, $this->_getAckNodeId($event->getId()));
        self::assertEquals(
            $this->_getEventSubFolderPath($newName, 'Form') . '/' . $fileName,
            $this->_getNodePath($nodeId)
        );
    }

    public function testPublicGetFileIsServedAsAttachment()
    {
        $event = $this->_createEventWithForm(true);
        $nodeId = $this->_getAckNodeId($event->getId());

        $oldGet = $_GET;
        try {
            $_GET = ['eventId' => $event->getId()];
            $response = EventManager_Controller_Registration::getInstance()->publicApiGetFile($nodeId);
            self::assertSame(200, $response->getStatusCode());
            // uploaded files must never be rendered inline (content type is client supplied) - with the name of the
            // file (RFC 6266)
            self::assertStringStartsWith('attachment; filename="', $response->getHeaderLine('Content-Disposition'));
            self::assertStringContainsString("filename*=UTF-8''", $response->getHeaderLine('Content-Disposition'));
            self::assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));

            $_GET = [];
            $response = EventManager_Controller_Registration::getInstance()->publicApiGetFile($nodeId);
            self::assertSame(403, $response->getStatusCode());
            self::assertSame('application/json', $response->getHeaderLine('Content-Type'));

            // the file of another event
            $_GET = ['eventId' => $this->_createEventWithForm(true)->getId()];
            $response = EventManager_Controller_Registration::getInstance()->publicApiGetFile($nodeId);
            self::assertSame(403, $response->getStatusCode());
        } finally {
            $_GET = $oldGet;
        }
    }

    /**
     * the checks of the virus scan before a download, like the Filemanager: a quarantined file and a file whose scan is
     * pending are refused, a new file hidden by the scan is not found - for a visitor of the public page who is not the
     * uploader of the file
     */
    public function testPublicGetFileChecksTheVirusScan(): void
    {
        $event = $this->_createEventWithForm(true);
        $nodeId = $this->_getAckNodeId($event->getId());

        // flags, status, the reason for the registration page (refusals of the virus scan)
        $cases = [
            'clean'         => [[], 200, null],
            'quarantined'   => [['is_quarantined' => 1], 403, EventManager_Exception_AvScan::QUARANTINED],
            'scan pending'  => [
                ['avscan_pending' => Tinebase_Model_Tree_FileObject::AVSCAN_PENDING_NEW_REVISION],
                403,
                EventManager_Exception_AvScan::PENDING,
            ],
            'new file hidden by the scan' => [
                ['avscan_pending' => Tinebase_Model_Tree_FileObject::AVSCAN_PENDING_NEW_FILE],
                404,
                null,
            ],
        ];
        $oldGet = $_GET;
        $testUser = Tinebase_Core::getUser();
        try {
            $_GET = ['eventId' => $event->getId()];
            foreach ($cases as $case => [$flags, $expectedStatus, $expectedReason]) {
                $this->_setAvScanFlags($nodeId, $flags + ['is_quarantined' => 0, 'avscan_pending' => 0]);
                // without a login: the route runs as the anonymous system user, not the uploader of the file
                Tinebase_Core::unsetUser();
                $response = EventManager_Controller_Registration::getInstance()->publicApiGetFile($nodeId);
                Tinebase_Core::setUser($testUser);
                $body = (string) $response->getBody();
                self::assertSame($expectedStatus, $response->getStatusCode(), $case . ': ' . $body);
                if (200 === $expectedStatus) {
                    self::assertSame('test file content', $body, $case);
                } else {
                    self::assertStringNotContainsString('test file content', $body, $case);
                    $data = json_decode($body, true);
                    self::assertSame($expectedReason, is_array($data) ? ($data['reason'] ?? null) : null, $case);
                }
            }
        } finally {
            $_GET = $oldGet;
            Tinebase_Core::setUser($testUser);
        }
    }

    public function testPublicGetImageOnlyServesEventImages()
    {
        $event = $this->_createEventWithForm(true);
        // an existing node which is not configured as event image
        $nodeId = $this->_getAckNodeId($event->getId());

        $response = EventManager_Controller_Event::getInstance()->publicApiGetImage($nodeId);
        self::assertSame(404, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertStringContainsString('image not found', (string) $response->getBody());
    }

    /**
     * the event images: the checks of the virus scan of the image and its watermark (Tinebase_Controller::getImage())
     * - for a visitor of the public page who is not the uploader of the image
     */
    public function testPublicGetImageChecksTheVirusScan(): void
    {
        $event = EventManager_Controller_Event::getInstance()->create($this->_getEvent());
        $imageFile = dirname(__DIR__) . '/Tinebase/files/tine_logo.png';
        $imageNode = Tinebase_FileSystem_RecordAttachments::getInstance()->addRecordAttachment(
            $event,
            'image.png',
            fopen($imageFile, 'r')
        );
        EventManager_Controller_ImageMetadata::getInstance()->create(new EventManager_Model_ImageMetadata([
            EventManager_Model_ImageMetadata::FLD_NODE_ID => $imageNode->getId(),
            EventManager_Model_ImageMetadata::FLD_EVENT => $event->getId(),
        ]));
        // the watermark where createWatermark() puts it (without the text: its font is not part of the source)
        $fs = Tinebase_FileSystem::getInstance();
        $watermarkDir = dirname($fs->getPathOfNode($imageNode, true)) . '/watermarks';
        $fs->mkdir($watermarkDir);
        $handle = $fs->fopen($watermarkDir . '/image.png', 'w');
        fwrite($handle, file_get_contents($imageFile));
        $fs->fclose($handle);
        $watermarkId = Tinebase_FileSystem_RecordAttachments::getInstance()->getWatermark($imageNode)->getId();

        $quarantined = ['is_quarantined' => 1];
        // flags of the image, flags of the watermark, status
        $cases = [
            'clean'                         => [[], [], 200],
            'image quarantined'             => [$quarantined, [], 403],
            'image scan pending'            => [
                ['avscan_pending' => Tinebase_Model_Tree_FileObject::AVSCAN_PENDING_NEW_REVISION],
                [],
                403,
            ],
            'new image hidden by the scan'  => [
                ['avscan_pending' => Tinebase_Model_Tree_FileObject::AVSCAN_PENDING_NEW_FILE],
                [],
                404,
            ],
            'watermark quarantined'         => [[], $quarantined, 403],
        ];
        $unset = ['is_quarantined' => 0, 'avscan_pending' => Tinebase_Model_Tree_FileObject::AVSCAN_PENDING_NONE];
        $testUser = Tinebase_Core::getUser();
        try {
            foreach ($cases as $case => [$imageFlags, $watermarkFlags, $expectedStatus]) {
                $this->_setAvScanFlags($imageNode->getId(), $imageFlags + $unset);
                $this->_setAvScanFlags($watermarkId, $watermarkFlags + $unset);
                // without a login: the route runs as the anonymous system user, not the uploader of the image
                Tinebase_Core::unsetUser();
                $response = EventManager_Controller_Event::getInstance()->publicApiGetImage($imageNode->getId());
                Tinebase_Core::setUser($testUser);
                $body = (string) $response->getBody();
                self::assertSame($expectedStatus, $response->getStatusCode(), $case . ': ' . $body);
                if (200 === $expectedStatus) {
                    self::assertSame('image/png', $response->getHeaderLine('Content-Type'), $case);
                    self::assertSame(file_get_contents($imageFile), $body, $case);
                } else {
                    self::assertSame('application/json', $response->getHeaderLine('Content-Type'), $case);
                    self::assertStringNotContainsString('PNG', $body, $case);
                }
            }
        } finally {
            Tinebase_Core::setUser($testUser);
        }
    }

    /**
     * the uploaded file (temp file) of an answer is stored in "<event folder>/Registrations/<participant>"
     */
    public function testFileUploadToRegistration()
    {
        $name = 'phpunit event ' . Tinebase_Record_Abstract::generateUID(8);
        $event = $this->_createEventWithForm(true, 10, $name);
        $tempFileId = $this->_getTempFile()->getId();
        $registration = EventManager_Controller_Registration::getInstance()->create(
            $this->_getRegistration($event->getId(), [$this->_uploadAnswer($tempFileId)])
        );

        $nodeId = $this->_getUploadedNodeId($registration->getId());
        self::assertNotEquals($tempFileId, $nodeId);
        self::assertSame(
            $this->_getEventSubFolderPath($name, 'Registrations') . '/'
                . EventManager_Controller_Registration::getParticipantFolderName('participant test', $registration->getId())
                . '/test.txt',
            $this->_getNodePath($nodeId)
        );
        self::assertSame('test.txt', $this->_findAnswer($registration->getId(), 'upload')
            ->{Forms_Model_Answer::FLD_VALUE_LABEL});

        // the registration and the event (json api, the registrations are edited in the dialog of the event) have the
        // answers
        $json = new EventManager_Frontend_Json();
        $jsonResponses = [
            'registration' => $json->getRegistration($registration->getId())
                [EventManager_Model_Registration::FLD_FORM_RESPONSE] ?? null,
            'event' => $json->getEvent($event->getId())[EventManager_Model_Event::FLD_REGISTRATIONS][0]
                [EventManager_Model_Registration::FLD_FORM_RESPONSE] ?? null,
        ];
        foreach ($jsonResponses as $label => $jsonResponse) {
            self::assertSame(
                [$nodeId],
                array_column($jsonResponse[Forms_Model_FormResponse::FLD_ANSWERS] ?? [], Forms_Model_Answer::FLD_VALUE_NODE_ID),
                $label . ': ' . print_r($jsonResponse, true)
            );
        }
    }

    public function testFileUploadToRegistrationAnonymousUser()
    {
        $event = $this->_createEventWithForm(true);
        $tempFileId = $this->_getTempFile()->getId();
        $registration = $this->_getRegistration($event->getId(), [$this->_uploadAnswer($tempFileId)]);

        $originalUser = Tinebase_Core::getUser();
        Tinebase_Core::setUser(Tinebase_User::createSystemUser(Tinebase_User::SYSTEM_USER_ANONYMOUS));
        // as the public registration: without grants of the event (assertPublicUsage())
        $restore = EventManager_Controller_Registration::getInstance()->assertPublicUsage();
        try {
            $registration = EventManager_Controller_Registration::getInstance()->create($registration);
        } finally {
            $restore();
            Tinebase_Core::setUser($originalUser);
        }
        // the path build of the registered contact stops (EventManager_Model_Register_Contact has no relations) - the
        // ACL checks of the lists, switched off for it, must be on again (they stayed off for the rest of the process)
        self::assertTrue(Addressbook_Controller_List::getInstance()->doContainerACLChecks(),
            'the container ACL checks of the lists are still switched off');

        $nodeId = $this->_getUploadedNodeId($registration->getId());
        self::assertNotEquals($tempFileId, $nodeId);
        self::assertSame('test.txt', basename($this->_getNodePath($nodeId)));
    }

    public function testAnswersOfDifferentTypesInRegistration()
    {
        $event = $this->_createEventWithForm(true);
        $controller = EventManager_Controller_Registration::getInstance();
        $registration = $controller->create($this->_getRegistration($event->getId(), [
            $this->_breakfastAnswer(),
            $this->_answer('arrival', [Forms_Model_Answer::FLD_VALUE_TEXT => 'Monday']),
            $this->_answer('diet', [Forms_Model_Answer::FLD_VALUE_TEXT => 'vegan']),
            $this->_uploadAnswer(),
            $this->_answer('ack', [Forms_Model_Answer::FLD_VALUE_BOOL => true]),
        ]));

        self::assertCount(5, $this->_getFormResponse($registration->getId())->{Forms_Model_FormResponse::FLD_ANSWERS});
        self::assertSame('Frühstück', $this->_findAnswer($registration->getId(), 'extras')
            ->{Forms_Model_Answer::FLD_VALUE_LABEL});
        self::assertSame('Ernährung', $this->_findAnswer($registration->getId(), 'diet')
            ->{Forms_Model_Answer::FLD_ITEM_LABEL});
        self::assertTrue((bool) $this->_findAnswer($registration->getId(), 'ack')->{Forms_Model_Answer::FLD_VALUE_BOOL});

        // the answers in the format of the public registration form
        $answers = $controller->getAnswersOfRegistration($controller->get($registration->getId()));
        self::assertCount(5, $answers);
        $byItem = array_column($answers, null, Forms_Model_Answer::FLD_ITEM_ID);
        self::assertSame([$this->_formIds['breakfast']], $byItem[$this->_formIds['extras']][Forms_Model_Answer::FLD_VALUE_CHOICES]);
        self::assertSame('vegan', $byItem[$this->_formIds['diet']][Forms_Model_Answer::FLD_VALUE_TEXT]);
        self::assertSame(
            $this->_getUploadedNodeId($registration->getId()),
            $byItem[$this->_formIds['upload']][Forms_Model_Answer::FLD_VALUE_NODE_ID]
        );

        // the answer of a hidden question (diet: breakfast not chosen) is removed
        $registration = $controller->get($registration->getId());
        $registration->{EventManager_Model_Registration::FLD_FORM_RESPONSE} = [
            Forms_Model_FormResponse::FLD_ANSWERS => [
                $this->_breakfastAnswer(false),
                $this->_answer('diet', [Forms_Model_Answer::FLD_VALUE_TEXT => 'vegan']),
            ],
        ];
        $controller->update($registration);
        self::assertNull($this->_findAnswer($registration->getId(), 'diet'));
        self::assertSame(0, $this->_getBookedPlaces());
    }

    /**
     * the admin (json api) may book a full choice - the answers are not checked
     */
    public function testAdminSaveEventCanBookFullChoice()
    {
        $event = $this->_createEventWithForm(false, 1);
        EventManager_Controller_Registration::getInstance()->create(
            $this->_getRegistration($event->getId(), [$this->_breakfastAnswer()])
        );
        self::assertSame(1, $this->_getBookedPlaces());

        $json = new EventManager_Frontend_Json();
        $eventData = $json->getEvent($event->getId());
        $defaults = EventManager_Controller_Registration::getInstance()->getDefaultRegistrationKeyFields();
        $contact = ['n_given' => 'Admin', 'n_family' => 'Booked'];
        $eventData[EventManager_Model_Event::FLD_REGISTRATIONS][] = [
            'event_id'      => $event->getId(),
            'participant'   => $contact,
            'registrant'    => $contact,
            'function'      => $this->_getKeyFieldId($defaults['function']),
            'source'        => $this->_getKeyFieldId($defaults['source']),
            'status'        => $this->_getKeyFieldId($defaults['status']),
            'form_response' => [Forms_Model_FormResponse::FLD_ANSWERS => [$this->_breakfastAnswer()]],
        ];
        $saved = $json->saveEvent($eventData);

        self::assertCount(2, $saved[EventManager_Model_Event::FLD_REGISTRATIONS]);
        self::assertSame(2, $this->_getBookedPlaces(), 'full choice was not booked');
        self::assertTrue(Forms_Controller_FormResponse::getInstance()->doValidation(), 'validation is on again');
    }

    public function testAddAndDeleteRegistration()
    {
        try {
            $this->_testNeedsTransaction(); //registerOnCommitCallback

            $event = $this->_getEvent();
            $createdEvent = EventManager_Controller_Event::getInstance()->create($event);
            $booked_places = $createdEvent->{EventManager_Model_Event::FLD_BOOKED_PLACES};
            $available_places = $createdEvent->{EventManager_Model_Event::FLD_AVAILABLE_PLACES};
            $registration = $this->_getRegistration($event->getId());
            $created_registration = EventManager_Controller_Registration::getInstance()->create($registration);
            $createdEvent->{EventManager_Model_Event::FLD_REGISTRATIONS}->addRecord($created_registration);
            $updated_event = EventManager_Controller_Event::getInstance()->update($createdEvent);
            self::assertEquals(1, count($updated_event->{EventManager_Model_Event::FLD_REGISTRATIONS}));
            self::assertEquals($booked_places + 1, $updated_event->{EventManager_Model_Event::FLD_BOOKED_PLACES});
            self::assertEquals($available_places - 1, $updated_event->{EventManager_Model_Event::FLD_AVAILABLE_PLACES});

            $updated_event->{EventManager_Model_Event::FLD_REGISTRATIONS}->removeById($registration->getId());
            EventManager_Controller_Event::getInstance()->update($updated_event);
            $updated_event = EventManager_Controller_Event::getInstance()->get($updated_event->getId());
            self::assertEquals(0, count($updated_event->{EventManager_Model_Event::FLD_REGISTRATIONS}));
            self::assertEquals($booked_places, $updated_event->{EventManager_Model_Event::FLD_BOOKED_PLACES});
            self::assertEquals($available_places, $updated_event->{EventManager_Model_Event::FLD_AVAILABLE_PLACES});
        } finally {
            // Make sure that event is deleted because we don't use the unittest transaction
            EventManager_Controller_Event::getInstance()->delete($updated_event);
        }
    }

    /**
     * try to update the address of a participant from a registration
     */
    public function testUpdateParticipantFromRegistration()
    {
        $event = $this->_getEvent();
        EventManager_Controller_Event::getInstance()->create($event);
        $registration = $this->_getRegistration($event->getId(), null, true);
        $event->{EventManager_Model_Event::FLD_REGISTRATIONS} =
            new Tinebase_Record_RecordSet(EventManager_Model_Registration::class, [$registration]);
        $event = EventManager_Controller_Event::getInstance()->update($event);
        $testAddress = $event->{EventManager_Model_Event::FLD_REGISTRATIONS}[0]->participant->adr_one_locality;

        $event->{EventManager_Model_Event::FLD_REGISTRATIONS}[0]->participant->adr_one_locality = 'New Test Street';
        $event = EventManager_Controller_Event::getInstance()->update($event);
        $newTestAddress = $event->{EventManager_Model_Event::FLD_REGISTRATIONS}[0]->participant->adr_one_locality;

        self::assertNotEquals($testAddress, $newTestAddress);
        $this->assertSame('New Test Street', $newTestAddress);
    }

    /**
     * creating an event (without appointments) should create a single,
     * tagged calendar event mirroring name/start/end
     */
    public function testCreateEventCreatesCalendarEvent()
    {
        $event = $this->_getEvent();
        $createdEvent = EventManager_Controller_Event::getInstance()->create($event);

        $relation = $this->_getCalendarEventRelation($createdEvent);
        self::assertNotNull($relation, 'no calendar event relation found');

        $calendarEvent = Calendar_Controller_Event::getInstance()->get($relation->related_id);
        $eventName = EventManager_Controller_Event::getInstance()->getEventName($createdEvent);
        self::assertEquals($eventName, $calendarEvent->summary);

        // check the calendar event is tagged as automatically created
        $isTagged = false;
        foreach ($calendarEvent->tags as $tag) {
            if ($tag->name === 'automatic EventManager') {
                $isTagged = true;
            }
        }
        self::assertTrue($isTagged, 'calendar event should be tagged as automatic EventManager');
    }

    /**
     * the calendar event is created in the calendar of the config DEFAULT_CALENDAR_EVENT_CONTAINER
     */
    public function testCreateEventUsesConfiguredCalendarContainer()
    {
        $config = EventManager_Config::getInstance();
        $oldContainerId = $config->get(EventManager_Config::DEFAULT_CALENDAR_EVENT_CONTAINER);
        $container = $this->_getTestContainer(Calendar_Config::APP_NAME, Calendar_Model_Event::class, true);
        $config->set(EventManager_Config::DEFAULT_CALENDAR_EVENT_CONTAINER, $container->getId());

        try {
            $createdEvent = EventManager_Controller_Event::getInstance()->create($this->_getEvent());
            $relation = $this->_getCalendarEventRelation($createdEvent);
            self::assertNotNull($relation, 'no calendar event relation found');
            self::assertEquals(
                $container->getId(),
                Calendar_Controller_Event::getInstance()->get($relation->related_id)->container_id
            );
        } finally {
            $config->set(EventManager_Config::DEFAULT_CALENDAR_EVENT_CONTAINER, $oldContainerId);
        }
    }

    /**
     * if the calendar of DEFAULT_CALENDAR_EVENT_CONTAINER doesn't exist, the event calendar is searched / created
     * and written to the config instead of failing
     */
    public function testCreateEventWithMissingCalendarContainer()
    {
        $config = EventManager_Config::getInstance();
        $oldContainerId = $config->get(EventManager_Config::DEFAULT_CALENDAR_EVENT_CONTAINER);
        $config->set(EventManager_Config::DEFAULT_CALENDAR_EVENT_CONTAINER, 'notExistingContainerId');

        try {
            $createdEvent = EventManager_Controller_Event::getInstance()->create($this->_getEvent());

            $containerId = $config->get(EventManager_Config::DEFAULT_CALENDAR_EVENT_CONTAINER);
            self::assertNotEquals('notExistingContainerId', $containerId);
            $container = Tinebase_Container::getInstance()->getContainerById($containerId);
            self::assertEquals(Calendar_Model_Event::class, $container->model);
            self::assertEquals(Tinebase_Model_Container::TYPE_SHARED, $container->type);

            $relation = $this->_getCalendarEventRelation($createdEvent);
            self::assertNotNull($relation, 'no calendar event relation found');
            self::assertEquals(
                $containerId,
                Calendar_Controller_Event::getInstance()->get($relation->related_id)->container_id
            );
        } finally {
            $config->set(EventManager_Config::DEFAULT_CALENDAR_EVENT_CONTAINER, $oldContainerId);
        }
    }

    /**
     * creating an event with appointments should create one calendar event
     * per appointment (and no general calendar event)
     */
    public function testCreateEventWithAppointmentsCreatesCalendarEventPerAppointment()
    {
        $event = $this->_getEvent();
        $appointment1 = $this->_getAppointment($event->getId(), '2026-06-01', 1, '09:00:00', '10:00:00');
        $appointment2 = $this->_getAppointment($event->getId(), '2026-06-02', 2, '11:00:00', '12:00:00');
        $event->{EventManager_Model_Event::FLD_APPOINTMENTS} = new Tinebase_Record_RecordSet(
            EventManager_Model_Appointment::class,
            [$appointment1, $appointment2]
        );
        $createdEvent = EventManager_Controller_Event::getInstance()->create($event);

        foreach ($createdEvent->{EventManager_Model_Event::FLD_APPOINTMENTS} as $appointment) {
            $relation = $this->_getCalendarEventRelation($createdEvent, $appointment->getId());
            self::assertNotNull($relation, 'no calendar event relation found for appointment');
            $calendarEvent = Calendar_Controller_Event::getInstance()->get($relation->related_id);
            $eventName = EventManager_Controller_Event::getInstance()->getEventName($createdEvent);
            $translate = Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME);
            self::assertEquals(
                $eventName . ' ' .
                $translate->_('Session') . ' ' .
                $appointment->{EventManager_Model_Appointment::FLD_SESSION_NUMBER},
                $calendarEvent->summary
            );
        }

        $generalRelation = $this->_getCalendarEventRelation($createdEvent);
        self::assertNull($generalRelation, 'no general calendar event should exist when appointments are used');
    }

    /**
     * changing the event name should update the linked calendar event's summary
     */
    public function testUpdateEventNameUpdatesCalendarEventSummary()
    {
        $event = $this->_getEvent();
        $createdEvent = EventManager_Controller_Event::getInstance()->create($event);
        $newName = 'updated phpunit event ' . Tinebase_Record_Abstract::generateUID(8);
        $createdEvent->{EventManager_Model_Event::FLD_NAME}[0]['text'] = $newName;
        $updated_event = EventManager_Controller_Event::getInstance()->update($createdEvent);

        $relation = $this->_getCalendarEventRelation($updated_event);
        self::assertNotNull($relation);
        $calendarEvent = Calendar_Controller_Event::getInstance()->get($relation->related_id);
        self::assertEquals($newName, $calendarEvent->summary);
    }

    /**
     * changing the event start/end should update the linked calendar event's dtstart/dtend
     */
    public function testUpdateEventStartEndUpdatesCalendarEvent()
    {
        $event = $this->_getEvent();
        $createdEvent = EventManager_Controller_Event::getInstance()->create($event);
        $newStart = new Tinebase_DateTime('2026-06-10 08:00:00');
        $newEnd = new Tinebase_DateTime('2026-06-12 18:00:00');
        $createdEvent->{EventManager_Model_Event::FLD_START} = $newStart;
        $createdEvent->{EventManager_Model_Event::FLD_END} = $newEnd;
        $updated_event = EventManager_Controller_Event::getInstance()->update($createdEvent);

        $relation = $this->_getCalendarEventRelation($updated_event);
        self::assertNotNull($relation);
    }

    /**
     * adding appointments to an event that only had a general calendar event
     * should remove the general one and create per-appointment calendar events
     */
    public function testAddAppointmentReplacesGeneralCalendarEvent()
    {
        $event = $this->_getEvent();
        $createdEvent = EventManager_Controller_Event::getInstance()->create($event);

        // general calendar event exists before adding appointments
        $generalRelationBefore = $this->_getCalendarEventRelation($createdEvent);
        self::assertNotNull($generalRelationBefore);

        $appointment = $this->_getAppointment($createdEvent->getId(), '2026-06-15', 1, '09:00:00', '10:00:00');
        $createdEvent->{EventManager_Model_Event::FLD_APPOINTMENTS} = new Tinebase_Record_RecordSet(
            EventManager_Model_Appointment::class,
            [$appointment]
        );
        $updated_event = EventManager_Controller_Event::getInstance()->update($createdEvent);

        // general calendar event should be gone
        try {
            Calendar_Controller_Event::getInstance()->get($generalRelationBefore->related_id);
            self::fail('general calendar event should have been deleted');
        } catch (Tinebase_Exception_NotFound $tenf) {}

        // a new calendar event for the appointment should exist
        $newAppointment = $updated_event->{EventManager_Model_Event::FLD_APPOINTMENTS}->getFirstRecord();
        $appointmentRelation = $this->_getCalendarEventRelation($updated_event, $newAppointment->getId());
        self::assertNotNull($appointmentRelation);
    }

    /**
     * modifying an appointment's start time should update its linked calendar event
     */
    public function testModifyAppointmentUpdatesCalendarEvent()
    {
        $event = $this->_getEvent();
        $appointment = $this->_getAppointment($event->getId(), '2026-06-20', 1, '09:00:00', '10:00:00');
        $event->{EventManager_Model_Event::FLD_APPOINTMENTS} = new Tinebase_Record_RecordSet(
            EventManager_Model_Appointment::class,
            [$appointment]
        );
        $createdEvent = EventManager_Controller_Event::getInstance()->create($event);
        $createdAppointment = $createdEvent->{EventManager_Model_Event::FLD_APPOINTMENTS}->getFirstRecord();

        $createdAppointment->{EventManager_Model_Appointment::FLD_START_TIME} = '14:00:00';
        $updated_event = EventManager_Controller_Event::getInstance()->update($createdEvent);

        $relation = $this->_getCalendarEventRelation($updated_event, $createdAppointment->getId());
        self::assertNotNull($relation);
        $calendarEvent = Calendar_Controller_Event::getInstance()->get($relation->related_id);
        self::assertEquals('14:00:00', $calendarEvent->dtstart->format('H:i:s'));
    }

    /**
     * removing an appointment from an event should delete its linked calendar event
     */
    public function testRemoveAppointmentDeletesCalendarEvent()
    {
        $event = $this->_getEvent();
        $appointment = $this->_getAppointment($event->getId(), '2026-06-25', 1, '09:00:00', '10:00:00');
        $event->{EventManager_Model_Event::FLD_APPOINTMENTS} = new Tinebase_Record_RecordSet(
            EventManager_Model_Appointment::class,
            [$appointment]
        );
        $createdEvent = EventManager_Controller_Event::getInstance()->create($event);
        $createdAppointment = $createdEvent->{EventManager_Model_Event::FLD_APPOINTMENTS}->getFirstRecord();
        $relation = $this->_getCalendarEventRelation($createdEvent, $createdAppointment->getId());
        self::assertNotNull($relation);

        $createdEvent->{EventManager_Model_Event::FLD_APPOINTMENTS}->removeRecord($createdAppointment);
        EventManager_Controller_Event::getInstance()->update($createdEvent);

        try {
            Calendar_Controller_Event::getInstance()->get($relation->related_id);
            self::fail('calendar event for removed appointment should have been deleted');
        } catch (Tinebase_Exception_NotFound $tenf) {}
    }

    /**
     * deleting an event should delete its linked calendar event(s) as well
     */
    public function testDeleteEventDeletesCalendarEvent()
    {
        $event = $this->_getEvent();
        $createdEvent = EventManager_Controller_Event::getInstance()->create($event);
        $relation = $this->_getCalendarEventRelation($createdEvent);
        self::assertNotNull($relation);

        EventManager_Controller_Event::getInstance()->delete($createdEvent);

        try {
            Calendar_Controller_Event::getInstance()->get($relation->related_id);
            self::fail('calendar event should have been deleted along with the event');
        } catch (Tinebase_Exception_NotFound $tenf) {}
    }

    public function testCreateEventWithDuplicateNameFails()
    {
        $name = 'phpunit duplicate ' . Tinebase_Record_Abstract::generateUID(8);
        EventManager_Controller_Event::getInstance()->create($this->_getEvent($name));

        $this->expectException(Tinebase_Exception_SystemGeneric::class);
        EventManager_Controller_Event::getInstance()->create($this->_getEvent(mb_strtoupper($name)));
    }

    /**
     * the name of an event is the name of its folder of files (Filemanager): an event of a folder the user can't read
     * has its name too - else both events would share the folder of files
     */
    public function testCreateEventWithTheNameOfAnEventOfAnotherFolderFails(): void
    {
        $user = $this->_createTestUser();
        $ownFolder = $this->_createEventFolder([[$user, [
            Tinebase_Model_Grants::GRANT_READ   => true,
            Tinebase_Model_Grants::GRANT_ADD    => true,
            Tinebase_Model_Grants::GRANT_EDIT   => true,
        ]]]);
        $name = 'phpunit hidden ' . Tinebase_Record_Abstract::generateUID(8);
        $hidden = $this->_getEvent($name);
        $hidden->{EventManager_Model_Event::FLD_CONTAINER_ID} = $this->_createEventFolder()->getId();
        EventManager_Controller_Event::getInstance()->create($hidden);
        $event = $this->_getEvent(mb_strtoupper($name));
        $event->{EventManager_Model_Event::FLD_CONTAINER_ID} = $ownFolder->getId();

        Tinebase_Core::setUser($user);
        $this->expectException(Tinebase_Exception_SystemGeneric::class);
        EventManager_Controller_Event::getInstance()->create($event);
    }

    /************ files on deregistration / delete *************/

    /**
     * deregistering moves the participant folder (with the uploaded files) into
     * "<Registrations>/<Deregistered>/<participant>" and deletes the answers
     */
    public function testDeregistrationMovesFilesToDeregisteredFolder()
    {
        $event = $this->_createEventWithForm(true);
        $registration = $this->_createRegistrationWithUploadedFile($event);
        $nodeId = $this->_getUploadedNodeId($registration->getId());

        $pathBefore = $this->_getNodePath($nodeId);
        $participantDir = dirname($pathBefore);
        self::assertStringNotContainsString('/' . $this->_getDeregisteredName() . '/', $pathBefore);

        $this->_deregister($registration->getId());

        self::assertSame(
            dirname($participantDir) . '/' . $this->_getDeregisteredName() . '/'
            . basename($participantDir) . '/' . basename($pathBefore),
            $this->_getNodePath($nodeId)
        );
        self::assertFalse(
            Tinebase_FileSystem::getInstance()->isDir($participantDir),
            'participant folder must be moved, not copied'
        );

        $registration = $this->_getExpandedRegistration($registration->getId());
        self::assertSame('3', $this->_getKeyFieldId($registration->{EventManager_Model_Registration::FLD_STATUS}));
        self::assertNull($this->_getFormResponse($registration->getId()), 'answers are not deleted');
        self::assertSame(0, $this->_getBookedPlaces());
    }

    /**
     * participants with the same name get their own upload folder ("<name> (<short registration id>)"),
     * so uploads with the same file name don't overwrite each other
     */
    public function testParticipantsWithSameNameGetSeparateUploadFolders()
    {
        $event = $this->_createEventWithForm(true);
        $first = $this->_createRegistrationWithUploadedFile($event);
        $second = $this->_createRegistrationWithUploadedFile($event);

        $firstNodeId = $this->_getUploadedNodeId($first->getId());
        $secondNodeId = $this->_getUploadedNodeId($second->getId());
        self::assertNotSame($firstNodeId, $secondNodeId, 'second upload overwrote the first one');

        $firstPath = $this->_getNodePath($firstNodeId);
        $secondPath = $this->_getNodePath($secondNodeId);
        self::assertSame(basename($firstPath), basename($secondPath), 'precondition: same file name');
        self::assertSame(dirname(dirname($firstPath)), dirname(dirname($secondPath)), 'both below "Registrations"');

        foreach ([[$first, $firstPath], [$second, $secondPath]] as [$registration, $path]) {
            self::assertSame(
                EventManager_Controller_Registration::getParticipantFolderName('participant test', $registration->getId()),
                basename(dirname($path))
            );
        }
    }

    /**
     * same registration deregistered, reactivated with a new upload and deregistered again:
     * the second move must not overwrite the first one in "Deregistered"
     */
    public function testDeregistrationIntoExistingFolderGetsNumberedName()
    {
        $event = $this->_createEventWithForm(true);
        $registration = $this->_createRegistrationWithUploadedFile($event);

        $firstNodeId = $this->_getUploadedNodeId($registration->getId());
        $firstPathBefore = $this->_getNodePath($firstNodeId);
        $this->_deregister($registration->getId());
        $firstPathAfter = $this->_getNodePath($firstNodeId);

        // reactivate with a new upload -> same registration id -> same folder name as the moved one
        $reactivated = $this->_getExpandedRegistration($registration->getId());
        $reactivated->{EventManager_Model_Registration::FLD_STATUS} = '1';
        $reactivated->{EventManager_Model_Registration::FLD_FORM_RESPONSE} = [
            Forms_Model_FormResponse::FLD_ANSWERS => [$this->_uploadAnswer()],
        ];
        EventManager_Controller_Registration::getInstance()->update($reactivated);

        $nodeId = $this->_getUploadedNodeId($registration->getId());
        $pathBefore = $this->_getNodePath($nodeId);
        $participantDir = dirname($pathBefore);
        self::assertNotSame($firstNodeId, $nodeId, 'new upload overwrote the moved file');
        self::assertSame($firstPathBefore, $pathBefore, 'new upload is not in "<Registrations>/<participant>"');
        self::assertSame($firstPathAfter, $this->_getNodePath($firstNodeId), 'moved file was touched');

        $this->_deregister($registration->getId());

        self::assertSame(
            dirname($participantDir) . '/' . $this->_getDeregisteredName() . '/'
            . basename($participantDir) . ' (2)/' . basename($pathBefore),
            $this->_getNodePath($nodeId)
        );
        self::assertSame($firstPathAfter, $this->_getNodePath($firstNodeId), 'first move was overwritten');
    }

    public function testGetParticipantFolderName()
    {
        $id = 'a1b2c3d4e5f6';
        self::assertSame('Doe, Jane (a1b2c3)', EventManager_Controller_Registration::getParticipantFolderName('Doe, Jane', $id));
        // a "/" would create a sub folder
        self::assertSame('AC-DC, Fan (a1b2c3)', EventManager_Controller_Registration::getParticipantFolderName('AC/DC, Fan', $id));
        self::assertSame('participant (a1b2c3)', EventManager_Controller_Registration::getParticipantFolderName('  ', $id));
        self::assertSame('Doe, Jane', EventManager_Controller_Registration::getParticipantFolderName('Doe, Jane', ''));
    }

    /**
     * files that are already in "Deregistered" must not be nested into "Deregistered/Deregistered"
     */
    public function testMoveFilesToDeregisteredIsIdempotent()
    {
        $event = $this->_createEventWithForm(true);
        $registration = $this->_createRegistrationWithUploadedFile($event);
        $nodeId = $this->_getUploadedNodeId($registration->getId());
        $registration = $this->_getExpandedRegistration($registration->getId());

        $controller = EventManager_Controller_Registration::getInstance();
        $controller->moveFilesToDeregistered($registration);
        $pathAfterFirstMove = $this->_getNodePath($nodeId);
        self::assertStringContainsString('/' . $this->_getDeregisteredName() . '/', $pathAfterFirstMove);

        $controller->moveFilesToDeregistered($registration);
        self::assertSame($pathAfterFirstMove, $this->_getNodePath($nodeId));
    }

    /**
     * registrations without uploaded files: nothing to move, the booked places are released
     */
    public function testDeregistrationWithoutFilesReleasesPlaces()
    {
        $event = $this->_createEventWithForm();
        $registration = EventManager_Controller_Registration::getInstance()
            ->create($this->_getRegistration($event->getId(), [$this->_breakfastAnswer()]));
        self::assertSame(1, $this->_getBookedPlaces());

        $this->_deregister($registration->getId());

        self::assertSame(0, $this->_getBookedPlaces());
        $registration = $this->_getExpandedRegistration($registration->getId());
        self::assertSame('3', $this->_getKeyFieldId($registration->{EventManager_Model_Registration::FLD_STATUS}));
        self::assertNull($this->_getFormResponse($registration->getId()));
    }

    /**
     * a deregistration deletes the answers with its own update - no second update of the registration, the stored
     * answers are not read again
     */
    public function testDeregistrationIsOneUpdate()
    {
        $event = $this->_createEventWithForm();
        $registration = EventManager_Controller_Registration::getInstance()
            ->create($this->_getRegistration($event->getId(), [$this->_breakfastAnswer()]));
        $registration = $this->_getExpandedRegistration($registration->getId());
        $registration->{EventManager_Model_Registration::FLD_STATUS} = '3';

        $queries = $this->_profileQueries(
            fn() => EventManager_Controller_Registration::getInstance()->update($registration)
        );

        self::assertSame(1, $this->_countQueriesOn(
            $queries,
            [EventManager_Model_Registration::TABLE_NAME],
            Zend_Db_Profiler::UPDATE
        ), 'one update of the registration');
        // one update() of a registration with its response reads them 17 times (31 with the second update)
        self::assertLessThanOrEqual(20, $this->_countQueriesOn(
            $queries,
            [Forms_Model_FormResponse::TABLE_NAME, Forms_Model_Answer::TABLE_NAME]
        ), 'responses / answers read');
        self::assertSame(0, $this->_getBookedPlaces());
        self::assertNull($this->_getFormResponse($registration->getId()));
    }

    /**
     * deleting a registration (e.g. in the admin ui) also moves the files to "Deregistered" and releases the places
     */
    public function testDeleteRegistrationMovesFilesToDeregisteredFolder()
    {
        $event = $this->_createEventWithForm(true);
        $registration = $this->_createRegistrationWithUploadedFile($event);
        $nodeId = $this->_getUploadedNodeId($registration->getId());
        $participantDir = dirname($this->_getNodePath($nodeId));
        self::assertSame(1, $this->_getBookedPlaces());

        EventManager_Controller_Registration::getInstance()->delete([$registration->getId()]);

        self::assertStringStartsWith(
            dirname($participantDir) . '/' . $this->_getDeregisteredName() . '/' . basename($participantDir) . '/',
            $this->_getNodePath($nodeId)
        );
        self::assertNull($this->_getFormResponse($registration->getId()));
        self::assertSame(0, $this->_getBookedPlaces());
    }

    /************ keep the uploaded files on update *************/

    /**
     * without form_response (null) the answers stay; the registration form sends the stored file (value_node_id of
     * the stored answer) back - the file is kept, the other answers are changed
     */
    public function testUpdateRegistrationKeepsUploadedFile()
    {
        $event = $this->_createEventWithForm(true);
        $registration = $this->_createRegistrationWithUploadedFile($event);
        $nodeId = $this->_getUploadedNodeId($registration->getId());
        $pathBefore = $this->_getNodePath($nodeId);
        $controller = EventManager_Controller_Registration::getInstance();

        $registration = $controller->get($registration->getId());
        $registration->{EventManager_Model_Registration::FLD_FORM_RESPONSE} = null;
        $registration->{EventManager_Model_Registration::FLD_DESCRIPTION} = 'changed';
        $controller->update($registration);
        self::assertSame($nodeId, $this->_getUploadedNodeId($registration->getId()));

        $registration = $controller->get($registration->getId());
        $registration->{EventManager_Model_Registration::FLD_FORM_RESPONSE} = [
            Forms_Model_FormResponse::FLD_ANSWERS => [
                $this->_uploadAnswer($nodeId),
                $this->_breakfastAnswer(false),
                $this->_answer('arrival', [Forms_Model_Answer::FLD_VALUE_TEXT => 'Tuesday']),
            ],
        ];
        $controller->update($registration);

        self::assertSame($nodeId, $this->_getUploadedNodeId($registration->getId()), 'uploaded file was dropped');
        self::assertSame($pathBefore, $this->_getNodePath($nodeId));
        self::assertSame('test.txt', $this->_findAnswer($registration->getId(), 'upload')
            ->{Forms_Model_Answer::FLD_VALUE_LABEL});
        self::assertSame('Tuesday', $this->_findAnswer($registration->getId(), 'arrival')
            ->{Forms_Model_Answer::FLD_VALUE_TEXT});
        self::assertSame(0, $this->_getBookedPlaces());
    }

    /**
     * the events have the grants of their folder, the registrations, the register contacts, the texts and the form of
     * an event (with its responses and answers, Forms) the grants of the event: without a grant of the folder a user
     * gets nothing - via search, get, getMultiple or Tinebase.autoComplete -, with the read grant everything, but
     * changes nothing
     */
    public function testEventsAndRegistrationsHaveTheGrantsOfTheirFolder(): void
    {
        // expected errors must not roll back the test transaction
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);
        self::assertContains(
            EventManager_Model_Event::class,
            Forms_Model_Form::getConfiguration()->getDelegateAclAvailableModels(),
            'the events are owners of forms (system custom field of the install)'
        );

        $nobody = $this->_createTestUser();
        $reader = $this->_createTestUser();
        $container = $this->_createEventFolder([[$reader, [Tinebase_Model_Grants::GRANT_READ => true]]]);

        $name = 'acl ' . Tinebase_Record_Abstract::generateUID(8);
        $event = $this->_getEvent($name);
        $event->{EventManager_Model_Event::FLD_CONTAINER_ID} = $container->getId();
        $event->{EventManager_Model_Event::FLD_FORM} = $this->_getFormData();
        $event = EventManager_Controller_Event::getInstance()->create($event);
        $registration = EventManager_Controller_Registration::getInstance()->create(
            $this->_getRegistration($event->getId(), [$this->_breakfastAnswer()])
        );
        $response = $this->_getFormResponse($registration->getId());
        self::assertNotNull($response);

        Tinebase_Core::setUser($nobody);
        $this->_assertEventAccess($event, $registration, $response, $name, false);

        Tinebase_Core::setUser($reader);
        $this->_assertEventAccess($event, $registration, $response, $name, true);
        foreach (
            [
                'update event'          => fn() => EventManager_Controller_Event::getInstance()->update(
                    EventManager_Controller_Event::getInstance()->get($event->getId())
                ),
                'update registration'   => fn() => EventManager_Controller_Registration::getInstance()->update(
                    EventManager_Controller_Registration::getInstance()->get($registration->getId())
                ),
                'delete registration'   => fn() => EventManager_Controller_Registration::getInstance()
                    ->delete([$registration->getId()]),
                'register'              => fn() => EventManager_Controller_Registration::getInstance()->create(
                    $this->_getRegistration($event->getId())
                ),
                'update response'       => fn() => Forms_Controller_FormResponse::getInstance()->update(
                    Forms_Controller_FormResponse::getInstance()->get($response->getId())
                ),
            ] as $label => $call
        ) {
            try {
                $call();
                self::fail($label . ': not denied');
            } catch (Tinebase_Exception_AccessDenied) {
                // expected
            }
        }

        // trusted code (e.g. the public registration) gets everything
        Tinebase_Core::setUser($nobody);
        $restoreAcl = EventManager_Controller::setAclChecks(false);
        try {
            self::assertSame($registration->getId(), EventManager_Controller_Registration::getInstance()
                ->get($registration->getId())->getId());
        } finally {
            $restoreAcl();
        }
    }

    /**
     * the grants of the records of an event are the ones of the stored event: a client may send the event as data, e.g.
     * with the folder of another event where the user has the grants
     */
    public function testTheRecordsOfAnEventHaveTheGrantsOfTheStoredEvent(): void
    {
        // expected errors must not roll back the test transaction
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);
        $user = $this->_createTestUser();
        $ownFolder = $this->_createEventFolder([[$user, [
            Tinebase_Model_Grants::GRANT_READ   => true,
            Tinebase_Model_Grants::GRANT_ADD    => true,
            Tinebase_Model_Grants::GRANT_EDIT   => true,
        ]]]);
        $event = $this->_getEvent();
        $event->{EventManager_Model_Event::FLD_CONTAINER_ID} = $this->_createEventFolder([[$user, [
            Tinebase_Model_Grants::GRANT_READ   => true,
        ]]])->getId();
        $event->{EventManager_Model_Event::FLD_FORM} = $this->_getFormData();
        $event = EventManager_Controller_Event::getInstance()->create($event);
        $registration = EventManager_Controller_Registration::getInstance()->create(
            $this->_getRegistration($event->getId(), [$this->_breakfastAnswer()])
        );
        $eventOfOwnFolder = [
            'id' => $event->getId(),
            EventManager_Model_Event::FLD_CONTAINER_ID => $ownFolder->getId(),
        ];
        $defaults = EventManager_Controller_Registration::getInstance()->getDefaultRegistrationKeyFields();
        $contact = ['n_given' => 'Read', 'n_family' => 'Only'];

        Tinebase_Core::setUser($user);
        $json = new EventManager_Frontend_Json();
        $registrationData = $json->getRegistration($registration->getId());
        $registrationData[EventManager_Model_Registration::FLD_EVENT_ID] = $eventOfOwnFolder;
        foreach (
            [
                'register'              => [
                    'event_id'      => $eventOfOwnFolder,
                    'participant'   => $contact,
                    'registrant'    => $contact,
                    'function'      => $this->_getKeyFieldId($defaults['function']),
                    'source'        => $this->_getKeyFieldId($defaults['source']),
                    'status'        => $this->_getKeyFieldId($defaults['status']),
                    'form_response' => [Forms_Model_FormResponse::FLD_ANSWERS => [$this->_breakfastAnswer()]],
                ],
                'update registration'   => $registrationData,
            ] as $label => $data
        ) {
            try {
                $json->saveRegistration($data);
                self::fail($label . ': not denied');
            } catch (Tinebase_Exception_AccessDenied) {
                // expected
            }
        }

        $restoreAcl = EventManager_Controller::setAclChecks(false);
        try {
            self::assertSame(1, EventManager_Controller_Registration::getInstance()->searchCount(
                Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Registration::class, [
                    ['field' => 'event_id', 'operator' => 'equals', 'value' => $event->getId()],
                ])
            ), 'no registration added');
        } finally {
            $restoreAcl();
        }
        self::assertSame(1, $this->_getBookedPlaces(), 'no place booked');
    }

    /**
     * the tab "Evaluation" of the event dialog: the evaluation of the answers of the registrations of the event (like
     * the evaluation of a form of Forms), with the read grant of the event
     */
    public function testEventEvaluation(): void
    {
        // expected errors must not roll back the test transaction
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);
        $nobody = $this->_createTestUser();
        $event = $this->_getEvent();
        $event->{EventManager_Model_Event::FLD_CONTAINER_ID} = $this->_createEventFolder()->getId();
        $event->{EventManager_Model_Event::FLD_FORM} = $this->_getFormData();
        $event = EventManager_Controller_Event::getInstance()->create($event);
        $registrationController = EventManager_Controller_Registration::getInstance();
        $registrationController->create($this->_getRegistration($event->getId(), [$this->_breakfastAnswer()]));
        $registrationController->create($this->_getRegistration($event->getId(), [
            $this->_answer('arrival', [Forms_Model_Answer::FLD_VALUE_TEXT => 'Monday']),
        ]));

        $json = new EventManager_Frontend_Json();
        $evaluation = $json->getEventEvaluation($event->getId());
        self::assertSame(2, $evaluation['responses']);
        $items = array_column($evaluation['items'], null, 'item_id');
        $breakfast = array_values(array_filter(
            $items[$this->_formIds['extras']]['rows'],
            fn($row) => ($row['count'] ?? null) === 1
        ));
        self::assertCount(1, $breakfast, print_r($items[$this->_formIds['extras']], true));
        self::assertSame(1, $items[$this->_formIds['arrival']]['answered']);

        // an event without a form: nothing to evaluate
        self::assertNull($json->getEventEvaluation(EventManager_Controller_Event::getInstance()
            ->create($this->_getEvent())->getId()));

        $originalUser = Tinebase_Core::getUser();
        Tinebase_Core::setUser($nobody);
        try {
            $json->getEventEvaluation($event->getId());
            self::fail('the evaluation must not be readable without a grant of the event');
        } catch (Tinebase_Exception_AccessDenied) {
            // expected
        } finally {
            Tinebase_Core::setUser($originalUser);
        }
    }

    /**
     * update 20.6 keeps the access of before (every user with the run right of EventManager could do everything with
     * all events): the group of all users gets read, add, edit, delete and export on every event folder - added, or
     * merged into its grant - and the other grants are kept; also on the folders that the user who runs the update
     * (the setup user) has no grant on
     */
    public function testUpdateKeepsTheAccessOfAllUsersToTheEventFolders(): void
    {
        // an installation without the same grants of update 19.21 of 2026.11 (the install records all updates as run)
        $this->_forgetUpdate('EventManager_Setup_Update_19::update021');
        $defaultGroupId = (string) Tinebase_Group::getInstance()->getDefaultGroup()->getId();
        $allGrants = [
            Tinebase_Model_Grants::GRANT_READ,
            Tinebase_Model_Grants::GRANT_ADD,
            Tinebase_Model_Grants::GRANT_EDIT,
            Tinebase_Model_Grants::GRANT_DELETE,
            Tinebase_Model_Grants::GRANT_EXPORT,
        ];
        $reader = $this->_createTestUser();
        $withoutGroup = $this->_createEventFolder([[$reader, [Tinebase_Model_Grants::GRANT_READ => true]]]);
        $withGroup = $this->_createEventFolder([[$reader, [Tinebase_Model_Grants::GRANT_READ => true]]]);
        $grants = Tinebase_Container::getInstance()->getGrantsOfContainer($withGroup, true);
        $grants->addRecord(new Tinebase_Model_Grants([
            'account_id'    => $defaultGroupId,
            'account_type'  => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP,
            Tinebase_Model_Grants::GRANT_READ => true,
        ]));
        Tinebase_Container::getInstance()->setGrants($withGroup, $grants, true);
        // the update runs as the setup user, who has no grant on most of the folders
        $withoutUpdater = $this->_createEventFolder();
        Tinebase_Container::getInstance()->setGrants($withoutUpdater, new Tinebase_Record_RecordSet(
            Tinebase_Model_Grants::class,
            [[
                'account_id'    => $reader->getId(),
                'account_type'  => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
                Tinebase_Model_Grants::GRANT_READ => true,
            ]]
        ), true, false);

        (new EventManager_Setup_Update_20(Setup_Backend_Factory::factory()))->update006();

        $folders = [
            'without group grant'                   => $withoutGroup,
            'with group grant'                      => $withGroup,
            'without grant of the user who updates' => $withoutUpdater,
        ];
        foreach ($folders as $name => $container) {
            $grants = Tinebase_Container::getInstance()->getGrantsOfContainer($container, true);
            $groupGrants = $grants->filter(fn ($grant) =>
                Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP === $grant->account_type
                && $defaultGroupId === (string) $grant->account_id);
            self::assertCount(1, $groupGrants, $name);
            foreach ($allGrants as $grant) {
                self::assertTrue((bool) $groupGrants->getFirstRecord()->{$grant}, $name . ': ' . $grant);
            }
            self::assertFalse(
                (bool) $groupGrants->getFirstRecord()->{Tinebase_Model_Grants::GRANT_ADMIN},
                $name . ': no admin grant'
            );

            $readerGrant = $grants->filter('account_id', $reader->getId())->getFirstRecord();
            self::assertTrue((bool) $readerGrant->{Tinebase_Model_Grants::GRANT_READ}, $name . ': kept');
            self::assertFalse((bool) $readerGrant->{Tinebase_Model_Grants::GRANT_EDIT}, $name . ': kept');
            self::assertTrue(Tinebase_Container::getInstance()->hasGrant(
                $reader,
                $container,
                Tinebase_Model_Grants::GRANT_EDIT
            ), $name . ': the reader may edit through the group, as before');
        }
    }

    /**
     * update 20.6 on a replica: the folders of the primary get the grant from the primary (its update 20.6,
     * replicated) - the replica applies all modlogs of the primary first and then gives the grant only to the folders
     * that still lack it: the ones made on the replica itself
     */
    public function testUpdateOfAReplicaGivesTheGrantsToItsOwnFolders(): void
    {
        $this->_forgetUpdate('EventManager_Setup_Update_19::update021');
        $defaultGroupId = (string) Tinebase_Group::getInstance()->getDefaultGroup()->getId();
        $reader = $this->_createTestUser();
        $ownFolder = $this->_createEventFolder([[$reader, [Tinebase_Model_Grants::GRANT_READ => true]]]);
        $primaryFolder = $this->_createEventFolder([[$reader, [Tinebase_Model_Grants::GRANT_READ => true]]]);
        $containers = Tinebase_Container::getInstance();

        // the replication: two runs bring changes of the primary (the first one the grant of the folder of the primary
        // of its update 20.6), the third one nothing
        $update = new class (Setup_Backend_Factory::factory()) extends EventManager_Setup_Update_20 {
            public array $replicationRuns = [];
            public $onFirstRun;

            public function applyPrimaryModlogs(): bool
            {
                $this->replicationRuns[] = true;
                if (count($this->replicationRuns) <= 2) {
                    if (1 === count($this->replicationRuns)) {
                        ($this->onFirstRun)();
                    }
                    $applications = Tinebase_Application::getInstance();
                    $applications->setApplicationState(
                        Tinebase_Config::APP_NAME,
                        Tinebase_Application::STATE_REPLICATION_MASTER_ID,
                        (string) ((int) $applications->getApplicationState(
                            Tinebase_Config::APP_NAME,
                            Tinebase_Application::STATE_REPLICATION_MASTER_ID
                        ) + 10)
                    );
                }
                return true;
            }
        };
        $primarySeq = null;
        $update->onFirstRun = function () use ($containers, $primaryFolder, $defaultGroupId, &$primarySeq) {
            $grants = $containers->getGrantsOfContainer($primaryFolder, true);
            $grants->addRecord(new Tinebase_Model_Grants([
                'account_id'    => $defaultGroupId,
                'account_type'  => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP,
                Tinebase_Model_Grants::GRANT_READ   => true,
                Tinebase_Model_Grants::GRANT_ADD    => true,
                Tinebase_Model_Grants::GRANT_EDIT   => true,
                Tinebase_Model_Grants::GRANT_DELETE => true,
                Tinebase_Model_Grants::GRANT_EXPORT => true,
            ]));
            $containers->setGrants($primaryFolder, $grants, true, false);
            $primarySeq = $containers->getContainerById($primaryFolder->getId())->seq;
        };

        $this->_asReplica(fn () => $update->update006());

        self::assertCount(3, $update->replicationRuns, 'the modlogs of the primary are applied until there are no new');
        self::assertSame(
            $primarySeq,
            $containers->getContainerById($primaryFolder->getId())->seq,
            'the folder of the primary is left to the primary'
        );
        $groupGrants = $containers->getGrantsOfContainer($ownFolder, true)->filter(fn ($grant) =>
            Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP === $grant->account_type
            && $defaultGroupId === (string) $grant->account_id);
        self::assertCount(1, $groupGrants, 'the own folder of the replica gets the grant');
        foreach ([Tinebase_Model_Grants::GRANT_READ, Tinebase_Model_Grants::GRANT_EDIT] as $grant) {
            self::assertTrue((bool) $groupGrants->getFirstRecord()->{$grant}, $grant);
        }
    }

    /**
     * update 20.6 on a replica without new modlogs of the primary (here: without a primary, the replication state
     * isn't set) goes on at once
     */
    public function testUpdateOfAReplicaWithoutNewModlogsOfThePrimary(): void
    {
        $this->_forgetUpdate('EventManager_Setup_Update_19::update021');
        self::assertNull(Tinebase_Application::getInstance()->getApplicationState(
            Tinebase_Config::APP_NAME,
            Tinebase_Application::STATE_REPLICATION_MASTER_ID
        ), 'precondition: no replication state');
        $defaultGroupId = (string) Tinebase_Group::getInstance()->getDefaultGroup()->getId();
        $folder = $this->_createEventFolder();

        $this->_asReplica(fn () => (new EventManager_Setup_Update_20(Setup_Backend_Factory::factory()))->update006());

        self::assertCount(1, Tinebase_Container::getInstance()->getGrantsOfContainer($folder, true)->filter(
            fn ($grant) => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP === $grant->account_type
                && $defaultGroupId === (string) $grant->account_id
        ));
    }

    /**
     * 2026.11 gives the event folders the same grants with its own update 19.21. If that ran, the admins may have
     * narrowed folders since (its release notes ask them to): update 20.6 leaves all folders as they are then - on a
     * replica too, without waiting for the primary
     */
    public function testUpdateKeepsTheFoldersIfUpdate1921GaveTheGrants(): void
    {
        $defaultGroupId = (string) Tinebase_Group::getInstance()->getDefaultGroup()->getId();
        $containers = Tinebase_Container::getInstance();
        $reader = $this->_createTestUser();
        // narrowed by an admin after update 19.21: the group of all users may only read
        $narrowed = $this->_createEventFolder([[$reader, [Tinebase_Model_Grants::GRANT_READ => true]]]);
        $grants = $containers->getGrantsOfContainer($narrowed, true);
        $grants->addRecord(new Tinebase_Model_Grants([
            'account_id'    => $defaultGroupId,
            'account_type'  => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP,
            Tinebase_Model_Grants::GRANT_READ => true,
        ]));
        $containers->setGrants($narrowed, $grants, true);
        // the admin removed the group of all users
        $withoutGroup = $this->_createEventFolder([[$reader, [Tinebase_Model_Grants::GRANT_READ => true]]]);
        $folders = ['narrowed' => $narrowed, 'without group grant' => $withoutGroup];
        $seqs = array_map(fn ($folder) => $containers->getContainerById($folder->getId())->seq, $folders);

        $update = new class (Setup_Backend_Factory::factory()) extends EventManager_Setup_Update_20 {
            public int $replicationRuns = 0;

            public function applyPrimaryModlogs(): bool
            {
                ++$this->replicationRuns;
                return true;
            }
        };
        $update->addApplicationUpdate(
            EventManager_Config::APP_NAME,
            '19.21',
            'EventManager_Setup_Update_19::update021'
        );

        $assertUnchanged = function (string $when) use ($containers, $folders, $seqs, $reader, $defaultGroupId) {
            foreach ($folders as $name => $folder) {
                self::assertSame(
                    $seqs[$name],
                    $containers->getContainerById($folder->getId())->seq,
                    $when . ', ' . $name . ': grants not set again'
                );
                self::assertFalse(
                    $containers->hasGrant($reader, $folder, Tinebase_Model_Grants::GRANT_EDIT),
                    $when . ', ' . $name . ': the reader may still only read'
                );
            }
            $groupGrants = $containers->getGrantsOfContainer($folders['narrowed'], true)->filter(
                fn ($grant) => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP === $grant->account_type
                    && $defaultGroupId === (string) $grant->account_id
            );
            self::assertCount(1, $groupGrants, $when);
            self::assertFalse(
                (bool) $groupGrants->getFirstRecord()->{Tinebase_Model_Grants::GRANT_EDIT},
                $when . ': the group of all users may still only read'
            );
            self::assertCount(0, $containers->getGrantsOfContainer($folders['without group grant'], true)->filter(
                fn ($grant) => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP === $grant->account_type
                    && $defaultGroupId === (string) $grant->account_id
            ), $when . ': the group of all users stays removed');
        };

        $update->update006();
        $assertUnchanged('primary');
        self::assertTrue($update->hasApplicationUpdateRan(
            EventManager_Config::APP_NAME,
            'EventManager_Setup_Update_20::update006'
        ), 'update 20.6 is done');

        $this->_asReplica(fn () => $update->update006());
        $assertUnchanged('replica');
        self::assertSame(0, $update->replicationRuns, 'the replica doesn\'t wait for the primary');
    }

    /**
     * update 19.21 keeps the access of before (every user with the run right of EventManager could do everything with
     * all events): the group of all users gets read, add, edit, delete and export on every event folder - added, or
     * merged into its grant - and the other grants are kept; also on the folders that the user who runs the update
     * (the setup user) has no grant on
     */
    public function testUpdate1921KeepsTheAccessOfAllUsersToTheEventFolders(): void
    {
        // an installation without the same grants of update 20.6 of main (the install records all updates as run)
        $this->_forgetUpdate('EventManager_Setup_Update_20::update006');
        $defaultGroupId = (string) Tinebase_Group::getInstance()->getDefaultGroup()->getId();
        $allGrants = [
            Tinebase_Model_Grants::GRANT_READ,
            Tinebase_Model_Grants::GRANT_ADD,
            Tinebase_Model_Grants::GRANT_EDIT,
            Tinebase_Model_Grants::GRANT_DELETE,
            Tinebase_Model_Grants::GRANT_EXPORT,
        ];
        $reader = $this->_createTestUser();
        $withoutGroup = $this->_createEventFolder([[$reader, [Tinebase_Model_Grants::GRANT_READ => true]]]);
        $withGroup = $this->_createEventFolder([[$reader, [Tinebase_Model_Grants::GRANT_READ => true]]]);
        $grants = Tinebase_Container::getInstance()->getGrantsOfContainer($withGroup, true);
        $grants->addRecord(new Tinebase_Model_Grants([
            'account_id'    => $defaultGroupId,
            'account_type'  => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP,
            Tinebase_Model_Grants::GRANT_READ => true,
        ]));
        Tinebase_Container::getInstance()->setGrants($withGroup, $grants, true);
        // the update runs as the setup user, who has no grant on most of the folders
        $withoutUpdater = $this->_createEventFolder();
        Tinebase_Container::getInstance()->setGrants($withoutUpdater, new Tinebase_Record_RecordSet(
            Tinebase_Model_Grants::class,
            [[
                'account_id'    => $reader->getId(),
                'account_type'  => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
                Tinebase_Model_Grants::GRANT_READ => true,
            ]]
        ), true, false);

        (new EventManager_Setup_Update_19(Setup_Backend_Factory::factory()))->update021();

        $folders = [
            'without group grant'                   => $withoutGroup,
            'with group grant'                      => $withGroup,
            'without grant of the user who updates' => $withoutUpdater,
        ];
        foreach ($folders as $name => $container) {
            $grants = Tinebase_Container::getInstance()->getGrantsOfContainer($container, true);
            $groupGrants = $grants->filter(fn ($grant) =>
                Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP === $grant->account_type
                && $defaultGroupId === (string) $grant->account_id);
            self::assertCount(1, $groupGrants, $name);
            foreach ($allGrants as $grant) {
                self::assertTrue((bool) $groupGrants->getFirstRecord()->{$grant}, $name . ': ' . $grant);
            }
            self::assertFalse(
                (bool) $groupGrants->getFirstRecord()->{Tinebase_Model_Grants::GRANT_ADMIN},
                $name . ': no admin grant'
            );

            $readerGrant = $grants->filter('account_id', $reader->getId())->getFirstRecord();
            self::assertTrue((bool) $readerGrant->{Tinebase_Model_Grants::GRANT_READ}, $name . ': kept');
            self::assertFalse((bool) $readerGrant->{Tinebase_Model_Grants::GRANT_EDIT}, $name . ': kept');
            self::assertTrue(Tinebase_Container::getInstance()->hasGrant(
                $reader,
                $container,
                Tinebase_Model_Grants::GRANT_EDIT
            ), $name . ': the reader may edit through the group, as before');
        }
    }

    /**
     * update 19.21 on a replica: the folders of the primary get the grant from the primary (its update 19.21,
     * replicated) - the replica applies all modlogs of the primary first and then gives the grant only to the folders
     * that still lack it: the ones made on the replica itself
     */
    public function testUpdate1921OfAReplicaGivesTheGrantsToItsOwnFolders(): void
    {
        $this->_forgetUpdate('EventManager_Setup_Update_20::update006');
        $defaultGroupId = (string) Tinebase_Group::getInstance()->getDefaultGroup()->getId();
        $reader = $this->_createTestUser();
        $ownFolder = $this->_createEventFolder([[$reader, [Tinebase_Model_Grants::GRANT_READ => true]]]);
        $primaryFolder = $this->_createEventFolder([[$reader, [Tinebase_Model_Grants::GRANT_READ => true]]]);
        $containers = Tinebase_Container::getInstance();

        // the replication: two runs bring changes of the primary (the first one the grant of the folder of the primary
        // of its update 19.21), the third one nothing
        $update = new class (Setup_Backend_Factory::factory()) extends EventManager_Setup_Update_19 {
            public array $replicationRuns = [];
            public $onFirstRun;

            public function applyPrimaryModlogs(): bool
            {
                $this->replicationRuns[] = true;
                if (count($this->replicationRuns) <= 2) {
                    if (1 === count($this->replicationRuns)) {
                        ($this->onFirstRun)();
                    }
                    $applications = Tinebase_Application::getInstance();
                    $applications->setApplicationState(
                        Tinebase_Config::APP_NAME,
                        Tinebase_Application::STATE_REPLICATION_MASTER_ID,
                        (string) ((int) $applications->getApplicationState(
                            Tinebase_Config::APP_NAME,
                            Tinebase_Application::STATE_REPLICATION_MASTER_ID
                        ) + 10)
                    );
                }
                return true;
            }
        };
        $primarySeq = null;
        $update->onFirstRun = function () use ($containers, $primaryFolder, $defaultGroupId, &$primarySeq) {
            $grants = $containers->getGrantsOfContainer($primaryFolder, true);
            $grants->addRecord(new Tinebase_Model_Grants([
                'account_id'    => $defaultGroupId,
                'account_type'  => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP,
                Tinebase_Model_Grants::GRANT_READ   => true,
                Tinebase_Model_Grants::GRANT_ADD    => true,
                Tinebase_Model_Grants::GRANT_EDIT   => true,
                Tinebase_Model_Grants::GRANT_DELETE => true,
                Tinebase_Model_Grants::GRANT_EXPORT => true,
            ]));
            $containers->setGrants($primaryFolder, $grants, true, false);
            $primarySeq = $containers->getContainerById($primaryFolder->getId())->seq;
        };

        $this->_asReplica(fn () => $update->update021());

        self::assertCount(3, $update->replicationRuns, 'the modlogs of the primary are applied until there are no new');
        self::assertSame(
            $primarySeq,
            $containers->getContainerById($primaryFolder->getId())->seq,
            'the folder of the primary is left to the primary'
        );
        $groupGrants = $containers->getGrantsOfContainer($ownFolder, true)->filter(fn ($grant) =>
            Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP === $grant->account_type
            && $defaultGroupId === (string) $grant->account_id);
        self::assertCount(1, $groupGrants, 'the own folder of the replica gets the grant');
        foreach ([Tinebase_Model_Grants::GRANT_READ, Tinebase_Model_Grants::GRANT_EDIT] as $grant) {
            self::assertTrue((bool) $groupGrants->getFirstRecord()->{$grant}, $grant);
        }
    }

    /**
     * update 19.21 on a replica without new modlogs of the primary (here: without a primary, the replication state
     * isn't set) goes on at once
     */
    public function testUpdate1921OfAReplicaWithoutNewModlogsOfThePrimary(): void
    {
        $this->_forgetUpdate('EventManager_Setup_Update_20::update006');
        self::assertNull(Tinebase_Application::getInstance()->getApplicationState(
            Tinebase_Config::APP_NAME,
            Tinebase_Application::STATE_REPLICATION_MASTER_ID
        ), 'precondition: no replication state');
        $defaultGroupId = (string) Tinebase_Group::getInstance()->getDefaultGroup()->getId();
        $folder = $this->_createEventFolder();

        $this->_asReplica(fn () => (new EventManager_Setup_Update_19(Setup_Backend_Factory::factory()))->update021());

        self::assertCount(1, Tinebase_Container::getInstance()->getGrantsOfContainer($folder, true)->filter(
            fn ($grant) => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP === $grant->account_type
                && $defaultGroupId === (string) $grant->account_id
        ));
    }

    /**
     * main gives the event folders the same grants with its update 20.6. If that ran first (an installation of main
     * before 19.21 was merged up), the admins may have narrowed folders since: update 19.21 leaves all folders as they
     * are then - on a replica too, without waiting for the primary
     */
    public function testUpdate1921KeepsTheFoldersIfUpdate206OfMainRan(): void
    {
        $defaultGroupId = (string) Tinebase_Group::getInstance()->getDefaultGroup()->getId();
        $containers = Tinebase_Container::getInstance();
        $reader = $this->_createTestUser();
        // narrowed by an admin after update 20.6: the group of all users may only read
        $narrowed = $this->_createEventFolder([[$reader, [Tinebase_Model_Grants::GRANT_READ => true]]]);
        $grants = $containers->getGrantsOfContainer($narrowed, true);
        $grants->addRecord(new Tinebase_Model_Grants([
            'account_id'    => $defaultGroupId,
            'account_type'  => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP,
            Tinebase_Model_Grants::GRANT_READ => true,
        ]));
        $containers->setGrants($narrowed, $grants, true);
        // the admin removed the group of all users
        $withoutGroup = $this->_createEventFolder([[$reader, [Tinebase_Model_Grants::GRANT_READ => true]]]);
        $folders = ['narrowed' => $narrowed, 'without group grant' => $withoutGroup];
        $seqs = array_map(fn ($folder) => $containers->getContainerById($folder->getId())->seq, $folders);

        $update = new class (Setup_Backend_Factory::factory()) extends EventManager_Setup_Update_19 {
            public int $replicationRuns = 0;

            public function applyPrimaryModlogs(): bool
            {
                ++$this->replicationRuns;
                return true;
            }
        };
        $update->addApplicationUpdate(
            EventManager_Config::APP_NAME,
            '20.6',
            'EventManager_Setup_Update_20::update006'
        );

        $assertUnchanged = function (string $when) use ($containers, $folders, $seqs, $reader, $defaultGroupId) {
            foreach ($folders as $name => $folder) {
                self::assertSame(
                    $seqs[$name],
                    $containers->getContainerById($folder->getId())->seq,
                    $when . ', ' . $name . ': grants not set again'
                );
                self::assertFalse(
                    $containers->hasGrant($reader, $folder, Tinebase_Model_Grants::GRANT_EDIT),
                    $when . ', ' . $name . ': the reader may still only read'
                );
            }
            $groupGrants = $containers->getGrantsOfContainer($folders['narrowed'], true)->filter(
                fn ($grant) => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP === $grant->account_type
                    && $defaultGroupId === (string) $grant->account_id
            );
            self::assertCount(1, $groupGrants, $when);
            self::assertFalse(
                (bool) $groupGrants->getFirstRecord()->{Tinebase_Model_Grants::GRANT_EDIT},
                $when . ': the group of all users may still only read'
            );
            self::assertCount(0, $containers->getGrantsOfContainer($folders['without group grant'], true)->filter(
                fn ($grant) => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP === $grant->account_type
                    && $defaultGroupId === (string) $grant->account_id
            ), $when . ': the group of all users stays removed');
        };

        $update->update021();
        $assertUnchanged('primary');
        self::assertTrue($update->hasApplicationUpdateRan(
            EventManager_Config::APP_NAME,
            'EventManager_Setup_Update_19::update021'
        ), 'update 19.21 is done');

        $this->_asReplica(fn () => $update->update021());
        $assertUnchanged('replica');
        self::assertSame(0, $update->replicationRuns, 'the replica doesn\'t wait for the primary');
    }

    /**
     * the texts of the events have the languages of Forms (one list for the texts of an event and of its form): the
     * server reads the keyfield of the language of a text from Forms (APPLICATION), the client too (APP_NAME)
     */
    public function testEventTextsHaveTheLanguagesOfForms(): void
    {
        $eventLanguages = EventManager_Model_Event::getConfiguration()
            ->{Tinebase_ModelConfiguration_Const::LANGUAGES_AVAILABLE};
        self::assertSame(Forms_Config::LANGUAGES_AVAILABLE, $eventLanguages[Tinebase_ModelConfiguration_Const::NAME]);
        self::assertSame(Forms_Config::APP_NAME, $eventLanguages[Tinebase_ModelConfiguration_Const::CONFIG]
            [Tinebase_ModelConfiguration_Const::APP_NAME], 'client');

        $languageField = EventManager_Model_EventLocalization::getConfiguration()->getFields()
            [Tinebase_Record_PropertyLocalization::FLD_LANGUAGE];
        self::assertSame(Forms_Config::APP_NAME, $languageField[Tinebase_ModelConfiguration_Const::CONFIG]
            [Tinebase_ModelConfiguration_Const::APPLICATION], 'server');
        self::assertSame(
            Forms_Config::getInstance()->get(Forms_Config::LANGUAGES_AVAILABLE)->default,
            $languageField[Tinebase_ModelConfiguration_Const::DEFAULT_VAL],
            'the default language of a text is the one of Forms'
        );
    }

    /**
     * update 20.7: the languages of the old list of EventManager that Forms doesn't have are added to the list of
     * Forms (its default stays), the old config is removed - without a stored old list its default (German, English)
     */
    public function testUpdateAddsTheLanguagesOfTheEventsToTheListOfForms(): void
    {
        $this->_clearConfigCaches = true;
        Forms_Config::getInstance()->set(Forms_Config::LANGUAGES_AVAILABLE, [
            Forms_Config::RECORDS       => [['id' => 'de', 'value' => 'German'], ['id' => 'it', 'value' => 'Italian']],
            Forms_Config::DEFAULT_STR   => 'it',
        ]);
        EventManager_Config::getInstance()->set(EventManager_Config::OLD_LANGUAGES_AVAILABLE, [
            EventManager_Config::RECORDS        => [
                ['id' => 'de', 'value' => 'German'],
                ['id' => 'fr', 'value' => 'French'],
            ],
            EventManager_Config::DEFAULT_STR    => 'fr',
        ]);
        $update = new EventManager_Setup_Update_20(Setup_Backend_Factory::factory());

        $update->update007();

        $languages = Forms_Config::getInstance()->get(Forms_Config::LANGUAGES_AVAILABLE);
        self::assertSame(['de', 'it', 'fr'], $languages->records->getArrayOfIds());
        self::assertSame('it', $languages->default, 'the default language of Forms stays');
        self::assertNull(
            EventManager_Config::getInstance()->get(EventManager_Config::OLD_LANGUAGES_AVAILABLE),
            'the old config is removed'
        );

        // again, without a stored old list: its default
        $update->update007();

        self::assertSame(['de', 'it', 'fr', 'en'], Forms_Config::getInstance()
            ->get(Forms_Config::LANGUAGES_AVAILABLE)->records->getArrayOfIds());
    }

    /************ protected helper funcs *************/

    /**
     * a folder of events: the test user has all grants, the users the given ones (nobody else has any)
     *
     * @param array<int, array{0: Tinebase_Model_User, 1: array<string, bool>}> $userGrants
     */
    protected function _createEventFolder(array $userGrants = []): Tinebase_Model_Container
    {
        $container = $this->_getTestContainer(
            EventManager_Config::APP_NAME,
            EventManager_Model_Event::class,
            true,
            'PHPUnit events ' . Tinebase_Record_Abstract::generateUID(8)
        );
        $grants = [[
            'account_id'    => Tinebase_Core::getUser()->getId(),
            'account_type'  => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            Tinebase_Model_Grants::GRANT_READ   => true,
            Tinebase_Model_Grants::GRANT_ADD    => true,
            Tinebase_Model_Grants::GRANT_EDIT   => true,
            Tinebase_Model_Grants::GRANT_DELETE => true,
            Tinebase_Model_Grants::GRANT_EXPORT => true,
            Tinebase_Model_Grants::GRANT_ADMIN  => true,
        ]];
        foreach ($userGrants as [$user, $userGrant]) {
            $grants[] = [
                'account_id'    => $user->getId(),
                'account_type'  => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            ] + $userGrant;
        }
        Tinebase_Container::getInstance()->setGrants(
            $container,
            new Tinebase_Record_RecordSet(Tinebase_Model_Grants::class, $grants),
            true
        );
        return $container;
    }

    /**
     * the event, its registration, register contacts, texts and form (with its response and answers) are all found
     * ($expected) or none
     */
    protected function _assertEventAccess(
        EventManager_Model_Event $event,
        EventManager_Model_Registration $registration,
        Forms_Model_FormResponse $response,
        string $name,
        bool $expected
    ): void {
        $count = $expected ? 1 : 0;
        $eventController = EventManager_Controller_Event::getInstance();
        $registrationController = EventManager_Controller_Registration::getInstance();
        $byEvent = fn(string $model, string $field) => Tinebase_Model_Filter_FilterGroup::getFilterForModel($model, [
            ['field' => $field, 'operator' => 'equals', 'value' => $event->getId()],
        ]);

        self::assertSame($count, $eventController->searchCount(
            $byEvent(EventManager_Model_Event::class, 'id')
        ), 'events');
        self::assertSame($count, $eventController->getMultiple([$event->getId()])->count(), 'getMultiple events');
        self::assertSame($count, $registrationController->searchCount(
            $byEvent(EventManager_Model_Registration::class, EventManager_Model_Registration::FLD_EVENT_ID)
        ), 'registrations');
        self::assertSame(
            $count,
            $registrationController->getMultiple([$registration->getId()])->count(),
            'getMultiple registrations'
        );
        self::assertSame($expected, EventManager_Controller_Register_Contact::getInstance()->searchCount(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Register_Contact::class, [[
                'field' => EventManager_Model_Register_Contact::FLD_REGISTRATION_ID,
                'operator' => 'equals',
                'value' => $registration->getId(),
            ]])
        ) > 0, 'register contacts');
        self::assertSame($count, EventManager_Controller_EventLocalization::getInstance()->searchCount(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_EventLocalization::class, [
                ['field' => EventManager_Model_EventLocalization::FLD_RECORD_ID, 'operator' => 'equals',
                    'value' => $event->getId()],
                ['field' => EventManager_Model_EventLocalization::FLD_TEXT, 'operator' => 'equals', 'value' => $name],
            ])
        ), 'texts');
        self::assertSame($count, Forms_Controller_Form::getInstance()->searchCount(
            $byEvent(Forms_Model_Form::class, Forms_Model_Form::FLD_OWNER_ID)
        ), 'form');
        self::assertSame(
            $count,
            Forms_Controller_FormResponse::getInstance()->getMultiple([$response->getId()])->count(),
            'response'
        );
        self::assertSame(
            $expected,
            Forms_Controller_Answer::getInstance()->searchCount(
                Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_Answer::class, [[
                    'field' => Forms_Model_Answer::FLD_RESPONSE_ID,
                    'operator' => 'equals',
                    'value' => $response->getId(),
                ]])
            ) > 0,
            'answers'
        );
        self::assertSame($count, (int) (new Tinebase_Frontend_Json())->autoComplete(
            EventManager_Config::APP_NAME,
            EventManager_Model_EventLocalization::MODEL_NAME_PART,
            EventManager_Model_EventLocalization::FLD_TEXT,
            $name
        )['totalcount'], 'autoComplete texts');

        foreach (
            [
                'get event'         => fn() => $eventController->get($event->getId()),
                'get registration'  => fn() => $registrationController->get($registration->getId()),
            ] as $label => $call
        ) {
            try {
                $call();
                self::assertTrue($expected, $label . ': not denied');
            } catch (Tinebase_Exception_AccessDenied) {
                self::assertFalse($expected, $label . ': denied');
            }
        }
    }

    protected function _createEventWithForm(
        bool $withFiles = false,
        ?int $breakfastPlaces = 10,
        ?string $name = null
    ): EventManager_Model_Event {
        $event = $this->_getEvent($name);
        $event->{EventManager_Model_Event::FLD_FORM} = $this->_getFormData($withFiles, $breakfastPlaces);
        return EventManager_Controller_Event::getInstance()->create($event);
    }

    /**
     * registration with a freshly uploaded file (temp file -> stored in "<Registrations>/<participant>") and the
     * choice "breakfast"
     */
    protected function _createRegistrationWithUploadedFile(
        EventManager_Model_Event $event
    ): EventManager_Model_Registration {
        return EventManager_Controller_Registration::getInstance()->create(
            $this->_getRegistration($event->getId(), [$this->_uploadAnswer(), $this->_breakfastAnswer()])
        );
    }

    protected function _getExpandedRegistration(string $registrationId): EventManager_Model_Registration
    {
        $registration = EventManager_Controller_Registration::getInstance()->get($registrationId);
        Tinebase_Record_Expander::expandRecord($registration);
        return $registration;
    }

    protected function _deregister(string $registrationId): void
    {
        $registration = $this->_getExpandedRegistration($registrationId);
        $registration->{EventManager_Model_Registration::FLD_STATUS} = '3';
        EventManager_Controller_Registration::getInstance()->update($registration);
    }

    /**
     * sets the flags of the virus scan of the current revision of the node (as the scan does)
     *
     * @param array<string, int> $flags
     */
    protected function _setAvScanFlags(string $nodeId, array $flags): void
    {
        $fs = Tinebase_FileSystem::getInstance();
        $node = $fs->get($nodeId);
        $db = Tinebase_Core::getDb();
        $db->update(
            SQL_TABLE_PREFIX . 'tree_filerevisions',
            $flags,
            $db->quoteInto($db->quoteIdentifier('id') . ' = ?', $node->object_id) . ' AND '
                . $db->quoteInto($db->quoteIdentifier('revision') . ' = ?', (int) $node->revision)
        );
        $fs->clearStatCache();
    }

    /**
     * update 20.2 on a replica: a replica can't install Forms, the custom field of the form owners is replicated - it
     * applies the modlogs of the primary until both are there, and stops the update if the primary hasn't been
     * updated (here without a primary: the modlogs of the primary are none)
     */
    public function testUpdateOfAReplicaWaitsForThePrimary(): void
    {
        $update = new EventManager_Setup_Update_20(Setup_Backend_Factory::factory());
        $wait = new ReflectionMethod($update, '_waitForThePrimary');

        $checks = 0;
        $isReplicated = function () use (&$checks) {
            return ++$checks === 3;
        };
        $this->_asReplica(fn () => $wait->invoke($update, $isReplicated, 'something'));
        self::assertSame(3, $checks, 'replicated after the modlogs of the primary were applied twice');

        $checks = 0;
        $isReplicated = function () use (&$checks) {
            ++$checks;
            return false;
        };
        try {
            $this->_asReplica(fn () => $wait->invoke($update, $isReplicated, 'the app Forms'));
            self::fail('the update of a replica must stop if the primary hasn\'t been updated');
        } catch (Setup_Exception $e) {
            self::assertStringContainsString('the app Forms', $e->getMessage());
            self::assertStringContainsString('update the primary first', $e->getMessage());
        }
        self::assertGreaterThan(1, $checks, 'tried again after applying the modlogs of the primary');
    }

    /**
     * update 20.2: the roles with the run right of EventManager get the run right of Forms - the client of
     * EventManager needs Forms (the questions and answers, the list of languages of the texts of the events), the
     * install of Forms gives it only to the default roles. Deleted roles keep their rights (e.g. the superuser role
     * of every former update): they are skipped
     */
    public function testUpdateGivesTheRolesOfEventManagerTheRunRightOfForms(): void
    {
        $roles = Tinebase_Acl_Roles::getInstance();
        $applications = Tinebase_Application::getInstance();
        $eventManagerId = $applications->getApplicationByName(EventManager_Config::APP_NAME)->getId();
        $formsId = $applications->getApplicationByName(Forms_Config::APP_NAME)->getId();
        $eventManagerRole = $roles->createRole(new Tinebase_Model_Role([
            'name' => 'phpunit event managers ' . Tinebase_Record_Abstract::generateUID(8),
        ]));
        $roles->addSingleRight($eventManagerRole->getId(), $eventManagerId, Tinebase_Acl_Rights::RUN);
        $otherRole = $roles->createRole(new Tinebase_Model_Role([
            'name' => 'phpunit others ' . Tinebase_Record_Abstract::generateUID(8),
        ]));
        $deletedRole = $roles->createRole(new Tinebase_Model_Role([
            'name' => 'phpunit deleted ' . Tinebase_Record_Abstract::generateUID(8),
        ]));
        $roles->addSingleRight($deletedRole->getId(), $eventManagerId, Tinebase_Acl_Rights::RUN);
        $roles->delete($deletedRole->getId());

        $update = new EventManager_Setup_Update_20(Setup_Backend_Factory::factory());
        $giveRight = new ReflectionMethod($update, '_giveTheRunRightOfFormsToTheRolesOfEventManager');
        $giveRight->invoke($update);
        // again: nothing changes
        $giveRight->invoke($update);

        $formsRunRights = fn (string $roleId) => array_values(array_filter(
            $roles->getRoleRights($roleId),
            fn ($right) => $right['application_id'] === $formsId && $right['right'] === Tinebase_Acl_Rights::RUN
        ));
        self::assertCount(1, $formsRunRights($eventManagerRole->getId()), 'the role of EventManager may run Forms');
        self::assertCount(0, $formsRunRights($otherRole->getId()), 'a role without EventManager is unchanged');
        self::assertCount(0, $formsRunRights($deletedRole->getId()), 'a deleted role is unchanged');
    }

    /**
     * runs $fn as a replica (Tinebase_Core::isReplica())
     */
    protected function _asReplica(callable $fn): mixed
    {
        $replicaProp = new ReflectionProperty(Tinebase_Core::class, '_isReplicationSlave');
        $primaryProp = new ReflectionProperty(Tinebase_Core::class, '_isReplicationMaster');
        $oldReplica = $replicaProp->getValue();
        $oldPrimary = $primaryProp->getValue();
        try {
            $replicaProp->setValue(null, true);
            $primaryProp->setValue(null, false);
            return $fn();
        } finally {
            $replicaProp->setValue(null, $oldReplica);
            $primaryProp->setValue(null, $oldPrimary);
        }
    }

    /**
     * the update didn't run: the install records all updates of the code as run, a test of an update that checks
     * whether another update ran is an installation from before that one (rolled back with the test)
     */
    protected function _forgetUpdate(string $updateKey): void
    {
        $applications = Tinebase_Application::getInstance();
        $appId = $applications->getApplicationByName(EventManager_Config::APP_NAME)->getId();
        $state = json_decode(
            (string) $applications->getApplicationState($appId, Tinebase_Application::STATE_UPDATES, true),
            true
        ) ?: [];
        unset($state[$updateKey]);
        $applications->setApplicationState($appId, Tinebase_Application::STATE_UPDATES, json_encode($state));
    }

    protected function _getDeregisteredName(): string
    {
        return Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME)->_('Deregistered');
    }

    protected function _getKeyFieldId($value): string
    {
        return (string) ($value instanceof Tinebase_Record_Interface ? $value->getId() : $value);
    }

    /**
     * get event
     *
     * @param $name
     * @return EventManager_Model_Event
     */
    /**
     * the name of the event is text in the mails, also in their HTML version
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('getMailTemplates')]
    public function testEventNameInMails(string $template): void
    {
        $event = EventManager_Controller_Event::getInstance()->create($this->_getEvent('<i>Event & Co'));
        $registration = $this->_getRegistration($event->getId());
        $registration->{EventManager_Model_Registration::FLD_PARTICIPANT}->email = Tinebase_Core::getUser()
            ->accountEmailAddress;
        Addressbook_Controller_Contact::getInstance()->update(
            $registration->{EventManager_Model_Registration::FLD_PARTICIPANT}
        );
        $registration = EventManager_Controller_Registration::getInstance()->create($registration);
        self::flushMailer();

        EventManager_Controller_Registration::getInstance()->_sendProcessEmail($registration, $template);

        $messages = self::getMessages();
        self::assertCount(1, $messages);
        $html = $messages[0]->getBodyHtml()->getRawContent();
        self::assertStringContainsString('>&lt;i&gt;Event &amp; Co</strong>', $html);
        self::assertStringNotContainsString('<i>', $html);
        $text = $messages[0]->getBodyText()->getRawContent();
        self::assertStringContainsString('<i>Event & Co', $text);
        self::assertStringNotContainsString('strong', $text);
    }

    public static function getMailTemplates(): array
    {
        return [
            'confirmation' => ['SendConfirmationEmail'],
            'deregistration' => ['SendDeregistrationEmail'],
            'waiting list' => ['SendWaitingListEmail'],
            'waiting list after the registration day' => ['SendWaitingListAfterRegDayEmail'],
        ];
    }

    protected function _getEvent(?string $name = null): EventManager_Model_Event
    {
        $name ??= 'phpunit event ' . Tinebase_Record_Abstract::generateUID(8);
        $adb_controller = Addressbook_Controller_Contact::getInstance();

        $contact = $adb_controller->create(new Addressbook_Model_Contact([
            'n_family' => 'test contact',
            'adr_one_street' => 'test Str. 1',
            'adr_one_postalcode' => '1234',
            'adr_one_locality' => 'Test City'
        ]));

        $event_type = EventManager_Config::getInstance()->get(EventManager_Config::EVENT_TYPE)->records->getById('1');
        $event_status = EventManager_Config::getInstance()->get(EventManager_Config::EVENT_STATUS)->records->getById('1');

        $eventContainerName = EventManager_Config::getInstance()
            ->get(EventManager_Config::EVENT_SHARED_CONTAINER_NAME);
        $container_id = EventManager_Setup_Initialize::_getOrCreateSharedEventContainer(
            $eventContainerName,
            EventManager_Model_Event::class,
            EventManager_Config::APP_NAME
        )->getId();

        return new EventManager_Model_Event([
            'container_id'                  => $container_id,
            'name'                          => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE => 'de',
                EventManager_Model_EventLocalization::FLD_TEXT => $name
            ]],
            'start'                         => new Tinebase_DateTime("2025-05-28 17:00:00"),
            'end'                           => new Tinebase_DateTime("2025-05-31 20:30:00"),
            'location'                      => $contact,
            'type'                          => $event_type,
            'status'                        => $event_status,
            'fee'                           => 0,
            'total_places'                  => 50,
            'booked_places'                 => 0,
            'available_places'              => 50,
            'double_opt_in'                 => false,
            'registrations'                 => [],
            'appointments'                  => [],
            'description'                   => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE => 'de',
                EventManager_Model_EventLocalization::FLD_TEXT => 'description test phpunit event'
            ]],
            'is_live'                       => true,
            'registraion_possible_until'    => new Tinebase_DateTime("2025-05-27"),
        ], true);
    }

    /**
     * get appointment
     *
     * @return EventManager_Model_Appointment
     */
    protected function _getAppointment($event_id, $session_date, $session_number, $start_time = null, $end_time = null): EventManager_Model_Appointment
    {
        return new EventManager_Model_Appointment([
            EventManager_Model_Appointment::FLD_EVENT_ID       => $event_id,
            EventManager_Model_Appointment::FLD_SESSION_DATE   => new Tinebase_DateTime($session_date),
            EventManager_Model_Appointment::FLD_SESSION_NUMBER => $session_number,
            EventManager_Model_Appointment::FLD_START_TIME     => $start_time,
            EventManager_Model_Appointment::FLD_END_TIME       => $end_time,
        ], true);
    }

    /**
     * get registration
     *
     * @param array|null $answers answers to the form of the event (see _answer())
     * @return EventManager_Model_Registration
     */
    protected function _getRegistration($event_id, ?array $answers = null, $has_other_registrant = false): EventManager_Model_Registration
    {
        $adb_controller = Addressbook_Controller_Contact::getInstance();
        $participant = $adb_controller->create(new Addressbook_Model_Contact([
            'n_family' => 'participant test',
            'adr_one_street' => 'test Str. 1',
            'adr_one_postalcode' => '1234',
            'adr_one_locality' => 'Test City',
        ]));
        if ($has_other_registrant) {
            $registrant = $adb_controller->create(new Addressbook_Model_Contact([
                'n_family' => 'registrant test',
                'adr_one_street' => 'test Str. 2',
                'adr_one_postalcode' => '5678',
                'adr_one_locality' => 'Test City',
            ]));
        } else {
            $registrant = $participant;
        }
        $default_values = EventManager_Controller_Registration::getInstance()->getDefaultRegistrationKeyFields();

        return new EventManager_Model_Registration([
            'event_id'               => $event_id,
            'participant'            => $participant,
            'registrant'             => $registrant,
            'function'               => $default_values['function'],
            'source'                 => $default_values['source'],
            'status'                 => $default_values['status'],
            'form_response'          => null === $answers ? null : [
                Forms_Model_FormResponse::FLD_ANSWERS => $answers,
            ],
            'description'            => 'description test phpunit registration',
        ], true);
    }

    /**
     * fetch the calendar event relation for an EventManager event.
     * when $appointmentId is null, returns the "general" (no remark) calendar event relation
     * otherwise returns the relation whose remark matches the appointment id.
     *
     * @return Tinebase_Model_Relation|null
     */
    protected function _getCalendarEventRelation($event, $appointmentId = null)
    {
        $fetchedEvent = EventManager_Controller_Event::getInstance()->get($event->getId());
        foreach ($fetchedEvent->relations as $relation) {
            if ($relation->related_model !== Calendar_Model_Event::class) {
                continue;
            }
            if ($appointmentId === null && empty($relation->remark)) {
                return $relation;
            }
            if ($appointmentId !== null && $relation->remark === $appointmentId) {
                return $relation;
            }
        }
        return null;
    }
}
