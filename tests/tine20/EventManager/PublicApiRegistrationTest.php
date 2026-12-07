<?php
/**
 * Tine 2.0 - https://www.tine20.org
 *
 * @package     EventManagers
 * @license     https://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Tonia Wulff <t.wulff@metaways.de>
 *
 */

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

/**
 * Tests for the public registration endpoints
 *
 * NOTE: _processRegistration() runs in its own transaction and calls rollBack() on failure.
 * Tinebase_TransactionManager::rollBack() rolls back ALL open transactions - including the
 * unittest transaction. Tests that expect a failure inside _processRegistration therefore
 * call _commitTestTransaction() first and clean up their data in tearDown().
 */
class EventManager_PublicApiRegistrationTest extends TestCase
{
    use EventManager_FormTestTrait;

    protected const JWT_TEST_SECRET = 'phpunit-eventmanager-jwt-secret-0123456789abcdef';

    protected $_originalRequest = null;
    protected $_originalUser = null;

    protected ?Tinebase_Model_Container $_contactEventContainer = null;
    protected bool $_committed = false;
    protected array $_originalConfig = [];
    protected array $_cleanupEventIds = [];
    protected array $_cleanupContactIds = [];
    protected array $_cleanupEmails = [];
    protected ?Zend_Db_Profiler $_originalProfiler = null;
    protected ?Zend_Db_Adapter_Abstract $_conflictDb = null;
    protected ?array $_dbConflict = null;

    protected function setUp(): void
    {
        if (!Tinebase_Application::getInstance()->isInstalled('EventManager')) {
            self::markTestSkipped('App is not installed');
        }
        parent::setUp();

        $this->_originalUser = Tinebase_Core::getUser();
        $this->_originalRequest = Tinebase_Core::isRegistered(Tinebase_Core::REQUEST)
            ? Tinebase_Core::get(Tinebase_Core::REQUEST)
            : null;

        $config = EventManager_Config::getInstance();
        if (!$config->{EventManager_Config::JWT_SECRET}) {
            $this->_setConfig(EventManager_Config::JWT_SECRET, self::JWT_TEST_SECRET);
        }
        $this->_contactEventContainer = EventManager_Setup_Initialize::getContactEventContainer();
    }

    protected function tearDown(): void
    {
        Tinebase_Core::setUser($this->_originalUser);
        Tinebase_Core::set(Tinebase_Core::REQUEST, $this->_originalRequest);
        $this->_removeDbConflict();

        if ($this->_committed) {
            $this->_cleanupCommittedData();
        }

        parent::tearDown();
    }

    /************ publicApiPostRegistration *************/

    /**
     * mirrors the production request: guardian registers a minor (without own email) on behalf,
     * communication only via registrant
     */
    public function testPublicApiPostRegistrationOnBehalfOfMinor()
    {
        $event = $this->_createEventWithForm();
        $guardianEmail = $this->_getUniqueEmail('guardian');

        [$status, $data] = $this->_postRegistration($event->getId(), [
            'token'          => $this->_getAccountToken($guardianEmail),
            'eventId'        => $event->getId(),
            'contactDetails' => [
                'n_given'            => 'Kid',
                'n_family'           => 'Phpunit',
                'bday'               => $this->_getBday(8),
                'adr_one_street'     => 'Teststr. 1',
                'adr_one_postalcode' => '12345',
                'adr_one_locality'   => 'Hamburg',
                'registration_id'    => '',
            ],
            'language' => 'de',
            'answers' => [
                $this->_breakfastAnswer(),
                // only the item and the value are taken from the request
                $this->_answer('arrival', [
                    Forms_Model_Answer::FLD_VALUE_TEXT  => '28.4.2024',
                    Forms_Model_Answer::FLD_VALUE_LABEL => 'forged label',
                    'id'                                => 'forged-id',
                ]),
            ],
            'registrantDetails' => [
                'n_given'            => 'Parent',
                'n_middle'           => 'M.',
                'n_family'           => 'Phpunit',
                'email'              => $guardianEmail,
                'tel_cell'           => '0171 1234567',
                'adr_one_street'     => 'Teststr. 1',
                'adr_one_postalcode' => '12345',
                'adr_one_locality'   => 'Hamburg',
            ],
            'isAlreadyRegistered'     => false,
            'isOnBehalf'              => true,
            'isLegalGuardian'         => true,
            'communicationPreference' => '2',
        ]);

        self::assertSame(200, $status, print_r($data, true));
        self::assertNotEmpty($data['id'] ?? null, print_r($data, true));

        $registration = EventManager_Controller_Registration::getInstance()->get($data['id']);
        self::assertTrue((bool) $registration->{EventManager_Model_Registration::FLD_HAS_REGISTRANT});
        self::assertTrue((bool) $registration->{EventManager_Model_Registration::FLD_REGISTRANT_IS_LEGAL_GUARDIAN});
        self::assertSame('2', $this->_getId(
            $registration->{EventManager_Model_Registration::FLD_COMMUNICATION_PREFERENCE}
        ));
        self::assertSame($event->getId(), (string) $registration->getIdFromProperty(
            EventManager_Model_Registration::FLD_EVENT_ID
        ));

        $participant = $this->_getRegisterContact($data['id'], 'participant');
        $registrant = $this->_getRegisterContact($data['id'], 'registrant');
        self::assertSame('Kid', $participant->n_given);
        self::assertEmpty($participant->email);
        self::assertSame('Parent', $registrant->n_given);
        self::assertSame($guardianEmail, strtolower(trim((string) $registrant->email)));

        // the guardian (verified email) gets an addressbook contact
        $guardianContact = Addressbook_Controller_Contact::getInstance()->getContactByEmail($guardianEmail);
        self::assertNotNull($guardianContact, 'addressbook contact for registrant was not created');
        self::assertSame('Parent', $guardianContact->n_given);
        self::assertSame($this->_contactEventContainer->getId(), $this->_getId($guardianContact->container_id));
        self::assertSame($guardianContact->getId(), $registrant->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID});

        // the minor without email becomes a dependant contact of the guardian
        $kidContact = $this->_assertDependantContact($guardianContact->getId(), $participant);
        self::assertSame('Kid', $kidContact->n_given);
        self::assertSame('Phpunit', $kidContact->n_family);
        self::assertEmpty($kidContact->email);
        self::assertSame($this->_contactEventContainer->getId(), $this->_getId($kidContact->container_id));

        // answers: choice + text, in the language of the request
        $response = $this->_getFormResponse($data['id']);
        self::assertSame('de', $response->{Forms_Model_FormResponse::FLD_LANGUAGE});
        self::assertCount(2, $response->{Forms_Model_FormResponse::FLD_ANSWERS});
        $arrival = $this->_findAnswer($data['id'], 'arrival');
        self::assertSame('28.4.2024', $arrival->{Forms_Model_Answer::FLD_VALUE_TEXT});
        self::assertSame('28.4.2024', $arrival->{Forms_Model_Answer::FLD_VALUE_LABEL});
        self::assertNotSame('forged-id', $arrival->getId());

