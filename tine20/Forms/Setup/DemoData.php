<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Setup
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * demo data of Forms: forms of the app with responses of the personas and anonymous ones (public link)
 *
 * - shared folder "Veranstaltungen" / "Events": sclever may edit the forms and their answers, the other personas only
 *   read them (default group), the admins may do everything
 *   - summer party: public and open, all item types with rules, places (one choice booked out) and prices
 *   - first aid course: internal, places per date, a date, a file to acknowledge and an uploaded file
 *   - company outing: not open yet (valid from), no responses
 * - shared folder "Shared Forms" (read only for the personas): employee survey, public and closed (valid until)
 * - personal folder of sclever: team breakfast, public
 *
 * @package     Forms
 * @subpackage  Setup
 */
class Forms_Setup_DemoData extends Tinebase_Setup_DemoData_Abstract
{
    /**
     * holds the instance of the singleton
     *
     * @var Forms_Setup_DemoData|null
     */
    private static $_instance = null;

    /**
     * the application name to work on
     *
     * @var string
     */
    protected $_appName = Forms_Config::APP_NAME;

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
    protected $_models = [Forms_Model_Form::MODEL_NAME_PART];

    /**
     * key => id of the items and choices of the form built last
     *
     * @var array<string, string>
     */
    protected array $_ids = [];

    /**
     * key => type of the items of the form built last
     *
     * @var array<string, string>
     */
    protected array $_types = [];

    /**
     * the items of the form built last
     *
     * @var array<int, array<string, mixed>>
     */
    protected array $_items = [];

    protected int $_sorting = 0;

    public function __construct()
    {
    }

    /**
     * the singleton pattern
     *
     * @return Forms_Setup_DemoData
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
        $summerParty = Forms_Controller_Form::getInstance()->getAll()->find(
            fn(Forms_Model_Form $form) => (bool)preg_match(
                '/^(Sommerfest|Summer party) \d{4}$/',
                (string)$form->{Forms_Model_Form::FLD_NAME}
            ),
            null
        );
        return null !== $summerParty;
    }

    protected function _createSharedForms(): void
    {
        $restoreAcl = Forms_Controller::setAclChecks(false);
        try {
            $events = $this->_getEventsFolder();
            $this->_createSummerParty($events);
            $this->_createFirstAidCourse($events);
            $this->_createCompanyOuting($events);
            $this->_createEmployeeSurvey(Forms_Setup_Initialize::createSharedContainer());
        } finally {
            $restoreAcl();
        }
    }

    /**
     * a form in the personal folder of sclever (the current user)
     */
    protected function _createFormsForSclever(): void
    {
        $this->_startForm();
        $this->_item(
            'day',
            Forms_Model_FormItem::TYPE_DROPDOWN,
            $this->_l('Welcher Tag passt dir?', 'Which day suits you?'),
            [
                Forms_Model_FormItem::FLD_REQUIRED  => Forms_Model_FormItem::REQUIRED_YES,
                Forms_Model_FormItem::FLD_CHOICES   => $this->_choices([
                    'monday'    => $this->_l('Montag', 'Monday'),
                    'wednesday' => $this->_l('Mittwoch', 'Wednesday'),
                    'friday'    => $this->_l('Freitag', 'Friday'),
                ]),
            ]
        );
        $this->_item('bring', Forms_Model_FormItem::TYPE_MULTI_CHOICE, $this->_l('Ich bringe mit', 'I will bring'), [
            Forms_Model_FormItem::FLD_CHOICES   => $this->_choices([
                'rolls'     => $this->_l('Brötchen', 'Bread rolls'),
                'coffee'    => $this->_l('Kaffee', 'Coffee'),
                'fruit'     => $this->_l('Obst', 'Fruit'),
                'cheese'    => $this->_l('Käse', 'Cheese'),
            ]),
        ]);
        // the personal folder of sclever (the default container of the current user), with the access checks
        $form = Forms_Controller_Form::getInstance()->create(new Forms_Model_Form([
            Forms_Model_Form::FLD_NAME          => $this->_t('Teamfrühstück', 'Team breakfast'),
            Forms_Model_Form::FLD_DESCRIPTION   => $this->_t(
                'Wann frühstücken wir zusammen und wer bringt was mit?',
                'When do we have breakfast together and who brings what?'
            ),
            Forms_Model_Form::FLD_IS_PUBLIC     => true,
            Forms_Model_Form::FLD_ITEMS         => $this->_getItems(),
        ]));

        $restoreAcl = Forms_Controller::setAclChecks(false);
        try {
            $this->_createResponse($form, 'pwulf', ['day' => ['friday'], 'bring' => ['rolls', 'coffee']]);
            $this->_createResponse($form, 'jsmith', ['day' => ['wednesday'], 'bring' => ['fruit']]);
            $this->_createResponse($form, null, ['day' => ['friday'], 'bring' => ['cheese']]);
        } finally {
            $restoreAcl();
        }
    }

