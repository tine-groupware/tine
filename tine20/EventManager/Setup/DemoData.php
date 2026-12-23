<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     EventManager
 * @subpackage  Setup
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2025-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * demo data of EventManager: events in the shared folder of the events, with their forms (Forms) and registrations with
 * answers - to show the registrations, places, waiting list, uploads and the evaluation of the answers
 *
 * - family weekend (in eight weeks): prices per age group, meals, a consent - parents register their children
 * - calligraphy workshop (in three weeks): booked out with a waiting list, a deregistration, an option with places
 * - first aid course (on two Saturdays): appointments, uploaded files, a privacy notice to acknowledge
 * - evening talk (three weeks ago, completed): answers of all kinds for the evaluation, a speaker
 * - summer camp (next year, draft): no form and no registrations yet, unlimited places
 *
 * The dates are relative to the day the demo data is created, the texts of the events and forms are in German and
 * English (the languages of the events). The participants are fictitious contacts in the address book of the events,
 * without e-mail address: the registrations send no e-mails.
 *
 * @package     EventManager
 * @subpackage  Setup
 */
class EventManager_Setup_DemoData extends Tinebase_Setup_DemoData_Abstract
{
    use Forms_Setup_DemoData_FormBuilderTrait;

    /**
     * the fictitious people of the demo data: key => [given name, family name, street, birthday (relative to today)]
     */
    protected const PEOPLE = [
        'anna'      => ['Anna', 'Becker', 'Ahornweg 3', null],
        'jonas'     => ['Jonas', 'Becker', 'Ahornweg 3', '-8 years -2 months'],
        'mia'       => ['Mia', 'Becker', 'Ahornweg 3', '-2 years -5 months'],
        'deniz'     => ['Deniz', 'Yılmaz', 'Birkenweg 7', null],
        'elif'      => ['Elif', 'Yılmaz', 'Birkenweg 7', '-14 years -1 month'],
        'thomas'    => ['Thomas', 'Schmidt', 'Kastanienallee 21', null],
        'laura'     => ['Laura', 'Schmidt', 'Kastanienallee 21', null],
        'ben'       => ['Ben', 'Schmidt', 'Kastanienallee 21', '-6 years -7 months'],
        'markus'    => ['Markus', 'Weber', 'Lindenstraße 5', null],
        'lea'       => ['Lea', 'Weber', 'Lindenstraße 5', '-10 years -4 months'],
        'emma'      => ['Emma', 'Clarke', 'Ulmenweg 14', null],
        'oliver'    => ['Oliver', 'Clarke', 'Ulmenweg 14', '-5 years -9 months'],
        'clara'     => ['Clara', 'Hoffmann', 'Rosenstraße 2', null],
        'peter'     => ['Peter', 'Lange', 'Gartenweg 9', null],
        'sabine'    => ['Sabine', 'Krüger', 'Am Markt 4', null],
        'ahmet'     => ['Ahmet', 'Demir', 'Bahnhofstraße 17', null],
        'julia'     => ['Julia', 'Wagner', 'Schulstraße 8', null],
        'frank'     => ['Frank', 'Neumann', 'Mühlenweg 11', null],
        'marie'     => ['Marie', 'Schulz', 'Kirchplatz 1', null],
        'tobias'    => ['Tobias', 'Fischer', 'Wiesenweg 6', null],
        'sophie'    => ['Sophie', 'Wolf', 'Bergstraße 13', null],
        'nina'      => ['Nina', 'Braun', 'Feldstraße 22', null],
        'lukas'     => ['Lukas', 'Richter', 'Hafenstraße 3', null],
        'katrin'    => ['Katrin', 'Vogel', 'Tulpenweg 5', null],
        'sandra'    => ['Sandra', 'Keller', 'Nelkenweg 12', null],
        'michael'   => ['Michael', 'Roth', 'Eichenweg 19', null],
        'helga'     => ['Helga', 'Schröder', 'Brunnenstraße 7', null],
        'jan'       => ['Jan', 'Koch', 'Parkallee 15', null],
        'karl'      => ['Karl', 'Zimmermann', 'Uferweg 2', null],
        'olivia'    => ['Olivia', 'Brown', 'Ulmenweg 16', null],
        'ute'       => ['Ute', 'Bauer', 'Sonnenstraße 30', null],
    ];

    /**
     * the fictitious places of the events: key => [name, street]
     */
    protected const LOCATIONS = [
        'lake'      => ['Tagungshaus am See', 'Seeweg 4'],
        'hall'      => ['Gemeindezentrum Lindenhof', 'Lindenhof 1'],
    ];

    protected const POSTAL_CODE = '12345';
    protected const LOCALITY = 'Musterstadt';

    /**
     * holds the instance of the singleton
     *
     * @var EventManager_Setup_DemoData|null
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
    protected static array $_requiredApplications = ['Admin', 'Addressbook'];

    /**
     * models to work on
     *
     * @var array
     */
    protected $_models = [EventManager_Model_Event::MODEL_NAME_PART];

    /**
     * the contacts of the people and places created (key => contact)
     *
     * @var array<string, Addressbook_Model_Contact>
     */
    protected array $_contacts = [];

