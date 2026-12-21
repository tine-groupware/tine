<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     EventManager
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 *
 */

/**
 * class for EventManager Templates initialization
 *
 * the templates are created on install (also in production): not part of the demo data of EventManager
 *
 * @package     Setup
 */
class EventManager_Setup_EventTemplates extends Tinebase_Setup_DemoData_Abstract
{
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

    private ?array $_templateContext = null;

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
     *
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

        $notRequired = [Forms_Model_FormItem::FLD_REQUIRED => Forms_Model_FormItem::REQUIRED_NO];
        $indented = [Forms_Model_FormItem::FLD_INDENTATION => 2];
        // declarations to accept: a checkbox to tick (the default of a consent is yes / no, e.g. for the GDPR)
        $tickToAccept = [Forms_Model_FormItem::FLD_CONFIG => [Forms_ItemType_Consent::CONFIG_YES_NO => false]];

        // template 1
        $this->_createTemplate('Erstkommunion', [
            $this->_choiceItem(
                'Hier mit melde ich mein Kind zur Erstkommunionsvorbereitung in folgender Gemeinde an:',
                [$this->_formChoice('Hl. Familie'), $this->_formChoice('St. Hedwig'), $this->_formChoice('St. Annen')]
            ),
            $this->_item(Forms_Model_FormItem::TYPE_SECTION, 'Taufe'),
            $this->_item(
                Forms_Model_FormItem::TYPE_CONSENT,
                'Mein Kind wurde innerhalb der Pfarrei XXX getauft.',
                fields: $notRequired
            ),
            $this->_item(Forms_Model_FormItem::TYPE_SHORT_TEXT, 'Taufdatum'),
            $this->_item(Forms_Model_FormItem::TYPE_SHORT_TEXT, 'Taufort'),
            $this->_item(Forms_Model_FormItem::TYPE_SHORT_TEXT, 'Taufkirche'),
            $this->_item(Forms_Model_FormItem::TYPE_SHORT_TEXT, 'Name der Mutter'),
            $this->_item(Forms_Model_FormItem::TYPE_SHORT_TEXT, 'Name des vaters'),
            $this->_item(
                Forms_Model_FormItem::TYPE_FILE_UPLOAD,
                'Kopie der Taufurkunde (wenn vorhanden)',
                fields: $notRequired
            ),
            $this->_item(Forms_Model_FormItem::TYPE_TEXT, 'Ich bin damit einverstanden, dass mein Kind:'),
            $this->_item(
                Forms_Model_FormItem::TYPE_CONSENT,
                'mit Vornamen auf dem Liederzettel des Erstkommunionsgottesdienstes genannt wird',
                fields: $notRequired + $indented
            ),
            $this->_item(
                Forms_Model_FormItem::TYPE_CONSENT,
                'mit Namen und Foto auf Aushängen in der Kirche zu sehen ist',
                fields: $indented
            ),
            $this->_item(Forms_Model_FormItem::TYPE_FILE_ACK, 'Datenschutzinformation', 'Datenschutzerklärung'),
        ]);

        // template 2
        $andereGemeinde = $this->_formChoice('Andere Gemeinde');
        $gemeinde = $this->_choiceItem('Aus welcher Gemeinde kommen Sie?', [
            $this->_formChoice('Heilige Familie'),
            $this->_formChoice('St. Hedwig'),
            $this->_formChoice('St. Annen'),
            $andereGemeinde,
        ]);
        $this->_createTemplate('Kinderbibeltag', [
            $this->_choiceItem('Verpflegung', [$this->_formChoice('Vegetarisch'), $this->_formChoice('Mit Fleisch')]),
            $this->_item(Forms_Model_FormItem::TYPE_LONG_TEXT, 'Allergien/Unverträglichkeiten'),
            $gemeinde,
            $this->_item(
                Forms_Model_FormItem::TYPE_SHORT_TEXT,
                'Andere Gemeinde:',
                fields: $indented + $this->_formVisibleIf($gemeinde, $andereGemeinde)
            ),
            $this->_item(
                Forms_Model_FormItem::TYPE_LONG_TEXT,
                'Ihre Nachricht an uns',
                '(optional)',
                $notRequired
            ),
        ], "Onkel Quentin wird uns am 19.09.2026 zwischen 10:00 und 16:00 Uhr mit auf seine Entdeckungsreise in die Geschichte von Petrus in seinem geheimnisvollen Buch nehmen. \n"
            . 'Wir freuen uns, dass Du beim Kinderbibeltag dabei sein möchtest!');