    /**
     * the shared folder of the events: sclever edits the forms and answers, the other users read them
     */
    protected function _getEventsFolder(): Tinebase_Model_Container
    {
        $name = $this->_t('Veranstaltungen', 'Events');
        try {
            return Tinebase_Container::getInstance()->getContainerByName(
                Forms_Model_Form::class,
                $name,
                Tinebase_Model_Container::TYPE_SHARED
            );
        } catch (Tinebase_Exception_NotFound) {
        }

        $grants = Tinebase_Model_Grants::getDefaultGrants();
        if (isset($this->_personas['sclever'])) {
            $grants->addRecord(new Tinebase_Model_Grants([
                'account_id'                        => $this->_personas['sclever']->getId(),
                'account_type'                      => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
                Tinebase_Model_Grants::GRANT_READ   => true,
                Tinebase_Model_Grants::GRANT_ADD    => true,
                Tinebase_Model_Grants::GRANT_EDIT   => true,
                Tinebase_Model_Grants::GRANT_DELETE => true,
                Tinebase_Model_Grants::GRANT_EXPORT => true,
            ]));
        }
        return Tinebase_Container::getInstance()->addContainer(new Tinebase_Model_Container([
            'name'              => $name,
            'type'              => Tinebase_Model_Container::TYPE_SHARED,
            'backend'           => 'Sql',
            'application_id'    => Tinebase_Application::getInstance()->getApplicationByName($this->_appName)->getId(),
            'model'             => Forms_Model_Form::class,
            'color'             => '#F57C00',
        ]), $grants, true);
    }