    public function __construct()
    {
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
     */
    public function unsetInstance()
    {
        if (self::$_instance !== null) {
            self::$_instance = null;
        }
    }

    /**
     * this is required for other applications needing demo data of this application
     * if this returns true, this demodata has been run already
     *
     * @return boolean
     */
    public static function hasBeenRun()
    {
        return EventManager_Controller_Event::getInstance()->searchCount(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Event::class, [
                ['field' => EventManager_Model_Event::FLD_IS_TEMPLATE, 'operator' => 'equals', 'value' => false],
            ])
        ) > 0;
    }

    /**
     * the events in the shared folder of the events, whatever the grants of the user who creates them
     */
    protected function _createSharedEvents(): void
    {
        $restoreAcl = EventManager_Controller::setAclChecks(false);
        try {
            $this->_contacts = [];
            $this->_createFamilyWeekend();
            $this->_createCalligraphyWorkshop();
            $this->_createFirstAidCourse();
            $this->_createEveningTalk();
            $this->_createSummerCamp();
        } finally {
            $restoreAcl();
        }
    }

    /**
     * in eight weeks, many registrations: prices per age group, meals, a consent - parents register their children
     */
    protected function _createFamilyWeekend(): void
    {
        $friday = $this->_day('friday +8 weeks');

        $this->_startForm();
        $this->_item('age', Forms_Model_FormItem::TYPE_SINGLE_CHOICE, $this->_l('Altersgruppe', 'Age group'), [
            Forms_Model_FormItem::FLD_REQUIRED      => Forms_Model_FormItem::REQUIRED_YES,
            Forms_Model_FormItem::FLD_DESCRIPTION   => $this->_l(
                'Der Preis gilt pro Person, mit Übernachtung und Vollverpflegung.',
                'The price is per person, with accommodation and full board.'
            ),
            Forms_Model_FormItem::FLD_CHOICES       => $this->_choices([
                'adult'     => [$this->_l('Erwachsene', 'Adults'), null, 140],
                'teen'      => [$this->_l('Jugendliche (12 bis 17 Jahre)', 'Teenagers (12 to 17 years)'), null, 90],
                'child'     => [$this->_l('Kinder (4 bis 11 Jahre)', 'Children (4 to 11 years)'), null, 60],
                'toddler'   => [
                    $this->_l('Kleinkinder (bis 3 Jahre, kostenlos)', 'Toddlers (up to 3 years, free)'),
                    null,
                    0,
                ],
            ]),
        ]);
        $this->_item('meal', Forms_Model_FormItem::TYPE_DROPDOWN, $this->_l('Essen', 'Meals'), [
            Forms_Model_FormItem::FLD_REQUIRED  => Forms_Model_FormItem::REQUIRED_YES,
            Forms_Model_FormItem::FLD_CHOICES   => $this->_choices([
                'meat'          => $this->_l('Mit Fleisch', 'With meat'),
                'vegetarian'    => $this->_l('Vegetarisch', 'Vegetarian'),
                'vegan'         => $this->_l('Vegan', 'Vegan'),
            ]),
        ]);
        $this->_item(
            'allergies',
            Forms_Model_FormItem::TYPE_SHORT_TEXT,
            $this->_l('Allergien oder Unverträglichkeiten', 'Allergies or intolerances'),
            [Forms_Model_FormItem::FLD_CONFIG => [Forms_ItemType_ShortText::CONFIG_MAX_LENGTH => 200]]
        );
        $this->_item(
            'photos',
            Forms_Model_FormItem::TYPE_CONSENT,
            $this->_l(
                'Fotos von mir oder meinem Kind dürfen im Newsletter erscheinen',
                'Photos of me or my child may appear in the newsletter'
            ),
            [Forms_Model_FormItem::FLD_CONFIG => [Forms_ItemType_Consent::CONFIG_YES_NO => true]]
        );
        $this->_item('remarks', Forms_Model_FormItem::TYPE_LONG_TEXT, $this->_l('Anmerkungen', 'Remarks'));

        $event = $this->_createEvent($this->_t('Familienwochenende am See', 'Family weekend at the lake'), [
            EventManager_Model_Event::FLD_NAME          => $this->_l(
                'Familienwochenende am See',
                'Family weekend at the lake'
            ),
            EventManager_Model_Event::FLD_SUBHEADING    => $this->_l(
                'Zeit füreinander – mit Programm für Groß und Klein',
                'Time for each other - with a programme for young and old'
            ),
            EventManager_Model_Event::FLD_START         => $this->_at($friday, '17:00'),
            EventManager_Model_Event::FLD_END           => $this->_at($friday->getClone()->addDay(2), '13:00'),
            EventManager_Model_Event::FLD_REGISTRATION_POSSIBLE_UNTIL => $this->_date(
                $friday->getClone()->subDay(14)
            ),
            EventManager_Model_Event::FLD_LOCATION_RECORD   => $this->_location('lake'),
            EventManager_Model_Event::FLD_EMPLOYEE          => $this->_employee('sclever'),
            EventManager_Model_Event::FLD_TOTAL_PLACES      => 30,
            EventManager_Model_Event::FLD_REGISTER_OTHERS   => EventManager_Config::REGISTER_OTHERS_ANYONE,
            EventManager_Model_Event::FLD_DESCRIPTION       => $this->_l(
                <<<'MD'
                Ein Wochenende nur für die Familie: Zeit füreinander, Ausflüge an den See und ein Programm für Kinder
                und Erwachsene.

                ### Programm

                * **Freitag:** Ankommen, Abendessen, Kennenlernspiele
                * **Samstag:** Gesprächsrunden für Erwachsene, Kinderprogramm, Lagerfeuer am See
                * **Sonntag:** Familiengottesdienst, Mittagessen, Abreise

                Die Kosten richten sich nach dem Alter und stehen bei der Anmeldung. Bitte melden Sie jedes
                Familienmitglied einzeln an – Kinder melden die Eltern an.
                MD,
                <<<'MD'
                A weekend just for the family: time for each other, trips to the lake and a programme for children and
                adults.

                ### Programme

                * **Friday:** arrival, dinner, games to get to know each other
                * **Saturday:** discussion groups for adults, programme for children, campfire at the lake
                * **Sunday:** family service, lunch, departure

                The price depends on the age and is shown in the registration. Please register each member of the
                family separately - parents register their children.
                MD
            ),
        ]);

        $this->_register($event, 'anna', ['age' => ['adult'], 'meal' => ['vegetarian'], 'photos' => true], 12);
        $this->_register($event, 'jonas', [
            'age'       => ['child'],
            'meal'      => ['vegetarian'],
            'allergies' => $this->_t('Nüsse', 'Nuts'),
            'photos'    => true,
        ], 12, by: 'anna');
        $this->_register($event, 'mia', [
            'age'       => ['toddler'],
            'meal'      => ['vegetarian'],
            'photos'    => false,
            'remarks'   => $this->_t('Wir bringen ein Reisebett mit.', 'We will bring a travel cot.'),
        ], 12, by: 'anna');
        $this->_register($event, 'deniz', ['age' => ['adult'], 'meal' => ['meat'], 'photos' => true], 9);
        $this->_register($event, 'elif', ['age' => ['teen'], 'meal' => ['meat'], 'photos' => true], 9, by: 'deniz');
        $this->_register($event, 'thomas', [
            'age'       => ['adult'],
            'meal'      => ['meat'],
            'allergies' => $this->_t('Laktoseintoleranz', 'Lactose intolerance'),
            'photos'    => false,
        ], 7);
        $this->_register($event, 'laura', [
            'age'       => ['adult'],
            'meal'      => ['vegan'],
            'photos'    => false,
        ], 7, by: 'thomas');
        $this->_register($event, 'ben', ['age' => ['child'], 'meal' => ['meat'], 'photos' => false], 7, by: 'thomas');
        // registered by phone
        $manually = [EventManager_Model_Registration::FLD_SOURCE => '2'];
        $this->_register($event, 'markus', [
            'age'       => ['adult'],
            'meal'      => ['vegetarian'],
            'photos'    => true,
            'remarks'   => $this->_t(
                'Wir reisen erst am Samstagmorgen an.',
                'We will only arrive on Saturday morning.'
            ),
        ], 4, fields: $manually);
        $this->_register($event, 'lea', [
            'age'       => ['child'],
            'meal'      => ['vegetarian'],
            'photos'    => true,
        ], 4, by: 'markus', fields: $manually);
        // a family that answers in English
        $this->_register($event, 'emma', [
            'age'       => ['adult'],
            'meal'      => ['vegan'],
            'photos'    => true,
        ], 2, language: 'en');
        $this->_register($event, 'oliver', [
            'age'       => ['child'],
            'meal'      => ['vegan'],
            'allergies' => 'Peanuts',
            'photos'    => true,
            'remarks'   => 'Oliver is a little shy at first.',
        ], 2, by: 'emma', language: 'en');
    }