        // template 3
        $haftungIntro = 'Für uns gehört es zu einer guten Vorbereitung, auch alle rechtlichen Fragen vorher genau zu klären.
Da unsere Leiter ehrenamtlich tätig sind, können wir ihnen keine weitgehende persönliche Haftung
auferlegen. Unsere Haftung ist daher wie folgt auf die Versicherungsleistung beschränkt:';
        $haftungText = '• Die persönliche Haftung der Leiter ist über die Leistung der vorhandenen Versicherung hinaus
ausgeschlossen, soweit dies gesetzlich zulässig ist, also auch im Falle einer Fahrlässigkeit. Dies gilt
insbesondere, wenn ein Teilnehmer einen Schaden erleidet oder verursacht, nachdem er eine
Weisung der Leitung unbeachtet gelassen oder sich unerlaubt von der Gemeinschaft entfernt hat.

- Verursacht ein Teilnehmer einen Schaden, für welchen ein Leiter in Anspruch genommen wird, so ist
dieser verpflichtet, den in Anspruch Genommenen von der Haftung freizustellen, soweit keine
Versicherung den Schaden übernimmt.

Ich wurde über das Programm des Zeltlagers informiert und weiß, dass u. A. folgende
Programmpunkte durchgeführt werden: Stadttag, Nachtspiele, Sternlauf, Sauerei, Postenläufe,
Waldspiele, Schwimmen, Küchen- & Klodienst';

        $medikamente = $this->_item(
            Forms_Model_FormItem::TYPE_CONSENT,
            'Unser/Mein Kind muss während der Fahrt Medikamente einnehmen',
            fields: $notRequired
        );
        $allergien = $this->_item(
            Forms_Model_FormItem::TYPE_CONSENT,
            'Es sind Allergien/Unverträglichkeiten zu beachten',
            fields: $notRequired
        );
        $baden = $this->_item(
            Forms_Model_FormItem::TYPE_CONSENT,
            'mein Kind an Badeausflügen unter Aufsicht teilnehmen kann.',
            fields: $notRequired + $indented
        );
        $schwimmer = $this->_formChoice('Mein Kind ist Schwimmer/Schwimmerin');
        $schwimmkenntnisse = $this->_choiceItem(
            'Schwimmkenntnisse des Kindes',
            [$this->_formChoice('Mein Kind ist Nichtschwimmer'), $schwimmer],
            [Forms_Model_FormItem::FLD_INDENTATION => 3] + $this->_formVisibleIf($baden)
        );

