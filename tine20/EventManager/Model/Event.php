<?php

declare(strict_types=1);

/**
 * Tine 2.0
 *
 * @package     EventManager
 * @subpackage  Model
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2020-2025 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de> Tonia Wulff <t.leuschel@metaways.de>
 */

use Doctrine\ORM\Mapping\ClassMetadataInfo;

/**
 * Model
 *
 * @package     EventManager
 * @subpackage  Model
 */
class EventManager_Model_Event extends Tinebase_Record_NewAbstract
{
    public const FLD_NAME = 'name';
    public const FLD_SUBHEADING = 'subheading';
    public const FLD_EMPLOYEE = 'event_employee';
    public const FLD_START = 'start';
    public const FLD_END = 'end';
    public const FLD_LOCATION_RECORD = 'location_record';
    public const FLD_LOCATION = 'location';
    public const FLD_TYPE = 'type';
    public const FLD_STATUS = 'status';
    public const FLD_FEE = 'fee';
    public const FLD_UNLIMITED_PLACES = 'unlimited_places';
    public const FLD_TOTAL_PLACES = 'total_places';
    public const FLD_BOOKED_PLACES = 'booked_places';
    public const FLD_AVAILABLE_PLACES = 'available_places';
    public const FLD_OPTIONS = 'options';
    public const FLD_FORM = 'form';
    public const FLD_REGISTRATIONS = 'registrations';
    public const FLD_APPOINTMENTS = 'appointments';
    public const FLD_DESCRIPTION = 'description';
    public const FLD_REGISTRATION_POSSIBLE_UNTIL = 'registration_possible_until';
    public const FLD_REGISTER_OTHERS = 'register_others';
    public const FLD_PARTICIPANT_CONTACT_FIELDS = 'participant_contact_fields';

    public const FLD_REGISTRANT_CONTACT_FIELDS = 'registrant_contact_fields';

    public const FLD_CONTAINER_ID = 'container_id';
    public const FLD_IMAGES = 'images';
    public const FLD_IS_TEMPLATE = 'is_template';

    const MODEL_NAME_PART = 'Event';
    const TABLE_NAME = 'eventmanager_event';