    /**
     * in three weeks, booked out: eight places, two on the waiting list, a deregistration - the pen holders to borrow
     * (an option with places) are booked out too
     */
    protected function _createCalligraphyWorkshop(): void
    {
        $saturday = $this->_day('saturday +3 weeks');

        $this->_startForm();
        $this->_item(
            'level',
            Forms_Model_FormItem::TYPE_SINGLE_CHOICE,
            $this->_l('Vorkenntnisse', 'Previous knowledge'),
            [
                Forms_Model_FormItem::FLD_REQUIRED  => Forms_Model_FormItem::REQUIRED_YES,
                Forms_Model_FormItem::FLD_CHOICES   => $this->_choices([
                    'none'  => $this->_l('Keine', 'None'),
                    'some'  => $this->_l('Erste Erfahrungen', 'Some experience'),
                ]),
            ]
        );
        $this->_item(
            'years',
            Forms_Model_FormItem::TYPE_NUMBER,
            $this->_l('Seit wie vielen Jahren schreiben Sie?', 'For how many years have you been writing?'),
            [
                Forms_Model_FormItem::FLD_INDENTATION   => 2,
                Forms_Model_FormItem::FLD_VISIBILITY    => Forms_Model_FormItem::VISIBILITY_IF,
                Forms_Model_FormItem::FLD_RULES         => [
                    $this->_rule('level', Forms_Model_Rule::OPERATOR_CHOSEN, 'some'),
                ],
                Forms_Model_FormItem::FLD_CONFIG        => [
                    Forms_ItemType_Number::CONFIG_MIN       => 0,
                    Forms_ItemType_Number::CONFIG_MAX       => 50,
                    Forms_ItemType_Number::CONFIG_INTEGER   => true,
                ],
            ]
        );
        $this->_item(
            'material',
            Forms_Model_FormItem::TYPE_MULTI_CHOICE,
            $this->_l('Material zum Ausleihen', 'Material to borrow'),
            [
                Forms_Model_FormItem::FLD_DESCRIPTION   => $this->_l(
                    'Es gibt nur vier Federhalter.',
                    'There are only four pen holders.'
                ),
                Forms_Model_FormItem::FLD_CHOICES       => $this->_choices([
                    'pens'  => [$this->_l('Federhalter mit Federn', 'Pen holder with nibs'), 4, 5],
                    'ink'   => [$this->_l('Tusche', 'Ink'), null, 3],
                ]),
            ]
        );

        $event = $this->_createEvent($this->_t('Kalligrafie für Einsteiger', 'Calligraphy for beginners'), [
            EventManager_Model_Event::FLD_NAME          => $this->_l(
                'Kalligrafie für Einsteiger',
                'Calligraphy for beginners'
            ),
            EventManager_Model_Event::FLD_SUBHEADING    => $this->_l('Workshop am Samstag', 'Workshop on Saturday'),
            EventManager_Model_Event::FLD_TYPE          => '2',
            EventManager_Model_Event::FLD_START         => $this->_at($saturday, '10:00'),
            EventManager_Model_Event::FLD_END           => $this->_at($saturday, '16:00'),
            EventManager_Model_Event::FLD_REGISTRATION_POSSIBLE_UNTIL => $this->_date(
                $saturday->getClone()->subDay(3)
            ),
            EventManager_Model_Event::FLD_LOCATION_RECORD   => $this->_location('hall'),
            EventManager_Model_Event::FLD_EMPLOYEE          => $this->_employee('pwulf'),
            EventManager_Model_Event::FLD_FEE               => 35,
            EventManager_Model_Event::FLD_TOTAL_PLACES      => 8,
            EventManager_Model_Event::FLD_REGISTER_OTHERS   => EventManager_Config::REGISTER_OTHERS_ONLY_THEMSELVES,
            EventManager_Model_Event::FLD_DESCRIPTION       => $this->_l(
                <<<'MD'
                Schöne Schrift mit Feder und Tusche: An einem Samstag lernen Sie die Grundformen der Kalligrafie und
                gestalten eine eigene Karte.

                Papier ist im Kursbeitrag enthalten. Federhalter können Sie ausleihen, solange der Vorrat reicht – oder
                Sie bringen Ihre eigenen mit.
                MD,
                <<<'MD'
                Beautiful writing with pen and ink: on one Saturday you learn the basic forms of calligraphy and design
                your own card.

                Paper is included in the fee. You can borrow a pen holder while stocks last - or bring your own.
                MD
            ),
        ]);

        // the first one deregisters later: the pen holder is free again
        $sophie = $this->_register($event, 'sophie', ['level' => ['none'], 'material' => ['pens', 'ink']], 10);
        $this->_register($event, 'clara', ['level' => ['none'], 'material' => ['pens', 'ink']], 9);
        $this->_register($event, 'peter', ['level' => ['some'], 'years' => 3, 'material' => ['ink']], 9);
        $this->_register($event, 'sabine', ['level' => ['none'], 'material' => ['pens']], 8);
        $this->_register($event, 'ahmet', ['level' => ['some'], 'years' => 1], 6);
        $this->_register($event, 'julia', ['level' => ['none'], 'material' => ['pens', 'ink']], 5);
        $this->_deregister($sophie);
        $this->_register($event, 'frank', ['level' => ['some'], 'years' => 12], 5);
        $this->_register($event, 'marie', ['level' => ['none'], 'material' => ['pens']], 4);
        $this->_register($event, 'tobias', ['level' => ['none'], 'material' => ['ink']], 3);
        // booked out: the waiting list (as the statistics of the event set it after the commit)
        $waitingList = [
            EventManager_Model_Registration::FLD_STATUS         => '2',
            EventManager_Model_Registration::FLD_REASON_WAITING => '1',
        ];
        $this->_register($event, 'nina', ['level' => ['none'], 'material' => ['ink']], 2, fields: $waitingList);
        $this->_register($event, 'lukas', ['level' => ['some'], 'years' => 2], 1, fields: $waitingList);
    }

