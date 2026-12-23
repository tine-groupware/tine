<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     EventManager
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2025-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 *
 */

/**
 * class for EventManager initialization
 *
 * @package     Setup
 */
class EventManager_Setup_DemoData extends Tinebase_Setup_DemoData_Abstract
{
    /**
     * holds the instance of the singleton
     *
     * @var EventManager_Setup_DemoData
     */
    private static $_instance = null;

    /**
     * the application name to work on
     *
     * @var string
     */
    protected $_appName = EventManager_Config::APP_NAME;

    /**
     * required apps
     *
     * @var array
     */
    protected static array $_requiredApplications = ['Admin','Addressbook'];

    /**
     * models to work on
     * @var array
     */
    protected $_models = [
        EventManager_Model_Event::MODEL_NAME_PART,
        EventManager_Model_Registration::MODEL_NAME_PART,
        EventManager_Model_Appointment::MODEL_NAME_PART,
    ];

    /**
     * the constructor
     *
     */
    public function __construct()
    {
    }

    /**
     * this is required for other applications needing demo data of this application
     * if this returns true, this demodata has been run already
     *
     * @return boolean
     */
    public static function hasBeenRun()
    {
        $filter =  Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            EventManager_Model_Event::class,
            [
                [
                    'field' => EventManager_Model_Event::FLD_IS_TEMPLATE,
                    'operator' => 'equals',
                    'value' => false
                ],
            ],
        );
        $events = EventManager_Controller_Event::getInstance()->searchCount($filter);
        return $events > 1;
    }

    /**
     * the singleton pattern
     *
     * @return EventManager_Setup_DemoData
     */
    public static function getInstance()
    {
        if (self::$_instance === null) {
            self::$_instance = new self();
        }

        return self::$_instance;
    }

    /**
     * unsets the instance to save memory, be aware that hasBeenRun still needs to work after unsetting!
     *
     */
    public function unsetInstance()
    {
        if (self::$_instance !== null) {
            self::$_instance = null;
        }
    }

    /**
     * @see Tinebase_Setup_DemoData_Abstract
     */
    protected function _onCreate()
    {
        // the demo data are created in the shared folders, whatever the grants of the user who creates them
        $restoreAcl = EventManager_Controller::setAclChecks(false);
        try {
            $this->_createEvents();
        } finally {
            $restoreAcl();
        }
        //$this->_createCustomfields(); // if necessary uncomment
    }

    protected function _createEvents()
    {
        $containerName = EventManager_Config::getInstance()->get(EventManager_Config::EVENT_SHARED_CONTAINER_NAME);
        $container = Tinebase_Container::getInstance()->getContainerByName(
            EventManager_Model_Event::class,
            $containerName,
            Tinebase_Model_Container::TYPE_SHARED,
        );

        // no JWT secret here: the installation has its own random one (a fixed one would be public)

        $locationRecord = $this->getLocation(
            'Familienferienstätte St. Ursula',
            'Ribnitzer Str. 1',
            '18181',
            'Graal-Müritz'
        );

        $event_type = EventManager_Config::getInstance()->get(EventManager_Config::EVENT_TYPE)->records->getById('1');
        $event_status = EventManager_Config::getInstance()->get(EventManager_Config::EVENT_STATUS)
            ->records->getById('1');

        //appointments
        $appointment_status = EventManager_Config::getInstance()->get(EventManager_Config::APPOINTMENT_STATUS)
            ->records->getById('1');

        //contact_fields
        $defaultContactFields = $this->_getDefaultContactFields();

        EventManager_Controller_Event::getInstance()->create(new EventManager_Model_Event([
            EventManager_Model_Event::FLD_CONTAINER_ID                  => $container->getId(),
            EventManager_Model_Event::FLD_NAME                          => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE => 'de',
                EventManager_Model_EventLocalization::FLD_TEXT => 'Familienexerzitien 2027'
            ]],
            EventManager_Model_Event::FLD_START                         => new Tinebase_DateTime("2027-10-20 17:00:00"),
            EventManager_Model_Event::FLD_END                           => new Tinebase_DateTime("2027-10-24 13:00:00"),
            EventManager_Model_Event::FLD_REGISTRATION_POSSIBLE_UNTIL   => new Tinebase_DateTime("2027-09-21"),
            EventManager_Model_Event::FLD_LOCATION_RECORD               => $locationRecord,
            EventManager_Model_Event::FLD_TYPE                          => $event_type,
            EventManager_Model_Event::FLD_STATUS                        => $event_status,
            EventManager_Model_Event::FLD_FEE                           => '',
            EventManager_Model_Event::FLD_TOTAL_PLACES                  => 39,
            EventManager_Model_Event::FLD_BOOKED_PLACES                 => '',
            EventManager_Model_Event::FLD_AVAILABLE_PLACES              => '',
            EventManager_Model_Event::FLD_PARTICIPANT_CONTACT_FIELDS    => $defaultContactFields,
            EventManager_Model_Event::FLD_REGISTRANT_CONTACT_FIELDS     => $defaultContactFields,
            EventManager_Model_Event::FLD_FORM                          => $this->_formData(
                'Familienexerzitien 2027',
                [$this->_getCostsFormItem(false)]
            ),
            EventManager_Model_Event::FLD_REGISTRATIONS                 => [],
            EventManager_Model_Event::FLD_APPOINTMENTS                  => [],
            EventManager_Model_Event::FLD_DESCRIPTION                   => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE => 'de',
                EventManager_Model_EventLocalization::FLD_TEXT => 'Wir laden Sie herzlich zu unseren Familienexerzitien im Erzbistum Hamburg ein!
                HIER EINIGE STICHWORTE, WAS SIE ERWARTET
                Die Familienexerzitien richten sich an alle Familien – Eltern mit Kindern, Ein-Eltern-Familien, Patchworkfamilien und 
                Kinder mit ihren Großeltern oder Pat_innen –, die sich eine Auszeit vom Alltag nehmen möchten, um Zeit füreinander und für den eigenen Glauben zu finden.
                
                IN DIESEM JAHR STEHEN DIE FAMILIENEXERZITIEN UNTER DEM TITEL „ICH SEGNE DICH UND DU SOLLST EIN SEGEN SEIN“.
                Diese Zusage gibt Gott Abraham mit auf den Weg, als er seine Heimat verlässt und in das verheißene Land aufbricht.
                Wir können diese Zusage Gottes aber auch für uns selbst hören, wenn wir daran denken, dass Gott die ganze Schöpfung segnet.
                Aus dem Segen Gottes dürfen wir leben und Kraft schöpfen. Dadurch gestärkt können wir zum Segen für andere werden.
                Während der Familienexerzitien soll uns das Thema „Segen“ begleiten. Wir schauen, welchen Segen wir im Leben schon empfangen haben.
                Welcher Segen ist ausgeblieben? Wie kann ich zum Segen werden?
                
                KINDER UND ERWACHSENE – PERSÖNLICH UND IN DER FAMILIE GLAUBEN
                Die Familien werden Zeit zur gemeinsamen Gestaltung haben. Darüber hinaus wird es Zeitfenster geben,
                in denen sich die Kinder in Begleitung von qualifizierten Betreuungspersonen dem Thema der Woche altersgerecht nähern.
                Die Erwachsenen haben Zeit zum Austausch, zur Vertiefung und zum Gebet.
                
                
                ### Geplanter Verlauf
                
                Montag, 20. Oktober, ab 17 Uhr
                
                * Ankommen, Zimmerbezug, Kennenlernen
                
                Dienstag, 21. Oktober, bis Donnerstag, 23. Oktober
                
                * Morgenimpuls
                * gemeinsames Frühstück
                * Zeit für die Erwachsenen und die Kinder unter sich
                * Mittagsgebet
                * gemeinsames Mittagessen
                * freie Gestaltungszeit für die Familie
                * Kaffeetrinken
                * Zeit für die Erwachsenen und die Kinder unter sich (am Donnerstag gemeinsame Zeit)
                * gemeinsames Abendessen
                * Gute-Nacht-Geschichte und Segen
                * gemütlicher Ausklang des Tages
                
                Freitag, 24. Oktober
                
                * Abschluss der Exerzitien
                * Reflexion und Abreise nach dem Mittagessen
                
                Nach Ihrer Anmeldung erhalten Sie von uns eine Rechnung mit dem genauen Preis und den Zahlungsinformationen.
                
                Ausfallgebühren:
                
                * Ab 4 Wochen vor der Veranstaltung: 40 % des Teilnehmendenbetrags
                * Ab 2 Wochen vor der Veranstaltung: 70 % des Teilnehmendenbetrags
                
                ### Zusatzinformationen
                
                Da die Anzahl der Teilnehmenden begrenzt ist, bitten wir Sie, sich frühzeitig anzumelden.
                Für alle Fragen rund um die Familienexerzitien melden Sie sich gern bei:
                Christoph Riethmüller; Telefon: 0151 65020455; christoph.riethmueller@erzbistum-hamburg.org'
            ]],
        ]));

        // event 2
        EventManager_Controller_Event::getInstance()->create(new EventManager_Model_Event([
            EventManager_Model_Event::FLD_CONTAINER_ID                  => $container->getId(),
            EventManager_Model_Event::FLD_NAME                          => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE => 'de',
                EventManager_Model_EventLocalization::FLD_TEXT => 'Ausbildungskurs für Gottesdienstbeauftragte',
            ]],
            EventManager_Model_Event::FLD_START                         => new Tinebase_DateTime("2025-09-16 13:00:00"),
            EventManager_Model_Event::FLD_END                           => new Tinebase_DateTime("2025-09-18 13:00:00"),
            EventManager_Model_Event::FLD_REGISTRATION_POSSIBLE_UNTIL   => new Tinebase_DateTime("2025-09-15"),
            EventManager_Model_Event::FLD_LOCATION_RECORD                      => '',
            EventManager_Model_Event::FLD_TYPE                          => $event_type,
            EventManager_Model_Event::FLD_STATUS                        => $event_status,
            EventManager_Model_Event::FLD_FEE                           => 250,
            EventManager_Model_Event::FLD_TOTAL_PLACES                  => 10,
            EventManager_Model_Event::FLD_BOOKED_PLACES                 => '',
            EventManager_Model_Event::FLD_AVAILABLE_PLACES              => '',
            EventManager_Model_Event::FLD_PARTICIPANT_CONTACT_FIELDS    => $defaultContactFields,
            EventManager_Model_Event::FLD_REGISTRANT_CONTACT_FIELDS     => $defaultContactFields,
            EventManager_Model_Event::FLD_REGISTRATIONS                 => [],
            EventManager_Model_Event::FLD_APPOINTMENTS                  => [],
            EventManager_Model_Event::FLD_DESCRIPTION                   => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE => 'de',
                EventManager_Model_EventLocalization::FLD_TEXT => 'Das gottesdienstliche Leben hat seit dem II. Vatikanischen Konzil eine grundlegende Veränderung erfahren - mit ihr auch die Rolle der Gläubigen, da das Konzil eine volle, bewusste und tätige Teilnahme an den liturgischen Feiern unterstützt, wie sie das Wesen der Liturgie selbst verlangt und zu der das christliche Volk - kraft der Taufe - berechtigt und verpflichtet ist. (SC 14)

                Anmeldung:
                
                Dieser Kompaktkurs richtet sich an Ehrenamtliche, die sich im Bereich der Liturgie bereits engagieren... z.B. als Kommunionhelfer_innen oder Küster_innen. 
                
                Die Teilnahme am gesamten Ausbildungskurs ist Voraussetzung für die Beauftragung.
                Bei der Anmeldung sind folgende Unterlagen abzugeben:
                - schriftliche Bestätigung des Pfarrers (nach vorheriger Rücksprache mit Pfarrpastoralrat)
                - kurzes Motivationsschreiben
                
                Das Mindestalter beträgt 25 Jahre (Jüngere Interessierte melden sich bitte im Referat Liturgie).
                Die Teilnehmer_innen müssen im Besitz der kirchlichen Rechte sein, getauft und gefirmt, sowie in Familie, Gemeinde und Beruf bewährt sein.'
            ]],
        ]));

        // event 3

        $locationRecord = $this->getLocation(
            'St. Ansgarhaus',
            'Schmilinskystraße 78',
            '20099',
            'Hamburg'
        );

        EventManager_Controller_Event::getInstance()->create(new EventManager_Model_Event([
            EventManager_Model_Event::FLD_CONTAINER_ID                  => $container->getId(),
            EventManager_Model_Event::FLD_NAME                          => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE => 'de',
                EventManager_Model_EventLocalization::FLD_TEXT => 'Modul 1'
            ]],
            EventManager_Model_Event::FLD_START                         => new Tinebase_DateTime("2027-10-17 18:00:00"),
            EventManager_Model_Event::FLD_END                           => new Tinebase_DateTime("2027-10-18 18:00:00"),
            EventManager_Model_Event::FLD_REGISTRATION_POSSIBLE_UNTIL   => new Tinebase_DateTime("2027-09-15"),
            EventManager_Model_Event::FLD_LOCATION_RECORD               => $locationRecord,
            EventManager_Model_Event::FLD_TYPE                          => $event_type,
            EventManager_Model_Event::FLD_STATUS                        => $event_status,
            EventManager_Model_Event::FLD_FEE                           => '',
            EventManager_Model_Event::FLD_TOTAL_PLACES                  => 13,
            EventManager_Model_Event::FLD_BOOKED_PLACES                 => '',
            EventManager_Model_Event::FLD_AVAILABLE_PLACES              => '',
            EventManager_Model_Event::FLD_PARTICIPANT_CONTACT_FIELDS    => $defaultContactFields,
            EventManager_Model_Event::FLD_REGISTRANT_CONTACT_FIELDS     => $defaultContactFields,
            EventManager_Model_Event::FLD_REGISTRATIONS                 => [],
            EventManager_Model_Event::FLD_APPOINTMENTS                  => [],
            EventManager_Model_Event::FLD_DESCRIPTION                   => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE => 'de',
                EventManager_Model_EventLocalization::FLD_TEXT => 'folgt.'
            ]],
        ]));


        // event 4

        $locationRecord = $this->getLocation(
            'Kloster Nütschau',
            'Schloßstraße 26',
            '23843',
            'Travenbrück'
        );

        EventManager_Controller_Event::getInstance()->create(new EventManager_Model_Event([
            EventManager_Model_Event::FLD_CONTAINER_ID                  => $container->getId(),
            EventManager_Model_Event::FLD_NAME                          => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE => 'de',
                EventManager_Model_EventLocalization::FLD_TEXT => 'Modul 2'
            ]],
            EventManager_Model_Event::FLD_START                         => new Tinebase_DateTime("2027-11-07 18:00:00"),
            EventManager_Model_Event::FLD_END                           => new Tinebase_DateTime("2027-11-09 18:00:00"),
            EventManager_Model_Event::FLD_LOCATION_RECORD               => $locationRecord,
            EventManager_Model_Event::FLD_TYPE                          => $event_type,
            EventManager_Model_Event::FLD_STATUS                        => $event_status,
            EventManager_Model_Event::FLD_FEE                           => '',
            EventManager_Model_Event::FLD_TOTAL_PLACES                  => 13,
            EventManager_Model_Event::FLD_BOOKED_PLACES                 => '',
            EventManager_Model_Event::FLD_AVAILABLE_PLACES              => '',
            EventManager_Model_Event::FLD_PARTICIPANT_CONTACT_FIELDS    => $defaultContactFields,
            EventManager_Model_Event::FLD_REGISTRANT_CONTACT_FIELDS     => $defaultContactFields,
            EventManager_Model_Event::FLD_REGISTRATIONS                 => [],
            EventManager_Model_Event::FLD_APPOINTMENTS                  => [],
            EventManager_Model_Event::FLD_DESCRIPTION                   => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE => 'de',
                EventManager_Model_EventLocalization::FLD_TEXT => 'folgt.',
            ]],
        ]));

        // event 5

        $locationRecord = $this->getLocation(
            'St. Ansgarhaus',
            'Schmilinskystraße 78',
            '20099',
            'Hamburg'
        );

        EventManager_Controller_Event::getInstance()->create(new EventManager_Model_Event([
            EventManager_Model_Event::FLD_CONTAINER_ID                  => $container->getId(),
            EventManager_Model_Event::FLD_NAME                          => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE => 'de',
                EventManager_Model_EventLocalization::FLD_TEXT => 'Modul 3'
            ]],
            EventManager_Model_Event::FLD_START                         => new Tinebase_DateTime("2027-10-17 15:00:00"),
            EventManager_Model_Event::FLD_END                           => new Tinebase_DateTime("2027-10-18 16:00:00"),
            EventManager_Model_Event::FLD_LOCATION_RECORD               => $locationRecord,
            EventManager_Model_Event::FLD_TYPE                          => $event_type,
            EventManager_Model_Event::FLD_STATUS                        => $event_status,
            EventManager_Model_Event::FLD_FEE                           => '',
            EventManager_Model_Event::FLD_TOTAL_PLACES                  => 13,
            EventManager_Model_Event::FLD_BOOKED_PLACES                 => '',
            EventManager_Model_Event::FLD_AVAILABLE_PLACES              => '',
            EventManager_Model_Event::FLD_PARTICIPANT_CONTACT_FIELDS    => $defaultContactFields,
            EventManager_Model_Event::FLD_REGISTRANT_CONTACT_FIELDS     => $defaultContactFields,
            EventManager_Model_Event::FLD_REGISTRATIONS                 => [],
            EventManager_Model_Event::FLD_APPOINTMENTS                  => [],
            EventManager_Model_Event::FLD_DESCRIPTION                   => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE => 'de',
                EventManager_Model_EventLocalization::FLD_TEXT => 'folgt.'
            ]],
        ]));

        // event 6
        EventManager_Controller_Event::getInstance()->create(new EventManager_Model_Event([
            EventManager_Model_Event::FLD_CONTAINER_ID                  => $container->getId(),
            EventManager_Model_Event::FLD_NAME                          => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE => 'de',
                EventManager_Model_EventLocalization::FLD_TEXT => 'Gesänge für die Advents- und Weihnachtszeit'
            ]],
            EventManager_Model_Event::FLD_START                         => new Tinebase_DateTime("2027-11-08 10:00:00"),
            EventManager_Model_Event::FLD_END                           => new Tinebase_DateTime("2027-11-08 17:00:00"),
            EventManager_Model_Event::FLD_REGISTRATION_POSSIBLE_UNTIL   => new Tinebase_DateTime("2027-09-15"),
            EventManager_Model_Event::FLD_LOCATION_RECORD               => '',
            EventManager_Model_Event::FLD_TYPE                          => $event_type,
            EventManager_Model_Event::FLD_STATUS                        => $event_status,
            EventManager_Model_Event::FLD_FEE                           => '',
            EventManager_Model_Event::FLD_TOTAL_PLACES                  => 20,
            EventManager_Model_Event::FLD_BOOKED_PLACES                 => '',
            EventManager_Model_Event::FLD_AVAILABLE_PLACES              => '',
            EventManager_Model_Event::FLD_PARTICIPANT_CONTACT_FIELDS    => $defaultContactFields,
            EventManager_Model_Event::FLD_REGISTRANT_CONTACT_FIELDS     => $defaultContactFields,
            EventManager_Model_Event::FLD_REGISTRATIONS                 => [],
            EventManager_Model_Event::FLD_APPOINTMENTS                  => [],
            EventManager_Model_Event::FLD_DESCRIPTION                   => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE => 'de',
                EventManager_Model_EventLocalization::FLD_TEXT => 'In der Messfeier gibt es vielfältige Einsatzmöglichkeiten für eine Kantorin / einen Kantor bzw. eine kl. Ansingegruppe / Schola.
                Für die Advents- und Weihnachtszeit werden Wechselgesänge aus dem Gebet- und Gesangbuch GOTTESLOB erarbeitet und Gestaltungsmöglichkeiten aus dem 
                - Münchener Kantorale, 
                - den Freiburger Kantorenbüchern, 
                - dem St. Galler Kantorenbuch 
                und aus weiteren Materialien vorgestellt.'
            ]],
        ]));

        // event 7
        EventManager_Controller_Event::getInstance()->create(new EventManager_Model_Event([
            EventManager_Model_Event::FLD_CONTAINER_ID                  => $container->getId(),
            EventManager_Model_Event::FLD_NAME                          => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE => 'de',
                EventManager_Model_EventLocalization::FLD_TEXT => 'Eingeladen zum Fest des Glaubens'
            ]],
            EventManager_Model_Event::FLD_START                         => new Tinebase_DateTime("2027-11-20 19:30:00"),
            EventManager_Model_Event::FLD_END                           => new Tinebase_DateTime("2027-11-20 21:30:00"),
            EventManager_Model_Event::FLD_REGISTRATION_POSSIBLE_UNTIL   => new Tinebase_DateTime("2027-11-20"),
            EventManager_Model_Event::FLD_LOCATION_RECORD               => '',
            EventManager_Model_Event::FLD_TYPE                          => $event_type,
            EventManager_Model_Event::FLD_STATUS                        => $event_status,
            EventManager_Model_Event::FLD_FEE                           => '',
            EventManager_Model_Event::FLD_TOTAL_PLACES                  => 20,
            EventManager_Model_Event::FLD_BOOKED_PLACES                 => '',
            EventManager_Model_Event::FLD_AVAILABLE_PLACES              => '',
            EventManager_Model_Event::FLD_PARTICIPANT_CONTACT_FIELDS    => $defaultContactFields,
            EventManager_Model_Event::FLD_REGISTRANT_CONTACT_FIELDS     => $defaultContactFields,
            EventManager_Model_Event::FLD_REGISTRATIONS                 => [],
            EventManager_Model_Event::FLD_APPOINTMENTS                  => [],
            EventManager_Model_Event::FLD_DESCRIPTION                   => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE => 'de',
                EventManager_Model_EventLocalization::FLD_TEXT => 'Herzliche Einladung zu einem nächsten Online-Abend zum Thema "Familiengottesdienste".
                Heute im Mittelpunkt: der Eröffnungsteil. Was kann man da eigentlich machen - was darf ich und welche Ideen gibt es dazu? 
                Eine Veranstaltung des Netzwerks "Kindergottesdienst katholisch" 
                www.kindergottesdienst-katholisch.de'
            ]],
        ]));

        // event 8
        EventManager_Controller_Event::getInstance()->create(new EventManager_Model_Event([
            EventManager_Model_Event::FLD_CONTAINER_ID                  => $container->getId(),
            EventManager_Model_Event::FLD_NAME                          => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE => 'de',
                EventManager_Model_EventLocalization::FLD_TEXT => 'Religiöse Vielfalt in der Kita religionssensibel begegnen'
            ]],
            EventManager_Model_Event::FLD_START                         => new Tinebase_DateTime("2027-11-08 00:00:00"),
            EventManager_Model_Event::FLD_END                           => new Tinebase_DateTime("2027-11-08 23:45:00"),
            EventManager_Model_Event::FLD_REGISTRATION_POSSIBLE_UNTIL   => new Tinebase_DateTime("2027-09-15"),
            EventManager_Model_Event::FLD_LOCATION_RECORD               => '',
            EventManager_Model_Event::FLD_TYPE                          => $event_type,
            EventManager_Model_Event::FLD_STATUS                        => $event_status,
            EventManager_Model_Event::FLD_FEE                           => '',
            EventManager_Model_Event::FLD_TOTAL_PLACES                  => 20,
            EventManager_Model_Event::FLD_BOOKED_PLACES                 => '',
            EventManager_Model_Event::FLD_AVAILABLE_PLACES              => '',
            EventManager_Model_Event::FLD_PARTICIPANT_CONTACT_FIELDS    => $defaultContactFields,
            EventManager_Model_Event::FLD_REGISTRANT_CONTACT_FIELDS     => $defaultContactFields,
            EventManager_Model_Event::FLD_REGISTRATIONS                 => [],
            EventManager_Model_Event::FLD_APPOINTMENTS                  => [],
            EventManager_Model_Event::FLD_DESCRIPTION                   => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE => 'de',
                EventManager_Model_EventLocalization::FLD_TEXT => 'Unsere katholischen Kitas sind in der heutigen Zeit in vielen Bereichen heterogen.
                Uns begegnen Familien in verschiedenen Beziehungsformen, aus unterschiedlichen Milieus und aus unterschiedlichen Religionen.
                
                Dieser Selbstlernkurs soll besonders für den letzten Punkt sensibilisieren. Die große Frage dabei ist:
                Wie gehen wir respektvoll und religionssensibel mit den unterschiedlichen Religions- und Glaubensformen in unserer Kita um,
                ohne das katholische, das christliche Profil zu verwässern?
                
                Dafür ist sowohl eine Kenntnis der Situation vor Ort,
                ein Grundwissen zu den unterschiedlichen Religionen und eine Vergewisserung des eigenen Glaubens notwendig.
                Und das soll Ihnen dieser Kurs auch bieten. Hinzukommt die intensive Auseinandersetzung mit unterschiedlichen Schwerpunkten,
                die zum praktischen Umsetzen von Ideen in der eigenen Kita führen soll.'
            ]],
        ]));

        // event 9
        EventManager_Controller_Event::getInstance()->create(new EventManager_Model_Event([
            EventManager_Model_Event::FLD_CONTAINER_ID                  => $container->getId(),
            EventManager_Model_Event::FLD_NAME                          => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE => 'de',
                EventManager_Model_EventLocalization::FLD_TEXT => 'Katholisch werden'
            ]],
            EventManager_Model_Event::FLD_START                         => new Tinebase_DateTime("2027-10-13 09:30:00"),
            EventManager_Model_Event::FLD_END                           => new Tinebase_DateTime("2027-10-16 19:30:00"),
            EventManager_Model_Event::FLD_REGISTRATION_POSSIBLE_UNTIL   => new Tinebase_DateTime("2027-10-12"),
            EventManager_Model_Event::FLD_LOCATION_RECORD               => $locationRecord,
            EventManager_Model_Event::FLD_TYPE                          => $event_type,
            EventManager_Model_Event::FLD_STATUS                        => $event_status,
            EventManager_Model_Event::FLD_FEE                           => 5,
            EventManager_Model_Event::FLD_TOTAL_PLACES                  => 20,
            EventManager_Model_Event::FLD_BOOKED_PLACES                 => '',
            EventManager_Model_Event::FLD_AVAILABLE_PLACES              => '',
            EventManager_Model_Event::FLD_PARTICIPANT_CONTACT_FIELDS    => $defaultContactFields,
            EventManager_Model_Event::FLD_REGISTRANT_CONTACT_FIELDS     => $defaultContactFields,
            EventManager_Model_Event::FLD_FORM                          => $this->_formData(
                'Katholisch werden',
                $this->_getKatholischWerdenFormItems()
            ),
            EventManager_Model_Event::FLD_REGISTRATIONS                 => [],
            EventManager_Model_Event::FLD_APPOINTMENTS                  => [
                [
                    EventManager_Model_Appointment::FLD_SESSION_NUMBER => 1,
                    EventManager_Model_Appointment::FLD_SESSION_DATE => new Tinebase_DateTime("2027-10-13 00:00:00"),
                    EventManager_Model_Appointment::FLD_START_TIME => new Tinebase_DateTime("2027-10-13 11:30:00"),
                    EventManager_Model_Appointment::FLD_END_TIME => new Tinebase_DateTime("2027-10-13 14:00:00"),
                    EventManager_Model_Appointment::FLD_STATUS => $appointment_status,
                    EventManager_Model_Appointment::FLD_DESCRIPTION => 'Was bedeutet es, katholisch zu sein? Wie läuft der Eintritt in die katholische Kirche ab?',
                ],
                [
                    EventManager_Model_Appointment::FLD_SESSION_NUMBER => 2,
                    EventManager_Model_Appointment::FLD_SESSION_DATE => new Tinebase_DateTime("2027-10-16 00:00:00"),
                    EventManager_Model_Appointment::FLD_START_TIME => new Tinebase_DateTime("2027-10-16 17:00:00"),
                    EventManager_Model_Appointment::FLD_END_TIME => new Tinebase_DateTime("2027-10-16 19:30:00"),
                    EventManager_Model_Appointment::FLD_STATUS => $appointment_status,
                    EventManager_Model_Appointment::FLD_DESCRIPTION => 'Welche Werte, Rituale und Feste prägen den katholischen Glauben? Wie kann ich meinen eigenen Glaubensweg gestalten?',
                ],
            ],
            EventManager_Model_Event::FLD_DESCRIPTION                   => [[
                EventManager_Model_EventLocalization::FLD_LANGUAGE => 'de',
                EventManager_Model_EventLocalization::FLD_TEXT => '„Katholisch werden“ ist eine offene Veranstaltung für alle, die sich für den katholischen Glauben interessieren, Fragen zur Kirche haben oder darüber nachdenken, selbst den Schritt in die katholische Gemeinschaft zu gehen. In einer einladenden und respektvollen Atmosphäre bieten wir Raum für Gespräche, Begegnungen und ehrliche Fragen.

                Gemeinsam mit Seelsorgerinnen und Seelsorgern, Katechumenatsbegleiterinnen und Menschen, die den Weg des Glaubens bereits gegangen sind, sprechen wir über Themen wie:
                
                Was bedeutet es, katholisch zu sein?
                
                Wie läuft der Eintritt in die katholische Kirche ab?
                
                Welche Werte, Rituale und Feste prägen den katholischen Glauben?
                
                Wie kann ich meinen eigenen Glaubensweg gestalten?
                
                Neben kurzen Impulsen gibt es Austausch in Kleingruppen, Erfahrungsberichte und die Möglichkeit zu persönlichen Gesprächen.
                
                Zielgruppe:
                Interessierte, Suchende, Ausgetretene, Wieder-Eintretende und alle, die einfach neugierig sind.'
            ]],
        ]));

        Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' Creating 9 test events'
            . EventManager_Model_Event::MODEL_NAME_PART);
    }

    protected function getLocation(
        $org_name,
        $adr_one_street = '',
        $adr_one_postalcode = '',
        $adr_one_locality = ''
    ): Addressbook_Model_Contact {
        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Addressbook_Model_Contact::class, [
            ['field' => 'org_name', 'operator' => 'equals', 'value' => $org_name],
        ]);
        $locationRecord = Addressbook_Controller_Contact::getInstance()->search($filter)->getFirstRecord();
        if (!$locationRecord) {
            $adbController = Addressbook_Controller_Contact::getInstance();
            $locationRecord = $adbController->create(new Addressbook_Model_Contact([
                'org_name' => $org_name,
                'adr_one_street' => $adr_one_street,
                'adr_one_postalcode' => $adr_one_postalcode,
                'adr_one_locality' => $adr_one_locality,
            ]));
        }
        return $locationRecord;
    }

    protected function _getTempFile($path = null, $filename = 'test.txt', $type = 'text/plain'): Tinebase_Model_TempFile
    {
        $tempFileBackend = new Tinebase_TempFile();
        $handle = fopen($path ?: dirname(__FILE__) . '/DemoData/files/test.txt', 'r');

        if ($handle === false) {
            throw new Tinebase_Exception_InvalidArgument(
                'Could not open file for temp file creation: ' . ($path ?? 'default path')
            );
        }

        $tempfile = $tempFileBackend->createTempFileFromStream($handle, $filename, $type);
        fclose($handle);
        return $tempfile;
    }

    /**
     * form item "Kosten": one choice per age group (price per person)
     */
    protected function _getCostsFormItem(bool $youngestFirst): array
    {
        $choices = [
            $this->_formChoice('Erwachsene', 225),
            $this->_formChoice('Kinder 10-17 Jahre', 120),
            $this->_formChoice('Kinder 4-9 Jahre', 90),
            $this->_formChoice('Kinder 0-3 Jahre (kostenlos)', 0),
        ];
        if ($youngestFirst) {
            $choices = array_reverse($choices);
        }

        return $this->_formItem(Forms_Model_FormItem::TYPE_SINGLE_CHOICE, 'Kosten', 'Übernachtung', [
            Forms_Model_FormItem::FLD_CHOICES => $choices,
        ]);
    }

    protected function _getKatholischWerdenFormItems(): array
    {
        return [
            $this->_getCostsFormItem(true),
            $this->_formItem(Forms_Model_FormItem::TYPE_SINGLE_CHOICE, 'Essen', null, [
                Forms_Model_FormItem::FLD_CHOICES => [
                    $this->_formChoice('Fleisch: Rinderroulade', 20),
                    $this->_formChoice('Vegetarisch: Gnocchi mit Pilzen und Spinat', 18),
                    $this->_formChoice('Vegan: Gnocchi mit Pilzen und Spinat', 18),
                ],
            ]),
            $this->_formItem(Forms_Model_FormItem::TYPE_LONG_TEXT, 'Allergien', null, [
                Forms_Model_FormItem::FLD_CONFIG => [Forms_ItemType_ShortText::CONFIG_MAX_LENGTH => 50],
            ]),
            $this->_formItem(
                Forms_Model_FormItem::TYPE_TEXT,
                'Unterschrift benötigt',
                'Bitte laden Sie das unterschriebene Dokument hoch'
            ),
            $this->_formItem(Forms_Model_FormItem::TYPE_FILE_UPLOAD, 'Einwilligungserklärung'),
            $this->_formItem(Forms_Model_FormItem::TYPE_FILE_ACK, 'Datenschutzerklärung', null, [
                Forms_Model_FormItem::FLD_CONFIG => $this->_formFileAckConfig(),
            ]),
        ];
    }

    /**
     * data of a form (e.g. for EventManager_Model_Event::FLD_FORM), the items are sorted in the given order
     */
    protected function _formData(string $name, array $items): array
    {
        $sorting = 0;
        foreach ($items as &$item) {
            $item[Forms_Model_FormItem::FLD_SORTING] = ++$sorting;
        }
        unset($item);

        return [
            Forms_Model_Form::FLD_NAME          => $name,
            Forms_Model_Form::FLD_ITEMS         => $items,
        ];
    }

    /**
     * a form item with an own id (to be referenced by rules and answers)
     *
     * items expecting an answer are required by default, the choices are sorted in the given order
     */
    protected function _formItem(string $type, string $label, ?string $description = null, array $fields = []): array
    {
        $choices = $fields[Forms_Model_FormItem::FLD_CHOICES] ?? [];
        $sorting = 0;
        foreach ($choices as &$choice) {
            $choice[Forms_Model_Choice::FLD_SORTING] = ++$sorting;
        }
        unset($choice);

        return [
            'id'                                => Tinebase_Record_Abstract::generateUID(),
            Forms_Model_FormItem::FLD_LABEL     => $this->_formText($label),
            Forms_Model_FormItem::FLD_CHOICES   => $choices,
        ] + $fields + [
            Forms_Model_FormItem::FLD_TYPE          => $type,
            Forms_Model_FormItem::FLD_DESCRIPTION   => null === $description ? [] : $this->_formText($description),
            Forms_Model_FormItem::FLD_REQUIRED      => Forms_ItemType_Abstract::getInstance($type)->expectsAnswer()
                ? Forms_Model_FormItem::REQUIRED_YES
                : Forms_Model_FormItem::REQUIRED_NO,
            Forms_Model_FormItem::FLD_INDENTATION   => 1,
        ];
    }

    /**
     * a choice with an own id (to be referenced by rules and answers)
     */
    protected function _formChoice(string $label, ?float $price = null, ?int $totalPlaces = null): array
    {
        return [
            'id'                                => Tinebase_Record_Abstract::generateUID(),
            Forms_Model_Choice::FLD_LABEL       => $this->_formText($label),
            Forms_Model_Choice::FLD_PRICE       => $price,
            Forms_Model_Choice::FLD_TOTAL_PLACES => $totalPlaces,
        ];
    }

    /**
     * fields of a form item that is only shown if the given item is answered / the given choice is chosen
     */
    protected function _formVisibleIf(array $item, ?array $choice = null): array
    {
        return [
            Forms_Model_FormItem::FLD_VISIBILITY    => Forms_Model_FormItem::VISIBILITY_IF,
            Forms_Model_FormItem::FLD_RULES         => [[
                Forms_Model_Rule::FLD_ITEM_ID           => $item['id'],
                Forms_Model_Rule::FLD_CHOICE_ID         => $choice['id'] ?? null,
                Forms_Model_Rule::FLD_OPERATOR          => Forms_Model_Rule::OPERATOR_CHOSEN,
            ]],
        ];
    }

    /**
     * config of a file_ack item with the demo file (temp file, stored in the folder of the owner on save)
     */
    protected function _formFileAckConfig(): array
    {
        return [
            Forms_ItemType_FileAck::CONFIG_NODE_ID => $this->_getTempFile()->getId(),
        ];
    }

    protected function _formText(string $text): array
    {
        return [[
            Tinebase_Record_PropertyLocalization::FLD_LANGUAGE  => 'de',
            Tinebase_Record_PropertyLocalization::FLD_TEXT      => $text,
        ]];
    }

    protected function _createCustomfields()
    {
        $customfields = [
            ['name' => 'cfbool', 'label' => 'Ehrenamtsfonds', 'type' => 'boolean', 'uiconfig' => [
                'order' => '',
                'group' => '',
                'tab' => '']
            ],
        ];

        $appId = Tinebase_Application::getInstance()->getApplicationByName($this->_appName)->getId();
        foreach ($customfields as $customfield) {
            $cfc = [
                'name' => $customfield['name'],
                'application_id' => $appId,
                'model' => 'EventManager_Model_Event',
                'definition' => [
                    'uiconfig' => $customfield['uiconfig'],
                    'label' => $customfield['label'],
                    'type' => $customfield['type'],
                ]
            ];

            if ($customfield['type'] == 'record') {
                $cfc['definition']['recordConfig'] = $customfield['recordConfig'];
            }

            $cf = new Tinebase_Model_CustomField_Config($cfc);
            try {
                Tinebase_CustomField::getInstance()->addCustomField($cf);
            } catch (Zend_Db_Statement_Exception $zdse) {
                // already created
            }
        }
    }

    protected function _getDefaultContactFields(): array
    {
        return EventManager_Model_ContactFields::getDefaultConfig();
    }
}