    /**
     * public and open: all item types, rules, places (the boat trip gets booked out) and prices
     */
    protected function _createSummerParty(Tinebase_Model_Container $folder): void
    {
        $date = new Tinebase_DateTime('first friday of july ' . ((int)Tinebase_DateTime::now()->format('Y') + 1));
        $year = $date->format('Y');
        $dateText = static::$_de ? $date->format('d.m.Y') : $date->format('F j, Y');

        $this->_startForm();
        $this->_item('participation', Forms_Model_FormItem::TYPE_SECTION, $this->_l('Teilnahme', 'Participation'));
        $this->_item('info', Forms_Model_FormItem::TYPE_TEXT, $this->_l('Programm', 'Programme'), [
            Forms_Model_FormItem::FLD_DESCRIPTION => $this->_l(
                "Ab 16 Uhr gibt es Spiele, Bootstouren und einen Grillkurs, ab 19 Uhr das Buffet.\n\n"
                    . '**Anmeldeschluss:** zwei Wochen vorher.',
                "From 4 pm there are games, boat trips and a barbecue course, from 7 pm the buffet.\n\n"
                    . '**Registration deadline:** two weeks before.'
            ),
        ]);
        $this->_item('name', Forms_Model_FormItem::TYPE_SHORT_TEXT, $this->_l('Name', 'Name'), [
            Forms_Model_FormItem::FLD_REQUIRED  => Forms_Model_FormItem::REQUIRED_YES,
            Forms_Model_FormItem::FLD_CONFIG    => [Forms_ItemType_ShortText::CONFIG_MAX_LENGTH => 100],
        ]);
        $this->_item('attend', Forms_Model_FormItem::TYPE_SINGLE_CHOICE, $this->_l('Kommst du?', 'Are you coming?'), [
            Forms_Model_FormItem::FLD_REQUIRED  => Forms_Model_FormItem::REQUIRED_YES,
            Forms_Model_FormItem::FLD_CHOICES   => $this->_choices([
                'yes'   => $this->_l('Ja, ich komme', 'Yes, I am coming'),
                'no'    => $this->_l('Nein, leider nicht', 'No, unfortunately not'),
            ]),
        ]);
        $ifComing = [$this->_rule('attend', Forms_Model_Rule::OPERATOR_CHOSEN, 'yes')];
        $this->_item(
            'reason',
            Forms_Model_FormItem::TYPE_LONG_TEXT,
            $this->_l('Schade! Magst du uns sagen, warum?', 'What a pity! Would you like to tell us why?'),
            [
                Forms_Model_FormItem::FLD_INDENTATION   => 2,
                Forms_Model_FormItem::FLD_VISIBILITY    => Forms_Model_FormItem::VISIBILITY_IF,
                Forms_Model_FormItem::FLD_RULES         => [
                    $this->_rule('attend', Forms_Model_Rule::OPERATOR_CHOSEN, 'no'),
                ],
            ]
        );
        $this->_item(
            'companions',
            Forms_Model_FormItem::TYPE_NUMBER,
            $this->_l('Begleitpersonen', 'Accompanying persons'),
            [
                Forms_Model_FormItem::FLD_INDENTATION   => 2,
                Forms_Model_FormItem::FLD_DESCRIPTION   => $this->_l('Höchstens drei.', 'Three at most.'),
                Forms_Model_FormItem::FLD_VISIBILITY    => Forms_Model_FormItem::VISIBILITY_IF,
                Forms_Model_FormItem::FLD_RULES         => $ifComing,
                Forms_Model_FormItem::FLD_CONFIG        => [
                    Forms_ItemType_Number::CONFIG_MIN       => 0,
                    Forms_ItemType_Number::CONFIG_MAX       => 3,
                    Forms_ItemType_Number::CONFIG_INTEGER   => true,
                ],
            ]
        );
        $this->_item('menu', Forms_Model_FormItem::TYPE_DROPDOWN, $this->_l('Essen', 'Meal'), [
            Forms_Model_FormItem::FLD_INDENTATION   => 2,
            Forms_Model_FormItem::FLD_REQUIRED      => Forms_Model_FormItem::REQUIRED_YES,
            Forms_Model_FormItem::FLD_VISIBILITY    => Forms_Model_FormItem::VISIBILITY_IF,
            Forms_Model_FormItem::FLD_RULES         => $ifComing,
            Forms_Model_FormItem::FLD_CHOICES       => $this->_choices([
                'meat'          => $this->_l('Mit Fleisch', 'With meat'),
                'vegetarian'    => $this->_l('Vegetarisch', 'Vegetarian'),
                'vegan'         => $this->_l('Vegan', 'Vegan'),
                'other'         => $this->_l('Etwas anderes', 'Something else'),
            ]),
        ]);
        $this->_item(
            'diet',
            Forms_Model_FormItem::TYPE_SHORT_TEXT,
            $this->_l('Was dürfen wir für dich vorbereiten?', 'What may we prepare for you?'),
            [
                Forms_Model_FormItem::FLD_INDENTATION   => 3,
                Forms_Model_FormItem::FLD_REQUIRED      => Forms_Model_FormItem::REQUIRED_YES,
                Forms_Model_FormItem::FLD_VISIBILITY    => Forms_Model_FormItem::VISIBILITY_IF,
                Forms_Model_FormItem::FLD_RULES         => [
                    $this->_rule('menu', Forms_Model_Rule::OPERATOR_CHOSEN, 'other'),
                ],
            ]
        );
        $this->_item('activities', Forms_Model_FormItem::TYPE_MULTI_CHOICE, $this->_l('Aktivitäten', 'Activities'), [
            Forms_Model_FormItem::FLD_INDENTATION   => 2,
            Forms_Model_FormItem::FLD_DESCRIPTION   => $this->_l(
                'Höchstens zwei, die Plätze sind begrenzt.',
                'Two at most, the places are limited.'
            ),
            Forms_Model_FormItem::FLD_VISIBILITY    => Forms_Model_FormItem::VISIBILITY_IF,
            Forms_Model_FormItem::FLD_RULES         => $ifComing,
            Forms_Model_FormItem::FLD_CONFIG        => [Forms_ItemType_MultiChoice::CONFIG_MAX_CHOICES => 2],
            Forms_Model_FormItem::FLD_CHOICES       => $this->_choices([
                'volleyball'    => [$this->_l('Beachvolleyball', 'Beach volleyball'), 12, null],
                'boat'          => [$this->_l('Bootstour', 'Boat trip'), 4, 15],
                'barbecue'      => [$this->_l('Grillkurs', 'Barbecue course'), 6, 25],
            ]),
        ]);
        $this->_item('arrival', Forms_Model_FormItem::TYPE_DATE, $this->_l('Ankunft', 'Arrival'), [
            Forms_Model_FormItem::FLD_INDENTATION   => 2,
            Forms_Model_FormItem::FLD_VISIBILITY    => Forms_Model_FormItem::VISIBILITY_IF,
            Forms_Model_FormItem::FLD_RULES         => $ifComing,
            Forms_Model_FormItem::FLD_CONFIG        => [Forms_ItemType_Date::CONFIG_WITH_TIME => true],
        ]);
        $this->_item('legal', Forms_Model_FormItem::TYPE_SECTION, $this->_l('Rechtliches', 'Legal'));
        // optional: a required consent with yes / no accepts only yes
        $this->_item(
            'photos',
            Forms_Model_FormItem::TYPE_CONSENT,
            $this->_l(
                'Fotos von mir dürfen im Intranet veröffentlicht werden',
                'Photos of me may be published in the intranet'
            ),
            [
                Forms_Model_FormItem::FLD_CONFIG    => [Forms_ItemType_Consent::CONFIG_YES_NO => true],
            ]
        );
        $this->_item(
            'terms',
            Forms_Model_FormItem::TYPE_CONSENT,
            $this->_l('Ich habe die Hinweise zur Anmeldung gelesen', 'I have read the notes on the registration'),
            [
                Forms_Model_FormItem::FLD_REQUIRED  => Forms_Model_FormItem::REQUIRED_YES,
                Forms_Model_FormItem::FLD_CONFIG    => [Forms_ItemType_Consent::CONFIG_YES_NO => false],
            ]
        );

        $form = Forms_Controller_Form::getInstance()->create(new Forms_Model_Form([
            Forms_Model_Form::FLD_CONTAINER_ID  => $folder->getId(),
            Forms_Model_Form::FLD_NAME          => $this->_t('Sommerfest ', 'Summer party ') . $year,
            Forms_Model_Form::FLD_DESCRIPTION   => $this->_t(
                "Unser Sommerfest am $dateText am See - bitte meldet euch bis zwei Wochen vorher an.",
                "Our summer party on $dateText at the lake - please register up to two weeks before."
            ),
            Forms_Model_Form::FLD_IS_PUBLIC     => true,
            Forms_Model_Form::FLD_VALID_UNTIL   => $date->getClone()->subDay(14),
            Forms_Model_Form::FLD_ITEMS         => $this->_getItems(),
        ]));

        // everyone who comes: name, number of companions, meal, activities, time of arrival, photos
        $coming = fn(string $name, int $companions, string $menu, array $activities, string $time, bool $photos) => [
            'name'          => $name,
            'attend'        => ['yes'],
            'companions'    => $companions,
            'menu'          => [$menu],
            'activities'    => $activities,
            'arrival'       => $date->format('Y-m-d') . ' ' . $time,
            'photos'        => $photos,
            'terms'         => true,
        ];

        $this->_createResponse($form, 'pwulf', $coming('Paul Wulf', 2, 'meat', ['boat', 'barbecue'], '16:00', true));
        $this->_createResponse($form, 'sclever', $coming('Susan Clever', 0, 'vegetarian', ['boat'], '15:30', true));
        // colleagues who answer in English
        $jsmith = $coming('John Smith', 1, 'other', ['volleyball', 'boat'], '17:00', false);
        $this->_createResponse($form, 'jsmith', ['diet' => 'Gluten-free, please'] + $jsmith, 'en');
        $this->_createResponse($form, 'jmcblack', [
            'name'      => 'James McBlack',
            'attend'    => ['no'],
            'reason'    => 'I am on holiday that weekend.',
            'photos'    => false,
            'terms'     => true,
        ], 'en');
        $this->_createResponse($form, 'rwright', $coming('Roberta Wright', 1, 'vegan', ['volleyball'], '16:30', true));
        $adminName = (string)$this->_adminUser->accountDisplayName;
        $this->_createResponse($form, 'admin', $coming($adminName, 0, 'meat', ['barbecue'], '18:00', true));
        // anonymous responses (public link): the boat trip is booked out with the first one
        $this->_createResponse($form, null, $coming('Clara Schmidt', 1, 'vegetarian', ['boat'], '16:00', true));
        $this->_createResponse($form, null, $coming('Max Mustermann', 3, 'meat', ['volleyball'], '19:00', false));
        $this->_createResponse($form, null, [
            'name'      => 'Erika Musterfrau',
            'attend'    => ['no'],
            'photos'    => false,
            'terms'     => true,
        ]);
    }