    /**
     * on two Saturdays (appointments): the confirmation of the employer to upload, a privacy notice to acknowledge
     */
    protected function _createFirstAidCourse(): void
    {
        $first = $this->_day('saturday +6 weeks');
        $second = $first->getClone()->addDay(7);

        $this->_startForm();
        $this->_item(
            'funding',
            Forms_Model_FormItem::TYPE_SINGLE_CHOICE,
            $this->_l('Wer trägt die Kursgebühr?', 'Who pays the course fee?'),
            [
                Forms_Model_FormItem::FLD_REQUIRED  => Forms_Model_FormItem::REQUIRED_YES,
                Forms_Model_FormItem::FLD_CHOICES   => $this->_choices([
                    'self'      => $this->_l('Ich selbst', 'I do'),
                    'employer'  => $this->_l('Mein Arbeitgeber', 'My employer'),
                ]),
            ]
        );
        $this->_item(
            'confirmation',
            Forms_Model_FormItem::TYPE_FILE_UPLOAD,
            $this->_l('Kostenzusage des Arbeitgebers', 'Confirmation of the employer'),
            [
                Forms_Model_FormItem::FLD_INDENTATION   => 2,
                Forms_Model_FormItem::FLD_REQUIRED      => Forms_Model_FormItem::REQUIRED_YES,
                Forms_Model_FormItem::FLD_VISIBILITY    => Forms_Model_FormItem::VISIBILITY_IF,
                Forms_Model_FormItem::FLD_RULES         => [
                    $this->_rule('funding', Forms_Model_Rule::OPERATOR_CHOSEN, 'employer'),
                ],
            ]
        );
        $this->_item(
            'last_course',
            Forms_Model_FormItem::TYPE_DATE,
            $this->_l('Wann war Ihr letzter Erste-Hilfe-Kurs?', 'When was your last first aid course?')
        );
        $privacyNoticeId = $this->_createTempFile(
            $this->_t('Datenschutzhinweise.txt', 'Privacy notice.txt'),
            $this->_t(
                "Wir verwenden Ihre Angaben nur für die Organisation des Kurses und löschen sie sechs Monate danach.\n",
                "We only use your details to organise the course and delete them six months afterwards.\n"
            )
        );
        $this->_item(
            'privacy',
            Forms_Model_FormItem::TYPE_FILE_ACK,
            $this->_l('Ich habe die Datenschutzhinweise gelesen', 'I have read the privacy notice'),
            [
                Forms_Model_FormItem::FLD_REQUIRED  => Forms_Model_FormItem::REQUIRED_YES,
                Forms_Model_FormItem::FLD_CONFIG    => [Forms_ItemType_FileAck::CONFIG_NODE_ID => $privacyNoticeId],
            ]
        );

        $event = $this->_createEvent($this->_t('Erste Hilfe am Kind', 'First aid for children'), [
            EventManager_Model_Event::FLD_NAME          => $this->_l('Erste Hilfe am Kind', 'First aid for children'),
            EventManager_Model_Event::FLD_SUBHEADING    => $this->_l(
                'Kurs an zwei Samstagvormittagen',
                'Course on two Saturday mornings'
            ),
            EventManager_Model_Event::FLD_START         => $this->_at($first, '09:00'),
            EventManager_Model_Event::FLD_END           => $this->_at($second, '13:00'),
            EventManager_Model_Event::FLD_REGISTRATION_POSSIBLE_UNTIL => $this->_date($first->getClone()->subDay(7)),
            EventManager_Model_Event::FLD_LOCATION_RECORD   => $this->_location('hall'),
            EventManager_Model_Event::FLD_EMPLOYEE          => $this->_employee('sclever'),
            EventManager_Model_Event::FLD_FEE               => 40,
            EventManager_Model_Event::FLD_TOTAL_PLACES      => 12,
            EventManager_Model_Event::FLD_REGISTER_OTHERS   => EventManager_Config::REGISTER_OTHERS_ANYONE,
            EventManager_Model_Event::FLD_APPOINTMENTS      => [
                $this->_appointment(1, $first, $this->_t(
                    'Notfälle erkennen, Notruf, stabile Seitenlage, Wiederbelebung',
                    'Recognising emergencies, emergency call, recovery position, resuscitation'
                )),
                $this->_appointment(2, $second, $this->_t(
                    'Verletzungen, Vergiftungen, Fieberkrampf, Übungen an Fallbeispielen',
                    'Injuries, poisoning, febrile seizures, practice with case studies'
                )),
            ],
            EventManager_Model_Event::FLD_DESCRIPTION       => $this->_l(
                <<<'MD'
                Was tun, wenn ein Kind sich verletzt, einen Fieberkrampf hat oder etwas Giftiges verschluckt? Der Kurs
                zeigt die Erste Hilfe bei Säuglingen und Kindern, mit vielen praktischen Übungen.

                Er richtet sich an Eltern, Großeltern und alle, die mit Kindern arbeiten.
                MD,
                <<<'MD'
                What to do when a child is injured, has a febrile seizure or has swallowed something poisonous? The
                course teaches first aid for babies and children, with lots of practical exercises.

                It is meant for parents, grandparents and everyone who works with children.
                MD
            ),
        ]);

        $this->_register($event, 'katrin', [
            'funding'       => ['employer'],
            'confirmation'  => $this->_createTempFile(
                $this->_t('Kostenzusage Kita Sonnenschein.txt', 'Confirmation day care centre.txt'),
                $this->_t(
                    "Die Kita Sonnenschein übernimmt die Kursgebühr für Katrin Vogel.\n",
                    "The day care centre pays the course fee for Katrin Vogel.\n"
                )
            ),
            'privacy'       => true,
        ], 11);
        $this->_register($event, 'sandra', [
            'funding'       => ['employer'],
            'confirmation'  => $this->_createTempFile(
                $this->_t('Kostenzusage Sandra Keller.txt', 'Confirmation Sandra Keller.txt'),
                $this->_t(
                    "Wir übernehmen die Kursgebühr für Sandra Keller.\n",
                    "We pay the course fee for Sandra Keller.\n"
                )
            ),
            'last_course'   => $this->_day('-3 years -2 months')->format('Y-m-d'),
            'privacy'       => true,
        ], 8);
        $this->_register($event, 'michael', [
            'funding'       => ['self'],
            'last_course'   => $this->_day('-6 years -5 months')->format('Y-m-d'),
            'privacy'       => true,
        ], 6);
        $this->_register($event, 'anna', ['funding' => ['self'], 'privacy' => true], 5);
        $this->_register($event, 'deniz', ['funding' => ['self'], 'privacy' => true], 3, fields: [
            EventManager_Model_Registration::FLD_SOURCE => '2',
        ]);
        $this->_register($event, 'emma', [
            'funding'       => ['self'],
            'last_course'   => $this->_day('-2 years -1 month')->format('Y-m-d'),
            'privacy'       => true,
        ], 1, language: 'en');
    }

