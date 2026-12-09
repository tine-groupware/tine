<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     CrewScheduling
 * @subpackage  Setup
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Jan Evers <j.evers@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * CrewScheduling demo data: the crew of a concert venue ("Kulturhalle Hafen")
 *
 * The venue has two sites (main hall and club). It runs free admission party nights on Fridays (club) and Saturdays
 * (main hall), ticketed concerts on Thursdays and some other events (poetry slam, private rentals, flea market). The
 * crew are mostly side job staff, so the shifts are planned with polls.
 *
 * All dates are relative to the day the demo data is created (rolling window, starting on monday two weeks ago), so
 * the data looks the same whenever it is created:
 *  - closed polls for the first period (2 weeks back, 3 weeks ahead), its events are staffed according to the replies:
 *    events up to 7 days ahead fully (as far as enough people are available), later ones partly
 *  - open polls for the following period (4 weeks) with replies of most participants, no crews yet
 *
 * The number of people needed per role and event type: see CREW_SIZES
 *
 * @package     CrewScheduling
 * @subpackage  Setup
 */
class CrewScheduling_Setup_DemoData extends Tinebase_Setup_DemoData_Abstract
{
    private static ?self $_instance = null;

    protected $_appName = CrewScheduling_Config::APP_NAME;

    protected static array $_requiredApplications = ['Admin', 'Addressbook', 'Calendar'];

    protected $_models = [];

    protected const TZ = 'Europe/Berlin';

    // scheduling role keys
    protected const SL = 'SL';    // shift lead
    protected const SEC = 'SEC';  // security / door
    protected const BAR = 'BAR';
    protected const GAR = 'GAR';  // cloakroom
    protected const TEC = 'TEC';  // sound & light
    protected const BOX = 'BOX';  // box office
    protected const STG = 'STG';  // stagehand

    // event type short names
    protected const ET_CLUB_NIGHT = 'CN';
    protected const ET_PARTY_NIGHT = 'PN';
    protected const ET_CONCERT = 'KO';
    protected const ET_CLUB_CONCERT = 'CK';
    protected const ET_AFTERSHOW = 'AS';
    protected const ET_LOAD_IN = 'AB';
    protected const ET_SLAM = 'PS';
    protected const ET_PRIVATE = 'PV';
    protected const ET_FLEA_MARKET = 'FM';

    // sites
    protected const HALL = 'hall';
    protected const CLUB = 'club';

    // planning periods in weeks, the window starts on monday WEEKS_BACK weeks ago
    protected const WEEKS_BACK = 2;
    protected const CLOSED_POLL_WEEKS = 5;
    protected const OPEN_POLL_WEEKS = 4;

    /**
     * number of people needed per role, by event type
     * (main hall: up to 1,500 guests at party nights, 2,000 at concerts; club: up to 300 guests)
     */
    protected const CREW_SIZES = [
        // free admission: no box office
        self::ET_CLUB_NIGHT     => [self::SL => 1, self::SEC => 4, self::BAR => 5, self::GAR => 2],
        // free admission: no box office
        self::ET_PARTY_NIGHT    => [self::SL => 1, self::SEC => 4, self::BAR => 6, self::GAR => 3, self::TEC => 1],
        self::ET_CONCERT        => [self::SL => 1, self::BOX => 2, self::SEC => 8, self::BAR => 5, self::GAR => 3,
            self::TEC => 2, self::STG => 2],
        self::ET_CLUB_CONCERT   => [self::SL => 1, self::BOX => 1, self::SEC => 4, self::BAR => 2, self::TEC => 1],
        self::ET_AFTERSHOW      => [self::SL => 1, self::SEC => 4, self::BAR => 4, self::TEC => 1],
        self::ET_LOAD_IN        => [self::STG => 4, self::TEC => 2],
        self::ET_SLAM           => [self::SL => 1, self::BOX => 1, self::BAR => 2, self::TEC => 1],
        self::ET_PRIVATE        => [self::SL => 1, self::SEC => 2, self::BAR => 4, self::GAR => 2, self::TEC => 1],
        self::ET_FLEA_MARKET    => [self::SL => 1, self::SEC => 2, self::BAR => 2, self::STG => 2],
    ];

    /**
     * behaviour if a role is required by several event types of an event (default: may be the same attendee)
     * concert + aftershow party: the shift lead stays, the bar changes shifts
     */
    protected const SAME_ROLE_SAME_ATTENDEE = [
        self::ET_CONCERT    => [self::SL => CrewScheduling_Config::OPTION_MUST, self::BAR => CrewScheduling_Config::OPTION_MUST_NOT],
        self::ET_AFTERSHOW  => [self::SL => CrewScheduling_Config::OPTION_MUST, self::BAR => CrewScheduling_Config::OPTION_MUST_NOT],
    ];

    /** @var array<string, CrewScheduling_Model_SchedulingRole> key => role */
    protected array $_schedulingRoles = [];
    /** @var array<string, Calendar_Model_EventType> short name => event type */
    protected array $_eventTypes = [];
    /** @var array<string, Addressbook_Model_Contact> */
    protected array $_sites = [];
    /** @var array<string, Addressbook_Model_Contact> staff key => contact */
    protected array $_staff = [];
    /** @var array<string, string[]> staff key => role keys */
    protected array $_staffRoles = [];
    /** @var array<string, string[]> staff key => site keys, empty = all sites */
    protected array $_staffSites = [];
    /** @var array<string, string[]> staff key => favorite days (ISO weekdays, date('N')) */
    protected array $_staffFavoriteDays = [];
    /** @var array<string, Addressbook_Model_List> role key => qualification list */
    protected array $_qualificationLists = [];
    protected ?Tinebase_Model_Container $_calendar = null;
    /** @var Calendar_Model_Event[] */
    protected array $_events = [];
    /** @var array<string, array<string, string>> "<role key>" => [contact id . event id => status] of closed polls */
    protected array $_closedPollReplies = [];
    /** the time the demo data is created for (see _getNow) */
    protected ?Tinebase_DateTime $_now = null;
    /** first days (00:00, Europe/Berlin) of the periods of the closed polls and of the open polls, end of the window */
    protected ?Tinebase_DateTime $_closedPeriodStart = null;
    protected ?Tinebase_DateTime $_openPeriodStart = null;
    protected ?Tinebase_DateTime $_windowEnd = null;