    /**
     * internal (users with the read grant): places per date, a date, a file to acknowledge, an uploaded file
     */
    protected function _createFirstAidCourse(Tinebase_Model_Container $folder): void
    {
        $this->_startForm();
        $this->_item('department', Forms_Model_FormItem::TYPE_SHORT_TEXT, $this->_l('Abteilung', 'Department'), [
            Forms_Model_FormItem::FLD_REQUIRED  => Forms_Model_FormItem::REQUIRED_YES,
        ]);
        $this->_item('date', Forms_Model_FormItem::TYPE_SINGLE_CHOICE, $this->_l('Termin', 'Date'), [
            Forms_Model_FormItem::FLD_REQUIRED  => Forms_Model_FormItem::REQUIRED_YES,
            Forms_Model_FormItem::FLD_CHOICES   => $this->_choices([
                'tuesday'   => [$this->_l('Dienstag, 9 bis 16 Uhr', 'Tuesday, 9 am to 4 pm'), 3, null],
                'thursday'  => [$this->_l('Donnerstag, 9 bis 16 Uhr', 'Thursday, 9 am to 4 pm'), 3, null],
                'saturday'  => [$this->_l('Samstag, 10 bis 17 Uhr', 'Saturday, 10 am to 5 pm'), 2, null],
            ]),
        ]);
        $this->_item(
            'last_course',
            Forms_Model_FormItem::TYPE_DATE,
            $this->_l('Wann war dein letzter Erste-Hilfe-Kurs?', 'When was your last first aid course?')
        );
        $this->_item(
            'certificate',
            Forms_Model_FormItem::TYPE_FILE_UPLOAD,
            $this->_l('Bescheinigung des letzten Kurses', 'Certificate of the last course'),
            [
                Forms_Model_FormItem::FLD_INDENTATION   => 2,
                Forms_Model_FormItem::FLD_VISIBILITY    => Forms_Model_FormItem::VISIBILITY_IF,
                Forms_Model_FormItem::FLD_RULES         => [
                    $this->_rule('last_course', Forms_Model_Rule::OPERATOR_ANSWERED),
                ],
            ]
        );
        $this->_item(
            'first_aider',
            Forms_Model_FormItem::TYPE_CONSENT,
            $this->_l('Ich möchte als Ersthelfer:in benannt werden', 'I would like to be named first aider'),
            [
                Forms_Model_FormItem::FLD_CONFIG    => [Forms_ItemType_Consent::CONFIG_YES_NO => true],
            ]
        );
        $notesFileId = $this->_createTempFile(
            $this->_t('Hinweise zum Erste-Hilfe-Kurs.txt', 'Notes on the first aid course.txt'),
            $this->_t(
                "Bitte bequeme Kleidung tragen. Der Kurs findet im Schulungsraum statt, für Getränke ist gesorgt.\n",
                "Please wear comfortable clothes. The course takes place in the training room, drinks are provided.\n"
            )
        );
        $this->_item(
            'notes',
            Forms_Model_FormItem::TYPE_FILE_ACK,
            $this->_l('Ich habe die Hinweise zum Kurs gelesen', 'I have read the notes on the course'),
            [
                Forms_Model_FormItem::FLD_REQUIRED  => Forms_Model_FormItem::REQUIRED_YES,
                Forms_Model_FormItem::FLD_CONFIG    => [Forms_ItemType_FileAck::CONFIG_NODE_ID => $notesFileId],
            ]
        );

        $form = Forms_Controller_Form::getInstance()->create(new Forms_Model_Form([
            Forms_Model_Form::FLD_CONTAINER_ID  => $folder->getId(),
            Forms_Model_Form::FLD_NAME          => $this->_t('Erste-Hilfe-Kurs', 'First aid course'),
            Forms_Model_Form::FLD_DESCRIPTION   => $this->_t(
                'Anmeldung zum Erste-Hilfe-Kurs im Haus (acht Doppelstunden an einem Tag).',
                'Registration for the in-house first aid course (eight double lessons in one day).'
            ),
            Forms_Model_Form::FLD_IS_PUBLIC     => false,
            Forms_Model_Form::FLD_ITEMS         => $this->_getItems(),
        ]));

        $certificateId = $this->_createTempFile(
            'First aid certificate John Smith.txt',
            "First aid course, John Smith, 2023-05-10\n"
        );
        $this->_createResponse($form, 'jsmith', [
            'department'    => 'Development',
            'date'          => ['tuesday'],
            'last_course'   => '2023-05-10',
            'certificate'   => $certificateId,
            'first_aider'   => true,
            'notes'         => true,
        ], 'en');
        $this->_createResponse($form, 'rwright', [
            'department'    => $this->_t('Controlling', 'Controlling'),
            'date'          => ['thursday'],
            'first_aider'   => false,
            'notes'         => true,
        ]);
        $this->_createResponse($form, 'pwulf', [
            'department'    => $this->_t('Geschäftsführung', 'Management'),
            'date'          => ['saturday'],
            'last_course'   => '2019-11-23',
            'first_aider'   => true,
            'notes'         => true,
        ]);
        $this->_createResponse($form, 'jmcblack', [
            'department'    => 'Sales',
            'date'          => ['saturday'],
            'notes'         => true,
        ], 'en');
    }

