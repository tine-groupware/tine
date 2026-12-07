<?php

declare(strict_types=1);

/**
 * Tine 2.0
 *
 * @package     EventManager
 * @subpackage  Model
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2020-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de> Tonia Wulff <t.wulff@metaways.de>
 */

use Tinebase_Model_Filter_Abstract as TMFA;

/**
 * Model
 *
 * @package     EventManager
 * @subpackage  Model
 */
class EventManager_Model_Registration extends Tinebase_Record_NewAbstract
{
    public const MODEL_NAME_PART = 'Registration';
    public const TABLE_NAME = 'eventmanager_registration';
    public const FLD_EVENT_ID = 'event_id';
    public const FLD_PARTICIPANT = 'participant';
    public const FLD_HAS_REGISTRANT = 'has_registrant';
    public const FLD_REGISTRANT = 'registrant';
    public const FLD_FUNCTION = 'function';
    public const FLD_SOURCE = 'source';
    public const FLD_STATUS = 'status';

    // registration of a minor, created by the parent consent request, until the guardian confirmed it
    public const STATUS_AWAITING_PARENT_CONSENT = '4';
    public const FLD_REASON_WAITING = 'reason_waiting_list';
    public const FLD_BOOKED_OPTIONS = 'booked_options';
    public const FLD_FORM_RESPONSE = 'form_response';
    public const FLD_DESCRIPTION = 'description';
    public const FLD_REGISTRATION_DATE = 'registration_date';
    public const FLD_COMMUNICATION_PREFERENCE = 'communication_preference';
    public const FLD_REGISTRANT_IS_LEGAL_GUARDIAN = 'registrant_is_legal_guardian';
    /**
     * Holds the model configuration (must be assigned in the concrete class)
     *
     * @var array
     */
    protected static $_modelConfiguration = [
        self::VERSION => 3,
        self::RECORD_NAME               => 'Registration', // gettext('GENDER_Registration')
        self::RECORDS_NAME              => 'Registrations', // ngettext('Registration', 'Registrations', n)
        self::DEFAULT_SORT_INFO         =>  ['field' => 'participant'],
        self::TITLE_PROPERTY            => '{{participant.n_fn}}',
        self::IS_DEPENDENT              => true,
        self::HAS_SYSTEM_CUSTOM_FIELDS  => true,
        self::MODLOG_ACTIVE             => true,

        self::EXPOSE_HTTP_API           => true,
        self::EXPOSE_JSON_API           => true,

        self::APP_NAME                  => EventManager_Config::APP_NAME,
        self::MODEL_NAME                => self::MODEL_NAME_PART,

        self::TABLE => [
            self::NAME => self::TABLE_NAME,
            self::INDEXES => [
                self::FLD_REGISTRANT => [
                    self::COLUMNS => [self::FLD_REGISTRANT],
                ],
            ],
        ],

        self::JSON_EXPANDER => [
            Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                self::FLD_PARTICIPANT => [],
                self::FLD_REGISTRANT => [],
                self::FLD_BOOKED_OPTIONS => [
                    Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                        EventManager_Model_BookedOption::FLD_OPTION => [],
                        EventManager_Model_BookedOption::FLD_SELECTION_CONFIG => [],
                    ],
                ],
                self::FLD_FORM_RESPONSE => [
                    Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                        Forms_Model_FormResponse::FLD_ANSWERS => [],
                    ],
                ],
            ],
        ],

        self::FIELDS => [
            self::FLD_EVENT_ID      => [
                self::TYPE              => self::TYPE_RECORD,
                self::VALIDATORS        => [
                    Zend_Filter_Input::ALLOW_EMPTY => false,
                    Zend_Filter_Input::PRESENCE    => Zend_Filter_Input::PRESENCE_REQUIRED,
                ],
                self::CONFIG            => [
                    self::APP_NAME          => EventManager_Config::APP_NAME,
                    self::MODEL_NAME        => EventManager_Model_Event::MODEL_NAME_PART,
                    self::IS_PARENT         => true,
                ],
                self::DISABLED          => true,
                self::ALLOW_CAMEL_CASE  => true,
            ],
            self::FLD_PARTICIPANT          => [
                self::TYPE              => self::TYPE_RECORD,
                self::LABEL             => 'Participant', // _('Participant')
                self::CONFIG            => [
                    self::APP_NAME          => EventManager_Config::APP_NAME,
                    self::MODEL_NAME        => EventManager_Model_Register_Contact::MODEL_NAME_PART,
                    self::DEPENDENT_RECORDS => true,
                    self::REF_ID_FIELD      => EventManager_Model_Register_Contact::FLD_REGISTRATION_ID,
                    self::ADD_FILTERS       => [
                        [TMFA::FIELD => EventManager_Model_Register_Contact::FLD_REGISTRATION_TYPE, TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => self::FLD_PARTICIPANT],
                    ],
                    self::FORCE_VALUES      => [
                        EventManager_Model_Register_Contact::FLD_REGISTRATION_TYPE => self::FLD_PARTICIPANT,
                    ],
                ],
                self::VALIDATORS        => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::PRESENCE     => Zend_Filter_Input::PRESENCE_REQUIRED,
                ],
                self::RECURSIVE_RESOLVING   => true,
            ],
            self::FLD_HAS_REGISTRANT     => [
                self::LABEL                 => 'This participant has been registered by another person',
                // _('This participant has been registered by another person')
                self::TYPE                  => self::TYPE_BOOLEAN,
                self::DEFAULT_VAL           => false,
                self::NULLABLE              => true,
            ],
            // denormalized per event, not per registration: all registrations of an event that a contact registered
            // (e.g. a mother her three children) share one register contact (with FLD_EVENT_ID) - so no dependent
            // record, EventManager_Controller_Registration::_resolveRegistrant() finds or creates it
            self::FLD_REGISTRANT          => [
                self::TYPE              => self::TYPE_RECORD,
                self::LABEL             => 'Registrant', // _('Registrant')
                self::CONFIG            => [
                    self::APP_NAME          => EventManager_Config::APP_NAME,
                    self::MODEL_NAME        => EventManager_Model_Register_Contact::MODEL_NAME_PART,
                    self::DENORMALIZATION_OF => null,
                ],
                self::NULLABLE          => true,
                self::VALIDATORS        => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::PRESENCE     => Zend_Filter_Input::PRESENCE_REQUIRED,
                ],
                self::DESCRIPTION       => 'Only change this field if someone else is responsible for the registration of the participant',
                // _('Only change this field if someone else is responsible for the registration of the participant')
                self::RECURSIVE_RESOLVING   => true,
            ],
            self::FLD_FUNCTION      => [
                self::TYPE              => self::TYPE_KEY_FIELD,
                self::LABEL             => 'Function', // _('Function')
                self::DEFAULT_VAL       => 1,
                self::NAME              => EventManager_Config::REGISTRATION_FUNCTION,
                self::NULLABLE          => true,
            ],
            self::FLD_SOURCE        => [
                self::TYPE              => self::TYPE_KEY_FIELD,
                self::LABEL             => 'Source', // _('Source')
                self::DEFAULT_VAL       => 2,
                self::NAME              => EventManager_Config::REGISTRATION_SOURCE,
                self::NULLABLE          => true,
            ],
            self::FLD_STATUS        => [
                self::TYPE              => self::TYPE_KEY_FIELD,
                self::LABEL             => 'Status', // _('Status')
                self::DEFAULT_VAL       => 1,
                self::NAME              => EventManager_Config::REGISTRATION_STATUS,
                self::NULLABLE          => true,
                self::DESCRIPTION       => 'If the event is full it will not be possible to selected confirmed',
                // _('If the event is full it will not be possible to selected confirmed')
            ],
            self::FLD_REASON_WAITING        => [
                self::TYPE              => self::TYPE_KEY_FIELD,
                self::LABEL             => 'Reason waiting list', // _('Reason waiting list')
                self::DEFAULT_VAL       => 3,
                self::NAME              => EventManager_Config::REGISTRATION_WAITING_LIST,
                self::NULLABLE          => true,
            ],
            self::FLD_BOOKED_OPTIONS    => [
                self::TYPE                  => self::TYPE_RECORDS,
                self::LABEL                 => 'Booked options', // _('Booked options')
                self::CONFIG                => [
                    self::APP_NAME              => EventManager_Config::APP_NAME,
                    self::MODEL_NAME            => EventManager_Model_BookedOption::MODEL_NAME_PART,
                    self::STORAGE               => self::TYPE_JSON,
                ],
                self::NULLABLE              => true,
                self::UI_CONFIG             => [
                    // replaced by form_response (Forms)
                    self::DISABLED              => true,
                    self::COLUMNS               => [
                        EventManager_Model_BookedOption::FLD_OPTION,
                        EventManager_Model_BookedOption::FLD_SELECTION_CONFIG,
                    ],
                    'copyMetadataForProps'      => [
                        EventManager_Model_Selection::FLD_SELECTION_CONFIG_CLASS
                    ],
                    'height'                    => 300,
                ],
                self::ALLOW_CAMEL_CASE      => true,
            ],
            // the answers to the form of the event
            self::FLD_FORM_RESPONSE     => [
                self::TYPE                  => self::TYPE_RECORD,
                self::LABEL                 => 'Answers', // _('Answers')
                self::NULLABLE              => true,
                // the json expander resolves it with its answers - the converter must not replace it by the response
                // without answers (registrations of the event)
                self::NORESOLVE             => true,
                self::VALIDATORS            => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::CONFIG                => [
                    self::APP_NAME                  => Forms_Config::APP_NAME,
                    self::MODEL_NAME                => Forms_Model_FormResponse::MODEL_NAME_PART,
                    self::DEPENDENT_RECORDS         => true,
                    // read / written with the registration - Forms checks no access of its own
                    self::IGNORE_ACL                => true,
                    self::FILTER_OPTIONS            => [Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true],
                    self::REF_ID_FIELD              => Forms_Model_FormResponse::FLD_OWNER_ID,
                    self::ADD_FILTERS               => [
                        [
                            'field' => Forms_Model_FormResponse::FLD_OWNER_MODEL,
                            'operator' => 'equals',
                            'value' => self::class,
                        ],
                    ],
                    self::FORCE_VALUES              => [
                        Forms_Model_FormResponse::FLD_OWNER_MODEL => self::class,
                    ],
                ],
                // edited in an own tab of the edit dialog (Forms)
                self::UI_CONFIG             => [
                    self::DISABLED                  => true,
                ],
            ],
            self::FLD_DESCRIPTION       => [
                self::LABEL                 => 'Description', //_('Description')
                self::SHY                   => true,
                self::TYPE                  => self::TYPE_TEXT,
                self::LENGTH                => \Doctrine\DBAL\Platforms\MySqlPlatform::LENGTH_LIMIT_MEDIUMTEXT,
                self::NULLABLE              => true,
                self::INPUT_FILTERS         => [Zend_Filter_Empty::class => null],
            ],
            self::FLD_REGISTRATION_DATE => [
                self::TYPE                  => self::TYPE_DATE,
                self::LABEL                 => 'Registration date',
                // _('Registration date')
                self::NULLABLE              => true,
                self::VALIDATORS            => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::INPUT_FILTERS         => [Zend_Filter_Empty::class => null],
            ],
            self::FLD_COMMUNICATION_PREFERENCE        => [
                self::TYPE              => self::TYPE_KEY_FIELD,
                self::LABEL             => 'Communication Preference', // _('Communication Preference')
                self::DEFAULT_VAL       => 1,
                self::NAME              => EventManager_Config::REGISTRATION_COMMUNICATION_PREFERENCE,
                self::NULLABLE          => true,
            ],
            self::FLD_REGISTRANT_IS_LEGAL_GUARDIAN     => [
                self::LABEL                 => 'The registrant is the legal guardian of the participant',
                // _('The registrant is the legal guardian of the participant')
                self::TYPE                  => self::TYPE_BOOLEAN,
                self::DEFAULT_VAL           => false,
                self::NULLABLE              => true,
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