    public function __construct()
    {
    }

    public static function getInstance(): self
    {
        if (self::$_instance === null) {
            self::$_instance = new self();
        }
        return self::$_instance;
    }

    public function unsetInstance(): void
    {
        self::$_instance = null;
    }

    public static function hasBeenRun()
    {
        return CrewScheduling_Controller_SchedulingRole::getInstance()->searchCount(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(CrewScheduling_Model_SchedulingRole::class, [
                ['field' => CrewScheduling_Model_SchedulingRole::FLD_KEY, 'operator' => 'in', 'value' => [self::SL, self::SEC, self::BAR]],
            ])
        ) > 0;
    }

    protected static function _t(string $de, string $en): string
    {
        return static::$_de ? $de : $en;
    }

    /**
     * all dates of the demo data are relative to this time (tests override it to create the data for other days)
     */
    protected function _getNow(): Tinebase_DateTime
    {
        return Tinebase_DateTime::now();
    }

    /**
     * rolling window: starts on monday WEEKS_BACK weeks ago, then the periods of the closed and of the open polls
     */
    protected function _initPeriods(): void
    {
        $this->_now = $this->_getNow();
        // NOTE: modify() steps calendar days, addDay() adds 86400s and shifts the time at DST changes
        $this->_closedPeriodStart = $this->_now->getClone()->setTimezone(self::TZ)->modify('monday this week');
        $this->_closedPeriodStart->setTime(0, 0)->modify('-' . (7 * self::WEEKS_BACK) . ' days');
        $this->_openPeriodStart = $this->_closedPeriodStart->getClone()->modify('+' . (7 * self::CLOSED_POLL_WEEKS) . ' days');
        $this->_windowEnd = $this->_openPeriodStart->getClone()->modify('+' . (7 * self::OPEN_POLL_WEEKS) . ' days');
    }

    protected function _onCreate()
    {
        $calendarController = Calendar_Controller_Event::getInstance();
        $oldNotifications = $calendarController->sendNotifications(false);
        try {
            $this->_initPeriods();
            $this->_createSites();
            $this->_createStaff();
            $this->_createQualificationLists();
            $this->_createRoles();
            $this->_createEventTypes();
            $this->_createCalendar();
            $this->_createEvents();
            $this->_createPolls();
            $this->_assignCrews();
        } finally {
            $calendarController->sendNotifications($oldNotifications);
        }
    }

    protected function _getOrCreateSharedContainer(string $model, string $appName, string $name, string $color): Tinebase_Model_Container
    {
        try {
            return Tinebase_Container::getInstance()->getContainerByName($model, $name, Tinebase_Model_Container::TYPE_SHARED);
        } catch (Tinebase_Exception_NotFound) {
        }
        $container = Tinebase_Container::getInstance()->addContainer(new Tinebase_Model_Container([
            'name' => $name,
            'type' => Tinebase_Model_Container::TYPE_SHARED,
            'backend' => 'SQL',
            'application_id' => Tinebase_Application::getInstance()->getApplicationByName($appName)->getId(),
            'model' => $model,
            'color' => $color,
        ], true));

        Tinebase_Container::getInstance()->addGrants(
            $container->getId(),
            Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP,
            Tinebase_Group::getInstance()->getDefaultGroup()->getId(),
            $this->_userGrants,
            true
        );
        if (isset($this->_personas['sclever'])) {
            Tinebase_Container::getInstance()->addGrants(
                $container->getId(),
                Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
                $this->_personas['sclever']->getId(),
                $this->_adminGrants,
                true
            );
        }
        return $container;
    }