    /**
     * three weeks ago (completed): answers of all kinds for the evaluation, the speaker without answers
     */
    protected function _createEveningTalk(): void
    {
        $thursday = $this->_day('thursday -3 weeks');

        $this->_startForm();
        $this->_item(
            'source',
            Forms_Model_FormItem::TYPE_SINGLE_CHOICE,
            $this->_l('Wie haben Sie von dem Vortrag erfahren?', 'How did you hear about the talk?'),
            [
                Forms_Model_FormItem::FLD_REQUIRED  => Forms_Model_FormItem::REQUIRED_YES,
                Forms_Model_FormItem::FLD_CHOICES   => $this->_choices([
                    'website'       => $this->_l('Website', 'Website'),
                    'newsletter'    => $this->_l('Newsletter', 'Newsletter'),
                    'poster'        => $this->_l('Aushang', 'Poster'),
                    'friends'       => $this->_l('Freunde oder Bekannte', 'Friends or acquaintances'),
                ]),
            ]
        );
        $this->_item(
            'topics',
            Forms_Model_FormItem::TYPE_MULTI_CHOICE,
            $this->_l('Welche Themen interessieren Sie besonders?', 'Which topics interest you most?'),
            [
                Forms_Model_FormItem::FLD_CONFIG    => [Forms_ItemType_MultiChoice::CONFIG_MAX_CHOICES => 3],
                Forms_Model_FormItem::FLD_CHOICES   => $this->_choices([
                    'energy'    => $this->_l('Energie sparen', 'Saving energy'),
                    'mobility'  => $this->_l('Mobilität', 'Mobility'),
                    'food'      => $this->_l('Ernährung', 'Food'),
                    'waste'     => $this->_l('Konsum und Müll', 'Consumption and waste'),
                ]),
            ]
        );
        $this->_item(
            'companions',
            Forms_Model_FormItem::TYPE_NUMBER,
            $this->_l('Wie viele Personen bringen Sie mit?', 'How many people will you bring?'),
            [
                Forms_Model_FormItem::FLD_CONFIG    => [
                    Forms_ItemType_Number::CONFIG_MIN       => 0,
                    Forms_ItemType_Number::CONFIG_MAX       => 4,
                    Forms_ItemType_Number::CONFIG_INTEGER   => true,
                ],
            ]
        );
        $this->_item(
            'question',
            Forms_Model_FormItem::TYPE_LONG_TEXT,
            $this->_l('Ihre Frage an die Referentin', 'Your question for the speaker')
        );

        $event = $this->_createEvent($this->_t('Klimaschutz im Alltag', 'Climate protection in everyday life'), [
            EventManager_Model_Event::FLD_NAME          => $this->_l(
                'Klimaschutz im Alltag',
                'Climate protection in everyday life'
            ),
            EventManager_Model_Event::FLD_SUBHEADING    => $this->_l('Vortragsabend', 'Evening talk'),
            EventManager_Model_Event::FLD_STATUS        => '3',
            EventManager_Model_Event::FLD_START         => $this->_at($thursday, '19:00'),
            EventManager_Model_Event::FLD_END           => $this->_at($thursday, '21:00'),
            // without a deadline: the registrations created now are not put on the waiting list
            EventManager_Model_Event::FLD_LOCATION_RECORD   => $this->_location('hall'),
            EventManager_Model_Event::FLD_EMPLOYEE          => $this->_employee('pwulf'),
            EventManager_Model_Event::FLD_TOTAL_PLACES      => 60,
            EventManager_Model_Event::FLD_REGISTER_OTHERS   => EventManager_Config::REGISTER_OTHERS_ANYONE,
            EventManager_Model_Event::FLD_DESCRIPTION       => $this->_l(
                <<<'MD'
                Wie lässt sich im Alltag Energie sparen, was bringt der Umstieg aufs Rad und wie kaufen wir mit weniger
                Müll ein? Die Referentin zeigt einfache Schritte für zu Hause und lädt zum Gespräch ein.

                Der Eintritt ist frei, um Anmeldung wird gebeten.
                MD,
                <<<'MD'
                How can we save energy in everyday life, what does switching to the bike bring and how do we shop with
                less waste? The speaker shows simple steps for at home and invites you to talk.

                Admission is free, please register.
                MD
            ),
        ]);

        $this->_register($event, 'ute', null, 60, fields: [
            EventManager_Model_Registration::FLD_FUNCTION   => '3',
            EventManager_Model_Registration::FLD_SOURCE     => '2',
        ]);
        $this->_register($event, 'clara', [
            'source'        => ['website'],
            'topics'        => ['energy', 'food'],
            'companions'    => 1,
            'question'      => $this->_t(
                'Lohnt sich ein Balkonkraftwerk auch in einer Mietwohnung?',
                'Is a balcony solar panel worth it in a rented flat?'
            ),
        ], 45);
        $this->_register($event, 'peter', [
            'source'        => ['newsletter'],
            'topics'        => ['mobility'],
            'companions'    => 0,
        ], 40);
        $this->_register($event, 'thomas', [
            'source'        => ['friends'],
            'topics'        => ['energy', 'mobility', 'waste'],
            'companions'    => 1,
        ], 38);
        $this->_register($event, 'markus', [
            'source'        => ['poster'],
            'topics'        => ['food', 'waste'],
            'companions'    => 2,
            'question'      => $this->_t(
                'Wie erkläre ich Kindern Klimaschutz, ohne ihnen Angst zu machen?',
                'How do I explain climate protection to children without scaring them?'
            ),
        ], 35);
        $this->_register($event, 'julia', ['source' => ['website'], 'topics' => ['food'], 'companions' => 0], 33);
        $this->_register($event, 'helga', [
            'source'        => ['newsletter'],
            'topics'        => ['energy'],
            'companions'    => 1,
            'question'      => $this->_t(
                'Welche Förderprogramme gibt es für Wärmepumpen?',
                'Which funding programmes are there for heat pumps?'
            ),
        ], 30, fields: [EventManager_Model_Registration::FLD_SOURCE => '2']);
        $this->_register($event, 'jan', ['source' => ['website'], 'topics' => ['mobility', 'energy']], 28);
        $this->_register($event, 'karl', ['source' => ['poster'], 'topics' => ['waste'], 'companions' => 0], 26);
        $this->_register($event, 'olivia', [
            'source'        => ['friends'],
            'topics'        => ['food', 'waste'],
            'companions'    => 1,
            'question'      => 'Which apps help to reduce food waste?',
        ], 24, language: 'en');
    }