    /**
     * not open yet (valid from in the future), no responses
     */
    protected function _createCompanyOuting(Tinebase_Model_Container $folder): void
    {
        $year = (int)Tinebase_DateTime::now()->format('Y') + 1;

        $this->_startForm();
        $this->_item(
            'destination',
            Forms_Model_FormItem::TYPE_SINGLE_CHOICE,
            $this->_l('Wohin soll es gehen?', 'Where shall we go?'),
            [
                Forms_Model_FormItem::FLD_REQUIRED  => Forms_Model_FormItem::REQUIRED_YES,
                Forms_Model_FormItem::FLD_CHOICES   => $this->_choices([
                    'mountains' => $this->_l('Wandern im Harz', 'Hiking in the Harz mountains'),
                    'sea'       => $this->_l('Segeln auf der Ostsee', 'Sailing on the Baltic Sea'),
                    'city'      => $this->_l('Hafenrundfahrt in Hamburg', 'Harbour tour in Hamburg'),
                ]),
            ]
        );
        $this->_item('ideas', Forms_Model_FormItem::TYPE_LONG_TEXT, $this->_l('Weitere Ideen', 'More ideas'));

        Forms_Controller_Form::getInstance()->create(new Forms_Model_Form([
            Forms_Model_Form::FLD_CONTAINER_ID  => $folder->getId(),
            Forms_Model_Form::FLD_NAME          => $this->_t('Betriebsausflug ', 'Company outing ') . $year,
            Forms_Model_Form::FLD_DESCRIPTION   => $this->_t(
                'Die Abstimmung über das Ziel beginnt nächsten Monat.',
                'The vote on the destination starts next month.'
            ),
            Forms_Model_Form::FLD_IS_PUBLIC     => false,
            Forms_Model_Form::FLD_VALID_FROM    => Tinebase_DateTime::now()->addMonth(1),
            Forms_Model_Form::FLD_ITEMS         => $this->_getItems(),
        ]));
    }