        // the place of the choice got booked
        $this->_assertBookedPlaces(1);
    }

    /**
     * same as above, but executed as the anonymous user like in production
     */
    public function testPublicApiPostRegistrationAsAnonymousUser()
    {
        $event = $this->_createEventWithForm();
        $guardianEmail = $this->_getUniqueEmail('guardian');
        $body = $this->_getOnBehalfBody($event->getId(), $guardianEmail, [$this->_breakfastAnswer()]);
        // a language of the browser that Forms doesn't have
        $body['language'] = 'xx';

        Tinebase_Core::setUser(Tinebase_User::createSystemUser(Tinebase_User::SYSTEM_USER_ANONYMOUS));
        try {
            [$status, $data] = $this->_postRegistration($event->getId(), $body);
        } finally {
            Tinebase_Core::setUser($this->_originalUser);
        }

        self::assertSame(200, $status, print_r($data, true));
        self::assertNotEmpty($data['id'] ?? null);
        $this->_assertBookedPlaces(1);
        self::assertSame(
            Forms_Controller::getDefaultLanguage(),
            $this->_getFormResponse($data['id'])->{Forms_Model_FormResponse::FLD_LANGUAGE}
        );
        $guardianContact = Addressbook_Controller_Contact::getInstance()->getContactByEmail($guardianEmail);
        self::assertNotNull($guardianContact);

        // dependant contact + relation are also created without any grants
        $this->_assertDependantContact(
            $guardianContact->getId(),
            $this->_getRegisterContact($data['id'], 'participant')
        );
    }

    /**
     * the same child registered by the same guardian for another event reuses the dependant contact
     * (matched by first + last name, case insensitive), a sibling gets its own contact
     */
    public function testPublicApiPostRegistrationOnBehalfReusesDependantContact()
    {
        $event1 = $this->_createEventWithForm();
        $event2 = $this->_createEventWithForm();
        $event3 = $this->_createEventWithForm();
        $guardianEmail = $this->_getUniqueEmail('guardian');

        [$status, $data1] = $this->_postRegistration(
            $event1->getId(),
            $this->_getOnBehalfBody($event1->getId(), $guardianEmail, [])
        );
        self::assertSame(200, $status, print_r($data1, true));

        $body = $this->_getOnBehalfBody($event2->getId(), $guardianEmail, []);
        $body['contactDetails']['n_given'] = ' kid ';
        $body['contactDetails']['n_family'] = 'PHPUNIT';
        $body['contactDetails']['adr_one_locality'] = 'Bremen';
        [$status, $data2] = $this->_postRegistration($event2->getId(), $body);
        self::assertSame(200, $status, print_r($data2, true));

        $guardianContact = Addressbook_Controller_Contact::getInstance()->getContactByEmail($guardianEmail);
        $kid1 = $this->_assertDependantContact(
            $guardianContact->getId(),
            $this->_getRegisterContact($data1['id'], 'participant')
        );
        $kid2 = $this->_assertDependantContact(
            $guardianContact->getId(),
            $this->_getRegisterContact($data2['id'], 'participant')
        );
        self::assertSame($kid1->getId(), $kid2->getId(), 'dependant contact must be reused');
        self::assertCount(1, $this->_getDependantRelations($guardianContact->getId()));
        // the verified guardian manages the dependant: non-empty fields are taken over
        self::assertSame('Bremen', $kid2->adr_one_locality);

        // a sibling with another first name gets its own contact
        $body = $this->_getOnBehalfBody($event3->getId(), $guardianEmail, []);
        $body['contactDetails']['n_given'] = 'Sibling';
        [$status, $data3] = $this->_postRegistration($event3->getId(), $body);
        self::assertSame(200, $status, print_r($data3, true));

        $sibling = $this->_assertDependantContact(
            $guardianContact->getId(),
            $this->_getRegisterContact($data3['id'], 'participant')
        );
        self::assertNotSame($kid1->getId(), $sibling->getId());
        self::assertSame('Sibling', $sibling->n_given);
        self::assertCount(2, $this->_getDependantRelations($guardianContact->getId()));
    }

    /**
     * "Dependants": a registrant can't register themselves
     */
    public function testPublicApiPostRegistrationDependantsEventRefusesSelfRegistration()
    {
        $this->_commitTestTransaction();

        $event = $this->_createDependantsEvent();
        $email = $this->_getUniqueEmail('self');

        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getSelfRegistrationBody($event->getId(), $email)
        );

        self::assertSame(422, $status, print_r($data, true));
        self::assertSame($this->_translate(
            'For this event, participants can only be registered by another person (e.g. children by their parents).'
        ), $data['error']);
        $this->_assertNoRegistrations($event);
    }

    /**
     * "Dependants": a participant with an own email becomes a dependant of the registrant as well (without email
     * this was the case before already), once
     */
    public function testPublicApiPostRegistrationDependantsEventParticipantWithEmailBecomesDependant()
    {
        $event = $this->_createDependantsEvent();
        $guardianEmail = $this->_getUniqueEmail('guardian');
        $kidEmail = $this->_getUniqueEmail('kid');
        $body = $this->_getOnBehalfBody($event->getId(), $guardianEmail, []);
        $body['contactDetails']['email'] = $kidEmail;

        [$status, $data] = $this->_postRegistration($event->getId(), $body);
        self::assertSame(200, $status, print_r($data, true));

        $guardianContact = Addressbook_Controller_Contact::getInstance()->getContactByEmail($guardianEmail);
        $kid = $this->_assertDependantContact(
            $guardianContact->getId(),
            $this->_getRegisterContact($data['id'], 'participant')
        );
        self::assertSame($kidEmail, $kid->email);

        // registered again (another event): no second relation
        $event2 = $this->_createDependantsEvent();
        $body = $this->_getOnBehalfBody($event2->getId(), $guardianEmail, []);
        $body['contactDetails']['email'] = $kidEmail;
        [$status, $data] = $this->_postRegistration($event2->getId(), $body);
        self::assertSame(200, $status, print_r($data, true));
        self::assertCount(1, $this->_getDependantRelations($guardianContact->getId()));
    }

    /**
     * "Anyone": a participant with an own email stays an own contact, no dependant
     */
    public function testPublicApiPostRegistrationAnyoneEventParticipantWithEmailIsNoDependant()
    {
        $event = $this->_createEventWithForm();
        $guardianEmail = $this->_getUniqueEmail('guardian');
        $body = $this->_getOnBehalfBody($event->getId(), $guardianEmail, []);
        $body['contactDetails']['email'] = $this->_getUniqueEmail('kid');

        [$status, $data] = $this->_postRegistration($event->getId(), $body);
        self::assertSame(200, $status, print_r($data, true));

        $guardianContact = Addressbook_Controller_Contact::getInstance()->getContactByEmail($guardianEmail);
        self::assertCount(0, $this->_getDependantRelations($guardianContact->getId()));
    }

    protected function _createDependantsEvent(): EventManager_Model_Event
    {
        $event = $this->_createEventWithForm();
        $event->{EventManager_Model_Event::FLD_REGISTER_OTHERS} = EventManager_Config::REGISTER_OTHERS_DEPENDANTS;
        return EventManager_Controller_Event::getInstance()->update($event);
    }

    /**
     * dependants of different guardians with the same name must not be mixed up
     */
    public function testPublicApiPostRegistrationOnBehalfDependantIsPerGuardian()
    {
        $event = $this->_createEventWithForm();
        $guardianA = $this->_getUniqueEmail('guardian.a');
        $guardianB = $this->_getUniqueEmail('guardian.b');

        [$status, $dataA] = $this->_postRegistration(
            $event->getId(),
            $this->_getOnBehalfBody($event->getId(), $guardianA, [])
        );
        self::assertSame(200, $status, print_r($dataA, true));
        [$status, $dataB] = $this->_postRegistration(
            $event->getId(),
            $this->_getOnBehalfBody($event->getId(), $guardianB, [])
        );
        self::assertSame(200, $status, print_r($dataB, true));

        $cc = Addressbook_Controller_Contact::getInstance();
        $kidA = $this->_assertDependantContact(
            $cc->getContactByEmail($guardianA)->getId(),
            $this->_getRegisterContact($dataA['id'], 'participant')
        );
        $kidB = $this->_assertDependantContact(
            $cc->getContactByEmail($guardianB)->getId(),
            $this->_getRegisterContact($dataB['id'], 'participant')
        );
        self::assertNotSame($kidA->getId(), $kidB->getId());
    }

    /**
     * a mother registering her children: one registrant record per event for all her registrations of the event
     * (not one per registration) - with the data of her latest registration
     */
    public function testPublicApiPostRegistrationOnBehalfSharesRegistrantPerEvent()
    {
        $event = $this->_createEventWithForm();
        $otherEvent = $this->_createEventWithForm();
        $guardianEmail = $this->_getUniqueEmail('guardian');

        $registrationIds = [];
        foreach (['Kid1' => 'Hamburg', 'Kid2' => 'Berlin'] as $kid => $locality) {
            $body = $this->_getOnBehalfBody($event->getId(), $guardianEmail, []);
            $body['contactDetails']['n_given'] = $kid;
            $body['registrantDetails']['adr_one_locality'] = $locality;
            [$status, $data] = $this->_postRegistration($event->getId(), $body);
            self::assertSame(200, $status, print_r($data, true));
            $registrationIds[] = $data['id'];
        }
        [$status, $data] = $this->_postRegistration(
            $otherEvent->getId(),
            $this->_getOnBehalfBody($otherEvent->getId(), $guardianEmail, [])
        );
        self::assertSame(200, $status, print_r($data, true));
        $otherEventRegistrationId = $data['id'];

        $registrant = $this->_getRegisterContact($registrationIds[0], 'registrant');
        self::assertSame($registrant->getId(), $this->_getRegisterContact($registrationIds[1], 'registrant')->getId(),
            'the registrations of the event have their own registrant record each');
        self::assertSame('Berlin', $registrant->adr_one_locality, 'data of the latest registration expected');
        self::assertSame($event->getId(), $registrant->{EventManager_Model_Register_Contact::FLD_EVENT_ID});
        self::assertEmpty($registrant->{EventManager_Model_Register_Contact::FLD_REGISTRATION_ID});
        self::assertCount(1, EventManager_Controller_Register_Contact::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Register_Contact::class, [
                ['field' => 'email', 'operator' => 'equals', 'value' => $guardianEmail],
                ['field' => EventManager_Model_Register_Contact::FLD_EVENT_ID, 'operator' => 'equals',
                    'value' => $event->getId()],
            ])
        ));

        $otherRegistrant = $this->_getRegisterContact($otherEventRegistrationId, 'registrant');
        self::assertNotSame($registrant->getId(), $otherRegistrant->getId(), 'registrant record is per event');
        self::assertSame('Hamburg', $otherRegistrant->adr_one_locality);

        // the account page lists all registrations of the registrant, the form is prefilled with the registrant data
        // of the event
        [$owner, $registrations] = $this->_getAccountDetails($guardianEmail, $event->getId());
        self::assertSame($registrant->getId(), $owner['id'] ?? null);
        self::assertSame('Berlin', $owner['adr_one_locality']);
        $listed = array_column($registrations, 'id');
        sort($listed);
        $expected = [$registrationIds[0], $registrationIds[1], $otherEventRegistrationId];
        sort($expected);
        self::assertSame($expected, $listed);

        // an update of one registration updates the registrant of all registrations of the event
        $body = $this->_getOnBehalfBody($event->getId(), $guardianEmail, []);
        $body['contactDetails']['n_given'] = 'Kid1';
        $body['contactDetails']['registration_id'] = $registrationIds[0];
        $body['registrantDetails']['registration_id'] = $registrationIds[0];
        $body['registrantDetails']['adr_one_locality'] = 'Kiel';
        [$status, $data] = $this->_postRegistration($event->getId(), $body);
        self::assertSame(200, $status, print_r($data, true));
        $registrant = $this->_getRegisterContact($registrationIds[1], 'registrant');
        self::assertSame('Kiel', $registrant->adr_one_locality);
        self::assertSame('Hamburg', $this->_getRegisterContact($otherEventRegistrationId, 'registrant')
            ->adr_one_locality);
    }

    /**
     * now that dependants have an original_id, the duplicate check also applies to them
     */
    public function testPublicApiPostRegistrationOnBehalfSameDependantTwiceFails()
    {
        $this->_commitTestTransaction();

        $event = $this->_createEventWithForm();
        $guardianEmail = $this->_getUniqueEmail('guardian');
        $body = $this->_getOnBehalfBody($event->getId(), $guardianEmail, []);

        [$status, $data] = $this->_postRegistration($event->getId(), $body);
        self::assertSame(200, $status, print_r($data, true));

        [$status, $data] = $this->_postRegistration($event->getId(), $body);
        self::assertSame(422, $status, print_r($data, true));
        self::assertSame(
            $this->_translate('It is not possible to add the same participant multiple times'),
            $data['error']
        );

        $event = EventManager_Controller_Event::getInstance()->get($event->getId());
        self::assertCount(1, $event->{EventManager_Model_Event::FLD_REGISTRATIONS});
    }

    /**
     * without first and last name there is nothing to match - no contact is created
     */
    public function testPublicApiPostRegistrationOnBehalfWithoutNameCreatesNoDependant()
    {
        $event = $this->_createEventWithForm();
        $guardianEmail = $this->_getUniqueEmail('guardian');
        $body = $this->_getOnBehalfBody($event->getId(), $guardianEmail, []);
        $body['contactDetails']['n_given'] = '';
        $body['contactDetails']['n_family'] = '';

        [$status, $data] = $this->_postRegistration($event->getId(), $body);
        if ($status !== 200) {
            self::markTestSkipped('registration without participant name is rejected: ' . print_r($data, true));
        }

        $guardianContact = Addressbook_Controller_Contact::getInstance()->getContactByEmail($guardianEmail);
        self::assertCount(0, $this->_getDependantRelations($guardianContact->getId()));
        self::assertEmpty(
            $this->_getRegisterContact($data['id'], 'participant')->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID}
        );
    }

    public function testPublicApiPostRegistrationSelfRegistrationUsesTokenEmail()
    {
        $event = $this->_createEventWithForm();
        $email = $this->_getUniqueEmail('adult');

        [$status, $data] = $this->_postRegistration($event->getId(), $this->_getSelfRegistrationBody(
            $event->getId(),
            $email,
            ['email' => 'someone.else@example.org'] // must be overwritten by token email
        ));

        self::assertSame(200, $status, print_r($data, true));

        $registration = EventManager_Controller_Registration::getInstance()->get($data['id']);
        self::assertFalse((bool) $registration->{EventManager_Model_Registration::FLD_HAS_REGISTRANT});
        self::assertSame('1', $this->_getId(
            $registration->{EventManager_Model_Registration::FLD_COMMUNICATION_PREFERENCE}
        ));

        $participant = $this->_getRegisterContact($data['id'], 'participant');
        $registrant = $this->_getRegisterContact($data['id'], 'registrant');
        self::assertSame($email, strtolower(trim((string) $participant->email)));
        self::assertSame($email, strtolower(trim((string) $registrant->email)));

        // participant and registrant are linked to the same (new) addressbook contact
        $contact = Addressbook_Controller_Contact::getInstance()->getContactByEmail($email);
        self::assertNotNull($contact);
        self::assertNull(Addressbook_Controller_Contact::getInstance()->getContactByEmail('someone.else@example.org'));
        self::assertSame($contact->getId(), $participant->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID});
        self::assertSame($contact->getId(), $registrant->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID});
    }

    /**
     * an existing addressbook contact with the verified email is reused and its name gets updated
     */
    public function testPublicApiPostRegistrationSelfRegistrationUpdatesExistingAddressbookContact()
    {
        $event = $this->_createEventWithForm();
        $email = $this->_getUniqueEmail('existing');

        $existing = Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
            'n_given'  => 'Old',
            'n_family' => 'Name',
            'email'    => $email,
        ]));

        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getSelfRegistrationBody($event->getId(), $email)
        );
        self::assertSame(200, $status, print_r($data, true));

        $participant = $this->_getRegisterContact($data['id'], 'participant');
        self::assertSame($existing->getId(), $participant->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID});

        $updated = Addressbook_Controller_Contact::getInstance()->getContactByEmail($email);
        self::assertSame($existing->getId(), $updated->getId(), 'no second contact must be created');
        self::assertSame('Adult', $updated->n_given);
        self::assertSame('Phpunit', $updated->n_family);
        self::assertSame('Phpunit, Adult', $updated->n_fileas);
    }

    /**
     * the public request must not write contact fields outside the allowlist (note, type, url of a user, ...)
     * into the addressbook contact of the verified email address
     */
    public function testPublicApiPostRegistrationIgnoresNotAllowedContactFields()
    {
        $event = $this->_createEventWithForm();
        $email = $this->_getUniqueEmail('allowlist');

        $existing = Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
            'n_given'  => 'Adult',
            'n_family' => 'Phpunit',
            'email'    => $email,
            'note'     => 'internal note',
        ]));
        $this->_cleanupContactIds[] = $existing->getId();

        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getSelfRegistrationBody($event->getId(), $email, [
                'note'   => 'overwritten by the public',
                'type'   => Addressbook_Model_Contact::CONTACTTYPE_USER,
                'n_fn'   => 'Forged Name',
                'pubkey' => 'forged key',
            ])
        );
        self::assertSame(200, $status, print_r($data, true));

        $updated = Addressbook_Controller_Contact::getInstance()->get($existing->getId());
        self::assertSame('internal note', $updated->note);
        self::assertSame(Addressbook_Model_Contact::CONTACTTYPE_CONTACT, $updated->type);
        self::assertEmpty($updated->pubkey);
        self::assertSame('Adult Phpunit', $updated->n_fn);
        self::assertSame('Hamburg', $updated->adr_one_locality, 'allowed fields are taken over');

        $participant = $this->_getRegisterContact($data['id'], 'participant');
        self::assertEmpty($participant->note);
        self::assertSame('Adult Phpunit', $participant->n_fn);
    }

    /**
     * the public request writes only the fields the form of the event shows
     */
    public function testPublicApiPostRegistrationIgnoresContactFieldsNotConfiguredForTheEvent()
    {
        $event = $this->_createEventWithForm();
        $event->{EventManager_Model_Event::FLD_PARTICIPANT_CONTACT_FIELDS} = [
            'n_given'          => ['optional' => true, 'required' => true],
            'n_family'         => ['optional' => true, 'required' => true],
            'bday'             => ['optional' => true, 'required' => true],
            'email'            => ['optional' => true, 'required' => false],
            'adr_one_locality' => ['optional' => false, 'required' => false],
        ];
        $event = EventManager_Controller_Event::getInstance()->update($event);
        $email = $this->_getUniqueEmail('configured');

        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getSelfRegistrationBody($event->getId(), $email, ['tel_cell' => '+49 170 1234567'])
        );
        self::assertSame(200, $status, print_r($data, true));

        $participant = $this->_getRegisterContact($data['id'], 'participant');
        self::assertSame('Adult', $participant->n_given);
        self::assertSame($email, $participant->email);
        self::assertEmpty($participant->adr_one_locality, 'field is hidden in the form of the event');
        self::assertEmpty($participant->tel_cell, 'field is not configured for the event');

        $contact = Addressbook_Controller_Contact::getInstance()->get(
            $participant->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID}
        );
        $this->_cleanupContactIds[] = $contact->getId();
        self::assertSame('Adult', $contact->n_given);
        self::assertEmpty($contact->adr_one_locality);
        self::assertEmpty($contact->tel_cell);
    }

    /**
     * a user registers himself with the email address of his account (e.g. logged in to tine): the data of the form
     * goes into his contact, but not the email address and the names - they belong to the account
     */
    public function testPublicApiPostRegistrationSelfRegistrationKeepsAccountData()
    {
        $event = $this->_createEventWithForm();
        [$user, $contact] = $this->_getAccountAndContact();

        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getSelfRegistrationBody($event->getId(), strtolower($user->accountEmailAddress), [
                'n_given'          => 'Renamed',
                'n_family'         => 'By Registration',
                'adr_one_locality' => 'Lübeck',
            ])
        );
        self::assertSame(200, $status, print_r($data, true));

        $updated = $this->_assertAccountDataUnchanged($user, $contact);
        self::assertSame('Lübeck', $updated->adr_one_locality, 'the other fields are taken over');

        // the registration keeps what was entered
        $participant = $this->_getRegisterContact($data['id'], 'participant');
        self::assertSame('Renamed', $participant->n_given);
        self::assertSame($contact->getId(), $participant->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID});
    }

    /**
     * a user registers someone else with the email address of his account: the account data stays
     */
    public function testPublicApiPostRegistrationOnBehalfKeepsAccountDataOfRegistrant()
    {
        $event = $this->_createEventWithForm();
        [$user, $contact] = $this->_getAccountAndContact();

        $body = $this->_getOnBehalfBody($event->getId(), strtolower($user->accountEmailAddress), []);
        $body['registrantDetails']['adr_one_locality'] = 'Lübeck';
        [$status, $data] = $this->_postRegistration($event->getId(), $body);
        self::assertSame(200, $status, print_r($data, true));

        $updated = $this->_assertAccountDataUnchanged($user, $contact);
        self::assertSame('Lübeck', $updated->adr_one_locality);

        $registrant = $this->_getRegisterContact($data['id'], 'registrant');
        self::assertSame('Parent', $registrant->n_given);
        self::assertSame($contact->getId(), $registrant->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID});
    }

    /**
     * the verified email address is the private one (email_home) of a user: the registration must not try to make it
     * the email address of the account (failed with "Email address ... not in allowed domains")
     */
    public function testPublicApiPostRegistrationWithPrivateEmailOfAccount()
    {
        $event = $this->_createEventWithForm();
        [$user, $contact] = $this->_getAccountAndContact();
        $privateEmail = $this->_getUniqueEmail('private');
        $contact->email_home = $privateEmail;
        $contact = Addressbook_Controller_Contact::getInstance()->update($contact);

        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getSelfRegistrationBody($event->getId(), $privateEmail)
        );
        self::assertSame(200, $status, print_r($data, true));

        $updated = $this->_assertAccountDataUnchanged($user, $contact);
        self::assertSame($privateEmail, $updated->email_home);

        $participant = $this->_getRegisterContact($data['id'], 'participant');
        self::assertSame($privateEmail, $participant->email, 'the registration uses the verified email address');
        self::assertSame($contact->getId(), $participant->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID});
    }

    /**
     * a contact found by its private email address (email_home) keeps its (business) email address
     */
    public function testPublicApiPostRegistrationKeepsEmailOfContactFoundByEmailHome()
    {
        $event = $this->_createEventWithForm();
        $businessEmail = $this->_getUniqueEmail('business');
        $privateEmail = $this->_getUniqueEmail('private');
        $existing = Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
            'n_given'    => 'Adult',
            'n_family'   => 'Phpunit',
            'email'      => $businessEmail,
            'email_home' => $privateEmail,
        ]));

        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getSelfRegistrationBody($event->getId(), $privateEmail)
        );
        self::assertSame(200, $status, print_r($data, true));

        $updated = Addressbook_Controller_Contact::getInstance()->get($existing->getId());
        self::assertSame($businessEmail, $updated->email);
        self::assertSame($privateEmail, $updated->email_home);
        self::assertSame('Hamburg', $updated->adr_one_locality, 'the other fields are taken over');

        $participant = $this->_getRegisterContact($data['id'], 'participant');
        self::assertSame($privateEmail, $participant->email);
        self::assertSame($existing->getId(), $participant->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID});
    }

    /**
     * logged in: no double opt-in mail, the link has the token of the email address of the account - marked as such
     * for the hint in the form
     */
    public function testPublicApiPostDoubleOptInOfLoggedInUser()
    {
        $event = $this->_createEventWithForm();
        [$user] = $this->_getAccountAndContact();

        [$status, $data] = $this->_callPublicApi(
            '/EventManager/registration/doubleOptIn/' . $event->getId(),
            ['email' => 'someone.else@example.org'],
            fn() => EventManager_Controller_Registration::getInstance()->publicApiPostDoubleOptIn($event->getId())
        );
        self::assertSame(200, $status, print_r($data, true));
        self::assertMatchesRegularExpression(
            '#^/EventManager/view/event/' . $event->getId() . '/registration/[^/]+$#',
            (string) ($data[0] ?? ''),
            print_r($data, true)
        );

        $claims = JWT::decode(
            basename($data[0]),
            new Key(EventManager_Config::getInstance()->{EventManager_Config::JWT_SECRET}, 'HS256')
        );
        self::assertSame(strtolower($user->accountEmailAddress), $claims->email);
        self::assertTrue($claims->userAccount);
    }

    /**
     * @return array [the full user of the test user, his contact]
     */
    protected function _getAccountAndContact(): array
    {
        $user = Tinebase_User::getInstance()->getFullUserById(Tinebase_Core::getUser()->getId());
        if (empty($user->accountEmailAddress)) {
            self::markTestSkipped('the test user has no email address');
        }
        return [$user, Addressbook_Controller_Contact::getInstance()->getContactByUserId($user->getId(), true)];
    }

    protected function _assertAccountDataUnchanged(
        Tinebase_Model_FullUser $user,
        Addressbook_Model_Contact $contact
    ): Addressbook_Model_Contact {
        $updated = Addressbook_Controller_Contact::getInstance()->get($contact->getId());
        foreach (Addressbook_Model_Contact::getManageAccountFields() as $field) {
            // (string): the matrix id (custom field) is null or '' depending on how the contact was fetched
            self::assertSame(
                (string) $contact->{$field},
                (string) $updated->{$field},
                $field . ' of the contact changed'
            );
        }

        $updatedUser = Tinebase_User::getInstance()->getFullUserById($user->getId());
        $accountFields = [
            'accountEmailAddress', 'accountFirstName', 'accountLastName', 'accountFullName', 'accountDisplayName',
        ];
        foreach ($accountFields as $field) {
            self::assertSame($user->{$field}, $updatedUser->{$field}, $field . ' of the account changed');
        }
        return $updated;
    }

    public function testEventSaveKeepsAllowedContactFieldsOnly()
    {
        $event = $this->_createEventWithForm();
        $event->{EventManager_Model_Event::FLD_PARTICIPANT_CONTACT_FIELDS} = [
            'n_given' => ['optional' => true, 'required' => true],
            'note'    => ['optional' => true, 'required' => false],
        ];
        $event->{EventManager_Model_Event::FLD_REGISTRANT_CONTACT_FIELDS} = [
            'email'      => ['optional' => true, 'required' => true],
            'account_id' => ['optional' => true, 'required' => false],
        ];
        $event = EventManager_Controller_Event::getInstance()->update($event);

        self::assertSame(['n_given'], array_keys($event->{EventManager_Model_Event::FLD_PARTICIPANT_CONTACT_FIELDS}));
        self::assertSame(['email'], array_keys($event->{EventManager_Model_Event::FLD_REGISTRANT_CONTACT_FIELDS}));
    }

    /************ publicApiGetAccountDetails *************/

    /**
     * the form is prefilled with the data of the previous registration, never with the addressbook data
     */
    public function testPublicApiGetAccountDetailsPrefillsFromRegistrationNotAddressbook()
    {
        $event = $this->_createEventWithForm();
        $email = $this->_getUniqueEmail('prefill');

        [$status, $data] = $this->_postRegistration($event->getId(), $this->_getSelfRegistrationBody(
            $event->getId(),
            $email
        ));
        self::assertSame(200, $status, print_r($data, true));

        // the addressbook contact changes afterwards (e.g. corrected by the office)
        $contact = Addressbook_Controller_Contact::getInstance()->getContactByEmail($email);
        $contact->adr_one_locality = 'Addressbook City';
        Addressbook_Controller_Contact::getInstance()->update($contact);

        [$owner] = $this->_getAccountDetails($email, $event->getId());
        self::assertSame('Hamburg', $owner['adr_one_locality']);
        self::assertSame($this->_getRegisterContact($data['id'], 'participant')->getId(), $owner['id']);
    }

    /**
     * a registration of the event of the form comes first, otherwise the newest registration of another event
     */
    public function testPublicApiGetAccountDetailsPrefersRegistrationOfTheEvent()
    {
        $eventA = $this->_createEventWithForm();
        $eventB = $this->_createEventWithForm();
        $eventC = $this->_createEventWithForm();
        $email = $this->_getUniqueEmail('prefill');

        [$status, $dataA] = $this->_postRegistration($eventA->getId(), $this->_getSelfRegistrationBody(
            $eventA->getId(),
            $email,
            ['adr_one_locality' => 'City A']
        ));
        self::assertSame(200, $status, print_r($dataA, true));
        [$status, $dataB] = $this->_postRegistration($eventB->getId(), $this->_getSelfRegistrationBody(
            $eventB->getId(),
            $email,
            ['adr_one_locality' => 'City B']
        ));
        self::assertSame(200, $status, print_r($dataB, true));
        // registration B is the newer one (both may be created in the same second)
        $this->_setRegistrationTime($dataA['id'], Tinebase_DateTime::now()->subHour(2));
        $this->_setRegistrationTime($dataB['id'], Tinebase_DateTime::now()->subHour(1));

        [$owner] = $this->_getAccountDetails($email, $eventA->getId());
        self::assertSame('City A', $owner['adr_one_locality'], 'the registration of the event comes first');

        [$owner] = $this->_getAccountDetails($email, $eventB->getId());
        self::assertSame('City B', $owner['adr_one_locality']);

        [$owner] = $this->_getAccountDetails($email, $eventC->getId());
        self::assertSame('City B', $owner['adr_one_locality'], 'no registration for the event: the newest one');

        [$owner, $registrations] = $this->_getAccountDetails($email, null);
        self::assertSame('City B', $owner['adr_one_locality']);
        self::assertSame([$dataB['id'], $dataA['id']], array_column($registrations, 'id'), 'newest first');
    }

    /**
     * the guardian data of a registration awaiting the parent consent (entered by the minor: the email only) is not
     * used to prefill the form of the guardian - it would hide the data of a previous registration of the guardian
     */
    public function testPublicApiGetAccountDetailsIgnoresPendingParentConsent()
    {
        $eventA = $this->_createEventWithForm();
        $eventB = $this->_createEventWithForm();
        $parentEmail = $this->_getUniqueEmail('parent');

        // guardian without previous registration: nothing to prefill
        $this->_createPendingParentConsent($eventA->getId(), $parentEmail, $this->_getMinorContactDetails());
        [$owner] = $this->_getAccountDetails($parentEmail, $eventA->getId());
        self::assertNull($owner, print_r($owner, true));

        // guardian with a previous registration of another event: its data, not the pending registration of the event
        [$status, $data] = $this->_postRegistration($eventB->getId(), $this->_getSelfRegistrationBody(
            $eventB->getId(),
            $parentEmail,
            ['adr_one_locality' => 'Guardian City']
        ));
        self::assertSame(200, $status, print_r($data, true));
        [$owner] = $this->_getAccountDetails($parentEmail, $eventA->getId());
        self::assertSame('Guardian City', $owner['adr_one_locality'] ?? null, print_r($owner, true));
        // self-registration: participant and registrant data are the same (either may be used for another event)
        self::assertContains($owner['id'] ?? null, [
            $this->_getRegisterContact($data['id'], 'participant')->getId(),
            $this->_getRegisterContact($data['id'], 'registrant')->getId(),
        ], print_r($owner, true));
    }

    /**
     * a known addressbook contact without previous registrations: nothing to prefill, the id only identifies the
     * account
     */
    /**
     * the website keeps the account token out of its address: the page /EventManager/view/account loads
     * /EventManager/account without token - an empty account, not a login of the server
     */
    public function testPublicApiGetAccountDetailsWithoutToken()
    {
        /** @var \Laminas\Diactoros\Response $response */
        $response = EventManager_Controller_Event::getInstance()->publicApiGetAccountDetails();
        $response->getBody()->rewind();

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([], json_decode($response->getBody()->getContents(), true));
    }

    public function testPublicApiGetAccountDetailsWithoutRegistrationHasNoAddressbookData()
    {
        $email = $this->_getUniqueEmail('known');
        $contact = Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
            'n_given'          => 'Known',
            'n_family'         => 'Contact',
            'adr_one_locality' => 'Addressbook City',
            'email'            => $email,
        ]));
        $this->_cleanupContactIds[] = $contact->getId();

        [$owner, $registrations] = $this->_getAccountDetails($email, null);
        self::assertSame(['id' => $contact->getId(), 'email' => $email], $owner);
        self::assertSame([], $registrations);
    }

    public function testPublicApiPostRegistrationUpdateExistingRegistration()
    {
        $event = $this->_createEventWithForm();
        $guardianEmail = $this->_getUniqueEmail('guardian');

        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getOnBehalfBody($event->getId(), $guardianEmail, [$this->_breakfastAnswer()])
        );
        self::assertSame(200, $status, print_r($data, true));
        $registrationId = $data['id'];
        $this->_assertBookedPlaces(1);

        // second post with the registration id -> update without the choice (place released), new locality
        $body = $this->_getOnBehalfBody($event->getId(), $guardianEmail, []);
        $body['contactDetails']['registration_id'] = $registrationId;
        $body['contactDetails']['adr_one_locality'] = 'Bremen';
        $body['registrantDetails']['registration_id'] = $registrationId;
        $body['isAlreadyRegistered'] = true;

        [$status, $data] = $this->_postRegistration($event->getId(), $body);
        self::assertSame(200, $status, print_r($data, true));
        self::assertSame($registrationId, $data['id']);

        $participant = $this->_getRegisterContact($registrationId, 'participant');
        self::assertSame('Bremen', $participant->adr_one_locality);
        $this->_assertBookedPlaces(0);

        $event = EventManager_Controller_Event::getInstance()->get($event->getId());
        self::assertCount(1, $event->{EventManager_Model_Event::FLD_REGISTRATIONS});
    }

    public function testPublicApiPostRegistrationUpdateWithForeignTokenIsDenied()
    {
        $this->_commitTestTransaction();

        $event = $this->_createEventWithForm();
        $guardianEmail = $this->_getUniqueEmail('guardian');

        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getOnBehalfBody($event->getId(), $guardianEmail, [])
        );
        self::assertSame(200, $status, print_r($data, true));
        $registrationId = $data['id'];

        $attackerEmail = $this->_getUniqueEmail('attacker');
        $body = $this->_getOnBehalfBody($event->getId(), $attackerEmail, []);
        $body['contactDetails']['registration_id'] = $registrationId;
        $body['contactDetails']['n_given'] = 'Hijacked';

        [$status] = $this->_postRegistration($event->getId(), $body);
        self::assertSame(403, $status);
        self::assertSame('Kid', $this->_getRegisterContact($registrationId, 'participant')->n_given);
        self::assertNull(Addressbook_Controller_Contact::getInstance()->getContactByEmail($attackerEmail));
    }

    public function testPublicApiPostRegistrationDuplicateSelfRegistrationFails()
    {
        $this->_commitTestTransaction();

        $event = $this->_createEventWithForm();
        $email = $this->_getUniqueEmail('adult');
        $body = $this->_getSelfRegistrationBody($event->getId(), $email);

        [$status, $data] = $this->_postRegistration($event->getId(), $body);
        self::assertSame(200, $status, print_r($data, true));

        [$status, $data] = $this->_postRegistration($event->getId(), $body);
        self::assertSame(422, $status, print_r($data, true));
        self::assertSame(
            $this->_translate('It is not possible to add the same participant multiple times'),
            $data['error']
        );

        $event = EventManager_Controller_Event::getInstance()->get($event->getId());
        self::assertCount(1, $event->{EventManager_Model_Event::FLD_REGISTRATIONS});
    }

    public function testPublicApiPostRegistrationMinorOnBehalfWithoutGuardianFails()
    {
        $this->_commitTestTransaction();

        $event = $this->_createEventWithForm();
        $guardianEmail = $this->_getUniqueEmail('guardian');
        $body = $this->_getOnBehalfBody($event->getId(), $guardianEmail, []);
        $body['isLegalGuardian'] = false;

        [$status, $data] = $this->_postRegistration($event->getId(), $body);

        self::assertSame(422, $status, print_r($data, true));
        self::assertSame($this->_translate('Minors must be registered by a legal guardian!'), $data['error']);
        $this->_assertNoRegistrations($event);
        self::assertNull(Addressbook_Controller_Contact::getInstance()->getContactByEmail($guardianEmail));
    }

    public function testPublicApiPostRegistrationMinorSelfRegistrationWithoutConsentFails()
    {
        $this->_commitTestTransaction();

        $event = $this->_createEventWithForm();
        $email = $this->_getUniqueEmail('kid');

        [$status, $data] = $this->_postRegistration($event->getId(), [
            'token'          => $this->_getAccountToken($email),
            'contactDetails' => [
                'n_given'  => 'Kid',
                'n_family' => 'Phpunit',
                'bday'     => $this->_getBday(10),
                'email'    => $email,
            ],
            'answers'           => [],
            'registrantDetails' => [],
            'isOnBehalf'        => false,
            'isLegalGuardian'   => false,
        ]);

        self::assertSame(422, $status, print_r($data, true));
        self::assertSame(sprintf(
            $this->_translate('Parent or guardian consent is required for participants under %d.'),
            (int) EventManager_Config::getInstance()->get(EventManager_Config::GUARDIAN_REQUIRED_AGE)
        ), $data['error']);
        $this->_assertNoRegistrations($event);
        self::assertNull(Addressbook_Controller_Contact::getInstance()->getContactByEmail($email));
    }

    public function testPublicApiPostRegistrationWithoutValidTokenIsDenied()
    {
        // fails in _getEmailFromToken() before the registration transaction is started
        $event = $this->_createEventWithForm();

        foreach (['', 'not-a-jwt', JWT::encode(['email' => 'x@example.org'], 'wrong-secret-0123456789abcdef', 'HS256')] as $token) {
            $body = $this->_getOnBehalfBody($event->getId(), 'x@example.org', []);
            $body['token'] = $token;
            [$status] = $this->_postRegistration($event->getId(), $body);
            self::assertSame(403, $status, 'token: ' . $token);
        }
        $this->_assertNoRegistrations($event);
    }

    public function testPublicApiPostRegistrationWithExpiredTokenIsDenied()
    {
        $event = $this->_createEventWithForm();
        $email = $this->_getUniqueEmail('expired');

        $body = $this->_getOnBehalfBody($event->getId(), $email, []);
        $body['token'] = JWT::encode(
            ['email' => $email, 'exp' => time() - 10],
            EventManager_Config::getInstance()->{EventManager_Config::JWT_SECRET},
            'HS256'
        );
        [$status] = $this->_postRegistration($event->getId(), $body);

        self::assertSame(403, $status);
        $this->_assertNoRegistrations($event);
    }

    public function testPublicTokenLifetimeFromConfig()
    {
        $event = $this->_createEventWithForm();
        $config = EventManager_Config::getInstance();
        $oldTtl = $config->{EventManager_Config::JWT_TTL};
        $restore = $this->_addCleanup(fn() => $config->setInMemory(EventManager_Config::JWT_TTL, $oldTtl));
        $config->setInMemory(EventManager_Config::JWT_TTL, 120);

        [$token] = $this->_createPendingParentConsent(
            $event->getId(),
            $this->_getUniqueEmail('parent'),
            $this->_getMinorContactDetails()
        );
        $response = EventManager_Controller_Registration::getInstance()->publicApiGetParentConsentConfirm($token);

        // the redirect contains the account token of the guardian
        self::assertSame(302, $response->getStatusCode());
        self::assertMatchesRegularExpression('#/registration/([^/?]+)\?#', $response->getHeaderLine('Location'));
        preg_match('#/registration/([^/?]+)\?#', $response->getHeaderLine('Location'), $matches);
        $decoded = JWT::decode(
            $matches[1],
            new \Firebase\JWT\Key($config->{EventManager_Config::JWT_SECRET}, 'HS256')
        );
        self::assertGreaterThan(time() + 100, $decoded->exp);
        self::assertLessThanOrEqual(time() + 120, $decoded->exp);
        $restore();
    }

    /************ parent consent *************/

    public function testPublicApiPostParentConsentRequest()
    {
        $event = $this->_createEventWithForm();
        $parentEmail = $this->_getUniqueEmail('parent');

        [$status, $data] = $this->_callPublicApi(
            '/EventManager/registration/parentConsent/' . $event->getId(),
            [
                'eventId'        => $event->getId(),
                'token'          => $this->_getAccountToken($this->_getUniqueEmail('minor')),
                'parentEmail'    => $parentEmail,
                'contactDetails' => $this->_getMinorContactDetails(),
                'answers'        => [$this->_breakfastAnswer()],
            ],
            fn() => EventManager_Controller_Registration::getInstance()
                ->publicApiPostParentConsentRequest($event->getId())
        );

        self::assertSame(200, $status, print_r($data, true));
        self::assertTrue($data['success'] ?? false);

        // registration awaiting the consent: no place of the event taken, nothing in the addressbook yet - the place
        // of the chosen choice is kept for the minor
        $pending = $this->_getPendingRegistrations($event->getId());
        self::assertCount(1, $pending);
        $registrationId = $pending->getFirstRecord()->getId();
        self::assertSame('Kid', $this->_getRegisterContact($registrationId, 'participant')->n_given);
        self::assertSame($parentEmail, strtolower((string) $this->_getRegisterContact($registrationId, 'registrant')->email));
        $this->_assertBookedPlaces(1);
        self::assertNotNull($this->_findAnswer($registrationId, 'extras'));
        self::assertSame(0, (int) EventManager_Controller_Event::getInstance()->get($event->getId())
            ->{EventManager_Model_Event::FLD_BOOKED_PLACES});
        self::assertNull(Addressbook_Controller_Contact::getInstance()->getContactByEmail($parentEmail));
    }

    public function testPublicApiPostParentConsentRequestRejectsInvalidInput()
    {
        $event = $this->_createEventWithForm();
        $call = fn() => EventManager_Controller_Registration::getInstance()
            ->publicApiPostParentConsentRequest($event->getId());
        $uri = '/EventManager/registration/parentConsent/' . $event->getId();

        $token = $this->_getAccountToken($this->_getUniqueEmail('minor'));

        // invalid parent email
        [$status] = $this->_callPublicApi($uri, [
            'token'          => $token,
            'parentEmail'    => 'no-email',
            'contactDetails' => $this->_getMinorContactDetails(),
        ], $call);
        self::assertSame(400, $status);

        // adult participant -> no consent needed
        $adult = $this->_getMinorContactDetails();
        $adult['bday'] = $this->_getBday(30);
        [$status] = $this->_callPublicApi($uri, [
            'token'          => $token,
            'parentEmail'    => $this->_getUniqueEmail('parent'),
            'contactDetails' => $adult,
        ], $call);
        self::assertSame(400, $status);

        // without a verified email address (account token)
        foreach (['', 'not-a-jwt'] as $invalidToken) {
            [$status] = $this->_callPublicApi($uri, [
                'token'          => $invalidToken,
                'parentEmail'    => $this->_getUniqueEmail('parent'),
                'contactDetails' => $this->_getMinorContactDetails(),
            ], $call);
            self::assertSame(403, $status, 'token: ' . $invalidToken);
        }
    }

    public function testPublicApiPostParentConsentConfirm()
    {
        $event = $this->_createEventWithForm();
        $parentEmail = $this->_getUniqueEmail('parent');
        $answers = [
            $this->_breakfastAnswer(),
            $this->_answer('arrival', [Forms_Model_Answer::FLD_VALUE_TEXT => 'Hamburg']),
        ];
        [$token, $pendingRegistrationId] = $this->_createPendingParentConsent(
            $event->getId(),
            $parentEmail,
            $this->_getMinorContactDetails(),
            $answers
        );
        // the place is kept for the minor
        $this->_assertBookedPlaces(1);

        // body as sent by the frontend in the guardian consent flow
        $answers[1][Forms_Model_Answer::FLD_VALUE_TEXT] = 'Bremen';
        [$status, $data] = $this->_postParentConsentConfirm($token, [
            'token'          => $this->_getAccountToken($parentEmail),
            'eventId'        => $event->getId(),
            'contactDetails' => $this->_getMinorContactDetails() + ['registration_id' => ''],
            'registrantDetails' => [
                'n_given'          => 'Parent',
                'n_family'         => 'Phpunit',
                'email'            => 'manipulated@example.org', // must be replaced by the token's parent email
                'adr_one_locality' => 'Hamburg',
            ],
            'answers'                 => $answers,
            'isAlreadyRegistered'     => false,
            'isOnBehalf'              => true,
            'isLegalGuardian'         => true,
            'communicationPreference' => '2',
        ]);

        self::assertSame(200, $status, print_r($data, true));
        self::assertNotEmpty($data['id'] ?? null);

        $registration = EventManager_Controller_Registration::getInstance()->get($data['id']);
        self::assertTrue((bool) $registration->{EventManager_Model_Registration::FLD_HAS_REGISTRANT});
        self::assertTrue((bool) $registration->{EventManager_Model_Registration::FLD_REGISTRANT_IS_LEGAL_GUARDIAN});
        self::assertCount(2, $this->_getFormResponse($data['id'])->{Forms_Model_FormResponse::FLD_ANSWERS});
        self::assertSame('Bremen', $this->_findAnswer($data['id'], 'arrival')->{Forms_Model_Answer::FLD_VALUE_TEXT});

        $registrant = $this->_getRegisterContact($data['id'], 'registrant');
        self::assertSame($parentEmail, strtolower(trim((string) $registrant->email)));
        self::assertSame('Kid', $this->_getRegisterContact($data['id'], 'participant')->n_given);
        // the place of the choice is booked once
        $this->_assertBookedPlaces(1);

        // guardian is linked to an addressbook contact with the verified email, the manipulated one is ignored
        $parentContact = Addressbook_Controller_Contact::getInstance()->getContactByEmail($parentEmail);
        self::assertNotNull($parentContact);
        self::assertSame($parentContact->getId(), $registrant->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID});
        self::assertNull(Addressbook_Controller_Contact::getInstance()->getContactByEmail('manipulated@example.org'));

        // the registration awaiting the consent is completed (not a second one) and takes its place now
        self::assertSame($pendingRegistrationId, $data['id']);
        self::assertSame('1', (string) $registration->{EventManager_Model_Registration::FLD_STATUS});
        self::assertCount(0, $this->_getPendingRegistrations($event->getId()));

        // consent is given -> link can't be used twice (fails before the registration transaction)
        [$status, $data] = $this->_postParentConsentConfirm($token, [
            'contactDetails'  => $this->_getMinorContactDetails(),
            'answers'         => [],
            'isLegalGuardian' => true,
        ]);
        self::assertSame(422, $status);
        self::assertSame($this->_translate('This confirmation link is invalid or has expired.'), $data['error']);
    }

    /**
     * the guardian is the registrant of another registration of the event already: the registration awaiting the
     * consent (registrant without contact so far) gets the registrant record of the event on confirmation
     */
    public function testPublicApiPostParentConsentConfirmTakesRegistrantOfTheEvent()
    {
        $event = $this->_createEventWithForm();
        $parentEmail = $this->_getUniqueEmail('parent');

        $body = $this->_getOnBehalfBody($event->getId(), $parentEmail, []);
        $body['contactDetails']['n_given'] = 'Elder';
        [$status, $data] = $this->_postRegistration($event->getId(), $body);
        self::assertSame(200, $status, print_r($data, true));
        $registrant = $this->_getRegisterContact($data['id'], 'registrant');

        [$token, $pendingRegistrationId] = $this->_createPendingParentConsent(
            $event->getId(),
            $parentEmail,
            $this->_getMinorContactDetails()
        );
        $pendingRegistrant = $this->_getRegisterContact($pendingRegistrationId, 'registrant');
        self::assertNotSame($registrant->getId(), $pendingRegistrant->getId());

        [$status, $data] = $this->_postParentConsentConfirm($token, [
            'token'          => $this->_getAccountToken($parentEmail),
            'eventId'        => $event->getId(),
            'contactDetails' => $this->_getMinorContactDetails() + ['registration_id' => ''],
            'registrantDetails' => [
                'n_given'          => 'Parent',
                'n_family'         => 'Phpunit',
                'adr_one_locality' => 'Bremen',
            ],
            'replies'                 => [],
            'isAlreadyRegistered'     => false,
            'isOnBehalf'              => true,
            'isLegalGuardian'         => true,
            'communicationPreference' => '2',
        ]);
        self::assertSame(200, $status, print_r($data, true));
        self::assertSame($pendingRegistrationId, $data['id']);

        $confirmedRegistrant = $this->_getRegisterContact($pendingRegistrationId, 'registrant');
        self::assertSame($registrant->getId(), $confirmedRegistrant->getId());
        self::assertSame('Bremen', $confirmedRegistrant->adr_one_locality, 'data of the confirmation expected');
        try {
            EventManager_Controller_Register_Contact::getInstance()->get($pendingRegistrant->getId());
            self::fail('the registrant record of the pending registration should be deleted');
        } catch (Tinebase_Exception_NotFound) {
        }
    }

    public function testPublicApiGetParentConsentData()
    {
        $event = $this->_createEventWithForm();
        $parentEmail = $this->_getUniqueEmail('parent');
        $contactDetails = $this->_getMinorContactDetails();
        [$token, $registrationId] = $this->_createPendingParentConsent(
            $event->getId(),
            $parentEmail,
            $contactDetails,
            [$this->_breakfastAnswer(), $this->_answer('arrival', [Forms_Model_Answer::FLD_VALUE_TEXT => 'Hamburg'])]
        );

        // the form of the guardian is prefilled with the data of the request
        $response = EventManager_Controller_Registration::getInstance()->publicApiGetParentConsentData($token);
        self::assertSame(200, $response->getStatusCode());
        $response->getBody()->rewind();
        $data = json_decode($response->getBody()->getContents(), true);

        self::assertSame($registrationId, $data['registrationId']);
        self::assertSame($parentEmail, $data['parentEmail']);
        self::assertSame($contactDetails['n_given'], $data['contactDetails']['n_given']);
        self::assertSame($contactDetails['n_family'], $data['contactDetails']['n_family']);
        self::assertStringStartsWith(substr($contactDetails['bday'], 0, 10), (string) $data['contactDetails']['bday']);
        self::assertArrayNotHasKey('registration_id', $data['contactDetails']);
        self::assertArrayNotHasKey('replies', $data);
        $answers = array_column($data['answers'] ?? [], null, Forms_Model_Answer::FLD_ITEM_ID);
        self::assertEqualsCanonicalizing(
            [$this->_formIds['extras'], $this->_formIds['arrival']],
            array_keys($answers),
            print_r($data['answers'] ?? null, true)
        );
        self::assertSame(
            [$this->_formIds['breakfast']],
            $answers[$this->_formIds['extras']][Forms_Model_Answer::FLD_VALUE_CHOICES]
        );
        self::assertSame('Hamburg', $answers[$this->_formIds['arrival']][Forms_Model_Answer::FLD_VALUE_TEXT]);
    }

    /**
     * a registration awaiting the parent consent keeps the places of its choices - cancelling or deleting it releases
     * them
     */
    public function testPendingParentConsentCancelledOrDeletedReleasesPlaces()
    {
        $event = $this->_createEventWithForm();
        $controller = EventManager_Controller_Registration::getInstance();

        // cancelled by the organizer
        [, $registrationId] = $this->_createPendingParentConsent(
            $event->getId(),
            $this->_getUniqueEmail('parent'),
            $this->_getMinorContactDetails(),
            [$this->_breakfastAnswer()]
        );
        $this->_assertBookedPlaces(1);
        $registration = $controller->get($registrationId);
        $registration->{EventManager_Model_Registration::FLD_STATUS} = '3';
        $controller->update($registration);
        $this->_assertBookedPlaces(0);
        self::assertNull($this->_getFormResponse($registrationId));

        // deleted (e.g. by the cleanup of expired consents)
        [, $registrationId] = $this->_createPendingParentConsent(
            $event->getId(),
            $this->_getUniqueEmail('parent'),
            $this->_getMinorContactDetails(),
            [$this->_breakfastAnswer()]
        );
        $this->_assertBookedPlaces(1);
        $controller->delete([$registrationId]);
        $this->_assertBookedPlaces(0);
        // no place of the event was taken
        self::assertSame(0, (int) EventManager_Controller_Event::getInstance()->get($event->getId())
            ->{EventManager_Model_Event::FLD_BOOKED_PLACES});
    }

    public function testExpiredParentConsentLinkOffersNewLink()
    {
        $event = $this->_createEventWithForm();
        $parentEmail = $this->_getUniqueEmail('parent');
        [, $registrationId] = $this->_createPendingParentConsent(
            $event->getId(),
            $parentEmail,
            $this->_getMinorContactDetails()
        );
        $expiredToken = JWT::encode([
            'eventId'        => $event->getId(),
            'parentEmail'    => $parentEmail,
            'registrationId' => $registrationId,
            'exp'            => time() - 60,
        ], EventManager_Config::getInstance()->{EventManager_Config::JWT_SECRET}, 'HS256');
        $controller = EventManager_Controller_Registration::getInstance();

        // the link page offers a new link
        $response = $controller->publicApiGetParentConsentConfirm($expiredToken);
        self::assertSame(400, $response->getStatusCode());
        $response->getBody()->rewind();
        $html = $response->getBody()->getContents();
        self::assertStringContainsString('/EventManager/registration/parentConsent/resend/', $html);

        // ... which is sent
        $response = $controller->publicApiPostParentConsentResend($expiredToken);
        self::assertSame(200, $response->getStatusCode());

        // not for a forged token
        $forged = JWT::encode([
            'eventId' => $event->getId(), 'parentEmail' => 'attacker@example.org',
            'registrationId' => $registrationId, 'exp' => time() - 60,
        ], 'wrong-secret-0123456789abcdef', 'HS256');
        self::assertSame(400, $controller->publicApiPostParentConsentResend($forged)->getStatusCode());

        // not once the registration doesn't await the consent anymore
        $registration = $controller->get($registrationId);
        $registration->{EventManager_Model_Registration::FLD_STATUS} = '3';
        $controller->update($registration);
        self::assertSame(400, $controller->publicApiPostParentConsentResend($expiredToken)->getStatusCode());
        $response = $controller->publicApiGetParentConsentConfirm($expiredToken);
        $response->getBody()->rewind();
        self::assertStringNotContainsString('/resend/', $response->getBody()->getContents());
    }

    public function testDeleteExpiredParentConsents()
    {
        $event = $this->_createEventWithForm();
        [, $expiredId] = $this->_createPendingParentConsent(
            $event->getId(),
            $this->_getUniqueEmail('parent'),
            $this->_getMinorContactDetails()
        );
        $days = (int) EventManager_Config::getInstance()->{EventManager_Config::PARENT_CONSENT_EXPIRY_DAYS};
        $db = Tinebase_Core::getDb();
        $db->update(
            SQL_TABLE_PREFIX . EventManager_Model_Registration::TABLE_NAME,
            ['creation_time' => Tinebase_DateTime::now()->subDay($days + 1)->toString()],
            $db->quoteInto('id = ?', $expiredId)
        );
        [, $freshId] = $this->_createPendingParentConsent(
            $event->getId(),
            $this->_getUniqueEmail('parent'),
            $this->_getMinorContactDetails()
        );

        self::assertTrue(EventManager_Controller_Registration::getInstance()->deleteExpiredParentConsents());

        self::assertSame([$freshId], $this->_getPendingRegistrations($event->getId())->getArrayOfIds());
    }

    public function testPublicApiPostParentConsentConfirmWithoutGuardianFlagFails()
    {
        $this->_commitTestTransaction();

        $event = $this->_createEventWithForm();
        $parentEmail = $this->_getUniqueEmail('parent');
        [$token, $pendingRegistrationId] = $this->_createPendingParentConsent(
            $event->getId(),
            $parentEmail,
            $this->_getMinorContactDetails()
        );

        [$status, $data] = $this->_postParentConsentConfirm($token, [
            'contactDetails'    => $this->_getMinorContactDetails(),
            'registrantDetails' => ['n_given' => 'Parent', 'n_family' => 'Phpunit'],
            'answers'           => [],
            'isLegalGuardian'   => false,
        ]);

        self::assertSame(422, $status, print_r($data, true));
        self::assertSame($this->_translate('Minors must be registered by a legal guardian!'), $data['error']);
        self::assertNull(Addressbook_Controller_Contact::getInstance()->getContactByEmail($parentEmail));
        // consent still pending, guardian can retry
        self::assertSame(
            [$pendingRegistrationId],
            $this->_getPendingRegistrations($event->getId())->getArrayOfIds()
        );
    }

    /**
     * the minor asked for the consent, but the guardian registers the minor with an own registration link: that
     * completes the registration awaiting the consent - the minor isn't registered twice (the participant of the
     * registration awaiting the consent has no contact yet, the duplicate check didn't find it)
     */
    public function testGuardianRegistrationCompletesPendingParentConsent()
    {
        $event = $this->_createEventWithForm();
        $parentEmail = $this->_getUniqueEmail('parent');
        [$token, $pendingRegistrationId] = $this->_createPendingParentConsent(
            $event->getId(),
            $parentEmail,
            $this->_getMinorContactDetails()
        );

        $body = $this->_getOnBehalfBody(
            $event->getId(),
            $parentEmail,
            [$this->_breakfastAnswer(), $this->_arrivalAnswer('by the guardian')]
        );
        // the same participant: the names don't depend on case and whitespace, the other fields may differ
        $body['contactDetails']['n_given'] = 'kid';
        $body['contactDetails']['n_family'] = ' PHPUNIT ';
        $body['contactDetails']['adr_one_street'] = 'Teststrasse 1';
        [$status, $data] = $this->_postRegistration($event->getId(), $body);

        self::assertSame(200, $status, print_r($data, true));
        self::assertSame($pendingRegistrationId, $data['id']);
        self::assertSame([$pendingRegistrationId], $this->_getRegistrationIdsOfEvent($event->getId()));
        $registration = EventManager_Controller_Registration::getInstance()->get($pendingRegistrationId);
        self::assertSame('1', (string) $registration->{EventManager_Model_Registration::FLD_STATUS});
        self::assertTrue((bool) $registration->{EventManager_Model_Registration::FLD_REGISTRANT_IS_LEGAL_GUARDIAN});
        self::assertSame('by the guardian', $this->_getArrivalText($registration->getId()));
        self::assertSame(1, $this->_getBookedPlaces());

        // the registrant is the guardian with the data of the form (not only the email address entered by the minor)
        $registrant = $this->_getRegisterContact($pendingRegistrationId, 'registrant');
        self::assertSame('Parent', $registrant->n_given);
        self::assertSame($parentEmail, strtolower(trim((string) $registrant->email)));
        self::assertNotEmpty($registrant->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID});
        self::assertNotEmpty($this->_getRegisterContact($pendingRegistrationId, 'participant')
            ->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID});

        // the consent link is used up
        [$status, $data] = $this->_postParentConsentConfirm($token, $this->_getOnBehalfBody(
            $event->getId(),
            $parentEmail,
            []
        ));
        self::assertSame(422, $status, print_r($data, true));
        self::assertSame($this->_translate('This confirmation link is invalid or has expired.'), $data['error']);
    }

    /**
     * the guardian registration doesn't complete the registration awaiting the consent of another participant (other
     * name or birthday) or of another guardian
     */
    public function testGuardianRegistrationKeepsPendingParentConsentOfOthers()
    {
        $event = $this->_createEventWithForm();
        $parentEmail = $this->_getUniqueEmail('parent');
        [, $otherBdayId] = $this->_createPendingParentConsent(
            $event->getId(),
            $parentEmail,
            ['bday' => $this->_getBday(10)] + $this->_getMinorContactDetails()
        );
        [, $otherGuardianId] = $this->_createPendingParentConsent(
            $event->getId(),
            $this->_getUniqueEmail('otherparent'),
            $this->_getMinorContactDetails()
        );

        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getOnBehalfBody($event->getId(), $parentEmail, [])
        );

        self::assertSame(200, $status, print_r($data, true));
        self::assertNotContains($data['id'], [$otherBdayId, $otherGuardianId]);
        $pendingIds = $this->_getPendingRegistrations($event->getId())->getArrayOfIds();
        sort($pendingIds);
        $expected = [$otherBdayId, $otherGuardianId];
        sort($expected);
        self::assertSame($expected, $pendingIds);
    }

    /**
     * the minor asks for the consent of the same guardian again (e.g. no answer yet): the guardian gets a new link for
     * the registration awaiting the consent - not a second registration. Its data stays: anyone with a verified email
     * address who knows the participant could change it otherwise.
     */
    public function testRepeatedParentConsentRequestKeepsPendingRegistration()
    {
        $event = $this->_createEventWithForm();
        $parentEmail = $this->_getUniqueEmail('parent');
        [$token, $pendingRegistrationId] = $this->_createPendingParentConsent(
            $event->getId(),
            $parentEmail,
            $this->_getMinorContactDetails(),
            [$this->_arrivalAnswer('first request')]
        );

        [$status, $data] = $this->_callPublicApi(
            '/EventManager/registration/parentConsent/' . $event->getId(),
            [
                'token'          => $this->_getAccountToken($this->_getUniqueEmail('minor')),
                'eventId'        => $event->getId(),
                'parentEmail'    => strtoupper($parentEmail),
                'contactDetails' => ['adr_one_locality' => 'Elsewhere'] + $this->_getMinorContactDetails(),
                'answers'        => [$this->_arrivalAnswer('second request')],
            ],
            fn() => EventManager_Controller_Registration::getInstance()
                ->publicApiPostParentConsentRequest($event->getId())
        );

        self::assertSame(200, $status, print_r($data, true));
        self::assertSame([$pendingRegistrationId], $this->_getRegistrationIdsOfEvent($event->getId()));
        $registration = EventManager_Controller_Registration::getInstance()->get($pendingRegistrationId);
        self::assertSame(
            EventManager_Model_Registration::STATUS_AWAITING_PARENT_CONSENT,
            (string) $registration->{EventManager_Model_Registration::FLD_STATUS}
        );
        self::assertSame('first request', $this->_getArrivalText($registration->getId()));
        self::assertSame(
            'Hamburg',
            $this->_getRegisterContact($pendingRegistrationId, 'participant')->adr_one_locality
        );

        // the link of the first email still works
        [$status, $data] = $this->_postParentConsentConfirm($token, $this->_getOnBehalfBody(
            $event->getId(),
            $parentEmail,
            [$this->_arrivalAnswer('confirmed')]
        ));
        self::assertSame(200, $status, print_r($data, true));
        self::assertSame($pendingRegistrationId, $data['id']);
        self::assertCount(0, $this->_getPendingRegistrations($event->getId()));
    }

    /**
     * the guardian registered the minor already, the minor asked for the consent anyway, and the guardian confirms:
     * the registration awaiting the consent is replaced by the existing one, which gets the data of the form (before,
     * the confirmation failed with "It is not possible to add the same participant multiple times")
     */
    public function testParentConsentConfirmOfRegisteredParticipantUpdatesExistingRegistration()
    {
        $event = $this->_createEventWithForm();
        $parentEmail = $this->_getUniqueEmail('parent');
        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getOnBehalfBody($event->getId(), $parentEmail, [$this->_arrivalAnswer('by the guardian')])
        );
        self::assertSame(200, $status, print_r($data, true));
        $registrationId = $data['id'];

        [$token, $pendingRegistrationId] = $this->_createPendingParentConsent(
            $event->getId(),
            $parentEmail,
            $this->_getMinorContactDetails(),
            [$this->_arrivalAnswer('by the minor')]
        );
        self::assertNotSame($registrationId, $pendingRegistrationId);

        [$status, $data] = $this->_postParentConsentConfirm($token, $this->_getOnBehalfBody(
            $event->getId(),
            $parentEmail,
            [$this->_arrivalAnswer('confirmed')]
        ));

        self::assertSame(200, $status, print_r($data, true));
        self::assertSame($registrationId, $data['id']);
        self::assertSame([$registrationId], $this->_getRegistrationIdsOfEvent($event->getId()));
        $registration = EventManager_Controller_Registration::getInstance()->get($registrationId);
        self::assertSame('1', (string) $registration->{EventManager_Model_Registration::FLD_STATUS});
        self::assertSame('confirmed', $this->_getArrivalText($registration->getId()));
    }

    /**
     * someone else registered the participant already (same contact, here by the email of the participant): the
     * confirmation of the other guardian doesn't touch that registration - and the error is no error of tine (Sentry)
     */
    public function testParentConsentConfirmOfParticipantRegisteredByOthersFails()
    {
        $this->_commitTestTransaction();

        $event = $this->_createEventWithForm();
        $minorDetails = ['email' => $this->_getUniqueEmail('minor')] + $this->_getMinorContactDetails();
        $body = $this->_getOnBehalfBody($event->getId(), $this->_getUniqueEmail('mother'), []);
        $body['contactDetails'] = $minorDetails + ['registration_id' => ''];
        [$status, $data] = $this->_postRegistration($event->getId(), $body);
        self::assertSame(200, $status, print_r($data, true));
        $registrationId = $data['id'];

        $fatherEmail = $this->_getUniqueEmail('father');
        [$token, $pendingRegistrationId] = $this->_createPendingParentConsent(
            $event->getId(),
            $fatherEmail,
            $minorDetails
        );
        $body = $this->_getOnBehalfBody($event->getId(), $fatherEmail, []);
        $body['contactDetails'] = $minorDetails;
        [$status, $data] = $this->_postParentConsentConfirm($token, $body);

        self::assertSame(422, $status, print_r($data, true));
        self::assertSame(
            $this->_translate('It is not possible to add the same participant multiple times'),
            $data['error']
        );
        self::assertSame([$pendingRegistrationId], $this->_getPendingRegistrations($event->getId())->getArrayOfIds());
        self::assertSame(
            '1',
            (string) EventManager_Controller_Registration::getInstance()->get($registrationId)
                ->{EventManager_Model_Registration::FLD_STATUS}
        );

        // not sent to Sentry (linked like the confirmation does it)
        $controller = EventManager_Controller_Registration::getInstance();
        $participant = $this->_getRegisterContact($pendingRegistrationId, 'participant');
        $participant->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID}
            = $this->_getRegisterContact($registrationId, 'participant')
                ->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID};
        EventManager_Controller_Register_Contact::getInstance()->update($participant);
        try {
            $controller->update($controller->get($pendingRegistrationId));
            self::fail('duplicate expected');
        } catch (Tinebase_Exception_SystemGeneric $tesg) {
            self::assertFalse($tesg->logToSentry());
        }
    }

    /**
     * the consent link is valid as long as the registration awaits the consent (not only for the lifetime of the
     * links of the email verification) - an invalid or expired link is no error of tine (Sentry)
     */
    public function testParentConsentLinkLifetime()
    {
        $this->_setConfig(EventManager_Config::JWT_TTL, 3600);
        $days = (int) EventManager_Config::getInstance()->{EventManager_Config::PARENT_CONSENT_EXPIRY_DAYS};
        $controller = EventManager_Controller_Registration::getInstance();

        $createToken = new ReflectionMethod($controller, '_createParentConsentToken');
        $token = $createToken->invoke($controller, 'event', 'parent@example.org', 'registration');
        $decoded = JWT::decode(
            $token,
            new Key(EventManager_Config::getInstance()->{EventManager_Config::JWT_SECRET}, 'HS256')
        );
        self::assertGreaterThanOrEqual(time() + $days * 86400 - 60, $decoded->exp);

        $loadPending = new ReflectionMethod($controller, '_loadPendingParentConsent');
        $expired = JWT::encode([
            'eventId' => 'event', 'parentEmail' => 'parent@example.org', 'registrationId' => 'registration',
            'exp' => time() - 60,
        ], EventManager_Config::getInstance()->{EventManager_Config::JWT_SECRET}, 'HS256');
        try {
            $loadPending->invoke($controller, $expired);
            self::fail('expired link accepted');
        } catch (Tinebase_Exception_SystemGeneric $tesg) {
            self::assertSame(
                $this->_translate('This confirmation link is invalid or has expired.'),
                $tesg->getMessage()
            );
            self::assertFalse($tesg->logToSentry());
        }
    }

    /**
     * errors of the person registering (expired links, unknown or draft events, registrations of others, missing
     * input) are logged, but not sent to Sentry
     */
    public function testUserErrorsOfThePublicRegistrationAreNotSentToSentry()
    {
        $controller = EventManager_Controller_Registration::getInstance();
        $assertUserError = function (callable $call, string $exceptionClass) {
            try {
                $call();
                self::fail('exception expected');
            } catch (Tinebase_Exception $e) {
                self::assertInstanceOf($exceptionClass, $e, $e->getMessage());
                self::assertFalse($e->logToSentry(), $e->getMessage());
            }
        };

        // expired link of the email verification
        $getEmailFromToken = new ReflectionMethod($controller, '_getEmailFromToken');
        $expired = JWT::encode(
            ['email' => 'someone@example.org', 'exp' => time() - 60],
            EventManager_Config::getInstance()->{EventManager_Config::JWT_SECRET},
            'HS256'
        );
        $assertUserError(
            fn() => $getEmailFromToken->invoke($controller, $expired),
            Tinebase_Exception_AccessDenied::class
        );

        // unknown and draft events
        $event = $this->_createEventWithForm();
        $assertUserError(
            fn() => EventManager_Controller_Event::getInstance()
                ->getPublicEvent(Tinebase_Record_Abstract::generateUID()),
            Tinebase_Exception_NotFound::class
        );
        $draft = $this->_setEventToDraft($this->_createEventWithForm());
        $assertUserError(
            fn() => EventManager_Controller_Event::getInstance()->getPublicEvent($draft->getId()),
            Tinebase_Exception_NotFound::class
        );

        // the registration of someone else
        $parentEmail = $this->_getUniqueEmail('parent');
        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getOnBehalfBody($event->getId(), $parentEmail, [])
        );
        self::assertSame(200, $status, print_r($data, true));
        $assertRegistrationAccess = new ReflectionMethod($controller, '_assertRegistrationAccess');
        $assertUserError(
            fn() => $assertRegistrationAccess->invoke($controller, $controller->get($data['id']), 'other@example.org'),
            Tinebase_Exception_AccessDenied::class
        );

        // a minor, but not registered by a legal guardian (before anything is written)
        $doProcessRegistration = new ReflectionMethod($controller, '_doProcessRegistration');
        $body = $this->_getOnBehalfBody($event->getId(), $this->_getUniqueEmail('parent'), []);
        $body['isLegalGuardian'] = false;
        $assertUserError(
            fn() => $doProcessRegistration->invoke($controller, $body, $event->getId(), false, 'other@example.org'),
            Tinebase_Exception_SystemGeneric::class
        );
    }

    public function testPublicApiPostParentConsentConfirmWithInvalidToken()
    {
        // fails in _loadPendingParentConsent() before the registration transaction is started
        $event = $this->_createEventWithForm();
        $key = EventManager_Config::getInstance()->{EventManager_Config::JWT_SECRET};

        $tokens = [
            'garbage'         => 'not-a-jwt',
            'wrong signature' => JWT::encode([
                'eventId' => $event->getId(), 'parentEmail' => 'p@example.org',
                'registrationId' => 'x', 'exp' => time() + 60,
            ], 'wrong-secret-0123456789abcdef', 'HS256'),
            'expired'         => JWT::encode([
                'eventId' => $event->getId(), 'parentEmail' => 'p@example.org',
                'registrationId' => 'x', 'exp' => time() - 60,
            ], $key, 'HS256'),
            'unknown registration' => JWT::encode([
                'eventId' => $event->getId(), 'parentEmail' => 'p@example.org',
                'registrationId' => Tinebase_Record_Abstract::generateUID(), 'exp' => time() + 60,
            ], $key, 'HS256'),
            'account token'   => $this->_getAccountToken('p@example.org'),
        ];

        foreach ($tokens as $label => $token) {
            [$status, $data] = $this->_postParentConsentConfirm($token, [
                'contactDetails'  => $this->_getMinorContactDetails(),
                'answers'         => [],
                'isLegalGuardian' => true,
            ]);
            self::assertSame(422, $status, $label . ': ' . print_r($data, true));
        }
        $this->_assertNoRegistrations($event);
    }

    /************ publicApiPostDeregistration *************/

    public function testPublicApiPostDeregistration()
    {
        $event = $this->_createEventWithForm();
        $guardianEmail = $this->_getUniqueEmail('guardian');
        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getOnBehalfBody($event->getId(), $guardianEmail, [$this->_breakfastAnswer()])
        );
        self::assertSame(200, $status, print_r($data, true));
        $this->_assertBookedPlaces(1);

        $token = $this->_getAccountToken($guardianEmail);
        [$status, $result] = $this->_postDeregistration($event->getId(), $token, $data['id']);
        self::assertSame(200, $status, print_r($result, true));
        self::assertTrue($result['success'] ?? false);

        $registration = EventManager_Controller_Registration::getInstance()->get($data['id']);
        self::assertSame('3', $this->_getId($registration->{EventManager_Model_Registration::FLD_STATUS}));
        $this->_assertBookedPlaces(0);

        // deregistering an already deregistered registration changes nothing
        [$status] = $this->_postDeregistration($event->getId(), $token, $data['id']);
        self::assertSame(200, $status);
        $this->_assertBookedPlaces(0);
    }

    /**
     * a registration on behalf: the confirmation and the deregistration mail go to the recipients of the
     * communication preference - the registrant (guardian) got none
     */
    public function testPublicApiPostDeregistrationOnBehalfMailsFollowTheCommunicationPreference()
    {
        // committed: the mails may be sent after the commit
        $this->_commitTestTransaction();
        $cases = [
            // participant without email: the registrant gets the mails
            'minor'                                       => [true, '2', 'registrant', null],
            'adult, preference participant'               => [false, '1', 'participant', null],
            'adult, preference registrant'                => [false, '2', 'registrant', null],
            'adult, preference participant cc registrant' => [false, '3', 'participant', 'registrant'],
        ];
        foreach ($cases as $case => [$isMinor, $preference, $to, $cc]) {
            $event = $this->_createEventWithForm();
            $emails = [
                'registrant'  => $this->_getUniqueEmail('guardian'),
                'participant' => $this->_getUniqueEmail('participant'),
            ];
            $body = $this->_getOnBehalfBody($event->getId(), $emails['registrant'], []);
            if (!$isMinor) {
                $body['contactDetails'] = [
                    'n_given'          => 'Adult',
                    'n_family'         => 'Phpunit',
                    'bday'             => $this->_getBday(30),
                    'email'            => $emails['participant'],
                    'adr_one_locality' => 'Hamburg',
                    'registration_id'  => '',
                ];
                $body['isLegalGuardian'] = false;
                $body['communicationPreference'] = $preference;
            }
            $expected = [['to' => [$emails[$to]], 'cc' => $cc ? [$emails[$cc]] : []]];

            self::flushMailer();
            [$status, $data] = $this->_postRegistration($event->getId(), $body);
            self::assertSame(200, $status, $case . ': ' . print_r($data, true));
            self::assertSame($expected, $this->_getMailRecipients(), $case . ': confirmation mail');

            self::flushMailer();
            [$status] = $this->_postDeregistration(
                $event->getId(),
                $this->_getAccountToken($emails['registrant']),
                $data['id']
            );
            self::assertSame(200, $status, $case);
            self::assertSame($expected, $this->_getMailRecipients(), $case . ': deregistration mail');
        }
    }

    /**
     * production case: logged out user cancels a registration with an uploaded file.
     * the anonymous user has no delete grant in the filemanager - the files must be moved anyway
     */
    public function testPublicApiPostDeregistrationAsAnonymousUserMovesFiles()
    {
        $event = $this->_createEventWithForm(true);
        $guardianEmail = $this->_getUniqueEmail('guardian');
        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getOnBehalfBody($event->getId(), $guardianEmail, [$this->_uploadAnswer(), $this->_breakfastAnswer()])
        );
        self::assertSame(200, $status, print_r($data, true));

        $nodeId = $this->_getUploadedNodeId($data['id']);
        $pathBefore = $this->_getNodePath($nodeId);
        $participantDir = dirname($pathBefore);
        $this->_assertBookedPlaces(1);

        Tinebase_Core::setUser(Tinebase_User::createSystemUser(Tinebase_User::SYSTEM_USER_ANONYMOUS));
        try {
            [$status, $result] = $this->_postDeregistration(
                $event->getId(),
                $this->_getAccountToken($guardianEmail),
                $data['id']
            );
        } finally {
            Tinebase_Core::setUser($this->_originalUser);
        }

        self::assertSame(200, $status, print_r($result, true));
        self::assertSame(
            dirname($participantDir) . '/' . $this->_getDeregisteredName() . '/'
            . basename($participantDir) . '/' . basename($pathBefore),
            $this->_getNodePath($nodeId)
        );
        // the answers are deleted, the place is free again
        self::assertNull($this->_getFormResponse($data['id']));
        $this->_assertBookedPlaces(0);
    }

    public function testPublicApiPostDeregistrationIsDenied()
    {
        $otherEvent = $this->_createEventWithForm();
        $event = $this->_createEventWithForm();
        $guardianEmail = $this->_getUniqueEmail('guardian');
        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getOnBehalfBody($event->getId(), $guardianEmail, [$this->_breakfastAnswer()])
        );
        self::assertSame(200, $status, print_r($data, true));
        $registrationId = $data['id'];
        $token = $this->_getAccountToken($guardianEmail);

        $cases = [
            'foreign token' => [$event->getId(), $this->_getAccountToken($this->_getUniqueEmail('attacker')), $registrationId, 403],
            'invalid token' => [$event->getId(), 'not-a-jwt', $registrationId, 403],
            'other event'   => [$otherEvent->getId(), $token, $registrationId, 403],
            'missing id'    => [$event->getId(), $token, null, 400],
            'unknown id'    => [$event->getId(), $token, Tinebase_Record_Abstract::generateUID(), 404],
        ];
        foreach ($cases as $label => [$eventId, $caseToken, $caseRegistrationId, $expectedStatus]) {
            [$status, $result] = $this->_postDeregistration($eventId, $caseToken, $caseRegistrationId);
            self::assertSame($expectedStatus, $status, $label . ': ' . print_r($result, true));
        }

        $registration = EventManager_Controller_Registration::getInstance()->get($registrationId);
        self::assertNotSame('3', $this->_getId($registration->{EventManager_Model_Registration::FLD_STATUS}));
        $this->_assertBookedPlaces(1);
    }

    /**
     * registering again with the id of a deregistered registration reactivates it
     * (status back to the default, places booked again, no second registration)
     */
    public function testPublicApiPostRegistrationAfterDeregistrationReactivates()
    {
        $event = $this->_createEventWithForm();
        $guardianEmail = $this->_getUniqueEmail('guardian');
        $answers = [$this->_breakfastAnswer()];
        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getOnBehalfBody($event->getId(), $guardianEmail, $answers)
        );
        self::assertSame(200, $status, print_r($data, true));
        $registrationId = $data['id'];

        [$status] = $this->_postDeregistration($event->getId(), $this->_getAccountToken($guardianEmail), $registrationId);
        self::assertSame(200, $status);
        $this->_assertBookedPlaces(0);

        $body = $this->_getOnBehalfBody($event->getId(), $guardianEmail, $answers);
        $body['contactDetails']['registration_id'] = $registrationId;
        $body['registrantDetails']['registration_id'] = $registrationId;
        $body['isAlreadyRegistered'] = true;
        [$status, $data] = $this->_postRegistration($event->getId(), $body);
        self::assertSame(200, $status, print_r($data, true));
        self::assertSame($registrationId, $data['id']);

        $registration = EventManager_Controller_Registration::getInstance()->get($registrationId);
        $defaultStatus = EventManager_Controller_Registration::getInstance()->getDefaultRegistrationKeyFields()['status'];
        self::assertSame(
            $this->_getId($defaultStatus),
            $this->_getId($registration->{EventManager_Model_Registration::FLD_STATUS})
        );
        $this->_assertBookedPlaces(1);

        $event = EventManager_Controller_Event::getInstance()->get($event->getId());
        self::assertCount(1, $event->{EventManager_Model_Event::FLD_REGISTRATIONS});
    }

    /**
     * the form sends the stored file (value_node_id of the stored answer) back - an update keeps the uploaded file,
     * the other answers are changed
     */
    public function testPublicApiPostRegistrationUpdateKeepsUploadedFiles()
    {
        $event = $this->_createEventWithForm(true);
        $guardianEmail = $this->_getUniqueEmail('guardian');
        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getOnBehalfBody($event->getId(), $guardianEmail, [$this->_breakfastAnswer(), $this->_uploadAnswer()])
        );
        self::assertSame(200, $status, print_r($data, true));
        $registrationId = $data['id'];

        $nodeId = $this->_getUploadedNodeId($registrationId);
        $pathBefore = $this->_getNodePath($nodeId);
        $this->_assertBookedPlaces(1);

        // twice: the second update changes a response that was changed already
        foreach (['Monday', 'Tuesday'] as $arrival) {
            $body = $this->_getOnBehalfBody($event->getId(), $guardianEmail, [
                $this->_breakfastAnswer(false),
                $this->_uploadAnswer($nodeId),
                $this->_answer('arrival', [Forms_Model_Answer::FLD_VALUE_TEXT => $arrival]),
            ]);
            $body['contactDetails']['registration_id'] = $registrationId;
            $body['registrantDetails']['registration_id'] = $registrationId;
            $body['isAlreadyRegistered'] = true;
            [$status, $data] = $this->_postRegistration($event->getId(), $body);
            self::assertSame(200, $status, print_r($data, true));

            self::assertSame($nodeId, $this->_getUploadedNodeId($registrationId), 'uploaded file was dropped');
            self::assertSame($pathBefore, $this->_getNodePath($nodeId));
            self::assertSame($arrival, $this->_findAnswer($registrationId, 'arrival')->{Forms_Model_Answer::FLD_VALUE_TEXT});
            $this->_assertBookedPlaces(0);
        }

        // the account details have the answers to prefill the form
        [, $registrations] = $this->_getAccountDetails($guardianEmail, $event->getId());
        $answers = array_column($registrations[0]['answers'] ?? [], null, Forms_Model_Answer::FLD_ITEM_ID);
        self::assertSame($nodeId, $answers[$this->_formIds['upload']][Forms_Model_Answer::FLD_VALUE_NODE_ID] ?? null, print_r($registrations, true));
        self::assertSame('Tuesday', $answers[$this->_formIds['arrival']][Forms_Model_Answer::FLD_VALUE_TEXT] ?? null);
    }

    /**
     * the uploaded file (temp file id of the upload endpoint) is stored in the folder of the participant, the
     * guardian (token) can download it, the public (event only) can't
     */
    public function testPublicApiPostRegistrationStoresUploadedFile()
    {
        $event = $this->_createEventWithForm(true);
        $guardianEmail = $this->_getUniqueEmail('guardian');
        $tempFileId = $this->_getTempFile(null, 'passport.pdf', 'application/pdf')->getId();
        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getOnBehalfBody($event->getId(), $guardianEmail, [$this->_uploadAnswer($tempFileId)])
        );
        self::assertSame(200, $status, print_r($data, true));

        $nodeId = $this->_getUploadedNodeId($data['id']);
        self::assertNotSame($tempFileId, $nodeId);
        self::assertSame(
            $this->_getEventSubFolderPath(EventManager_Controller_Event::getInstance()->getEventName($event), 'Registrations')
                . '/' . EventManager_Controller_Registration::getParticipantFolderName('Phpunit, Kid', $data['id'])
                . '/passport.pdf',
            $this->_getNodePath($nodeId)
        );

        $oldGet = $_GET;
        try {
            $controller = EventManager_Controller_Registration::getInstance();
            $_GET = [
                'eventId'        => $event->getId(),
                'registrationId' => $data['id'],
                'token'          => $this->_getAccountToken($guardianEmail),
            ];
            self::assertSame(200, $controller->publicApiGetFile($nodeId)->getStatusCode());

            $_GET['token'] = $this->_getAccountToken($this->_getUniqueEmail('attacker'));
            self::assertSame(403, $controller->publicApiGetFile($nodeId)->getStatusCode());

            // the file to acknowledge of the form is not a file of the registration
            $_GET['token'] = $this->_getAccountToken($guardianEmail);
            self::assertSame(403, $controller->publicApiGetFile($this->_getAckNodeId($event->getId()))->getStatusCode());

            // the uploaded file is not a file of the event
            $_GET = ['eventId' => $event->getId()];
            self::assertSame(403, $controller->publicApiGetFile($nodeId)->getStatusCode());
            self::assertSame(200, $controller->publicApiGetFile($this->_getAckNodeId($event->getId()))->getStatusCode());
        } finally {
            $_GET = $oldGet;
        }
    }

    /**
     * the upload endpoint accepts files for the file upload questions of the form only, with the token of a verified
     * email address
     *
     * NOTE: is_uploaded_file() / move_uploaded_file() don't work in the cli - the checks of the file type are tested
     * with the registration (see testPublicApiPostRegistrationValidationErrors)
     */
    public function testPublicApiPostFormFile()
    {
        $event = $this->_createEventWithForm(true);
        $token = $this->_getAccountToken($this->_getUniqueEmail('upload'));
        $path = Tinebase_TempFile::getTempPath();
        file_put_contents($path, 'content');
        $file = ['name' => 'passport.pdf', 'type' => 'application/pdf', 'tmp_name' => $path,
            'error' => UPLOAD_ERR_OK, 'size' => 7];

        $cases = [
            'not a file upload question'  => [$this->_formIds['arrival'], $token, $file, 403],
            'file to acknowledge'         => [$this->_formIds['ack'], $token, $file, 403],
            'unknown question'            => [Tinebase_Record_Abstract::generateUID(), $token, $file, 403],
            'invalid token'               => [$this->_formIds['upload'], 'not-a-jwt', $file, 403],
            'no file'                     => [$this->_formIds['upload'], $token, null, 400],
            'upload error'                => [$this->_formIds['upload'], $token,
                ['error' => UPLOAD_ERR_PARTIAL] + $file, 400],
            // not uploaded by http (the cli can't)
            'not an uploaded file'        => [$this->_formIds['upload'], $token, $file, 400],
        ];

        $oldPost = $_POST;
        $oldFiles = $_FILES;
        try {
            foreach ($cases as $label => [$itemId, $caseToken, $caseFile, $expectedStatus]) {
                $_POST = ['token' => $caseToken];
                $_FILES = null === $caseFile ? [] : ['file' => $caseFile];
                $response = EventManager_Controller_Registration::getInstance()
                    ->publicApiPostFormFile($event->getId(), $itemId);
                $response->getBody()->rewind();
                $body = $response->getBody()->getContents();
                self::assertSame($expectedStatus, $response->getStatusCode(), $label . ': ' . $body);
                self::assertArrayHasKey('error', json_decode($body, true) ?? [], $label . ': ' . $body);
            }

            // no uploads for draft events
            $this->_setEventToDraft($event);
            $_POST = ['token' => $token];
            $_FILES = ['file' => $file];
            $response = EventManager_Controller_Registration::getInstance()
                ->publicApiPostFormFile($event->getId(), $this->_formIds['upload']);
            self::assertSame(404, $response->getStatusCode());
        } finally {
            $_POST = $oldPost;
            $_FILES = $oldFiles;
            @unlink($path);
        }
    }

    /**
     * answers the server doesn't accept: 422 with the errors per question, nothing is saved
     */
    public function testPublicApiPostRegistrationValidationErrors()
    {
        $this->_commitTestTransaction();

        $event = $this->_createEventWithForm(true, 1, true);
        $arrival = $this->_answer('arrival', [Forms_Model_Answer::FLD_VALUE_TEXT => 'Monday']);

        $cases = [
            'required question missing'   => [[$this->_breakfastAnswer()], 'arrival',
                Tinebase_Translation::getTranslation(Forms_Config::APP_NAME)->_('Please answer this question.')],
            'not allowed file type'       => [[$arrival, $this->_uploadAnswer(
                $this->_getTempFile(null, 'virus.exe', 'application/octet-stream')->getId()
            )], 'upload', Tinebase_Translation::getTranslation(Forms_Config::APP_NAME)->_('This type of file is not allowed.')],
            'not a temp file'             => [[$arrival, $this->_uploadAnswer($this->_getAckNodeId($event->getId()))],
                'upload', null],
            'question of another form'    => [[$arrival, [Forms_Model_Answer::FLD_ITEM_ID => 'unknown-item',
                Forms_Model_Answer::FLD_VALUE_TEXT => 'x']], 'unknown-item', null],
        ];
        foreach ($cases as $label => [$answers, $errorKey, $message]) {
            [$status, $data] = $this->_postRegistration(
                $event->getId(),
                $this->_getOnBehalfBody($event->getId(), $this->_getUniqueEmail('guardian'), $answers)
            );
            self::assertSame(422, $status, $label . ': ' . print_r($data, true));
            $itemId = $this->_formIds[$errorKey] ?? $errorKey;
            self::assertSame([$itemId], array_keys($data['errors'] ?? []), $label . ': ' . print_r($data, true));
            if ($message) {
                self::assertSame($message, $data['errors'][$itemId], $label);
            }
            self::assertNotEmpty($data['error'] ?? null, $label);
        }
        $this->_assertNoRegistrations($event);

        // the last place of the choice
        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getOnBehalfBody($event->getId(), $this->_getUniqueEmail('guardian'), [$arrival, $this->_breakfastAnswer()])
        );
        self::assertSame(200, $status, print_r($data, true));
        self::assertSame(1, $this->_getBookedPlaces());

        // the choice is full
        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getOnBehalfBody($event->getId(), $this->_getUniqueEmail('guardian'), [$arrival, $this->_breakfastAnswer()])
        );
        self::assertSame(422, $status, print_r($data, true));
        self::assertSame([$this->_formIds['extras']], array_keys($data['errors'] ?? []), print_r($data, true));
        self::assertStringContainsString('Frühstück', $data['errors'][$this->_formIds['extras']]);
        self::assertSame(1, $this->_getBookedPlaces());
        self::assertCount(1, EventManager_Controller_Event::getInstance()->get($event->getId())
            ->{EventManager_Model_Event::FLD_REGISTRATIONS});

        // the parent consent request is checked as well
        [$status, $data] = $this->_callPublicApi(
            '/EventManager/registration/parentConsent/' . $event->getId(),
            [
                'token'          => $this->_getAccountToken($this->_getUniqueEmail('minor')),
                'parentEmail'    => $this->_getUniqueEmail('parent'),
                'contactDetails' => $this->_getMinorContactDetails(),
                'answers'        => [$this->_breakfastAnswer(false)],
            ],
            fn() => EventManager_Controller_Registration::getInstance()
                ->publicApiPostParentConsentRequest($event->getId())
        );
        self::assertSame(400, $status, print_r($data, true));
        self::assertSame([$this->_formIds['arrival']], array_keys($data['errors'] ?? []), print_r($data, true));
        self::assertCount(0, $this->_getPendingRegistrations($event->getId()));
    }

    /************ retry on database conflicts *************/

    /**
     * a database conflict at the update of the event statistics on commit (see _injectDbConflictOnEventStatistics()):
     * the registration is processed again - the second try counts it and the confirmation mail is sent once
     */
    public function testPublicApiPostRegistrationRetryOnDbConflict()
    {
        $event = $this->_createEventWithForm();
        $this->_commitTestTransaction();
        $email = $this->_getUniqueEmail('participant');
        self::flushMailer();

        $this->_injectDbConflictOnEventStatistics($event);
        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getSelfRegistrationBody($event->getId(), $email)
        );

        self::assertSame(200, $status, print_r($data, true));
        $this->_assertDbConflictInjected();
        $this->_assertEventBookedPlaces($event->getId(), 1);
        self::assertCount(1, $this->_getMessagesTo($email), 'the confirmation mail is sent once');
    }

    /**
     * a database conflict at the update of the event statistics on commit: the deregistration is processed again - the
     * second try updates the event statistics (not skipped by their cache of the failed try) and the deregistration
     * mail is sent once
     */
    public function testPublicApiPostDeregistrationRetryOnDbConflict()
    {
        $event = $this->_createEventWithForm();
        $this->_commitTestTransaction();
        $email = $this->_getUniqueEmail('participant');
        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            ['answers' => [$this->_breakfastAnswer()]] + $this->_getSelfRegistrationBody($event->getId(), $email)
        );
        self::assertSame(200, $status, print_r($data, true));
        $this->_assertBookedPlaces(1);
        $this->_assertEventBookedPlaces($event->getId(), 1);
        self::flushMailer();

        $this->_injectDbConflictOnEventStatistics($event);
        [$status, $result] = $this->_postDeregistration(
            $event->getId(),
            $this->_getAccountToken($email),
            $data['id']
        );

        self::assertSame(200, $status, print_r($result, true));
        $this->_assertDbConflictInjected();
        $registration = EventManager_Controller_Registration::getInstance()->get($data['id']);
        self::assertSame('3', $this->_getId($registration->{EventManager_Model_Registration::FLD_STATUS}));
        self::assertCount(1, $this->_getMessagesTo($email), 'the deregistration mail is sent once');
        $this->_assertBookedPlaces(0);
        $this->_assertEventBookedPlaces($event->getId(), 0);
    }

    /**
     * still a conflict after the last try: the client gets an error it can show, nothing is changed, no mail is sent
     */
    public function testPublicApiPostDeregistrationGivesUpOnDbConflicts()
    {
        $event = $this->_createEventWithForm();
        $this->_commitTestTransaction();
        $email = $this->_getUniqueEmail('participant');
        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getSelfRegistrationBody($event->getId(), $email)
        );
        self::assertSame(200, $status, print_r($data, true));
        self::flushMailer();

        $this->_injectDbConflictOnEventStatistics($event, 3);
        [$status, $result] = $this->_postDeregistration(
            $event->getId(),
            $this->_getAccountToken($email),
            $data['id']
        );

        self::assertSame(500, $status, print_r($result, true));
        self::assertSame(['error' => 'Deregistration failed'], $result);
        $this->_assertDbConflictInjected();
        $registration = EventManager_Controller_Registration::getInstance()->get($data['id']);
        self::assertNotSame('3', $this->_getId($registration->{EventManager_Model_Registration::FLD_STATUS}));
        $this->_assertEventBookedPlaces($event->getId(), 1);
        self::assertCount(0, $this->_getMessagesTo($email));
    }

    /**
     * without snapshot isolation (MySQL 8, MariaDB < 11.6) the database raises no conflict, the booked places are
     * counted in php: a concurrent registration of the same event must not book the choice in the middle of this
     * one - its booking would get lost
     */
    public function testPublicApiPostRegistrationKeepsConcurrentBooking()
    {
        $event = $this->_createEventWithForm();
        $choiceId = $this->_formIds['breakfast'];
        $this->_commitTestTransaction();
        $email = $this->_getUniqueEmail('participant');

        $concurrentBooking = null;
        $this->_injectDbConflict(
            '/^INSERT INTO `' . SQL_TABLE_PREFIX . 'eventmanager_registration`/',
            function (Zend_Db_Adapter_Abstract $db) use ($event, $choiceId, &$concurrentBooking) {
                // a concurrent registration of the same event: locks the event like the public registration does,
                // books the choice and commits
                $db->beginTransaction();
                try {
                    $db->query('SELECT ' . $db->quoteIdentifier('id') . ' FROM '
                        . $db->quoteIdentifier(SQL_TABLE_PREFIX . 'eventmanager_event') . ' WHERE '
                        . $db->quoteInto($db->quoteIdentifier('id') . ' = ?', $event->getId()) . ' FOR UPDATE');
                    $db->update(
                        SQL_TABLE_PREFIX . Forms_Model_Choice::TABLE_NAME,
                        [Forms_Model_Choice::FLD_BOOKED_PLACES => 1],
                        $db->quoteInto($db->quoteIdentifier('id') . ' = ?', $choiceId)
                    );
                    $db->commit();
                    $concurrentBooking = 'committed';
                } catch (Zend_Db_Statement_Exception $zdse) {
                    // lock wait timeout: it waits for this registration
                    $db->rollBack();
                    $concurrentBooking = 'waits';
                }
            },
            false
        );
        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            ['answers' => [$this->_breakfastAnswer()]] + $this->_getSelfRegistrationBody($event->getId(), $email)
        );

        self::assertSame(200, $status, print_r($data, true));
        $this->_assertDbConflictInjected();
        if ('committed' === $concurrentBooking) {
            $this->_assertBookedPlaces(2);
        }
        self::assertSame('waits', $concurrentBooking, 'a concurrent registration of the event waits for this one');
    }

    /**
     * a concurrent request changed the folder of the participant while the deregistration moves it: the conflict
     * must reach the retry - not be swallowed by the file move, which "never blocks a deregistration"
     */
    public function testPublicApiPostDeregistrationRetryOnDbConflictWhileMovingFiles()
    {
        $event = $this->_createEventWithForm(true);
        $this->_commitTestTransaction();
        $guardianEmail = $this->_getUniqueEmail('guardian');
        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getOnBehalfBody($event->getId(), $guardianEmail, [$this->_uploadAnswer()])
        );
        self::assertSame(200, $status, print_r($data, true));
        $nodeId = $this->_getUploadedNodeId($data['id']);
        $pathBefore = $this->_getNodePath($nodeId);
        $participantDir = dirname($pathBefore);
        $folderId = Tinebase_FileSystem::getInstance()->get($nodeId)->parent_id;

        // the folder "Deregistered" is created first, then the folder of the participant is moved into it
        $this->_injectDbConflict(
            '/^INSERT INTO `' . SQL_TABLE_PREFIX . 'tree_nodes`/',
            fn(Zend_Db_Adapter_Abstract $db) => $db->update(
                SQL_TABLE_PREFIX . 'tree_nodes',
                ['deleted_time' => '1970-01-01 00:00:01'],
                $db->quoteInto($db->quoteIdentifier('id') . ' = ?', $folderId)
            )
        );
        [$status, $result] = $this->_postDeregistration(
            $event->getId(),
            $this->_getAccountToken($guardianEmail),
            $data['id']
        );

        self::assertSame(200, $status, print_r($result, true));
        $this->_assertDbConflictInjected();
        $registration = EventManager_Controller_Registration::getInstance()->get($data['id']);
        self::assertSame('3', $this->_getId($registration->{EventManager_Model_Registration::FLD_STATUS}));
        self::assertSame(
            dirname($participantDir) . '/' . $this->_getDeregisteredName() . '/'
            . basename($participantDir) . '/' . basename($pathBefore),
            $this->_getNodePath($nodeId)
        );
    }

    /************ publicApiGetEvent *************/

    public function testPublicApiGetEventActive()
    {
        $event = $this->_createEventWithForm();

        self::assertSame(200, $this->_getPublicEvent($event->getId())[0]);
        self::assertSame(200, $this->_getPublicEvent($event->getId(), 'preview')[0]);
        [$status, $data] = $this->_getPublicEvent(
            $event->getId(),
            $this->_getAccountToken($this->_getUniqueEmail('active'))
        );
        self::assertSame(200, $status);

        // the form with its questions for the registration form, no options any more
        self::assertArrayNotHasKey(EventManager_Model_Event::FLD_OPTIONS, $data);
        $form = $data[EventManager_Model_Event::FLD_FORM] ?? null;
        self::assertEqualsCanonicalizing(
            [$this->_formIds['extras'], $this->_formIds['arrival'], $this->_formIds['diet']],
            array_column($form[Forms_Model_Form::FLD_ITEMS] ?? [], 'id'),
            print_r($form, true)
        );
        $extras = array_column($form[Forms_Model_Form::FLD_ITEMS], null, 'id')[$this->_formIds['extras']];
        self::assertSame($this->_formIds['breakfast'], $extras[Forms_Model_FormItem::FLD_CHOICES][0]['id'] ?? null);
        self::assertSame(
            'Frühstück',
            $extras[Forms_Model_FormItem::FLD_CHOICES][0][Forms_Model_Choice::FLD_LABEL][0]['text'] ?? null
        );
        self::assertSame(
            array_keys(Forms_ItemType_Abstract::TYPES),
            array_keys($data['form_item_types'] ?? []),
            print_r($data['form_item_types'] ?? null, true)
        );
        self::assertSame(Forms_Controller::getDefaultLanguage(), $data['form_default_language'] ?? null);
    }

    public function testPublicApiGetEventDraftIsOnlyAvailableInPreview()
    {
        $event = $this->_createEventWithForm();
        $event = $this->_setEventToDraft($event);

        // event detail page
        self::assertSame(404, $this->_getPublicEvent($event->getId())[0]);
        // registration page with a real token
        self::assertSame(404, $this->_getPublicEvent(
            $event->getId(),
            $this->_getAccountToken($this->_getUniqueEmail('draft'))
        )[0]);
        // registration preview
        [$status, $data] = $this->_getPublicEvent($event->getId(), 'preview');
        self::assertSame(200, $status, print_r($data, true));
        self::assertSame($event->getId(), $data['id']);
    }

    /**
     * someone who knows the id of a draft event can't register / request registration links for it
     */
    public function testPublicApiPostEndpointsDeniedForDraftEvent()
    {
        $event = $this->_createEventWithForm();
        $email = $this->_getUniqueEmail('draft');
        $parentEmail = $this->_getUniqueEmail('draftparent');
        // created while the event was still active
        [$consentToken, $consentRegistrationId] = $this->_createPendingParentConsent(
            $event->getId(),
            $parentEmail,
            $this->_getMinorContactDetails(),
            [$this->_breakfastAnswer()]
        );
        $event = $this->_setEventToDraft($event);

        [$status, $data] = $this->_postRegistration(
            $event->getId(),
            $this->_getSelfRegistrationBody($event->getId(), $email)
        );
        self::assertSame(404, $status, 'registration: ' . print_r($data, true));

        [$status, $data] = $this->_callPublicApi(
            '/EventManager/registration/doubleOptIn/' . $event->getId(),
            ['email' => $email],
            fn() => EventManager_Controller_Registration::getInstance()
                ->publicApiPostDoubleOptIn($event->getId())
        );
        self::assertSame(404, $status, 'double opt-in: ' . print_r($data, true));

        [$status, $data] = $this->_callPublicApi(
            '/EventManager/registration/parentConsent/' . $event->getId(),
            [
                // verified email address: denied because of the draft, not because of a missing token
                'token'          => $this->_getAccountToken($this->_getUniqueEmail('draftminor')),
                'eventId'        => $event->getId(),
                'parentEmail'    => $parentEmail,
                'contactDetails' => $this->_getMinorContactDetails(),
                'answers'        => [$this->_breakfastAnswer()],
            ],
            fn() => EventManager_Controller_Registration::getInstance()
                ->publicApiPostParentConsentRequest($event->getId())
        );
        self::assertSame(400, $status, 'parent consent request: ' . print_r($data, true));

        [$status, $data] = $this->_postParentConsentConfirm($consentToken, [
            'token'          => $this->_getAccountToken($parentEmail),
            'eventId'        => $event->getId(),
            'contactDetails' => $this->_getMinorContactDetails() + ['registration_id' => ''],
            'registrantDetails' => ['n_given' => 'Parent', 'n_family' => 'Phpunit'],
            'answers'        => [$this->_breakfastAnswer()],
        ]);
        self::assertSame(400, $status, 'parent consent confirm: ' . print_r($data, true));

        // only the registration awaiting the consent (created while the event was active) - still not confirmed
        $registrations = EventManager_Controller_Registration::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Registration::class, [
                ['field' => 'event_id', 'operator' => 'equals', 'value' => $event->getId()],
            ])
        );
        self::assertSame([$consentRegistrationId], $registrations->getArrayOfIds());
        self::assertSame(
            [$consentRegistrationId],
            $this->_getPendingRegistrations($event->getId())->getArrayOfIds()
        );
    }

    protected function _setEventToDraft(EventManager_Model_Event $event): EventManager_Model_Event
    {
        // reload: the registrations are dependent records - a stale event would delete the registrations created
        // meanwhile (e.g. awaiting the parent consent)
        $event = EventManager_Controller_Event::getInstance()->get($event->getId());
        $event->status = EventManager_Config::getInstance()->get(EventManager_Config::EVENT_STATUS)
            ->records->getById('2');
        return EventManager_Controller_Event::getInstance()->update($event);
    }

    /**
     * @return array [statusCode, decodedBody]
     */
    protected function _getPublicEvent(string $eventId, ?string $token = null): array
    {
        /** @var \Laminas\Diactoros\Response $response */
        $response = EventManager_Controller_Event::getInstance()->publicApiGetEvent($eventId, $token);
        $response->getBody()->rewind();

        return [$response->getStatusCode(), json_decode($response->getBody()->getContents(), true)];
    }

    /************ transaction / cleanup helpers *************/

    /**
     * commits the unittest transaction, because a failing _processRegistration() rolls back
     * everything that is open - data created afterwards is removed in tearDown()
     */
    /************ publicApiGetAccountDetails *************/

    /**
     * a verified address must only find the contact with exactly this address: anna@… got the contact
     * (and the children) of johanna@… - and only dependants (with the form fields) are returned, no addressbook data
     * of the contact itself
     */
    public function testPublicApiGetAccountDetailsExactEmailOnly()
    {
        $annaEmail = $this->_getUniqueEmail('anna');
        $johannaEmail = 'joh' . $annaEmail; // contains $annaEmail
        $this->_cleanupEmails[] = $johannaEmail;

        $cc = Addressbook_Controller_Contact::getInstance();
        $kid = $cc->create(new Addressbook_Model_Contact(['n_given' => 'Kid', 'n_family' => 'PHPUNIT']));
        $colleague = $cc->create(new Addressbook_Model_Contact(['n_given' => 'Colleague', 'n_family' => 'PHPUNIT']));
        $johanna = $cc->create(new Addressbook_Model_Contact([
            'n_given' => 'Johanna',
            'n_family' => 'PHPUNIT',
            'email' => $johannaEmail,
            'adr_one_locality' => 'Hamburg',
            'note' => 'internal note',
            'relations' => [[
                'related_model' => Addressbook_Model_Contact::class,
                'related_backend' => Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
                'related_id' => $kid->getId(),
                'related_degree' => Tinebase_Model_Relation::DEGREE_CHILD,
                'type' => EventManager_Controller_Registration::RELATION_TYPE_DEPENDANT,
            ], [
                'related_model' => Addressbook_Model_Contact::class,
                'related_backend' => Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
                'related_id' => $colleague->getId(),
                'related_degree' => Tinebase_Model_Relation::DEGREE_SIBLING,
                'type' => 'COLLEAGUE',
            ]],
        ]));
        $this->_cleanupContactIds = array_merge($this->_cleanupContactIds, [$kid->getId(), $colleague->getId()]);

        // anna: no contact of her own - nothing of johanna
        [$accountOwner, $registrations, $dependants] = $this->_getAccountDetails($annaEmail, null);
        self::assertNull($accountOwner, 'contact of another address returned');
        self::assertSame([], $registrations);
        self::assertSame([], $dependants);

        // johanna: her contact (without registrations: the id only, no addressbook data), and her dependants only
        [$accountOwner, $registrations, $dependants] = $this->_getAccountDetails($johannaEmail, null);
        self::assertSame(['id' => $johanna->getId(), 'email' => $johannaEmail], $accountOwner);
        self::assertSame([], $registrations, 'the contact must not be returned as registrations');
        self::assertSame([$kid->getId()], array_column($dependants, 'id'), 'only dependants, no other relations');
        $publicFields = EventManager_Model_ContactFields::getPublicFields();
        self::assertSame([], array_diff(array_keys($dependants[0]), $publicFields));
    }

    protected function _commitTestTransaction(): void
    {
        $this->_testNeedsTransaction();
        $this->_committed = true;
    }

    /**
     * makes the next statement of this db connection that matches $sqlPattern conflict with a concurrent request:
     * right before it, $change changes a row on a second connection (autocommit) - after the read view of the running
     * transaction was created. Its next locking read / update of that row fails with 1020 "Record has changed since
     * last read" (MariaDB innodb_snapshot_isolation) and the database rolls the transaction back, like on a deadlock.
     *
     * Without $snapshotIsolation (MySQL 8, MariaDB < 11.6) the database raises no conflict.
     *
     * @param callable(Zend_Db_Adapter_Abstract): mixed $change
     * @param int $times for the first $times matching statements (e.g. each try of a retry)
     */
    protected function _injectDbConflict(
        string $sqlPattern,
        callable $change,
        bool $snapshotIsolation = true,
        int $times = 1
    ): void {
        $db = Tinebase_Core::getDb();
        try {
            $db->query('SET SESSION innodb_snapshot_isolation = ' . ($snapshotIsolation ? 'ON' : 'OFF'));
        } catch (Zend_Db_Exception $zde) {
            if ($snapshotIsolation) {
                self::markTestSkipped('needs MariaDB >= 10.6.18 (innodb_snapshot_isolation): ' . $zde->getMessage());
            }
        }
        $this->_conflictDb = Tinebase_Core::createAndConfigureDbAdapter(
            Tinebase_Core::getConfig()->database->toArray()
        );
        // the change must not wait long for a lock of the running transaction
        $this->_conflictDb->query('SET SESSION innodb_lock_wait_timeout = 1');

        $this->_dbConflict = ['pattern' => $sqlPattern, 'injected' => 0, 'times' => $times];
        $conflict = &$this->_dbConflict;
        $conflictDb = $this->_conflictDb;
        $this->_originalProfiler = $db->getProfiler();
        $db->setProfiler(new class (function (string $sql) use (&$conflict, $conflictDb, $change) {
            if ($conflict['injected'] >= $conflict['times'] || !preg_match($conflict['pattern'], $sql)) {
                return;
            }
            $conflict['injected']++;
            $change($conflictDb);
        }) extends Zend_Db_Profiler {
            public function __construct(protected Closure $_beforeQuery)
            {
                parent::__construct(false);
            }

            public function queryStart($queryText, $queryType = null)
            {
                ($this->_beforeQuery)((string) $queryText);
                return parent::queryStart($queryText, $queryType);
            }
        });
    }

    /**
     * the update of the statistics of the event on commit (the write of its counters) fails with a database conflict
     * (1020, "Record has changed since last read") - simulated: a concurrent request can't change what the statistics
     * write. The registration locks the event first (_lockEventForRegistration()), and the statistics write only the
     * counters of the event - not the content seq of the container of the events, which a registration of another
     * event increased too (update() of the event)
     */
    protected function _injectDbConflictOnEventStatistics(EventManager_Model_Event $event, int $times = 1): void
    {
        $this->_injectDbConflict(
            '/^UPDATE `' . SQL_TABLE_PREFIX . 'eventmanager_event` SET `' . EventManager_Model_Event::FLD_BOOKED_PLACES
                . '` = .* WHERE .*' . preg_quote($event->getId(), '/') . '/s',
            function () {
                // as Zend_Db_Statement_Pdo throws it
                $message = 'Record has changed since last read in table \'eventmanager_event\'';
                $pdoException = new PDOException('SQLSTATE[HY000]: General error: 1020 ' . $message);
                $pdoException->errorInfo = ['HY000', 1020, $message];
                throw new Zend_Db_Statement_Exception($pdoException->getMessage(), 0, $pdoException);
            },
            false,
            $times
        );
    }

    protected function _assertDbConflictInjected(): void
    {
        self::assertSame($this->_dbConflict['times'] ?? 1, $this->_dbConflict['injected'] ?? 0, 'statements matching '
            . ($this->_dbConflict['pattern'] ?? '-'));
    }

    protected function _removeDbConflict(): void
    {
        if (null === $this->_dbConflict) {
            return;
        }
        $db = Tinebase_Core::getDb();
        $db->setProfiler($this->_originalProfiler ?? false);
        try {
            $db->query('SET SESSION innodb_snapshot_isolation = DEFAULT');
        } catch (Zend_Db_Exception) {
            // MySQL
        }
        $this->_conflictDb?->closeConnection();
        $this->_conflictDb = null;
        $this->_dbConflict = null;
    }

    protected function _setConfig(string $name, $value): void
    {
        $config = EventManager_Config::getInstance();
        if (!array_key_exists($name, $this->_originalConfig)) {
            $this->_originalConfig[$name] = $config->get($name);
        }
        $config->set($name, $value);
    }

    protected function _cleanupCommittedData(): void
    {
        $registrationController = EventManager_Controller_Registration::getInstance();
        foreach ($this->_cleanupEventIds as $eventId) {
            try {
                $registrationIds = $registrationController->search(
                    Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Registration::class, [
                        ['field' => EventManager_Model_Registration::FLD_EVENT_ID, 'operator' => 'equals', 'value' => $eventId],
                    ]),
                    null,
                    false,
                    true
                );
                if (!empty($registrationIds)) {
                    $registrationController->delete($registrationIds);
                }
                EventManager_Controller_Event::getInstance()->delete([$eventId]);
            } catch (Exception $e) {
                Tinebase_Exception::log($e);
            }
        }

        $contactIds = $this->_cleanupContactIds;
        foreach (array_unique($this->_cleanupEmails) as $email) {
            if ($contact = Addressbook_Controller_Contact::getInstance()->getContactByEmail($email)) {
                $contactIds[] = $contact->getId();
                // dependants (minors without email) can't be found by email
                foreach ($this->_getDependantRelations($contact->getId()) as $relation) {
                    $contactIds[] = $relation->related_id;
                }
            }
        }
        if (!empty($contactIds)) {
            $cc = Addressbook_Controller_Contact::getInstance();
            $oldAcl = $cc->doContainerACLChecks(false);
            try {
                $cc->delete(array_unique($contactIds));
            } catch (Exception $e) {
                Tinebase_Exception::log($e);
            } finally {
                $cc->doContainerACLChecks($oldAcl);
            }
        }

        foreach ($this->_originalConfig as $name => $value) {
            EventManager_Config::getInstance()->set($name, $value);
        }
    }

    /************ request helpers *************/

    /**
     * simulates the http request the FastRoute middleware hands to the controller
     *
     * @return array [statusCode, decodedBody]
     */
    protected function _callPublicApi(string $uri, array $body, callable $call): array
    {
        $json = json_encode($body);
        $request = Tinebase_Http_Request::fromString(
            "POST $uri HTTP/1.1\r\n"
            . "Host: localhost\r\n"
            . "Content-Type: application/json\r\n"
            . "Accept: application/json\r\n"
            . 'Content-Length: ' . strlen($json) . "\r\n"
            . "\r\n"
            . $json
        );
        Tinebase_Core::set(Tinebase_Core::REQUEST, $request);

        /** @var \Laminas\Diactoros\Response $response */
        $response = $call();
        $response->getBody()->rewind();

        return [$response->getStatusCode(), json_decode($response->getBody()->getContents(), true)];
    }

    protected function _postRegistration(string $eventId, array $body): array
    {
        return $this->_callPublicApi(
            '/EventManager/register/' . $eventId,
            $body,
            fn() => EventManager_Controller_Registration::getInstance()->publicApiPostRegistration($eventId)
        );
    }

    /**
     * @return array [account owner (or null), registrations, dependants]
     */
    protected function _getAccountDetails(string $email, ?string $eventId): array
    {
        /** @var \Laminas\Diactoros\Response $response */
        $response = EventManager_Controller_Event::getInstance()
            ->publicApiGetAccountDetails($this->_getAccountToken($email), $eventId);
        $response->getBody()->rewind();
        $body = $response->getBody()->getContents();
        self::assertSame(200, $response->getStatusCode(), $body);

        [$owners, $registrations, $dependants] = json_decode($body, true);
        return [$owners[0] ?? null, $registrations, $dependants];
    }

    /**
     * sets the modlog times of a registration and its participant / registrant data
     */
    protected function _setRegistrationTime(string $registrationId, Tinebase_DateTime $time): void
    {
        $db = Tinebase_Core::getDb();
        $times = [
            'creation_time'      => $time->format('Y-m-d H:i:s'),
            'last_modified_time' => $time->format('Y-m-d H:i:s'),
        ];
        $db->update(
            SQL_TABLE_PREFIX . EventManager_Model_Registration::TABLE_NAME,
            $times,
            $db->quoteInto('id = ?', $registrationId)
        );
        $registrantId = $db->fetchOne($db->select()
            ->from(SQL_TABLE_PREFIX . EventManager_Model_Registration::TABLE_NAME, [EventManager_Model_Registration::FLD_REGISTRANT])
            ->where('id = ?', $registrationId));
        $db->update(
            SQL_TABLE_PREFIX . EventManager_Model_Register_Contact::TABLE_NAME,
            $times,
            $db->quoteInto(EventManager_Model_Register_Contact::FLD_REGISTRATION_ID . ' = ?', $registrationId)
            . $db->quoteInto(' OR id = ?', (string) $registrantId)
        );
    }

    protected function _postParentConsentConfirm(string $token, array $body): array
    {
        return $this->_callPublicApi(
            '/EventManager/registration/parentConsent/confirm/' . $token,
            $body,
            fn() => EventManager_Controller_Registration::getInstance()->publicApiPostParentConsentConfirm($token)
        );
    }

    /**
     * token as it is put into the double-opt-in link (/EventManager/view/event/{id}/registration/{token})
     */
    protected function _getAccountToken(string $email): string
    {
        return JWT::encode(
            ['email' => $email],
            EventManager_Config::getInstance()->{EventManager_Config::JWT_SECRET},
            'HS256'
        );
    }

    /**
     * creates the pending consent with publicApiPostParentConsentRequest (registration awaiting the consent) and
     * builds the token of the consent link like the server does, so we don't need to parse the notification mail
     *
     * @return array [token, registrationId]
     */
    protected function _createPendingParentConsent(
        string $eventId,
        string $parentEmail,
        array $contactDetails,
        array $answers = []
    ): array {
        $before = $this->_getPendingRegistrations($eventId)->getArrayOfIds();
        [$status, $data] = $this->_callPublicApi(
            '/EventManager/registration/parentConsent/' . $eventId,
            [
                'token'          => $this->_getAccountToken($this->_getUniqueEmail('minor')),
                'eventId'        => $eventId,
                'parentEmail'    => $parentEmail,
                'contactDetails' => $contactDetails,
                'answers'        => $answers,
            ],
            fn() => EventManager_Controller_Registration::getInstance()->publicApiPostParentConsentRequest($eventId)
        );
        self::assertSame(200, $status, print_r($data, true));

        $new = array_values(array_diff($this->_getPendingRegistrations($eventId)->getArrayOfIds(), $before));
        self::assertCount(1, $new);
        $registrationId = $new[0];

        $token = JWT::encode([
            'eventId'        => $eventId,
            'parentEmail'    => $parentEmail,
            'registrationId' => $registrationId,
            'exp'            => time() + 600,
        ], EventManager_Config::getInstance()->{EventManager_Config::JWT_SECRET}, 'HS256');

        return [$token, $registrationId];
    }

    protected function _getPendingRegistrations(string $eventId): Tinebase_Record_RecordSet
    {
        return EventManager_Controller_Registration::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Registration::class, [
                ['field' => 'event_id', 'operator' => 'equals', 'value' => $eventId],
                ['field' => 'status', 'operator' => 'equals',
                    'value' => EventManager_Model_Registration::STATUS_AWAITING_PARENT_CONSENT],
            ])
        );
    }

    /**
     * @return string[] the ids of all registrations of the event (not deleted)
     */
    protected function _getRegistrationIdsOfEvent(string $eventId): array
    {
        return EventManager_Controller_Registration::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Registration::class, [
                ['field' => 'event_id', 'operator' => 'equals', 'value' => $eventId],
            ]),
            null,
            false,
            true
        );
    }

    protected function _arrivalAnswer(string $text): array
    {
        return $this->_answer('arrival', [Forms_Model_Answer::FLD_VALUE_TEXT => $text]);
    }

    protected function _getArrivalText(string $registrationId): ?string
    {
        return $this->_findAnswer($registrationId, 'arrival')?->{Forms_Model_Answer::FLD_VALUE_TEXT};
    }

    protected function _getOnBehalfBody(string $eventId, string $registrantEmail, array $answers): array
    {
        return [
            'token'             => $this->_getAccountToken($registrantEmail),
            'eventId'           => $eventId,
            'contactDetails'    => $this->_getMinorContactDetails() + ['registration_id' => ''],
            'answers'           => $answers,
            'registrantDetails' => [
                'n_given'          => 'Parent',
                'n_family'         => 'Phpunit',
                'email'            => $registrantEmail,
                'adr_one_locality' => 'Hamburg',
            ],
            'isAlreadyRegistered'     => false,
            'isOnBehalf'              => true,
            'isLegalGuardian'         => true,
            'communicationPreference' => '2',
        ];
    }

    protected function _getSelfRegistrationBody(string $eventId, string $email, array $contactOverrides = []): array
    {
        return [
            'token'          => $this->_getAccountToken($email),
            'eventId'        => $eventId,
            'contactDetails' => array_merge([
                'n_given'          => 'Adult',
                'n_family'         => 'Phpunit',
                'bday'             => $this->_getBday(30),
                'email'            => $email,
                'adr_one_locality' => 'Hamburg',
                'registration_id'  => '',
            ], $contactOverrides),
            'answers'                 => [],
            'registrantDetails'       => [],
            'isAlreadyRegistered'     => false,
            'isOnBehalf'              => false,
            'isLegalGuardian'         => false,
            'communicationPreference' => '1',
        ];
    }

    protected function _getMinorContactDetails(): array
    {
        return [
            'n_given'            => 'Kid',
            'n_family'           => 'Phpunit',
            'bday'               => $this->_getBday(8),
            'adr_one_street'     => 'Teststr. 1',
            'adr_one_postalcode' => '20095',
            'adr_one_locality'   => 'Hamburg',
        ];
    }

    protected function _getBday(int $age): string
    {
        return (new DateTime('today'))->modify("-$age years")->modify('-1 day')->format('Y-m-d');
    }

    protected function _getUniqueEmail(string $prefix): string
    {
        $email = strtolower($prefix . '.' . Tinebase_Record_Abstract::generateUID(8) . '@phpunit.example.org');
        $this->_cleanupEmails[] = $email;
        return $email;
    }

    protected function _translate(string $msg): string
    {
        return Tinebase_Translation::getTranslation(EventManager_Config::APP_NAME)->_($msg);
    }

    protected function _postDeregistration(string $eventId, string $token, ?string $registrationId): array
    {
        return $this->_callPublicApi(
            '/EventManager/deregistration/' . $eventId . '/' . $token . '/' . $registrationId,
            [],
            fn() => EventManager_Controller_Registration::getInstance()
                ->publicApiPostDeregistration($eventId, $token, $registrationId)
        );
    }

    /************ file helpers *************/

    protected function _getDeregisteredName(): string
    {
        return $this->_translate('Deregistered');
    }

    /************ assertion helpers *************/

    protected function _getRegisterContact(string $registrationId, string $type): EventManager_Model_Register_Contact
    {
        if (EventManager_Model_Registration::FLD_REGISTRANT === $type) {
            // shared by the registrations of the event the registrant registered
            $contact = EventManager_Controller_Registration::getInstance()->get($registrationId)
                ->{EventManager_Model_Registration::FLD_REGISTRANT};
            self::assertInstanceOf(EventManager_Model_Register_Contact::class, $contact,
                "no $type found for registration $registrationId");
            return $contact;
        }
        $contact = EventManager_Controller_Register_Contact::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Register_Contact::class, [
                ['field' => EventManager_Model_Register_Contact::FLD_REGISTRATION_ID, 'operator' => 'equals', 'value' => $registrationId],
                ['field' => EventManager_Model_Register_Contact::FLD_REGISTRATION_TYPE, 'operator' => 'equals', 'value' => $type],
            ])
        )->getFirstRecord();
        self::assertNotNull($contact, "no $type found for registration $registrationId");
        return $contact;
    }

    protected function _getId($value): ?string
    {
        if ($value instanceof Tinebase_Record_Interface) {
            return (string) $value->getId();
        }
        if (is_array($value)) {
            return isset($value['id']) ? (string) $value['id'] : null;
        }
        return $value === null ? null : (string) $value;
    }

    /**
     * @return array<array{to: string[], cc: string[]}> the recipients of the mails sent since flushMailer()
     */
    protected function _getMailRecipients(): array
    {
        $addresses = fn(array $header) => array_values(array_filter(array_map(
            fn($value) => is_string($value) && preg_match('/[^\s<>"]+@[^\s<>"]+/', $value, $match)
                ? strtolower($match[0])
                : null,
            $header
        )));
        return array_map(fn(Zend_Mail $mail) => [
            'to' => $addresses($mail->getHeaders()['To'] ?? []),
            'cc' => $addresses($mail->getHeaders()['Cc'] ?? []),
        ], self::getMessages());
    }

    protected function _getDependantRelations(string $guardianContactId): Tinebase_Record_RecordSet
    {
        return Tinebase_Relations::getInstance()->getRelations(
            Addressbook_Model_Contact::class,
            Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
            $guardianContactId,
            null,
            [EventManager_Controller_Registration::RELATION_TYPE_DEPENDANT],
            true
        );
    }

    /**
     * asserts the participant is linked to a contact that is a dependant (child) of the guardian contact
     */
    protected function _assertDependantContact(
        string $guardianContactId,
        EventManager_Model_Register_Contact $participant
    ): Addressbook_Model_Contact {
        $dependantId = $participant->{EventManager_Model_Register_Contact::FLD_ORIGINAL_ID};
        self::assertNotEmpty($dependantId, 'participant without email is not linked to a dependant contact');
        self::assertNotSame($guardianContactId, $dependantId, 'participant must not be linked to the guardian');

        $relation = $this->_getDependantRelations($guardianContactId)->filter('related_id', $dependantId)
            ->getFirstRecord();
        self::assertNotNull($relation, 'no dependant relation from guardian to participant contact');
        self::assertSame(Addressbook_Model_Contact::class, $relation->related_model);
        self::assertSame(Tinebase_Model_Relation::DEGREE_CHILD, $relation->related_degree);

        $cc = Addressbook_Controller_Contact::getInstance();
        $oldAcl = $cc->doContainerACLChecks(false);
        try {
            return $cc->get($dependantId);
        } finally {
            $cc->doContainerACLChecks($oldAcl);
        }
    }

    /**
     * places of the choice "breakfast" (10 places)
     */
    protected function _assertBookedPlaces(int $expectedBooked): void
    {
        $choice = $this->_getChoice();
        self::assertEquals($expectedBooked, (int) $choice->{Forms_Model_Choice::FLD_BOOKED_PLACES});
        self::assertEquals(10 - $expectedBooked, $choice->getAvailablePlaces());
    }

    protected function _assertEventBookedPlaces(string $eventId, int $expectedBooked): void
    {
        $event = EventManager_Controller_Event::getInstance()->get($eventId);
        self::assertEquals($expectedBooked, (int) $event->{EventManager_Model_Event::FLD_BOOKED_PLACES});
        self::assertEquals(50 - $expectedBooked, (int) $event->{EventManager_Model_Event::FLD_AVAILABLE_PLACES});
    }

    /**
     * @return Zend_Mail[]
     */
    protected function _getMessagesTo(string $email): array
    {
        return array_values(array_filter(
            self::getMessages(),
            fn(Zend_Mail $mail) => in_array($email, array_map('strtolower', $mail->getRecipients()), true)
        ));
    }

    protected function _assertNoRegistrations(EventManager_Model_Event $event): void
    {
        $event = EventManager_Controller_Event::getInstance()->get($event->getId());
        self::assertCount(0, $event->{EventManager_Model_Event::FLD_REGISTRATIONS} ?: []);
    }

    /************ fixture helpers (same as EventManager_ControllerTest) *************/

    /**
     * an event with a form (see EventManager_FormTestTrait)
     */
    protected function _createEventWithForm(
        bool $withFiles = false,
        ?int $breakfastPlaces = 10,
        bool $arrivalRequired = false
    ): EventManager_Model_Event {
        $event = $this->_getEvent();
        $event->{EventManager_Model_Event::FLD_FORM} = $this->_getFormData($withFiles, $breakfastPlaces, $arrivalRequired);
        $event = EventManager_Controller_Event::getInstance()->create($event);
        $this->_cleanupEventIds[] = $event->getId();
        return $event;
    }

    protected function _getEvent(): EventManager_Model_Event
    {
        $location = Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
            'n_family'           => 'test location',
            'adr_one_street'     => 'test Str. 1',
            'adr_one_postalcode' => '1234',
            'adr_one_locality'   => 'Test City',
        ]));
        $this->_cleanupContactIds[] = $location->getId();

        $config = EventManager_Config::getInstance();
        $containerId = EventManager_Setup_Initialize::_getOrCreateSharedEventContainer(
            $config->get(EventManager_Config::EVENT_SHARED_CONTAINER_NAME),
            EventManager_Model_Event::class,
            EventManager_Config::APP_NAME
        )->getId();

        return new EventManager_Model_Event([
            'container_id'     => $containerId,
            'name'             => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE => 'de',
                EventManager_Model_EventLocalization::FLD_TEXT     => 'phpunit public api event '
                    . Tinebase_Record_Abstract::generateUID(8),
            ]],
            'start'            => Tinebase_DateTime::now()->addMonth(1),
            'end'              => Tinebase_DateTime::now()->addMonth(1)->addDay(2),
            'location'         => $location,
            'type'             => $config->get(EventManager_Config::EVENT_TYPE)->records->getById('1'),
            'status'           => $config->get(EventManager_Config::EVENT_STATUS)->records->getById('1'),
            'fee'              => 0,
            'total_places'     => 50,
            'booked_places'    => 0,
            'available_places' => 50,
            'double_opt_in'    => false,
            'registrations'    => [],
            'appointments'     => [],
            'description'      => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE => 'de',
                EventManager_Model_EventLocalization::FLD_TEXT     => 'description phpunit public api event',
            ]],
            'is_live'          => true,
        ], true);
    }
}