    /**
     * Holds the model configuration (must be assigned in the concrete class)
     *
     * @var array
     */
    protected static $_modelConfiguration = [
        self::VERSION                   => 4,
        self::RECORD_NAME               => 'Event', // gettext('GENDER_Event')
        self::RECORDS_NAME              => 'Events', // ngettext('Event', 'Events', n)
        self::CONTAINER_PROPERTY        => self::FLD_CONTAINER_ID,
        self::CONTAINER_NAME            => 'Area of responsibility',
        self::CONTAINERS_NAME           => 'Area of responsibilities', // ngettext('Area of responsibility', 'Area of responsibilities', n)
        self::HAS_PERSONAL_CONTAINER    => false,
        self::TITLE_PROPERTY            => 'name',
        self::HAS_RELATIONS             => true,
        self::HAS_CUSTOM_FIELDS         => true,
        self::HAS_SYSTEM_CUSTOM_FIELDS  => true,
        self::HAS_NOTES                 => true,
        self::HAS_TAGS                  => true,
        self::HAS_ATTACHMENTS           => true,
        self::MODLOG_ACTIVE             => true,

        self::CREATE_MODULE             => true,

        self::EXPOSE_HTTP_API           => true,
        self::EXPOSE_JSON_API           => true,

        self::APP_NAME                  => EventManager_Config::APP_NAME,
        self::MODEL_NAME                => self::MODEL_NAME_PART,

        self::TABLE => [
            self::NAME => self::TABLE_NAME,
            self::INDEXES => [
                self::FLD_CONTAINER_ID          => [
                    self::COLUMNS                   => [self::FLD_CONTAINER_ID]
                ],
            ],
        ],

        self::LANGUAGES_AVAILABLE => [
            self::TYPE => self::TYPE_KEY_FIELD,
            self::NAME => EventManager_Config::LANGUAGES_AVAILABLE,
            self::CONFIG => [
                self::APP_NAME => EventManager_Config::APP_NAME,
            ],
        ],

        self::JSON_EXPANDER => [
            Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                self::FLD_REGISTRATIONS => [
                    Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                        EventManager_Model_Registration::FLD_PARTICIPANT      => [],
                        EventManager_Model_Registration::FLD_REGISTRANT      => [],
                        EventManager_Model_Registration::FLD_BOOKED_OPTIONS   => [
                            Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                                EventManager_Model_BookedOption::FLD_OPTION => []
                            ],
                        ],
                        EventManager_Model_Registration::FLD_FORM_RESPONSE    => [
                            Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                                Forms_Model_FormResponse::FLD_ANSWERS => [],
                            ],
                        ],
                    ],
                ],
                self::FLD_FORM => [
                    Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                        Forms_Model_Form::FLD_ITEMS => [
                            Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                                Forms_Model_FormItem::FLD_LABEL         => [],
                                Forms_Model_FormItem::FLD_DESCRIPTION   => [],
                                Forms_Model_FormItem::FLD_CHOICES       => [
                                    Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                                        Forms_Model_Choice::FLD_LABEL => [],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                self::FLD_OPTIONS => [
                    Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                        EventManager_Model_Option::FLD_OPTION_RULE => [
                            Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                                EventManager_Model_OptionsRule::FLD_REF_OPTION_FIELD => [],
                            ],
                        ],
                    ],
                ],
                self::FLD_APPOINTMENTS => [
                    Tinebase_Record_Expander::EXPANDER_PROPERTIES => [],
                ],
                self::FLD_IMAGES => [],
            ],
        ],

        self::COPY_RESET_PROPERTIES => [
            self::FLD_NAME => ['id', 'record_id'],
            self::FLD_SUBHEADING => ['id', 'record_id'],
            self::FLD_DESCRIPTION => ['id', 'record_id'],
            self::FLD_OPTIONS => ['id', 'event_id'],
        ],

        self::FIELDS => [
            self::FLD_NAME      => [
                self::LABEL         => 'Name', // _('Name')
                self::TYPE          => self::TYPE_LOCALIZED_STRING,
                self::CONFIG        => [
                    self::TYPE => self::TYPE_STRING,
                    self::LENGTH => 255,
                ],
                self::QUERY_FILTER  => true,
                self::NULLABLE      => true,
                self::VALIDATORS    => [
                    Zend_Filter_Input::ALLOW_EMPTY => false,
                    Zend_Filter_Input::PRESENCE => Zend_Filter_Input::PRESENCE_REQUIRED
                ],
            ],
            self::FLD_SUBHEADING      => [
                self::LABEL         => 'Subheading', // _('Subheading')
                self::TYPE          => self::TYPE_LOCALIZED_STRING,
                self::CONFIG        => [
                    self::TYPE => self::TYPE_STRING,
                    self::LENGTH => 255,
                ],
                self::QUERY_FILTER  => true,
                self::NULLABLE      => true,
                self::VALIDATORS    => [Zend_Filter_Input::ALLOW_EMPTY => true,],
            ],
            self::FLD_EMPLOYEE      => [
                self::TYPE              => self::TYPE_RECORD,
                self::LABEL             => 'Employee for the event', // _('Employee for the event')
                self::NULLABLE          => true,
                self::VALIDATORS        => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::INPUT_FILTERS     => [Zend_Filter_Empty::class => null],
                self::CONFIG            => [
                    self::APP_NAME          => Addressbook_Config::APP_NAME,
                    self::MODEL_NAME        => Addressbook_Model_Contact::MODEL_NAME_PART,
                ]
            ],
            self::FLD_START     => [
                self::TYPE          => self::TYPE_DATETIME,
                self::LABEL         => 'Event start', // _('Event start')
                self::NULLABLE      => true,
                self::VALIDATORS    => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::INPUT_FILTERS => [Zend_Filter_Empty::class => null],
            ],
            self::FLD_END       => [
                self::TYPE          => self::TYPE_DATETIME,
                self::LABEL         => 'Event end', // _('Event end')
                self::NULLABLE      => true,
                self::VALIDATORS => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::INPUT_FILTERS => [Zend_Filter_Empty::class => null],
            ],
            self::FLD_REGISTRATION_POSSIBLE_UNTIL => [
                self::TYPE                          => self::TYPE_DATE,
                self::LABEL                         => 'Registration possible until',
                                                // _('Registration possible until')
                self::NULLABLE                      => true,
                self::VALIDATORS                    => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::INPUT_FILTERS                 => [Zend_Filter_Empty::class => null],
                self::ALLOW_CAMEL_CASE              => true,
            ],
            self::FLD_LOCATION              => [
                self::TYPE          => self::TYPE_TEXT,
                self::LABEL             => 'Location', // _('Location')
                self::INPUT_FILTERS => [],
                self::LENGTH        => 1024,
                self::NULLABLE      => true,
                self::QUERY_FILTER  => true,
            ],
            self::FLD_LOCATION_RECORD      => [
                self::TYPE              => self::TYPE_RECORD,
                self::LABEL             => 'Location Record', // _('Location Record')
                self::NULLABLE          => true,
                self::VALIDATORS        => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::INPUT_FILTERS     => [Zend_Filter_Empty::class => null],
                self::CONFIG            => [
                    self::APP_NAME          => Addressbook_Config::APP_NAME,
                    self::MODEL_NAME        => Addressbook_Model_Contact::MODEL_NAME_PART,
                ],
                self::UI_CONFIG             => [
                    'recordEditPluginConfig'    => [
                        'allowCreateNew'            => false,
                    ],
                ],
            ],
                self::FLD_TYPE      => [
                self::TYPE              => self::TYPE_KEY_FIELD,
                self::LABEL             => 'Type', // _('Type')
                self::DEFAULT_VAL       => 1,
                self::NAME              => EventManager_Config::EVENT_TYPE,
                self::NULLABLE          => true,
            ],
            self::FLD_STATUS        => [
                self::TYPE              => self::TYPE_KEY_FIELD,
                self::LABEL             => 'Status', // _('Status')
                self::DEFAULT_VAL       => 1,
                self::NAME              => EventManager_Config::EVENT_STATUS,
                self::NULLABLE          => true,
            ],
            self::FLD_FEE           => [
                self::TYPE              => self::TYPE_MONEY,
                self::LABEL             => 'Fee', // _('Fee')
                self::NULLABLE          => true,
                self::VALIDATORS        => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::INPUT_FILTERS     => [Zend_Filter_Empty::class => null],
            ],
            self::FLD_UNLIMITED_PLACES => [
                self::TYPE                          => self::TYPE_BOOLEAN,
                self::DEFAULT_VAL                   => false,
                self::LABEL                         => 'Unlimited places',
                // _('Unlimited places')
            ],
            self::FLD_TOTAL_PLACES  => [
                self::TYPE              => self::TYPE_INTEGER,
                self::LABEL             => 'Total places', // _('Total places')
                self::NULLABLE          => true,
                self::VALIDATORS        => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::INPUT_FILTERS     => [Zend_Filter_Empty::class => null],
                self::ALLOW_CAMEL_CASE  => true,
            ],
            self::FLD_BOOKED_PLACES => [
                self::TYPE              => self::TYPE_INTEGER,
                self::LABEL             => 'Booked places', // _('Booked places')
                self::NULLABLE          => true,
                self::VALIDATORS        => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::INPUT_FILTERS     => [Zend_Filter_Empty::class => null],
                self::COPY_OMIT             => true,
                self::ALLOW_CAMEL_CASE  => true,
                self::UI_CONFIG                     => [
                    self::READ_ONLY                     => true,
                ],
            ],
            self::FLD_AVAILABLE_PLACES  => [
                self::TYPE                  => self::TYPE_INTEGER,
                self::LABEL                 => 'Available places', // _('Available places')
                self::NULLABLE              => true,
                self::VALIDATORS            => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::INPUT_FILTERS         => [Zend_Filter_Empty::class => null],
                self::COPY_OMIT             => true,
                self::ALLOW_CAMEL_CASE      => true,
                self::UI_CONFIG                     => [
                    self::READ_ONLY                     => true,
                ],
            ],
            self::FLD_OPTIONS       => [
                self::TYPE              => self::TYPE_RECORDS,
                self::LABEL             => 'Event Options', // _('Event Options')
                self::NULLABLE          => true,
                self::VALIDATORS        => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::INPUT_FILTERS     => [Zend_Filter_Empty::class => null],
                self::UI_CONFIG         => [
                    // replaced by form (Forms)
                    self::DISABLED          => true,
                    self::COLUMNS           => [
                        EventManager_Model_Option::FLD_GROUP,
                        EventManager_Model_Option::FLD_NAME_OPTION,
                        EventManager_Model_Option::FLD_OPTION_CONFIG_CLASS,
                        EventManager_Model_Option::FLD_OPTION_CONFIG,
                        EventManager_Model_Option::FLD_SORTING,
                        EventManager_Model_Option::FLD_OPTION_REQUIRED,
                    ],
                ],
                self::CONFIG            => [
                    self::DEPENDENT_RECORDS         => true,
                    self::REF_ID_FIELD              => EventManager_Model_Option::FLD_EVENT_ID,
                    self::APP_NAME                  => EventManager_Config::APP_NAME,
                    self::MODEL_NAME                => EventManager_Model_Option::MODEL_NAME_PART,
                ],
            ],
            // the questions of the registration - saved after the registrations (Tinebase saves the dependent record
            // lists first), whose answers belong to the stored form: the registration dialog answers only the stored
            // questions
            self::FLD_FORM              => [
                self::TYPE                  => self::TYPE_RECORD,
                self::LABEL                 => 'Form', // _('Form')
                self::NULLABLE              => true,
                self::VALIDATORS            => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::COPY_OMIT             => true,
                self::CONFIG                => [
                    self::APP_NAME                  => Forms_Config::APP_NAME,
                    self::MODEL_NAME                => Forms_Model_Form::MODEL_NAME_PART,
                    self::DEPENDENT_RECORDS         => true,
                    // read / written with the event - Forms checks no access of its own
                    self::IGNORE_ACL                => true,
                    self::FILTER_OPTIONS            => [Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true],
                    self::REF_ID_FIELD              => Forms_Model_Form::FLD_OWNER_ID,
                    self::ADD_FILTERS               => [
                        ['field' => Forms_Model_Form::FLD_OWNER_MODEL, 'operator' => 'equals', 'value' => self::class],
                    ],
                    self::FORCE_VALUES              => [
                        Forms_Model_Form::FLD_OWNER_MODEL => self::class,
                    ],
                ],
                // edited in an own tab of the edit dialog (Forms)
                self::UI_CONFIG             => [
                    self::DISABLED                  => true,
                ],
            ],
            self::FLD_REGISTRATIONS     => [
                self::TYPE                  => self::TYPE_RECORDS,
                self::LABEL                 => 'Event Registrations', // _('Event Registrations')
                self::NULLABLE              => true,
                self::VALIDATORS            => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::INPUT_FILTERS         => [Zend_Filter_Empty::class => null],
                self::COPY_OMIT             => true,
                self::UI_CONFIG             => [
                    self::COLUMNS               => [
                        EventManager_Model_Registration::FLD_PARTICIPANT,
                        EventManager_Model_Registration::FLD_FUNCTION,
                        EventManager_Model_Registration::FLD_STATUS,
                        EventManager_Model_Registration::FLD_SOURCE,
                        EventManager_Model_Registration::FLD_DESCRIPTION,
                        EventManager_Model_Registration::FLD_REGISTRATION_DATE,
                    ],
                ],
                self::CONFIG                => [
                    self::DEPENDENT_RECORDS         => true,
                    self::REF_ID_FIELD              => EventManager_Model_Registration::FLD_EVENT_ID,
                    self::APP_NAME                  => EventManager_Config::APP_NAME,
                    self::MODEL_NAME                => EventManager_Model_Registration::MODEL_NAME_PART,
                ],
                self::RECURSIVE_RESOLVING   => true,
            ],
            self::FLD_APPOINTMENTS  => [
                self::TYPE              => self::TYPE_RECORDS,
                self::LABEL             => 'Event Appointments', // _('Event Appointments')
                self::NULLABLE          => true,
                self::VALIDATORS        => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::INPUT_FILTERS     => [Zend_Filter_Empty::class => null],
                self::UI_CONFIG         => [
                    self::COLUMNS           => [
                        EventManager_Model_Appointment::FLD_SESSION_NUMBER,
                        EventManager_Model_Appointment::FLD_SESSION_DATE,
                        EventManager_Model_Appointment::FLD_START_TIME,
                        EventManager_Model_Appointment::FLD_END_TIME,
                        EventManager_Model_Appointment::FLD_STATUS
                    ],
                    'height' => 500
                ],
                self::CONFIG            => [
                    self::DEPENDENT_RECORDS         => true,
                    self::REF_ID_FIELD              => EventManager_Model_Appointment::FLD_EVENT_ID,
                    self::APP_NAME                  => EventManager_Config::APP_NAME,
                    self::MODEL_NAME                => EventManager_Model_Appointment::MODEL_NAME_PART,
                ]
            ],
            self::FLD_DESCRIPTION       => [
                self::LABEL                 => 'Description', //_('Description')
                self::TYPE                  => self::TYPE_LOCALIZED_STRING,
                self::CONFIG                => [
                    self::TYPE => self::TYPE_FULLTEXT,
                ],
                self::QUERY_FILTER          => true,
                self::NULLABLE              => true,
                self::VALIDATORS            => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::INPUT_FILTERS         => [Zend_Filter_Empty::class => null],
            ],
            self::FLD_REGISTER_OTHERS     => [
                self::LABEL                 => 'Registrants are allowed to register',
                // _('Registrants are allowed to register')
                self::TYPE              => self::TYPE_KEY_FIELD,
                self::DEFAULT_VAL       => 1,
                self::NAME              => EventManager_Config::EVENT_REGISTER_OTHERS,
                self::NULLABLE          => true,
                self::DESCRIPTION       => 'Decide whom the registrant may register for this event. Dependants: the registrant always registers another person (e.g. a parent their children), who becomes a dependant of the registrant.',
                // _('Decide whom the registrant may register for this event. Dependants: the registrant always registers another person (e.g. a parent their children), who becomes a dependant of the registrant.')
            ],
            self::FLD_PARTICIPANT_CONTACT_FIELDS       => [
                self::LABEL                 => 'Participant Contact Fields', //_('Participant Contact Fields')
                self::TYPE                  => self::TYPE_JSON,
                self::VALIDATORS            => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::INPUT_FILTERS         => [Zend_Filter_Empty::class => null],
                self::NULLABLE              => true,
                self::UI_CONFIG     => [
                    self::DISABLED                      => true,
                ],
            ],
            self::FLD_REGISTRANT_CONTACT_FIELDS       => [
                self::LABEL                 => 'Registrant Contact Fields', //_('Registrant Contact Fields')
                self::TYPE                  => self::TYPE_JSON,
                self::VALIDATORS            => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::INPUT_FILTERS         => [Zend_Filter_Empty::class => null],
                self::NULLABLE              => true,
                self::UI_CONFIG     => [
                    self::DISABLED                      => true,
                ],
            ],
            self::FLD_IMAGES => [
                self::LABEL                         => 'Images', // _('Images')
                self::TYPE                          => self::TYPE_RECORDS,
                self::CONFIG                        => [
                    self::DEPENDENT_RECORDS             => true,
                    self::APP_NAME                      => EventManager_Config::APP_NAME,
                    self::MODEL_NAME                    => EventManager_Model_ImageMetadata::MODEL_NAME_PART,
                    self::REF_ID_FIELD                  => EventManager_Model_ImageMetadata::FLD_EVENT,
                ],
                self::NULLABLE              => true,
                self::VALIDATORS            => [
                    Zend_Filter_Input::ALLOW_EMPTY  => true,
                ],
                self::UI_CONFIG     => [
                    self::DISABLED                      => true,
                ],
            ],
            self::FLD_IS_TEMPLATE => [
                self::TYPE                          => self::TYPE_BOOLEAN,
                self::DEFAULT_VAL                   => false,
                self::LABEL                         => 'Is Template',
                // _('Is Template')
            ],
        ]
    ];

    /**
     * holds the configuration object (must be declared in the concrete class)
     *
     * @var Tinebase_ModelConfiguration
     */
    protected static $_configurationObject = NULL;
}