    /**
     * public and closed (valid until in the past): a rating with a follow-up question (rule match "any")
     */
    protected function _createEmployeeSurvey(Tinebase_Model_Container $folder): void
    {
        $year = Tinebase_DateTime::now()->format('Y');

        $this->_startForm();
        $this->_item(
            'intro',
            Forms_Model_FormItem::TYPE_TEXT,
            $this->_l('Liebe Kolleginnen und Kollegen,', 'Dear colleagues,'),
            [
                Forms_Model_FormItem::FLD_DESCRIPTION => $this->_l(
                    'eure Antworten helfen uns, die Zusammenarbeit zu verbessern. Das Ausfüllen dauert etwa '
                        . '**fünf Minuten**.',
                    'your answers help us to improve how we work together. It takes about **five minutes**.'
                ),
            ]
        );
        $this->_item('workplace', Forms_Model_FormItem::TYPE_SECTION, $this->_l('Arbeitsplatz', 'Workplace'));
        $this->_item('area', Forms_Model_FormItem::TYPE_DROPDOWN, $this->_l('Bereich', 'Area'), [
            Forms_Model_FormItem::FLD_CHOICES   => $this->_choices([
                'sales'         => $this->_l('Vertrieb', 'Sales'),
                'development'   => $this->_l('Entwicklung', 'Development'),
                'administration' => $this->_l('Verwaltung', 'Administration'),
                'support'       => $this->_l('Support', 'Support'),
            ]),
        ]);
        $this->_item(
            'years',
            Forms_Model_FormItem::TYPE_NUMBER,
            $this->_l('Seit wie vielen Jahren bist du bei uns?', 'For how many years have you been with us?'),
            [
                Forms_Model_FormItem::FLD_CONFIG    => [
                    Forms_ItemType_Number::CONFIG_MIN       => 0,
                    Forms_ItemType_Number::CONFIG_MAX       => 50,
                    Forms_ItemType_Number::CONFIG_INTEGER   => true,
                ],
            ]
        );
        $this->_item(
            'satisfaction',
            Forms_Model_FormItem::TYPE_SINGLE_CHOICE,
            $this->_l('Wie zufrieden bist du insgesamt?', 'How satisfied are you overall?'),
            [
                Forms_Model_FormItem::FLD_REQUIRED  => Forms_Model_FormItem::REQUIRED_YES,
                Forms_Model_FormItem::FLD_CHOICES   => $this->_choices([
                    'very'      => $this->_l('Sehr zufrieden', 'Very satisfied'),
                    'rather'    => $this->_l('Zufrieden', 'Satisfied'),
                    'partly'    => $this->_l('Teils, teils', 'Partly'),
                    'not'       => $this->_l('Unzufrieden', 'Dissatisfied'),
                ]),
            ]
        );
        $this->_item(
            'improve',
            Forms_Model_FormItem::TYPE_LONG_TEXT,
            $this->_l('Was müsste sich ändern?', 'What would have to change?'),
            [
                Forms_Model_FormItem::FLD_INDENTATION   => 2,
                Forms_Model_FormItem::FLD_VISIBILITY    => Forms_Model_FormItem::VISIBILITY_IF,
                Forms_Model_FormItem::FLD_RULE_MATCH    => Forms_Model_FormItem::RULE_MATCH_ANY,
                Forms_Model_FormItem::FLD_RULES         => [
                    $this->_rule('satisfaction', Forms_Model_Rule::OPERATOR_CHOSEN, 'partly'),
                    $this->_rule('satisfaction', Forms_Model_Rule::OPERATOR_CHOSEN, 'not'),
                ],
            ]
        );
        $this->_item(
            'likes',
            Forms_Model_FormItem::TYPE_MULTI_CHOICE,
            $this->_l('Was gefällt dir besonders?', 'What do you like most?'),
            [
                Forms_Model_FormItem::FLD_DESCRIPTION   => $this->_l(
                    'Eine bis drei Antworten.',
                    'One to three answers.'
                ),
                Forms_Model_FormItem::FLD_CONFIG        => [
                    Forms_ItemType_MultiChoice::CONFIG_MIN_CHOICES  => 1,
                    Forms_ItemType_MultiChoice::CONFIG_MAX_CHOICES  => 3,
                ],
                Forms_Model_FormItem::FLD_CHOICES       => $this->_choices([
                    'team'      => $this->_l('Das Team', 'The team'),
                    'hours'     => $this->_l('Flexible Arbeitszeiten', 'Flexible working hours'),
                    'remote'    => $this->_l('Homeoffice', 'Working from home'),
                    'training'  => $this->_l('Weiterbildung', 'Further training'),
                    'canteen'   => $this->_l('Die Kantine', 'The canteen'),
                ]),
            ]
        );
        $this->_item(
            'remarks',
            Forms_Model_FormItem::TYPE_LONG_TEXT,
            $this->_l('Was möchtest du uns noch sagen?', 'Anything else you would like to tell us?')
        );

        $form = Forms_Controller_Form::getInstance()->create(new Forms_Model_Form([
            Forms_Model_Form::FLD_CONTAINER_ID  => $folder->getId(),
            Forms_Model_Form::FLD_NAME          => $this->_t('Mitarbeiterbefragung ', 'Employee survey ') . $year,
            Forms_Model_Form::FLD_DESCRIPTION   => $this->_t(
                'Die Befragung ist abgeschlossen, vielen Dank fürs Mitmachen!',
                'The survey is closed, thank you for taking part!'
            ),
            Forms_Model_Form::FLD_IS_PUBLIC     => true,
            Forms_Model_Form::FLD_VALID_FROM    => Tinebase_DateTime::now()->subMonth(2),
            Forms_Model_Form::FLD_VALID_UNTIL   => Tinebase_DateTime::now()->subDay(7),
            Forms_Model_Form::FLD_ITEMS         => $this->_getItems(),
        ]));

        $survey = fn(?string $area, ?int $years, string $satisfaction, array $likes, array $more = []) => array_merge(
            array_filter(['area' => $area ? [$area] : null, 'years' => $years], fn($value) => null !== $value),
            ['satisfaction' => [$satisfaction], 'likes' => $likes],
            $more
        );
        $this->_createResponse($form, 'pwulf', $survey('administration', 12, 'very', ['team', 'hours']));
        $this->_createResponse($form, 'sclever', $survey('administration', 6, 'rather', ['team', 'remote', 'canteen'], [
            'remarks'   => $this->_t(
                'Mehr Pflanzen im Büro wären schön.',
                'More plants in the office would be nice.'
            ),
        ]));
        $this->_createResponse($form, 'jsmith', $survey('development', 3, 'partly', ['remote', 'training'], [
            'improve'   => 'Fewer meetings, more time for focused work.',
        ]), 'en');
        $this->_createResponse($form, 'jmcblack', $survey('sales', 8, 'rather', ['team']), 'en');
        $this->_createResponse($form, 'rwright', $survey('administration', 15, 'very', ['hours', 'training']));
        $this->_createResponse($form, null, $survey('support', 2, 'not', ['canteen'], [
            'improve'   => $this->_t(
                'Die Erreichbarkeit am Wochenende sollte klar geregelt sein.',
                'Being available at weekends should be clearly arranged.'
            ),
        ]));
        $this->_createResponse($form, null, $survey('development', 5, 'rather', ['team', 'remote', 'hours']));
        $this->_createResponse($form, null, $survey(null, null, 'partly', ['hours'], [
            'improve'   => $this->_t('Bessere Ausstattung im Homeoffice.', 'Better equipment for working from home.'),
        ]));
        $this->_createResponse($form, null, $survey('sales', 1, 'very', ['team', 'training']));
    }