        $this->_createTemplate('Zeltlager', [
            $this->_item(Forms_Model_FormItem::TYPE_NUMBER, 'Alter im Zeltlager:', 'Jahre', [
                Forms_Model_FormItem::FLD_CONFIG => [
                    Forms_ItemType_Number::CONFIG_MIN       => 0,
                    Forms_ItemType_Number::CONFIG_INTEGER   => true,
                ],
            ]),
            $this->_item(Forms_Model_FormItem::TYPE_SECTION, 'Notfallkontakt in der Zeit des Zeltlagers:'),
            $this->_item(Forms_Model_FormItem::TYPE_SHORT_TEXT, 'Name'),
            $this->_item(Forms_Model_FormItem::TYPE_SHORT_TEXT, 'Telefonnummer'),
            $this->_item(Forms_Model_FormItem::TYPE_SHORT_TEXT, 'E-Mailadresse'),
            $this->_item(
                Forms_Model_FormItem::TYPE_TEXT,
                'Wir benötigen die nachfolgenden Angaben, um Ihr Kind während der Fahrt vor gesundheitlichen Gefahren bewahren und in Notfallsituationen richtig handeln zu können!'
            ),
            $medikamente,
            $this->_item(
                Forms_Model_FormItem::TYPE_LONG_TEXT,
                'Arzneimittel / Einnahmeturnus / Menge:',
                fields: $indented + $this->_formVisibleIf($medikamente)
            ),
            $allergien,
            $this->_item(
                Forms_Model_FormItem::TYPE_LONG_TEXT,
                'Unser/Mein Kind leidet unter folgenden Allergien/Unverträglichkeiten:',
                fields: $indented + $this->_formVisibleIf($allergien)
            ),
            $this->_item(Forms_Model_FormItem::TYPE_LONG_TEXT, 'Nahrungsgewohnheiten'),
            $this->_item(
                Forms_Model_FormItem::TYPE_CONSENT,
                'Unser/Mein Kind ist Vergetarier/in:',
                fields: $notRequired
            ),
            $this->_item(Forms_Model_FormItem::TYPE_TEXT, 'Ich bin damit einverstanden, dass...'),
            $this->_item(
                Forms_Model_FormItem::TYPE_CONSENT,
                'mein Kind für bestimmte Unternehmungen und im begrenztem Umfang (z.B. Stadtbesichtigung, Einkäufe ect.) in Kleingruppen (mind. 3 Personen) ohne Aufsichtsperson unterwegs sein darf.',
                fields: $indented + $tickToAccept
            ),
            $baden,
            $schwimmkenntnisse,
            $this->_item(
                Forms_Model_FormItem::TYPE_SHORT_TEXT,
                'Mein Kind hat folgendes Schwimmabzeichen',
                fields: [Forms_Model_FormItem::FLD_INDENTATION => 3]
                    + $this->_formVisibleIf($schwimmkenntnisse, $schwimmer)
            ),
            $this->_item(
                Forms_Model_FormItem::TYPE_CONSENT,
                'mein Kind in PKW/Kleinbus mit Leitenden als Fahrer/Fahrerin mitfahren darf.',
                fields: $indented + $tickToAccept
            ),
            $this->_item(
                Forms_Model_FormItem::TYPE_CONSENT,
                'mein Kind im Falle einer kleineren Verletzung (z.B. Schnitt, Schürfwunde, ect.) ein handelsübliches Pflaster erhält.',
                fields: $indented + $tickToAccept
            ),
            $this->_item(
                Forms_Model_FormItem::TYPE_CONSENT,
                'mein Kind bei einem Zeckenbiss die Zecke von einer Betreuungsperson entfernt bekommt.',
                fields: $indented + $tickToAccept
            ),
            $this->_item(
                Forms_Model_FormItem::TYPE_CONSENT,
                'mein Kind, wenn es ständig oder in einer schwerwiegenden Sache gegen die Anordnung der GruppenleiterInnen verstößt, nach Rücksprache mit der Leitung der Veranstaltung und mir auf eigene Kosten und Verantwortung vorzeitig nach Hause geschickt oder von mir abgeholt werden kann.',
                fields: $indented + $tickToAccept
            ),
            $this->_item(
                Forms_Model_FormItem::TYPE_LONG_TEXT,
                'Sonstige Dinge, die beachtet werden müssen oder die Sie uns mitteilen möchten:',
                fields: $notRequired
            ),
            $this->_item(Forms_Model_FormItem::TYPE_TEXT, $haftungIntro, $haftungText),
            $this->_item(
                Forms_Model_FormItem::TYPE_CONSENT,
                'Verzicht auf Rückerstattung Überschüsse',
                'Hiermit erkläre ich/wir mich/uns einverstanden, dass ein geringfügiger Überschuss nicht an mich zurückgezahlt werden muss, sondern für die Zeltlager der folgenden Jahre verwendet werden darf.',
                fields: $tickToAccept
            ),
            $this->_item(
                Forms_Model_FormItem::TYPE_FILE_ACK,
                'Belehrung nach Infektionsschutzgesetz',
                'Ich/Wir haben die "Belehrung für Eltern und Sonstige Sorgeberechtigte gem. §34 Abs. 5, S.2 Infektionsschutzgesetz (IfSG)" zur Kenntnis genommen.'
            ),
            $this->_item(
                Forms_Model_FormItem::TYPE_FILE_UPLOAD,
                'Foto und Videoaufnahmen',
                'Einwilligungserklärung über die Erstellung von Foto und Videoaufnahmen meines Kindes während der Veranstaltung. (Bitte die Einwilligung ausfüllen und unterschrieben hier wieder hochladen)'
            ),
            $this->_item(
                Forms_Model_FormItem::TYPE_FILE_ACK,
                'Datenschutzhinweis',
                'Datenschutz Information für das Zeltlager'
            ),
        ]);

        Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' Event Templates were created');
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
                'contact_fields' => $this->_getDefaultContactFields(),
            ];
        }
        return $this->_templateContext;
    }

    protected function _localized(string $text, string $lang = 'de'): array
    {
        return [[
            EventManager_Model_EventLocalization::FLD_LANGUAGE => $lang,
            EventManager_Model_EventLocalization::FLD_TEXT     => $text,
        ]];
    }

    protected function _createTemplate(
        string $name,
        array $formItems,
        string $description = 'BESCHREIBUNG HIER'
    ): EventManager_Model_Event {
        $ctx = $this->_getTemplateContext();

        return EventManager_Controller_Event::getInstance()->create(new EventManager_Model_Event([
            EventManager_Model_Event::FLD_CONTAINER_ID                => $ctx['container_id'],
            EventManager_Model_Event::FLD_NAME                        => $this->_localized($name),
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
            EventManager_Model_Event::FLD_FORM                        => $this->_formData($name, $formItems),
            EventManager_Model_Event::FLD_REGISTRATIONS               => [],
            EventManager_Model_Event::FLD_APPOINTMENTS                => [],
            EventManager_Model_Event::FLD_DESCRIPTION                 => $this->_localized($description),
        ]));
    }

    /**
     * a form item of a template event: files to acknowledge get the demo file
     */
    protected function _item(string $type, string $label, ?string $description = null, array $fields = []): array
    {
        if (Forms_Model_FormItem::TYPE_FILE_ACK === $type) {
            $fields += [Forms_Model_FormItem::FLD_CONFIG => $this->_formFileAckConfig()];
        }
        return $this->_formItem($type, $label, $description, $fields);
    }

    /**
     * a single choice item (former group of checkboxes)
     */
    protected function _choiceItem(string $label, array $choices, array $fields = []): array
    {
        return $this->_formItem(
            Forms_Model_FormItem::TYPE_SINGLE_CHOICE,
            $label,
            null,
            [Forms_Model_FormItem::FLD_CHOICES => $choices] + $fields
        );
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
     * config of a file_ack item with the template file (temp file, stored in the folder of the owner on save)
     */
    protected function _formFileAckConfig(): array
    {
        $handle = fopen(__DIR__ . '/DemoData/files/test.txt', 'r');
        if (false === $handle) {
            throw new Tinebase_Exception_InvalidArgument('Could not open the file of the templates');
        }
        try {
            $tempFile = (new Tinebase_TempFile())->createTempFileFromStream($handle, 'test.txt', 'text/plain');
        } finally {
            fclose($handle);
        }

        return [
            Forms_ItemType_FileAck::CONFIG_NODE_ID => $tempFile->getId(),
        ];
    }

    protected function _formText(string $text): array
    {
        return [[
            Tinebase_Record_PropertyLocalization::FLD_LANGUAGE  => 'de',
            Tinebase_Record_PropertyLocalization::FLD_TEXT      => $text,
        ]];
    }

    protected function _getDefaultContactFields(): array
    {
        return EventManager_Model_ContactFields::getDefaultConfig();
    }
}
