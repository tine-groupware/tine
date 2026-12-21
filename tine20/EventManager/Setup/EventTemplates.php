<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     EventManager
 * @subpackage  Setup
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * the templates of events (first communion, children's bible day, tent camp) with their forms, in German and English
 *
 * The templates are created on install (also in production), they are not part of the demo data of EventManager. The
 * files to acknowledge are placeholders the organisers replace with their own documents.
 *
 * @package     EventManager
 * @subpackage  Setup
 */
class EventManager_Setup_EventTemplates extends Tinebase_Setup_DemoData_Abstract
{
    use Forms_Setup_DemoData_FormBuilderTrait;

    protected const NOT_REQUIRED = [Forms_Model_FormItem::FLD_REQUIRED => Forms_Model_FormItem::REQUIRED_NO];
    protected const INDENTED = [Forms_Model_FormItem::FLD_INDENTATION => 2];

    /**
     * holds the instance of the singleton
     *
     * @var EventManager_Setup_EventTemplates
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
    protected $_models = [
        EventManager_Model_Event::MODEL_NAME_PART,
        EventManager_Model_Registration::MODEL_NAME_PART,
        EventManager_Model_Appointment::MODEL_NAME_PART,
    ];

    private ?array $_templateContext = null;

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
        try {
            $containerName = EventManager_Config::getInstance()
                ->get(EventManager_Config::EVENT_TEMPLATES_CONTAINER_NAME);
            $container = Tinebase_Container::getInstance()->getContainerByName(
                EventManager_Model_Event::class,
                $containerName,
                Tinebase_Model_Container::TYPE_SHARED
            );

            $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(EventManager_Model_Event::class, [
                ['field' => 'container_id', 'operator' => 'equals', 'value' => $container->getId()],
            ]);

            // the templates, whatever the grants of the user who installs the app
            $restoreAcl = EventManager_Controller::setAclChecks(false);
            try {
                return EventManager_Controller_Event::getInstance()->searchCount($filter) > 0;
            } finally {
                $restoreAcl();
            }
        } catch (Tinebase_Exception_NotFound) {
            return false;
        }
    }

    /**
     * the singleton pattern
     *
     * @return EventManager_Setup_EventTemplates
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
        $this->_templateContext = null;
        if (self::$_instance !== null) {
            self::$_instance = null;
        }
    }

    /**
     * @see Tinebase_Setup_DemoData_Abstract
     */
    protected function _onCreate()
    {
        $this->createTemplates();
    }

    public function createTemplates(): void
    {
        if (self::hasBeenRun()) {
            return;
        }
        // the templates are created in their shared folder, whatever the grants of the user who installs the app
        $restoreAcl = EventManager_Controller::setAclChecks(false);
        try {
            $this->_createTemplates();
        } finally {
            $restoreAcl();
        }
    }

    protected function _createTemplates(): void
    {
        $this->_templateContext = null;

        $this->_createFirstCommunion();
        $this->_createChildrensBibleDay();
        $this->_createTentCamp();

        Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' Event Templates were created');
    }

    protected function _createFirstCommunion(): void
    {
        $this->_startForm();
        $this->_templateItem(
            'parish',
            Forms_Model_FormItem::TYPE_SINGLE_CHOICE,
            $this->_l(
                'Hiermit melde ich mein Kind zur Erstkommunionsvorbereitung in folgender Gemeinde an:',
                'I register my child for the preparation for the First Communion in the following parish:'
            ),
            [Forms_Model_FormItem::FLD_CHOICES => $this->_choices([
                'holy_family'   => $this->_l('Hl. Familie', 'Hl. Familie'),
                'st_hedwig'     => $this->_l('St. Hedwig', 'St. Hedwig'),
                'st_annen'      => $this->_l('St. Annen', 'St. Annen'),
            ])]
        );
        $this->_templateItem('baptism', Forms_Model_FormItem::TYPE_SECTION, $this->_l('Taufe', 'Baptism'));
        $this->_templateItem(
            'baptised_here',
            Forms_Model_FormItem::TYPE_CONSENT,
            $this->_l('Mein Kind wurde in unserer Pfarrei getauft.', 'My child was baptised in our parish.'),
            self::NOT_REQUIRED
        );
        $this->_templateItem(
            'baptism_date',
            Forms_Model_FormItem::TYPE_SHORT_TEXT,
            $this->_l('Taufdatum', 'Date of baptism')
        );
        $this->_templateItem(
            'baptism_place',
            Forms_Model_FormItem::TYPE_SHORT_TEXT,
            $this->_l('Taufort', 'Place of baptism')
        );
        $this->_templateItem(
            'baptism_church',
            Forms_Model_FormItem::TYPE_SHORT_TEXT,
            $this->_l('Taufkirche', 'Church of baptism')
        );
        $this->_templateItem(
            'mother',
            Forms_Model_FormItem::TYPE_SHORT_TEXT,
            $this->_l('Name der Mutter', "Mother's name")
        );
        $this->_templateItem(
            'father',
            Forms_Model_FormItem::TYPE_SHORT_TEXT,
            $this->_l('Name des Vaters', "Father's name")
        );
        $this->_templateItem(
            'baptism_certificate',
            Forms_Model_FormItem::TYPE_FILE_UPLOAD,
            $this->_l('Kopie der Taufurkunde (wenn vorhanden)', 'Copy of the baptism certificate (if available)'),
            self::NOT_REQUIRED
        );
        $this->_templateItem(
            'consents',
            Forms_Model_FormItem::TYPE_TEXT,
            $this->_l('Ich bin damit einverstanden, dass mein Kind:', 'I agree that my child:')
        );
        $this->_templateItem(
            'hymn_sheet',
            Forms_Model_FormItem::TYPE_CONSENT,
            $this->_l(
                'mit Vornamen auf dem Liederzettel des Erstkommunionsgottesdienstes genannt wird',
                'is named by first name on the hymn sheet of the First Communion service'
            ),
            self::NOT_REQUIRED + self::INDENTED
        );
        $this->_templateItem(
            'notices',
            Forms_Model_FormItem::TYPE_CONSENT,
            $this->_l(
                'mit Namen und Foto auf Aushängen in der Kirche zu sehen ist',
                'is shown with name and photo on notices in the church'
            ),
            self::INDENTED
        );
        $this->_templateItem(
            'privacy',
            Forms_Model_FormItem::TYPE_FILE_ACK,
            $this->_l('Datenschutzinformation', 'Privacy information'),
            $this->_description('Datenschutzerklärung', 'Privacy policy')
                + $this->_placeholderFile('Datenschutzinformation.txt')
        );

        $this->_createTemplate(
            $this->_l('Erstkommunion', 'First Communion'),
            $this->_l(
                'Anmeldung zur Vorbereitung auf die Erstkommunion. Bitte ergänzen Sie hier die Termine, den Ort und die'
                    . ' Ansprechpersonen.',
                'Registration for the preparation for the First Communion. Please add the dates, the place and the'
                    . ' contact persons here.'
            )
        );
    }

    protected function _createChildrensBibleDay(): void
    {
        $this->_startForm();
        $this->_templateItem(
            'meals',
            Forms_Model_FormItem::TYPE_SINGLE_CHOICE,
            $this->_l('Verpflegung', 'Meals'),
            [Forms_Model_FormItem::FLD_CHOICES => $this->_choices([
                'vegetarian'    => $this->_l('Vegetarisch', 'Vegetarian'),
                'meat'          => $this->_l('Mit Fleisch', 'With meat'),
            ])]
        );
        $this->_templateItem(
            'allergies',
            Forms_Model_FormItem::TYPE_LONG_TEXT,
            $this->_l('Allergien/Unverträglichkeiten', 'Allergies/intolerances')
        );
        $this->_templateItem(
            'parish',
            Forms_Model_FormItem::TYPE_SINGLE_CHOICE,
            $this->_l('Aus welcher Gemeinde kommen Sie?', 'Which parish are you from?'),
            [Forms_Model_FormItem::FLD_CHOICES => $this->_choices([
                'holy_family'   => $this->_l('Heilige Familie', 'Heilige Familie'),
                'st_hedwig'     => $this->_l('St. Hedwig', 'St. Hedwig'),
                'st_annen'      => $this->_l('St. Annen', 'St. Annen'),
                'other'         => $this->_l('Andere Gemeinde', 'Other parish'),
            ])]
        );
        $this->_templateItem(
            'other_parish',
            Forms_Model_FormItem::TYPE_SHORT_TEXT,
            $this->_l('Andere Gemeinde:', 'Other parish:'),
            self::INDENTED + $this->_visibleIf('parish', 'other')
        );
        $this->_templateItem(
            'message',
            Forms_Model_FormItem::TYPE_LONG_TEXT,
            $this->_l('Ihre Nachricht an uns', 'Your message to us'),
            self::NOT_REQUIRED + $this->_description('(optional)', '(optional)')
        );

        $this->_createTemplate(
            $this->_l('Kinderbibeltag', "Children's Bible Day"),
            $this->_l(
                'Ein Tag voller Geschichten aus der Bibel, mit Spielen, Basteln und Singen. Wir freuen uns, dass Du'
                    . ' beim Kinderbibeltag dabei sein möchtest!',
                'A day full of stories from the Bible, with games, crafts and singing. We are glad that you want to'
                    . " join the Children's Bible Day!"
            )
        );
    }

    protected function _createTentCamp(): void
    {
        $this->_startForm();
        $this->_templateItem(
            'age',
            Forms_Model_FormItem::TYPE_NUMBER,
            $this->_l('Alter im Zeltlager:', 'Age during the camp:'),
            $this->_description('Jahre', 'years') + [Forms_Model_FormItem::FLD_CONFIG => [
                Forms_ItemType_Number::CONFIG_MIN       => 0,
                Forms_ItemType_Number::CONFIG_INTEGER   => true,
            ]]
        );
        $this->_templateItem(
            'emergency_contact',
            Forms_Model_FormItem::TYPE_SECTION,
            $this->_l('Notfallkontakt in der Zeit des Zeltlagers:', 'Emergency contact during the camp:')
        );
        $this->_templateItem('emergency_name', Forms_Model_FormItem::TYPE_SHORT_TEXT, $this->_l('Name', 'Name'));
        $this->_templateItem(
            'emergency_phone',
            Forms_Model_FormItem::TYPE_SHORT_TEXT,
            $this->_l('Telefonnummer', 'Phone number')
        );
        $this->_templateItem(
            'emergency_email',
            Forms_Model_FormItem::TYPE_SHORT_TEXT,
            $this->_l('E-Mail-Adresse', 'E-mail address')
        );
        $this->_templateItem(
            'health',
            Forms_Model_FormItem::TYPE_TEXT,
            $this->_l(
                'Wir benötigen die nachfolgenden Angaben, um Ihr Kind während der Fahrt vor gesundheitlichen Gefahren'
                    . ' bewahren und in Notfallsituationen richtig handeln zu können!',
                'We need the following information to protect your child from health risks during the trip and to act'
                    . ' correctly in emergencies!'
            )
        );
        $this->_templateItem(
            'medication',
            Forms_Model_FormItem::TYPE_CONSENT,
            $this->_l(
                'Unser/Mein Kind muss während der Fahrt Medikamente einnehmen',
                'Our/my child has to take medication during the trip'
            ),
            self::NOT_REQUIRED
        );
        $this->_templateItem(
            'medication_details',
            Forms_Model_FormItem::TYPE_LONG_TEXT,
            $this->_l('Arzneimittel / Einnahmeturnus / Menge:', 'Medication / how often / dose:'),
            self::INDENTED + $this->_visibleIf('medication')
        );
        $this->_templateItem(
            'allergies',
            Forms_Model_FormItem::TYPE_CONSENT,
            $this->_l(
                'Es sind Allergien/Unverträglichkeiten zu beachten',
                'There are allergies/intolerances to consider'
            ),
            self::NOT_REQUIRED
        );
        $this->_templateItem(
            'allergy_details',
            Forms_Model_FormItem::TYPE_LONG_TEXT,
            $this->_l(
                'Unser/Mein Kind leidet unter folgenden Allergien/Unverträglichkeiten:',
                'Our/my child has the following allergies/intolerances:'
            ),
            self::INDENTED + $this->_visibleIf('allergies')
        );
        $this->_templateItem(
            'eating_habits',
            Forms_Model_FormItem::TYPE_LONG_TEXT,
            $this->_l('Nahrungsgewohnheiten', 'Eating habits')
        );
        $this->_templateItem(
            'meals',
            Forms_Model_FormItem::TYPE_SINGLE_CHOICE,
            $this->_l('Verpflegung', 'Meals'),
            [Forms_Model_FormItem::FLD_CHOICES => $this->_choices([
                'meat'          => $this->_l('Mit Fleisch', 'With meat'),
                'vegetarian'    => $this->_l('Vegetarisch', 'Vegetarian'),
            ])]
        );
        $this->_templateItem(
            'consents',
            Forms_Model_FormItem::TYPE_TEXT,
            $this->_l('Ich bin damit einverstanden, dass...', 'I agree that...')
        );
        $this->_declaration(
            'small_groups',
            'mein Kind für bestimmte Unternehmungen und in begrenztem Umfang (z. B. Stadtbesichtigung, Einkäufe etc.)'
                . ' in Kleingruppen (mind. 3 Personen) ohne Aufsichtsperson unterwegs sein darf.',
            'my child may go out without a supervisor in small groups (at least 3 people) for certain activities and'
                . ' to a limited extent (e.g. sightseeing, shopping).'
        );
        $this->_templateItem(
            'swimming',
            Forms_Model_FormItem::TYPE_CONSENT,
            $this->_l(
                'mein Kind an Badeausflügen unter Aufsicht teilnehmen kann.',
                'my child may take part in supervised swimming trips.'
            ),
            self::NOT_REQUIRED + self::INDENTED
        );
        $this->_templateItem(
            'swimming_skills',
            Forms_Model_FormItem::TYPE_SINGLE_CHOICE,
            $this->_l('Schwimmkenntnisse des Kindes', "The child's swimming skills"),
            [
                Forms_Model_FormItem::FLD_CHOICES       => $this->_choices([
                    'non_swimmer'   => $this->_l('Mein Kind ist Nichtschwimmer', 'My child cannot swim'),
                    'swimmer'       => $this->_l('Mein Kind ist Schwimmer/Schwimmerin', 'My child can swim'),
                ]),
                Forms_Model_FormItem::FLD_INDENTATION   => 3,
            ] + $this->_visibleIf('swimming')
        );
        $this->_templateItem(
            'swimming_badge',
            Forms_Model_FormItem::TYPE_SHORT_TEXT,
            $this->_l('Mein Kind hat folgendes Schwimmabzeichen', 'My child has the following swimming badge'),
            [Forms_Model_FormItem::FLD_INDENTATION => 3] + $this->_visibleIf('swimming_skills', 'swimmer')
        );
        $this->_declaration(
            'car',
            'mein Kind in PKW/Kleinbus mit Leitenden als Fahrer/Fahrerin mitfahren darf.',
            'my child may travel in a car/minibus driven by one of the leaders.'
        );
        $this->_declaration(
            'plaster',
            'mein Kind im Falle einer kleineren Verletzung (z. B. Schnitt, Schürfwunde etc.) ein handelsübliches'
                . ' Pflaster erhält.',
            'my child gets a standard plaster in case of a minor injury (e.g. a cut or a graze).'
        );
        $this->_declaration(
            'tick',
            'mein Kind bei einem Zeckenbiss die Zecke von einer Betreuungsperson entfernt bekommt.',
            'a supervisor may remove a tick from my child after a tick bite.'
        );
        $this->_declaration(
            'sent_home',
            'mein Kind, wenn es ständig oder in einer schwerwiegenden Sache gegen die Anordnung der GruppenleiterInnen'
                . ' verstößt, nach Rücksprache mit der Leitung der Veranstaltung und mir auf eigene Kosten und'
                . ' Verantwortung vorzeitig nach Hause geschickt oder von mir abgeholt werden kann.',
            'my child may be sent home early or picked up by me, at my own cost and responsibility and after'
                . ' consulting the leaders of the event and me, if it repeatedly or seriously disobeys the instructions'
                . ' of the group leaders.'
        );
        $this->_templateItem(
            'other',
            Forms_Model_FormItem::TYPE_LONG_TEXT,
            $this->_l(
                'Sonstige Dinge, die beachtet werden müssen oder die Sie uns mitteilen möchten:',
                'Anything else we should consider or you would like to tell us:'
            ),
            self::NOT_REQUIRED
        );
        $this->_templateItem(
            'liability',
            Forms_Model_FormItem::TYPE_TEXT,
            $this->_l(
                'Für uns gehört es zu einer guten Vorbereitung, auch alle rechtlichen Fragen vorher genau zu klären.'
                    . ' Da unsere Leiter ehrenamtlich tätig sind, können wir ihnen keine weitgehende persönliche'
                    . ' Haftung auferlegen. Unsere Haftung ist daher wie folgt auf die Versicherungsleistung'
                    . ' beschränkt:',
                'Good preparation includes clarifying all legal questions beforehand. As our leaders are volunteers,'
                    . ' we cannot impose extensive personal liability on them. Our liability is therefore limited to'
                    . ' the insurance cover as follows:'
            ),
            $this->_description(
                "• Die persönliche Haftung der Leiter ist über die Leistung der vorhandenen Versicherung hinaus"
                    . " ausgeschlossen, soweit dies gesetzlich zulässig ist, also auch im Falle einer Fahrlässigkeit."
                    . " Dies gilt insbesondere, wenn ein Teilnehmer einen Schaden erleidet oder verursacht, nachdem er"
                    . " eine Weisung der Leitung unbeachtet gelassen oder sich unerlaubt von der Gemeinschaft entfernt"
                    . " hat.\n"
                    . "• Verursacht ein Teilnehmer einen Schaden, für welchen ein Leiter in Anspruch genommen wird, so"
                    . " ist dieser verpflichtet, den in Anspruch Genommenen von der Haftung freizustellen, soweit keine"
                    . " Versicherung den Schaden übernimmt.\n\n"
                    . "Ich wurde über das Programm des Zeltlagers informiert und weiß, dass u. a. folgende"
                    . " Programmpunkte durchgeführt werden: Stadttag, Nachtspiele, Sternlauf, Sauerei, Postenläufe,"
                    . " Waldspiele, Schwimmen, Küchen- & Klodienst.",
                "• The personal liability of the leaders beyond the cover of the existing insurance is excluded as far"
                    . " as the law permits, i.e. also in case of negligence. This applies in particular if a"
                    . " participant suffers or causes damage after ignoring an instruction of the leaders or leaving"
                    . " the group without permission.\n"
                    . "• If a participant causes damage for which a leader is held liable, the participant must"
                    . " indemnify the leader, as far as no insurance covers the damage.\n\n"
                    . "I have been informed about the programme of the camp and know that it includes, among other"
                    . " things: town day, night games, star run, messy games, orienteering, forest games, swimming,"
                    . " kitchen & toilet duty."
            )
        );
        $this->_declaration(
            'surplus',
            'Verzicht auf die Rückerstattung von Überschüssen',
            'Waiver of the refund of surpluses',
            $this->_description(
                'Hiermit erkläre ich/wir mich/uns einverstanden, dass ein geringfügiger Überschuss nicht an mich'
                    . ' zurückgezahlt werden muss, sondern für die Zeltlager der folgenden Jahre verwendet werden'
                    . ' darf.',
                'I/we agree that a small surplus does not have to be paid back to me, but may be used for the camps'
                    . ' of the following years.'
            ),
            false
        );
        $this->_templateItem(
            'infection_protection',
            Forms_Model_FormItem::TYPE_FILE_ACK,
            $this->_l('Belehrung nach Infektionsschutzgesetz', 'Instruction under the Infection Protection Act'),
            $this->_description(
                'Ich/Wir haben die "Belehrung für Eltern und sonstige Sorgeberechtigte gem. § 34 Abs. 5 S. 2'
                    . ' Infektionsschutzgesetz (IfSG)" zur Kenntnis genommen.',
                'I/we have taken note of the "Instruction for parents and other guardians according to § 34 (5)'
                    . ' sentence 2 of the Infection Protection Act (IfSG)".'
            ) + $this->_placeholderFile('Belehrung Infektionsschutzgesetz.txt')
        );
        $this->_templateItem(
            'photo_consent',
            Forms_Model_FormItem::TYPE_FILE_UPLOAD,
            $this->_l('Foto- und Videoaufnahmen', 'Photos and videos'),
            $this->_description(
                'Einwilligungserklärung über die Erstellung von Foto- und Videoaufnahmen meines Kindes während der'
                    . ' Veranstaltung (bitte die Einwilligung ausfüllen und unterschrieben hier wieder hochladen)',
                'Consent to photos and videos of my child during the event (please fill in the consent, sign it and'
                    . ' upload it here)'
            )
        );
        $this->_templateItem(
            'privacy',
            Forms_Model_FormItem::TYPE_FILE_ACK,
            $this->_l('Datenschutzhinweis', 'Privacy notice'),
            $this->_description('Datenschutzinformation für das Zeltlager', 'Privacy information for the camp')
                + $this->_placeholderFile('Datenschutzinformation Zeltlager.txt')
        );

        $this->_createTemplate(
            $this->_l('Zeltlager', 'Tent camp'),
            $this->_l(
                'Anmeldung zum Zeltlager. Bitte ergänzen Sie hier das Programm, die Kosten und die Ansprechpersonen.',
                'Registration for the tent camp. Please add the programme, the costs and the contact persons here.'
            )
        );
    }

    /**
     * an item of the form of a template: items that expect an answer are required unless said otherwise
     *
     * @param array<int, array<string, string>> $label
     * @param array<string, mixed> $data
     */
    protected function _templateItem(string $key, string $type, array $label, array $data = []): void
    {
        if (Forms_ItemType_Abstract::getInstance($type)->expectsAnswer()) {
            $data += [Forms_Model_FormItem::FLD_REQUIRED => Forms_Model_FormItem::REQUIRED_YES];
        }
        $this->_item($key, $type, $label, $data);
    }

    /**
     * a declaration to accept: a checkbox to tick (the default of a consent is yes / no, e.g. for the GDPR)
     *
     * @param array<string, mixed> $data
     */
    protected function _declaration(string $key, string $de, string $en, array $data = [], bool $indented = true): void
    {
        $this->_templateItem(
            $key,
            Forms_Model_FormItem::TYPE_CONSENT,
            $this->_l($de, $en),
            $data + ($indented ? self::INDENTED : []) + [
                Forms_Model_FormItem::FLD_CONFIG => [Forms_ItemType_Consent::CONFIG_YES_NO => false],
            ]
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function _description(string $de, string $en): array
    {
        return [Forms_Model_FormItem::FLD_DESCRIPTION => $this->_l($de, $en)];
    }

    /**
     * the item is only shown if the given item is answered / its given choice is chosen
     *
     * @return array<string, mixed>
     */
    protected function _visibleIf(string $itemKey, ?string $choiceKey = null): array
    {
        return [
            Forms_Model_FormItem::FLD_VISIBILITY    => Forms_Model_FormItem::VISIBILITY_IF,
            Forms_Model_FormItem::FLD_RULES         => [
                $this->_rule($itemKey, Forms_Model_Rule::OPERATOR_CHOSEN, $choiceKey),
            ],
        ];
    }

    /**
     * the file to acknowledge: a placeholder the organisers replace with their own document (temp file, stored in the
     * folder of the event on save)
     *
     * @return array<string, mixed>
     */
    protected function _placeholderFile(string $fileName): array
    {
        return [Forms_Model_FormItem::FLD_CONFIG => [Forms_ItemType_FileAck::CONFIG_NODE_ID => $this->_createTempFile(
            $fileName,
            "Platzhalter: Bitte ersetzen Sie diese Datei im Formular der Veranstaltung durch Ihr eigenes Dokument.\n\n"
                . "Placeholder: please replace this file in the form of the event with your own document.\n"
        )]];
    }

    protected function _getTemplateContext(): array
    {
        if ($this->_templateContext === null) {
            $config = EventManager_Config::getInstance();

            $this->_templateContext = [
                'container_id' => EventManager_Setup_Initialize::_getOrCreateSharedEventContainer(
                    $config->get(EventManager_Config::EVENT_TEMPLATES_CONTAINER_NAME),
                    EventManager_Model_Event::class,
                    EventManager_Config::APP_NAME
                )->getId(),
                'type'           => $config->get(EventManager_Config::EVENT_TYPE)->records->getById('1'),
                'status'         => $config->get(EventManager_Config::EVENT_STATUS)->records->getById('2'),
                'contact_fields' => EventManager_Model_ContactFields::getDefaultConfig(),
            ];
        }
        return $this->_templateContext;
    }

    /**
     * a template (draft) with the form built last
     *
     * @param array<int, array<string, string>> $name
     * @param array<int, array<string, string>> $description
     */
    protected function _createTemplate(array $name, array $description): EventManager_Model_Event
    {
        $ctx = $this->_getTemplateContext();

        return EventManager_Controller_Event::getInstance()->create(new EventManager_Model_Event([
            EventManager_Model_Event::FLD_CONTAINER_ID                => $ctx['container_id'],
            EventManager_Model_Event::FLD_NAME                        => $name,
            EventManager_Model_Event::FLD_START                       => '',
            EventManager_Model_Event::FLD_END                         => '',
            EventManager_Model_Event::FLD_REGISTRATION_POSSIBLE_UNTIL => '',
            EventManager_Model_Event::FLD_LOCATION_RECORD             => '',
            EventManager_Model_Event::FLD_TYPE                        => $ctx['type'],
            EventManager_Model_Event::FLD_STATUS                      => $ctx['status'],
            EventManager_Model_Event::FLD_FEE                         => '',
            EventManager_Model_Event::FLD_TOTAL_PLACES                => '',
            EventManager_Model_Event::FLD_BOOKED_PLACES               => '',
            EventManager_Model_Event::FLD_AVAILABLE_PLACES            => '',
            EventManager_Model_Event::FLD_PARTICIPANT_CONTACT_FIELDS  => $ctx['contact_fields'],
            EventManager_Model_Event::FLD_REGISTRANT_CONTACT_FIELDS   => $ctx['contact_fields'],
            EventManager_Model_Event::FLD_IS_TEMPLATE                 => true,
            EventManager_Model_Event::FLD_FORM                        => [
                Forms_Model_Form::FLD_NAME  => $name[0]['text'],
                Forms_Model_Form::FLD_ITEMS => $this->_getItems(),
            ],
            EventManager_Model_Event::FLD_REGISTRATIONS               => [],
            EventManager_Model_Event::FLD_APPOINTMENTS                => [],
            EventManager_Model_Event::FLD_DESCRIPTION                 => $description,
        ]));
    }
}