    protected function _startForm(): void
    {
        $this->_ids = [];
        $this->_types = [];
        $this->_sorting = 0;
        $this->_items = [];
    }

    /**
     * adds an item to the form built (see _startForm())
     *
     * @param array<int, array<string, string>> $label
     * @param array<string, mixed> $data
     */
    protected function _item(string $key, string $type, array $label, array $data = []): void
    {
        $this->_ids[$key] = Tinebase_Record_Abstract::generateUID();
        $this->_types[$key] = $type;
        $this->_items[] = array_merge([
            'id'                                => $this->_ids[$key],
            Forms_Model_FormItem::FLD_SORTING   => ++$this->_sorting,
            Forms_Model_FormItem::FLD_TYPE      => $type,
            Forms_Model_FormItem::FLD_LABEL     => $label,
        ], $data);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function _getItems(): array
    {
        return $this->_items;
    }

    /**
     * the choices of an item: key => label, or key => [label, total places, price]
     *
     * @param array<string, array> $choices
     * @return array<int, array<string, mixed>>
     */
    protected function _choices(array $choices): array
    {
        $result = [];
        $sorting = 0;
        foreach ($choices as $key => $choice) {
            [$label, $places, $price] = isset($choice[0]['language']) ? [$choice, null, null] : $choice;
            $this->_ids[$key] = Tinebase_Record_Abstract::generateUID();
            $result[] = [
                'id'                                => $this->_ids[$key],
                Forms_Model_Choice::FLD_SORTING     => ++$sorting,
                Forms_Model_Choice::FLD_LABEL       => $label,
                Forms_Model_Choice::FLD_TOTAL_PLACES => $places,
                Forms_Model_Choice::FLD_PRICE       => $price,
            ];
        }
        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    protected function _rule(string $itemKey, string $operator, ?string $choiceKey = null): array
    {
        return [
            Forms_Model_Rule::FLD_ITEM_ID   => $this->_ids[$itemKey],
            Forms_Model_Rule::FLD_CHOICE_ID => null === $choiceKey ? null : $this->_ids[$choiceKey],
            Forms_Model_Rule::FLD_OPERATOR  => $operator,
        ];
    }

    /**
     * a response to the form built last, sent by a persona ('admin': the admin user, null: anonymous, public link)
     *
     * @param array<string, mixed> $values item key => value (choices: their keys, files: the temp file id)
     */
    protected function _createResponse(
        Forms_Model_Form $form,
        ?string $persona,
        array $values,
        ?string $language = null
    ): void {
        $answers = [];
        foreach ($values as $key => $value) {
            $type = $this->_types[$key];
            $field = Forms_ItemType_Abstract::getInstance($type)->getValueField();
            if (in_array($type, Forms_Model_FormItem::CHOICE_TYPES, true)) {
                $value = array_map(fn(string $choiceKey) => $this->_ids[$choiceKey], $value);
            }
            $answers[] = [Forms_Model_Answer::FLD_ITEM_ID => $this->_ids[$key], $field => $value];
        }

        $user = match ($persona) {
            null    => Tinebase_User::createSystemUser(Tinebase_User::SYSTEM_USER_ANONYMOUS),
            'admin' => $this->_adminUser,
            default => $this->_personas[$persona],
        };
        $currentUser = Tinebase_Core::getUser();
        Tinebase_Core::set(Tinebase_Core::USER, $user);
        try {
            Forms_Controller_FormResponse::getInstance()->create(new Forms_Model_FormResponse([
                Forms_Model_FormResponse::FLD_FORM_ID       => $form->getId(),
                Forms_Model_FormResponse::FLD_OWNER_MODEL   => Forms_Model_Form::class,
                Forms_Model_FormResponse::FLD_OWNER_ID      => $form->getId(),
                Forms_Model_FormResponse::FLD_LANGUAGE      => $language ?? static::$_locale,
                Forms_Model_FormResponse::FLD_ANSWERS       => $answers,
            ]));
        } finally {
            Tinebase_Core::set(Tinebase_Core::USER, $currentUser);
        }
    }

    /**
     * a temp file (file to acknowledge of a form, uploaded file of a response), returns its id
     */
    protected function _createTempFile(string $name, string $content): string
    {
        $path = Tinebase_TempFile::getTempPath();
        file_put_contents($path, $content);
        return Tinebase_TempFile::getInstance()->createTempFile($path, $name)->getId();
    }

    /**
     * the text in the language of the demo data
     */
    protected function _t(string $de, string $en): string
    {
        return static::$_de ? $de : $en;
    }

    /**
     * a text of a form in all languages of the demo data
     *
     * @return array<int, array<string, string>>
     */
    protected function _l(string $de, string $en): array
    {
        return [
            ['language' => 'de', 'text' => $de],
            ['language' => 'en', 'text' => $en],
        ];
    }
}