    /**
     * sites are contacts matching the site filter config
     */
    protected function _createSites(): void
    {
        $container = $this->_getOrCreateSharedContainer(
            Addressbook_Model_Contact::class,
            Addressbook_Config::APP_NAME,
            static::_t('Kulturhalle Standorte', 'Kulturhalle Sites'),
            '#5B4B8A'
        );

        $tbConfig = Tinebase_Config::getInstance();
        $features = $tbConfig->get(Tinebase_Config::ENABLED_FEATURES);
        $features[Tinebase_Config::FEATURE_SITE] = true;
        $tbConfig->set(Tinebase_Config::ENABLED_FEATURES, $features);
        if (empty($tbConfig->get(Tinebase_Config::SITE_FILTER))) {
            $tbConfig->set(Tinebase_Config::SITE_FILTER, [
                ['field' => 'container_id', 'operator' => 'equals', 'value' => $container->getId()],
            ]);
        }

        foreach (
            [
            self::HALL => static::_t('Großer Saal', 'Main Hall'),
            self::CLUB => static::_t('Club', 'Club'),
            ] as $key => $name
        ) {
            $this->_sites[$key] = Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
                'n_family' => $name,
                'org_name' => 'Kulturhalle Hafen',
                'adr_one_street' => 'Kaiweg 7',
                'adr_one_postalcode' => '20457',
                'adr_one_locality' => 'Hamburg',
                'adr_one_countryname' => 'DE',
                'container_id' => $container->getId(),
            ]), false);
        }
    }

    /**
     * the crew: side job staff with the roles they do, the sites they work at and favorite days
     */
    protected function _createStaff(): void
    {
        $container = $this->_getOrCreateSharedContainer(
            Addressbook_Model_Contact::class,
            Addressbook_Config::APP_NAME,
            static::_t('Kulturhalle Crew', 'Kulturhalle Crew'),
            '#D4572A'
        );

        // given name, family name, roles, sites (empty: all), favorite days (ISO weekdays), job
        $staff = [
            ['Mara', 'Kowalski', [self::SL, self::BAR], [], 6, static::_t('Studentin', 'Student')],
            ['Jonas', 'Brandt', [self::SL, self::SEC], [], 5, static::_t('Rettungssanitäter', 'Paramedic')],
            ['Leyla', 'Aydın', [self::SL, self::BAR], [], null, static::_t('Sozialarbeiterin', 'Social worker')],
            ['Tobias', 'Reimers', [self::SL, self::TEC], [self::HALL], 4, static::_t('Veranstaltungstechniker', 'Event technician')],
            ['Henrik', 'Lindqvist', [self::SL, self::SEC], [], 6, static::_t('Polizeistudent', 'Police cadet')],
            ['Dennis', 'Krüger', [self::SEC], [], 6, static::_t('Fitnesstrainer', 'Fitness trainer')],
            ['Aylin', 'Demir', [self::SEC], [], 5, static::_t('Studentin', 'Student')],
            ['Marco', 'Petersen', [self::SEC], [self::HALL], null, static::_t('Lagerist', 'Warehouse clerk')],
            ['Sven', 'Albers', [self::SEC, self::STG], [], null, static::_t('Zimmerer', 'Carpenter')],
            ['Kemal', 'Yıldız', [self::SEC], [], [5, 6], static::_t('Student', 'Student')],
            ['Nadine', 'Wolff', [self::SEC], [self::CLUB], 5, static::_t('Krankenpflegerin', 'Nurse')],
            ['Ole', 'Hansen', [self::SEC, self::STG], [self::HALL], null, static::_t('Hafenarbeiter', 'Dock worker')],
            ['Malte', 'Jensen', [self::SEC], [], 6, static::_t('Kampfsporttrainer', 'Martial arts coach')],
            ['Yusuf', 'Arslan', [self::SEC], [], 5, static::_t('Student', 'Student')],
            ['Tim', 'Bergmann', [self::SEC], [self::HALL], 4, static::_t('Elektriker', 'Electrician')],
            ['Sarah', 'Kühn', [self::SEC], [], null, static::_t('Justizangestellte', 'Court clerk')],
            ['Igor', 'Sokolov', [self::SEC], [], 6, static::_t('Busfahrer', 'Bus driver')],
            ['Finn', 'Jacobsen', [self::TEC, self::STG], [], 4, static::_t('Azubi Veranstaltungstechnik', 'Event tech apprentice')],
            ['Kai', 'Schröder', [self::TEC], [], null, static::_t('Tontechniker', 'Sound engineer')],
            ['Rieke', 'Martens', [self::TEC, self::BOX], [], [3, 4], static::_t('Studentin', 'Student')],
            ['Lukas', 'Behrens', [self::TEC], [], 6, static::_t('Lichtdesigner', 'Lighting designer')],
            ['Lena', 'Hoffmann', [self::BAR], [], [5, 6], static::_t('Studentin', 'Student')],
            ['Emre', 'Kaya', [self::BAR], [self::CLUB], 5, static::_t('Student', 'Student')],
            ['Anna', 'Petrović', [self::BAR], [], [5, 6], static::_t('Studentin', 'Student')],
            ['Ben', 'Schulz', [self::BAR, self::STG], [], 6, static::_t('Student', 'Student')],
            ['Clara', 'Nguyen', [self::BAR, self::BOX], [], 4, static::_t('Studentin', 'Student')],
            ['David', 'Meier', [self::BAR], [self::CLUB], 5, static::_t('Koch', 'Cook')],
            ['Elif', 'Şahin', [self::BAR, self::GAR], [], null, static::_t('Studentin', 'Student')],
            ['Felix', 'Wagner', [self::BAR], [self::HALL], 6, static::_t('Barista', 'Barista')],
            ['Lina', 'Frey', [self::BAR], [], 5, static::_t('Studentin', 'Student')],
            ['Moritz', 'Hagen', [self::BAR], [], 6, static::_t('Student', 'Student')],
            ['Johanna', 'Witt', [self::BAR], [], 4, static::_t('Grafikdesignerin', 'Graphic designer')],
            ['Luca', 'Romano', [self::BAR], [], 6, static::_t('Student', 'Student')],
            ['Marie', 'Dittmer', [self::BAR], [self::HALL], null, static::_t('Studentin', 'Student')],
            ['Tarek', 'Haddad', [self::BAR], [], 5, static::_t('Student', 'Student')],
            ['Svenja', 'Brockmann', [self::BAR, self::GAR], [], 6, static::_t('Friseurin', 'Hairdresser')],
            ['Pia', 'Lund', [self::BAR], [], null, static::_t('Studentin', 'Student')],
            ['Sophie', 'Lange', [self::GAR], [], null, static::_t('Erzieherin', 'Nursery teacher')],
            ['Greta', 'Möller', [self::GAR, self::BOX], [], [3, 7], static::_t('Rentnerin', 'Pensioner')],
            ['Hannah', 'Becker', [self::GAR], [], 6, static::_t('Schülerin', 'Pupil')],
            ['Ida', 'Thomsen', [self::BOX, self::GAR], [], 4, static::_t('Bürokauffrau', 'Office clerk')],
            ['Merle', 'Claussen', [self::GAR], [self::HALL], 6, static::_t('Studentin', 'Student')],
            ['Nele', 'Vogt', [self::BOX, self::BAR], [], 3, static::_t('Studentin', 'Student')],
            ['Paula', 'Richter', [self::GAR, self::BAR], [self::CLUB], 5, static::_t('Studentin', 'Student')],
            ['Jakob', 'Krause', [self::STG, self::BAR], [self::HALL], null, static::_t('Student', 'Student')],
            ['Mats', 'Lorenz', [self::STG], [], 7, static::_t('Tischler', 'Joiner')],
            ['Niklas', 'Ewert', [self::STG], [], 4, static::_t('Gerüstbauer', 'Scaffolder')],
            ['Hauke', 'Brodersen', [self::STG], [self::HALL], null, static::_t('Student', 'Student')],
        ];

        // favorite days are stored as comma separated rrule weekdays (see CrewScheduling/js/Application.js)
        $wkdays = [1 => 'MO', 2 => 'TU', 3 => 'WE', 4 => 'TH', 5 => 'FR', 6 => 'SA', 7 => 'SU'];

        foreach ($staff as $i => [$given, $family, $roles, $sites, $favoriteDays, $job]) {
            $favoriteDays = (array)$favoriteDays;
            $key = $given . ' ' . $family;
            $mail = strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $given . '.' . $family)) . '@example.org';
            $mail = preg_replace('/[^a-z.@]/', '', $mail);
            $this->_staff[$key] = Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
                'n_given' => $given,
                'n_family' => $family,
                'email' => $mail,
                'tel_cell' => sprintf('+49 151 %08d', 23400000 + $i * 7919),
                'org_name' => 'Kulturhalle Hafen',
                'title' => static::_t('Aushilfe', 'Casual staff'),
                'note' => $job,
                'container_id' => $container->getId(),
                'sites' => new Tinebase_Record_RecordSet(Addressbook_Model_ContactSite::class, array_map(fn($site) => [
                    Addressbook_Model_ContactSite::FLD_SITE => $this->_sites[$site]->getId(),
                ], $sites), true),
                'customfields' => $favoriteDays ? ['favorite_day' => implode(',', array_map(
                    fn($day) => $wkdays[$day],
                    $favoriteDays
                ))] : [],
            ]), false);
            $this->_staffRoles[$key] = $roles;
            $this->_staffSites[$key] = $sites;
            $this->_staffFavoriteDays[$key] = array_map('strval', $favoriteDays);
        }

        // favorite partners: people who like to work together
        foreach (
            [
            ['Lena Hoffmann', 'Lina Frey'],
            ['Anna Petrović', 'Ben Schulz'],
            ['Dennis Krüger', 'Kemal Yıldız'],
            ['Greta Möller', 'Ida Thomsen'],
            ] as [$a, $b]
        ) {
            foreach ([[$a, $b], [$b, $a]] as [$contactKey, $partnerKey]) {
                $contact = Addressbook_Controller_Contact::getInstance()->get($this->_staff[$contactKey]->getId());
                $cfs = $contact->customfields ?: [];
                $cfs['favorite_partner'] = [$this->_staff[$partnerKey]->getId()];
                $contact->customfields = $cfs;
                $this->_staff[$contactKey] = Addressbook_Controller_Contact::getInstance()->update($contact, false);
            }
        }
    }

    /**
     * qualification lists (required groups of the scheduling roles)
     */
    protected function _createQualificationLists(): void
    {
        $container = $this->_getOrCreateSharedContainer(
            Addressbook_Model_Contact::class,
            Addressbook_Config::APP_NAME,
            static::_t('Kulturhalle Crew', 'Kulturhalle Crew'),
            '#D4572A'
        );

        foreach (
            [
            self::SL => [static::_t('Schichtleitung', 'Shift leads'), static::_t('Dürfen eine Schicht leiten', 'May lead a shift')],
            self::SEC => [static::_t('Security (§34a)', 'Security (licensed)'), static::_t('Sachkundeprüfung nach §34a GewO', 'Security licence')],
            self::TEC => [static::_t('Technik', 'Technicians'), static::_t('Ton- und Lichttechnik', 'Sound and light')],
            ] as $roleKey => [$name, $description]
        ) {
            $members = [];
            foreach ($this->_staffRoles as $staffKey => $roles) {
                if (in_array($roleKey, $roles)) {
                    $members[] = $this->_staff[$staffKey]->getId();
                }
            }
            $this->_qualificationLists[$roleKey] = Addressbook_Controller_List::getInstance()->create(new Addressbook_Model_List([
                'name' => $name,
                'description' => $description,
                'type' => Addressbook_Model_List::LISTTYPE_LIST,
                'container_id' => $container->getId(),
                'members' => $members,
            ]));
        }
    }

    protected function _createRoles(): void
    {
        // key, name de, name en, color, shortfall action, lead time, qualification list
        $roles = [
            [self::SL, 'Schichtleitung', 'Shift Lead', '#B71C1C', CrewScheduling_Config::ACTION_FORBIDDEN, 3,
                'Verantwortlich für den Abend, Ansprechperson für Crew, Künstler:innen und Behörden.',
                'In charge of the night, contact for crew, artists and authorities.'],
            [self::SEC, 'Security / Einlass', 'Security / Door', '#263238', CrewScheduling_Config::ACTION_FORBIDDEN, 3,
                'Einlass, Taschenkontrolle, Besucherzählung und Sicherheit im Haus.',
                'Door, bag checks, counting guests and safety in the venue.'],
            [self::BAR, 'Bar', 'Bar', '#F9A825', CrewScheduling_Config::ACTION_EVENT_TENTATIVE, 0,
                'Getränkeausgabe und Kasse an der Bar.', 'Serving drinks and the bar till.'],
            [self::GAR, 'Garderobe', 'Cloakroom', '#6D4C41', CrewScheduling_Config::ACTION_NONE, 0,
                'Garderobe annehmen und ausgeben.', 'Taking and returning coats.'],
            [self::TEC, 'Technik', 'Sound & Light', '#1565C0', CrewScheduling_Config::ACTION_EVENT_TENTATIVE, 0,
                'Ton- und Lichttechnik, Betreuung der DJs und Bands.', 'Sound and light, looking after DJs and bands.'],
            [self::BOX, 'Abendkasse', 'Box Office', '#2E7D32', CrewScheduling_Config::ACTION_EVENT_TENTATIVE, 0,
                'Ticketverkauf und Ticketkontrolle bei Veranstaltungen mit Eintritt.',
                'Selling and checking tickets at ticketed events.'],
            [self::STG, 'Stagehand', 'Stagehand', '#757575', CrewScheduling_Config::ACTION_NONE, 0,
                'Auf- und Abbau, Bühnenumbau.', 'Load-in, load-out and changeovers.'],
        ];

        $grantsUser = $this->_personas['sclever'] ?? null;
        foreach ($roles as $order => [$key, $nameDe, $nameEn, $color, $shortfall, $leadTime, $descDe, $descEn]) {
            $role = CrewScheduling_Controller_SchedulingRole::getInstance()->create(new CrewScheduling_Model_SchedulingRole([
                CrewScheduling_Model_SchedulingRole::FLD_KEY => $key,
                CrewScheduling_Model_SchedulingRole::FLD_ORDER => $order,
                CrewScheduling_Model_SchedulingRole::FLD_NAME => static::_t($nameDe, $nameEn),
                CrewScheduling_Model_SchedulingRole::FLD_COLOR => $color,
                CrewScheduling_Model_SchedulingRole::FLD_DESCRIPTION => static::_t($descDe, $descEn),
                CrewScheduling_Model_SchedulingRole::FLD_SHORTFALL_ACTION => $shortfall,
                CrewScheduling_Model_SchedulingRole::FLD_EXCEEDANCE_ACTION => CrewScheduling_Config::ACTION_NONE,
                CrewScheduling_Model_SchedulingRole::FLD_LEADTIME => $leadTime,
                CrewScheduling_Model_SchedulingRole::FLD_NUM_REQUIRED_ROLE_ATTENDEE => 1,
                CrewScheduling_Model_SchedulingRole::FLD_ROLE_ATTENDEE_REQUIRED_GROUPS_OPERATOR => CrewScheduling_Config::OPERATOR_ONE_OF,
                CrewScheduling_Model_SchedulingRole::FLD_ROLE_ATTENDEE_REQUIRED_GROUPS => isset($this->_qualificationLists[$key])
                    ? new Tinebase_Record_RecordSet(CrewScheduling_Model_RequiredGroups::class, [[
                        CrewScheduling_Model_RequiredGroups::FLD_GROUP => $this->_qualificationLists[$key]->getId(),
                    ]], true) : null,
            ]));

            if ($grantsUser) {
                // the crew manager plans all roles
                Tinebase_Container::getInstance()->addGrants(
                    $role->{CrewScheduling_Model_SchedulingRole::FLD_CONTAINER_ID},
                    Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
                    $grantsUser->getId(),
                    [
                        Tinebase_Model_Grants::GRANT_READ,
                        CrewScheduling_Model_SchedulingRoleGrants::MANAGE_POLL,
                        CrewScheduling_Model_SchedulingRoleGrants::SEND_EMAILS,
                        CrewScheduling_Model_SchedulingRoleGrants::ASSIGN_ATTENDEE,
                        CrewScheduling_Model_SchedulingRoleGrants::RECEIVE_NOTIFICATIONS,
                    ],
                    true
                );
            }
            $this->_schedulingRoles[$key] = $role;
        }
    }

    protected function _createEventTypes(): void
    {
        // short name, name de, name en, color, description de, description en (crew sizes: see CREW_SIZES)
        $types = [
            [self::ET_CLUB_NIGHT, 'Clubnacht', 'Club Night', '#7B1FA2',
                'Partynacht im Club (bis 300 Gäste), Eintritt frei.', 'Party night in the club (up to 300 guests), free admission.'],
            [self::ET_PARTY_NIGHT, 'Partynacht', 'Party Night', '#C2185B',
                'Partynacht im großen Saal (bis 1.500 Gäste), Eintritt frei: keine Abendkasse, dafür mehr Security für Einlass und Besucherzählung.',
                'Party night in the main hall (up to 1,500 guests), free admission: no box office, but more security for the door and counting guests.'],
            [self::ET_CONCERT, 'Konzert', 'Concert', '#1976D2',
                'Konzert mit Ticketverkauf im großen Saal (bis 2.000 Gäste).', 'Ticketed concert in the main hall (up to 2,000 guests).'],
            [self::ET_CLUB_CONCERT, 'Clubkonzert', 'Club Concert', '#0097A7',
                'Kleines Konzert mit Ticketverkauf im Club.', 'Small ticketed concert in the club.'],
            [self::ET_AFTERSHOW, 'Aftershow-Party', 'Aftershow Party', '#E64A19',
                'Party im Anschluss an ein Konzert. Die Schichtleitung bleibt, die Bar wechselt die Schicht.',
                'Party after a concert. The shift lead stays, the bar changes shifts.'],
            [self::ET_LOAD_IN, 'Aufbau', 'Load-in', '#616161',
                'Aufbau von Bühne, Ton und Licht sowie Soundcheck für ein Konzert.',
                'Setting up stage, sound and light, and soundcheck for a concert.'],
            [self::ET_SLAM, 'Poetry Slam', 'Poetry Slam', '#689F38',
                'Poetry Slam im Club mit kleinem Eintritt.', 'Poetry slam in the club, small entry fee.'],
            [self::ET_PRIVATE, 'Private Veranstaltung', 'Private Event', '#455A64',
                'Vermietung für eine geschlossene Gesellschaft: keine Abendkasse.', 'Rental for a private party: no box office.'],
            [self::ET_FLEA_MARKET, 'Hallenflohmarkt', 'Indoor Flea Market', '#FFA000',
                'Flohmarkt am Sonntag im großen Saal mit Café.', 'Sunday flea market in the main hall with a café.'],
        ];

        foreach ($types as [$shortName, $nameDe, $nameEn, $color, $descDe, $descEn]) {
            $configs = [];
            foreach (self::CREW_SIZES[$shortName] as $roleKey => $count) {
                $configs[] = new CrewScheduling_Model_EventTypeConfig([
                    CrewScheduling_Model_EventTypeConfig::FLD_SCHEDULING_ROLE => $this->_schedulingRoles[$roleKey],
                    CrewScheduling_Model_EventTypeConfig::FLD_EVENT_TYPE => '...',
                    CrewScheduling_Model_EventTypeConfig::FLD_NUM_REQUIRED_ROLE_ATTENDEE => $count,
                    CrewScheduling_Model_EventTypeConfig::FLD_SAME_ROLE_SAME_ATTENDEE =>
                        self::SAME_ROLE_SAME_ATTENDEE[$shortName][$roleKey] ?? CrewScheduling_Config::OPTION_MAY,
                ]);
            }
            $this->_eventTypes[$shortName] = Calendar_Controller_EventType::getInstance()->create(new Calendar_Model_EventType([
                'short_name' => $shortName,
                'name' => $this->_getFreeEventTypeName(static::_t($nameDe, $nameEn)),
                'color' => $color,
                'description' => static::_t($descDe, $descEn),
                CrewScheduling_Config::CS_ROLE_CONFIGS => new Tinebase_Record_RecordSet(CrewScheduling_Model_EventTypeConfig::class, $configs),
            ]));
        }
    }

    /**
     * event type names are unique, other apps may have created one with the same name already (e.g. "Konzert"):
     * then the name of the venue is appended - the existing type stays as it is, it may have role configs of its own
     */
    protected function _getFreeEventTypeName(string $name): string
    {
        $taken = Calendar_Controller_EventType::getInstance()->searchCount(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Calendar_Model_EventType::class, [
                ['field' => 'name', 'operator' => 'equals', 'value' => $name],
            ])
        ) > 0;
        return $taken ? $name . ' (Kulturhalle)' : $name;
    }

    protected function _createCalendar(): void
    {
        $this->_calendar = $this->_getOrCreateSharedContainer(
            Calendar_Model_Event::class,
            Calendar_Config::APP_NAME,
            static::_t('Kulturhalle Programm', 'Kulturhalle Program'),
            '#C2185B'
        );
    }

    /**
     * the program of the rolling window (see _initPeriods)
     */
    protected function _createEvents(): void
    {
        $bands = ['Velvet Harbour', 'Nordlicht Orchestra', 'Mono Moon', 'Seegang', 'Static Bloom', 'Kalle & die Kraniche',
            'Neon Gulls', 'Brackwasser Trio', 'Moorlicht', 'Hafenkräne'];
        $partyThemes = ['90s & 2000s', 'Bass & Beats', 'Soul & Funk', 'Indie Rumble', 'Disco Deluxe'];
        $clubThemes = ['Indie & Alternative', 'Electro Swing', 'Hip-Hop Classics', 'Synthwave', 'Punkrock Karaoke'];
        $companies = ['Elbreederei Nord', 'Speicherstadt Logistik', 'Kaffeerösterei Kehrwieder'];

        $day = $this->_closedPeriodStart->getClone();
        $end = $this->_windowEnd;
        $n = 0;
        for (; $day < $end; $day->modify('+1 day')) {
            $weekday = (int)$day->format('N');
            $weekOfMonth = intdiv((int)$day->format('j') - 1, 7) + 1;
            $isLastWeek = (int)$day->format('j') + 7 > (int)$day->format('t');
            $n++;

            // closed on christmas eve, big party on new year's eve
            if ('12-24' === $day->format('m-d')) {
                continue;
            }
            if ('12-31' === $day->format('m-d')) {
                $this->_addEvent(
                    $day,
                    '22:00',
                    '06:00',
                    static::_t('Silvesterparty', 'New Year\'s Eve Party'),
                    static::_t('Eintritt frei', 'Free admission'),
                    [self::ET_PARTY_NIGHT],
                    self::HALL
                );
                continue;
            }

            switch ($weekday) {
                case 3: // wednesday
                    if (1 === $weekOfMonth) {
                        $this->_addEvent(
                            $day,
                            '19:30',
                            '23:00',
                            'Hafen-Slam',
                            static::_t('Poetry Slam', 'Poetry slam'),
                            [self::ET_SLAM],
                            self::CLUB
                        );
                    } elseif (3 === $weekOfMonth) {
                        $this->_addEvent($day, '18:00', '01:00', static::_t('Geschlossene Gesellschaft: ', 'Private event: ')
                            . $companies[$n % count($companies)], static::_t('Firmenfeier', 'Company party'), [self::ET_PRIVATE], self::HALL);
                    }
                    break;
                case 4: // thursday: concerts
                    $band = $bands[($n * 3) % count($bands)];
                    if (0 === (int)$day->format('W') % 2) {
                        $this->_addEvent($day, '13:00', '18:00', static::_t('Aufbau: ', 'Load-in: ') . $band, null, [self::ET_LOAD_IN], self::HALL);
                        $this->_addEvent(
                            $day,
                            '19:00',
                            '23:30',
                            $band,
                            static::_t('Konzert, Einlass 19 Uhr', 'Concert, doors 7 pm'),
                            [self::ET_CONCERT],
                            self::HALL
                        );
                    } else {
                        $this->_addEvent(
                            $day,
                            '19:30',
                            '23:00',
                            $band,
                            static::_t('Clubkonzert', 'Club concert'),
                            [self::ET_CLUB_CONCERT],
                            self::CLUB
                        );
                    }
                    break;
                case 5: // friday: club night
                    $this->_addEvent(
                        $day,
                        '22:00',
                        '04:00',
                        static::_t('Freitagsclub: ', 'Club Friday: ')
                        . $clubThemes[$n % count($clubThemes)],
                        static::_t('Eintritt frei', 'Free admission'),
                        [self::ET_CLUB_NIGHT],
                        self::CLUB
                    );
                    break;
                case 6: // saturday: party night, concert with aftershow party in the second week
                    if (2 === $weekOfMonth) {
                        $band = $bands[($n * 7) % count($bands)];
                        $this->_addEvent($day, '12:00', '17:00', static::_t('Aufbau: ', 'Load-in: ') . $band, null, [self::ET_LOAD_IN], self::HALL);
                        $this->_addEvent($day, '19:00', '04:00', $band . ' + Aftershow', static::_t(
                            'Konzert ab 19 Uhr (Tickets), danach Aftershow-Party (Eintritt frei)',
                            'Concert from 7 pm (tickets), then aftershow party (free admission)'
                        ), [self::ET_CONCERT, self::ET_AFTERSHOW], self::HALL);
                    } else {
                        $this->_addEvent(
                            $day,
                            '22:00',
                            '05:00',
                            'Saturday Night: ' . $partyThemes[$n % count($partyThemes)],
                            static::_t('Eintritt frei', 'Free admission'),
                            [self::ET_PARTY_NIGHT],
                            self::HALL
                        );
                    }
                    break;
                case 7: // sunday: flea market on the last sunday
                    if ($isLastWeek) {
                        $this->_addEvent(
                            $day,
                            '10:00',
                            '17:00',
                            static::_t('Hallenflohmarkt', 'Indoor Flea Market'),
                            null,
                            [self::ET_FLEA_MARKET],
                            self::HALL
                        );
                    }
                    break;
            }
        }
    }

    protected function _addEvent(
        Tinebase_DateTime $day,
        string $from,
        string $until,
        string $summary,
        ?string $description,
        array $eventTypes,
        string $site
    ): void {
        $dtstart = new Tinebase_DateTime($day->format('Y-m-d') . ' ' . $from . ':00', self::TZ);
        $dtend = new Tinebase_DateTime($day->format('Y-m-d') . ' ' . $until . ':00', self::TZ);
        if ($dtend <= $dtstart) {
            $dtend->modify('+1 day');
        }

        $organizer = isset($this->_personas['pwulf']) ? $this->_personas['pwulf']->contact_id : $this->_adminUserContact->getId();
        $event = new Calendar_Model_Event([
            'summary' => $summary,
            'description' => $description,
            'location' => 'Kulturhalle Hafen, ' . $this->_sites[$site]->n_family,
            'dtstart' => $dtstart->setTimezone('UTC'),
            'dtend' => $dtend->setTimezone('UTC'),
            'originator_tz' => self::TZ,
            'container_id' => $this->_calendar->getId(),
            'organizer' => $organizer,
            'class' => Calendar_Model_Event::CLASS_PUBLIC,
            'event_site' => $this->_sites[$site]->getId(),
            'event_types' => new Tinebase_Record_RecordSet(Calendar_Model_EventTypes::class, array_map(fn($et) => [
                Calendar_Model_EventTypes::FLD_EVENT_TYPE => $this->_eventTypes[$et]->getId(),
            ], $eventTypes), true),
            'attendee' => new Tinebase_Record_RecordSet(Calendar_Model_Attender::class),
        ]);
        $this->_events[] = Calendar_Controller_Event::getInstance()->create($event, false);
    }

    /**
     * deterministic availability of a staff member for an event (same answer in polls and crew assignment)
     */
    protected function _getAvailability(string $staffKey, Calendar_Model_Event $event): string
    {
        $dtstart = $event->dtstart->getClone()->setTimezone(self::TZ);
        $value = crc32($staffKey . '|' . $dtstart->format('Y-m-d H:i')) % 100;
        if (in_array($dtstart->format('N'), $this->_staffFavoriteDays[$staffKey] ?? [], true)) {
            $value = intdiv($value, 2);
        }
        return match (true) {
            $value < 50 => Calendar_Model_Attender::STATUS_ACCEPTED,
            $value < 65 => Calendar_Model_Attender::STATUS_TENTATIVE,
            default => Calendar_Model_Attender::STATUS_DECLINED,
        };
    }

    protected function _getStaffForRole(string $roleKey, ?string $site = null): array
    {
        return array_keys(array_filter(
            $this->_staffRoles,
            fn($roles, $staffKey) => in_array($roleKey, $roles)
            && (null === $site || empty($this->_staffSites[$staffKey]) || in_array($site, $this->_staffSites[$staffKey])),
            ARRAY_FILTER_USE_BOTH
        ));
    }

    protected function _getSiteKey(Calendar_Model_Event $event): string
    {
        return $event->getIdFromProperty('event_site') === $this->_sites[self::CLUB]->getId() ? self::CLUB : self::HALL;
    }

    /**
     * closed polls for the first period, open polls for the following period (see _initPeriods)
     */
    protected function _createPolls(): void
    {
        $closedPeriod = [$this->_closedPeriodStart, $this->_openPeriodStart->getClone()->modify('-1 day')];
        $openPeriod = [$this->_openPeriodStart, $this->_windowEnd->getClone()->modify('-1 day')];

        // role key, site (null: all), event types (null: all), closed poll for the first period
        $polls = [
            [self::SL, null, null, true],
            [self::SEC, null, null, true],
            [self::BAR, self::HALL, null, true],
            [self::BAR, self::CLUB, null, true],
            [self::GAR, null, null, false],
            [self::TEC, null, null, false],
            [self::BOX, null, null, false],
            [self::STG, null, [self::ET_LOAD_IN], false],
        ];

        foreach ([[$closedPeriod, true], [$openPeriod, false]] as [[$from, $until], $closed]) {
            foreach ($polls as [$roleKey, $site, $eventTypes, $hasClosedPoll]) {
                if ($closed && !$hasClosedPoll) {
                    continue;
                }
                $this->_createPoll($roleKey, $from, $until, $closed, $site, $eventTypes);
            }
        }
    }

    protected function _createPoll(
        string $roleKey,
        Tinebase_DateTime $from,
        Tinebase_DateTime $until,
        bool $closed,
        ?string $site,
        ?array $eventTypes
    ): void {
        $role = $this->_schedulingRoles[$roleKey];
        // closed polls: deadline was a week before the period, open polls: deadline in a week (before the period)
        $deadline = $closed ? $from->getClone()->modify('-7 days')
            : $this->_now->getClone()->setTimezone(self::TZ)->setTime(0, 0)->modify('+7 days');
        $period = static::_t(
            $from->format('d.m.') . ' – ' . $until->format('d.m.Y'),
            $from->format('m/d') . ' – ' . $until->format('m/d/Y')
        );
        $description = $role->name . ($site ? ' · ' . $this->_sites[$site]->n_family : '')
            . ($eventTypes ? ' · ' . implode(', ', array_map(fn($et) => $this->_eventTypes[$et]->name, $eventTypes)) : '')
            . ' · ' . $period . "\n\n" . static::_t(
                'Hallo zusammen, bitte tragt bis zum ' . $deadline->format('d.m.') . ' ein, an welchen Terminen ihr arbeiten könnt.',
                'Hi all, please let us know by ' . $deadline->format('m/d') . ' on which dates you can work.'
            );

        $participants = $this->_getStaffForRole($roleKey, $site);

        $poll = CrewScheduling_Controller_Poll::getInstance()->create(new CrewScheduling_Model_Poll([
            CrewScheduling_Model_Poll::FLD_SCHEDULING_ROLE => $role->getId(),
            CrewScheduling_Model_Poll::FLD_FROM => $from->getClone(),
            CrewScheduling_Model_Poll::FLD_UNTIL => $until->getClone(),
            CrewScheduling_Model_Poll::FLD_DEADLINE => $deadline,
            CrewScheduling_Model_Poll::FLD_DESCRIPTION => $description,
            CrewScheduling_Model_Poll::FLD_IS_CLOSED => $closed,
            CrewScheduling_Model_Poll::FLD_SITES => new Tinebase_Record_RecordSet(
                CrewScheduling_Model_PollSite::class,
                $site ? [[CrewScheduling_Model_PollSite::FLD_SITE => $this->_sites[$site]->getId()]] : [],
                true
            ),
            CrewScheduling_Model_Poll::FLD_EVENT_TYPES => new Tinebase_Record_RecordSet(
                CrewScheduling_Model_PollEventType::class,
                array_map(
                    fn($et) => [CrewScheduling_Model_PollEventType::FLD_EVENT_TYPE => $this->_eventTypes[$et]->getId()],
                    $eventTypes ?? []
                ),
                true
            ),
            CrewScheduling_Model_Poll::FLD_PARTICIPANTS => new Tinebase_Record_RecordSet(
                CrewScheduling_Model_PollParticipant::class,
                array_map(
                    fn($staffKey) => [CrewScheduling_Model_PollParticipant::FLD_CONTACT => $this->_staff[$staffKey]->getId()],
                    $participants
                ),
                true
            ),
        ]));

        $events = CrewScheduling_Controller_Poll::getInstance()->getEventsForPoll($poll);
        $participantIds = [];
        foreach ($poll->{CrewScheduling_Model_Poll::FLD_PARTICIPANTS} as $participant) {
            $participantIds[$participant->getIdFromProperty(CrewScheduling_Model_PollParticipant::FLD_CONTACT)] = $participant->getId();
        }

        foreach ($participants as $staffKey) {
            $contactId = $this->_staff[$staffKey]->getId();
            // in open polls about every fourth participant has not replied yet
            if (!$closed && crc32($staffKey . $roleKey . $site) % 4 === 0) {
                continue;
            }
            foreach ($events as $event) {
                $status = $this->_getAvailability($staffKey, $event);
                CrewScheduling_Controller_PollReply::getInstance()->create(new CrewScheduling_Model_PollReply([
                    CrewScheduling_Model_PollReply::FLD_POLL_PARTICIPANT_ID => $participantIds[$contactId],
                    CrewScheduling_Model_PollReply::FLD_EVENT_REF => CrewScheduling_Model_PollReply::getEventRef($event),
                    CrewScheduling_Model_PollReply::FLD_STATUS => $status,
                ]));
                if ($closed) {
                    $this->_closedPollReplies[$roleKey][$contactId . $event->getId()] = $status;
                }
            }
        }
    }

    /**
     * assigns the crews of the period of the closed polls: past events and events of the next 7 days get the full crew
     * as far as enough people are available, later ones partly (the shift lead is always planned)
     */
    protected function _assignCrews(): void
    {
        $fullyStaffedUntil = $this->_now->getClone()->addDay(7);
        $eventController = Calendar_Controller_Event::getInstance();

        foreach ($this->_events as $event) {
            if ($event->dtstart >= $this->_openPeriodStart) {
                continue;
            }
            $event = $eventController->get($event->getId());
            Tinebase_Record_Expander::expandRecord($event);
            $siteKey = $this->_getSiteKey($event);
            $fullyStaffed = $event->dtstart < $fullyStaffedUntil || crc32($event->summary) % 3 === 0;

            $assigned = [];
            $attendees = new Tinebase_Record_RecordSet(Calendar_Model_Attender::class);
            $rolesById = [];
            foreach ($this->_schedulingRoles as $key => $role) {
                $rolesById[$role->getId()] = $key;
            }
            foreach (CrewScheduling_Model_EventRoleConfig::getFromEvent($event) as $roleConfig) {
                $roleKey = $rolesById[$roleConfig->getIdFromProperty(CrewScheduling_Model_EventRoleConfig::FLD_ROLE)];
                $required = (int)$roleConfig->{CrewScheduling_Model_EventRoleConfig::FLD_NUM_REQUIRED_ROLE_ATTENDEE};
                // the shift lead is planned first
                $count = $fullyStaffed || self::SL === $roleKey ? $required
                    : max(0, $required - 1 - crc32($event->summary . $roleKey) % 2);

                // candidates: available according to the poll (or the availability if there was no poll), accepted first
                $candidates = [];
                foreach ($this->_getStaffForRole($roleKey, $siteKey) as $staffKey) {
                    if (isset($assigned[$staffKey])) {
                        continue;
                    }
                    $contactId = $this->_staff[$staffKey]->getId();
                    $status = $this->_closedPollReplies[$roleKey][$contactId . $event->getId()]
                        ?? $this->_getAvailability($staffKey, $event);
                    if (Calendar_Model_Attender::STATUS_DECLINED !== $status) {
                        // accepted before tentative, shuffled per event
                        $candidates[$staffKey] = (Calendar_Model_Attender::STATUS_ACCEPTED === $status ? 0 : 1000)
                            + crc32($staffKey . $event->getId()) % 1000;
                    }
                }
                asort($candidates);

                foreach (array_slice(array_keys($candidates), 0, $count) as $staffKey) {
                    $assigned[$staffKey] = true;
                    $attendees->addRecord(new Calendar_Model_Attender([
                        'user_type' => Calendar_Model_Attender::USERTYPE_USER,
                        'user_id' => $this->_staff[$staffKey]->getId(),
                        'role' => Calendar_Model_Attender::ROLE_REQUIRED,
                        'status' => Calendar_Model_Attender::STATUS_ACCEPTED,
                        CrewScheduling_Config::CREWSHEDULING_ROLES => new Tinebase_Record_RecordSet(CrewScheduling_Model_AttendeeRole::class, [[
                            CrewScheduling_Model_AttendeeRole::FLD_ROLE => $this->_schedulingRoles[$roleKey]->getId(),
                            CrewScheduling_Model_AttendeeRole::FLD_EVENT_TYPES => $roleConfig->{CrewScheduling_Model_EventRoleConfig::FLD_EVENT_TYPES},
                        ]], true),
                    ], true));
                }
            }

            if ($attendees->count() > 0) {
                $event->attendee = $attendees;
                $eventController->update($event, false);
            }
        }
    }
}