    /**
     * next summer, in planning (draft): no form and no registrations yet, unlimited places
     */
    protected function _createSummerCamp(): void
    {
        $year = (int)Tinebase_DateTime::now()->format('Y') + 1;
        $monday = $this->_day('first monday of july ' . $year);

        $this->_createEvent(null, [
            EventManager_Model_Event::FLD_NAME          => $this->_l(
                'Sommerfreizeit für Jugendliche ' . $year,
                'Summer camp for teenagers ' . $year
            ),
            EventManager_Model_Event::FLD_SUBHEADING    => $this->_l(
                'Zehn Tage Zeltlager an der Ostsee',
                'Ten days of camping on the Baltic Sea'
            ),
            EventManager_Model_Event::FLD_TYPE          => '3',
            EventManager_Model_Event::FLD_STATUS        => '2',
            EventManager_Model_Event::FLD_START         => $this->_at($monday, '10:00'),
            EventManager_Model_Event::FLD_END           => $this->_at($monday->getClone()->addDay(11), '16:00'),
            EventManager_Model_Event::FLD_UNLIMITED_PLACES  => true,
            EventManager_Model_Event::FLD_REGISTER_OTHERS   => EventManager_Config::REGISTER_OTHERS_DEPENDANTS,
            EventManager_Model_Event::FLD_DESCRIPTION       => $this->_l(
                <<<'MD'
                Zehn Tage Zeltlager an der Ostsee mit Baden, Geländespielen und Lagerfeuer für Jugendliche von 12 bis
                16 Jahren.

                Die Planung läuft noch – Programm und Kosten folgen.
                MD,
                <<<'MD'
                Ten days of camping on the Baltic Sea with swimming, outdoor games and campfires for teenagers aged 12
                to 16.

                The planning is still going on - programme and costs will follow.
                MD
            ),
        ]);
    }

    /**
     * an event in the shared folder of the events, with the form built last (null: without form)
     *
     * @param array<string, mixed> $data
     */
    protected function _createEvent(?string $formName, array $data): EventManager_Model_Event
    {
        $contactFields = EventManager_Model_ContactFields::getDefaultConfig();
        return EventManager_Controller_Event::getInstance()->create(new EventManager_Model_Event(array_merge([
            EventManager_Model_Event::FLD_CONTAINER_ID                  => $this->_getEventFolder()->getId(),
            EventManager_Model_Event::FLD_TYPE                          => '1',
            EventManager_Model_Event::FLD_STATUS                        => '1',
            EventManager_Model_Event::FLD_PARTICIPANT_CONTACT_FIELDS    => $contactFields,
            EventManager_Model_Event::FLD_REGISTRANT_CONTACT_FIELDS     => $contactFields,
            EventManager_Model_Event::FLD_FORM                          => null === $formName ? null : [
                Forms_Model_Form::FLD_NAME  => $formName,
                Forms_Model_Form::FLD_ITEMS => $this->_getItems(),
            ],
        ], $data)));
    }

    protected function _getEventFolder(): Tinebase_Model_Container
    {
        return Tinebase_Container::getInstance()->getContainerByName(
            EventManager_Model_Event::class,
            EventManager_Config::getInstance()->get(EventManager_Config::EVENT_SHARED_CONTAINER_NAME),
            Tinebase_Model_Container::TYPE_SHARED
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function _appointment(int $number, Tinebase_DateTime $day, string $description): array
    {
        return [
            EventManager_Model_Appointment::FLD_SESSION_NUMBER  => $number,
            EventManager_Model_Appointment::FLD_SESSION_DATE    => $this->_date($day),
            EventManager_Model_Appointment::FLD_START_TIME      => '09:00:00',
            EventManager_Model_Appointment::FLD_END_TIME        => '13:00:00',
            EventManager_Model_Appointment::FLD_STATUS          => '1',
            EventManager_Model_Appointment::FLD_DESCRIPTION     => $description,
        ];
    }

    /**
     * registers a person for the event, with the answers to the form built last
     *
     * @param array<string, mixed>|null $answers item key => value (see _answers()), null: no answers
     * @param string|null $by the person who registers the participant (null: the participant)
     * @param array<string, mixed> $fields more fields of the registration
     */
    protected function _register(
        EventManager_Model_Event $event,
        string $participant,
        ?array $answers,
        int $daysAgo,
        ?string $by = null,
        string $language = 'de',
        array $fields = []
    ): EventManager_Model_Registration {
        $isChild = null !== self::PEOPLE[$participant][3];
        return EventManager_Controller_Registration::getInstance()->create(new EventManager_Model_Registration(
            array_merge([
                EventManager_Model_Registration::FLD_EVENT_ID       => $event->getId(),
                EventManager_Model_Registration::FLD_PARTICIPANT    => $this->_registerContact($participant),
                EventManager_Model_Registration::FLD_REGISTRANT     => $this->_registerContact($by ?? $participant),
                EventManager_Model_Registration::FLD_HAS_REGISTRANT => null !== $by,
                EventManager_Model_Registration::FLD_REGISTRANT_IS_LEGAL_GUARDIAN => null !== $by && $isChild,
                EventManager_Model_Registration::FLD_FUNCTION       => '1',
                EventManager_Model_Registration::FLD_SOURCE         => '1',
                EventManager_Model_Registration::FLD_STATUS         => '1',
                EventManager_Model_Registration::FLD_REGISTRATION_DATE => $this->_date(
                    $this->_day('-' . $daysAgo . ' days')
                ),
                EventManager_Model_Registration::FLD_FORM_RESPONSE  => null === $answers ? null : [
                    Forms_Model_FormResponse::FLD_LANGUAGE  => $language,
                    Forms_Model_FormResponse::FLD_ANSWERS   => $this->_answers($answers),
                ],
            ], $fields),
            true
        ));
    }

    /**
     * the participant deregisters: their answers are deleted (the places of their options are free again)
     */
    protected function _deregister(EventManager_Model_Registration $registration): void
    {
        $controller = EventManager_Controller_Registration::getInstance();
        $registration = $controller->get($registration->getId());
        Tinebase_Record_Expander::expandRecord($registration);
        $registration->{EventManager_Model_Registration::FLD_STATUS} = '3';
        $controller->update($registration);
    }

    /**
     * the data of a person for a registration, linked to their contact (as the contact picker of the client sends it)
     */
    protected function _registerContact(string $person): EventManager_Model_Register_Contact
    {
        $contact = $this->_person($person);
        return new EventManager_Model_Register_Contact(array_merge($contact->toArray(), [
            'id'                                                    => Tinebase_Record_Abstract::generateUID(),
            EventManager_Model_Register_Contact::FLD_ORIGINAL_ID    => $contact->getId(),
        ]), true);
    }

    /**
     * the contact of a person (see PEOPLE) in the address book of the events, without e-mail address
     */
    protected function _person(string $key): Addressbook_Model_Contact
    {
        [$given, $family, $street, $birthday] = self::PEOPLE[$key];
        return $this->_contacts[$key] ??= $this->_createContact([
            'n_given'           => $given,
            'n_family'          => $family,
            'bday'              => null === $birthday ? null : $this->_date($this->_day($birthday)),
            'adr_one_street'    => $street,
        ]);
    }

    /**
     * the contact of a place (see LOCATIONS) in the address book of the events
     */
    protected function _location(string $key): Addressbook_Model_Contact
    {
        [$name, $street] = self::LOCATIONS[$key];
        return $this->_contacts['location:' . $key] ??= $this->_createContact([
            'org_name'          => $name,
            'adr_one_street'    => $street,
        ]);
    }

    /**
     * @param array<string, mixed> $data
     */
    protected function _createContact(array $data): Addressbook_Model_Contact
    {
        return Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact(array_merge([
            'container_id'          => EventManager_Setup_Initialize::getContactEventContainer()->getId(),
            'adr_one_postalcode'    => self::POSTAL_CODE,
            'adr_one_locality'      => self::LOCALITY,
        ], $data)), false);
    }

    /**
     * the contact of a persona, the employee for the event
     */
    protected function _employee(string $persona): Addressbook_Model_Contact
    {
        return Addressbook_Controller_Contact::getInstance()->getContactByUserId(
            $this->_personas[$persona]->getId(),
            true
        );
    }

    /**
     * a day relative to today (in the timezone of the user), at midnight
     */
    protected function _day(string $relative): Tinebase_DateTime
    {
        return (new Tinebase_DateTime('now', Tinebase_Core::getUserTimezone()))->modify($relative)->setTime(0, 0);
    }

    /**
     * the time of the day (in the timezone of the user) in UTC, for the datetime fields
     */
    protected function _at(Tinebase_DateTime $day, string $time): Tinebase_DateTime
    {
        [$hour, $minute] = explode(':', $time);
        return $day->getClone()->setTime($hour, $minute)->setTimezone('UTC');
    }

    /**
     * the day for the date fields (midnight UTC: the date doesn't shift with the timezone)
     */
    protected function _date(Tinebase_DateTime $day): Tinebase_DateTime
    {
        return new Tinebase_DateTime($day->format('Y-m-d'));
    }
}
