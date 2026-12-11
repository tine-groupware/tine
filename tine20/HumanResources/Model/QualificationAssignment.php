<?php

/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     HumanResources
 * @subpackage  Model
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

declare(strict_types=1);

/**
 * qualification of a person (employee or contact): the proof of a qualification of the catalog
 *
 * the acl is delegated to the holder (division grants of the employee / grants of the addressbook of the contact) and
 * additionally requires the grants of the container of the qualification
 *
 * @package     HumanResources
 * @subpackage  Model
 *
 * @property string|HumanResources_Model_Qualification $qualification_id
 * @property string $holder_model
 * @property string|HumanResources_Model_Employee|Addressbook_Model_Contact $holder_id
 * @property string $status
 * @property ?Tinebase_DateTime $acquired_date
 * @property ?Tinebase_DateTime $valid_until
 * @property string $certificate_number
 * @property string $issuer
 * @property ?float $cost
 * @property ?float $hours
 * @property ?string $predecessor_id
 * @property string $description
 */
class HumanResources_Model_QualificationAssignment extends Tinebase_Record_NewAbstract
{
    public const MODEL_NAME_PART = 'QualificationAssignment';
    public const TABLE_NAME = 'humanresources_qualification_assignment';

    public const FLD_QUALIFICATION_ID = 'qualification_id';
    public const FLD_HOLDER_MODEL = 'holder_model';
    public const FLD_HOLDER_ID = 'holder_id';
    public const FLD_STATUS = 'status';
    public const FLD_ACQUIRED_DATE = 'acquired_date';
    public const FLD_VALID_UNTIL = 'valid_until';
    public const FLD_CERTIFICATE_NUMBER = 'certificate_number';
    public const FLD_ISSUER = 'issuer';
    public const FLD_COST = 'cost';
    public const FLD_HOURS = 'hours';
    public const FLD_PREDECESSOR_ID = 'predecessor_id';
    public const FLD_DESCRIPTION = 'description';
    public const FLD_REMINDER_SENT_TIME = 'reminder_sent_time';

    public const HOLDER_MODELS = [
        HumanResources_Model_Employee::class,
        Addressbook_Model_Contact::class,
    ];

    /**
     * Holds the model configuration (must be assigned in the concrete class)
     *
     * @var array
     */
    protected static $_modelConfiguration = [
        self::VERSION                   => 1,
        self::RECORD_NAME               => 'Qualification of a person', // gettext('GENDER_Qualification of a person')
        self::RECORDS_NAME              => 'Qualifications of persons', // ngettext('Qualification of a person', 'Qualifications of persons', n)
        self::TITLE_PROPERTY            => '{{ qualification_id.name }}',
        self::HAS_NOTES                 => true,
        self::HAS_TAGS                  => true,
        self::HAS_ATTACHMENTS           => true,
        self::HAS_CUSTOM_FIELDS         => true,
        self::MODLOG_ACTIVE             => true,
        self::CREATE_MODULE             => true,
        self::GROUP                     => 'Qualifications',
        'moduleName'                    => 'Proofs', // _('Proofs')
        self::EXPOSE_JSON_API           => true,
        self::APP_NAME                  => HumanResources_Config::APP_NAME,
        self::MODEL_NAME                => self::MODEL_NAME_PART,
        self::DELEGATED_ACL_FIELD       => self::FLD_HOLDER_ID,
        self::DEFAULT_SORT_INFO         => ['field' => self::FLD_VALID_UNTIL, 'direction' => 'ASC'],

        self::TABLE                     => [
            self::NAME                      => self::TABLE_NAME,
            self::INDEXES                   => [
                self::FLD_QUALIFICATION_ID      => [
                    self::COLUMNS                   => [self::FLD_QUALIFICATION_ID],
                ],
                self::FLD_HOLDER_ID             => [
                    self::COLUMNS                   => [self::FLD_HOLDER_MODEL, self::FLD_HOLDER_ID],
                ],
                self::FLD_VALID_UNTIL           => [
                    self::COLUMNS                   => [self::FLD_VALID_UNTIL],
                ],
            ],
        ],

        self::FILTER_MODEL              => [
            'validity'                      => [
                self::FILTER                    => HumanResources_Model_QualificationValidityFilter::class,
                self::LABEL                     => 'Validity', // _('Validity')
                'jsConfig'                      => [
                    'filtertype'                    => 'tine.widget.keyfield.filter',
                    'app'                           => HumanResources_Config::APP_NAME,
                    'keyfieldName'                  => HumanResources_Config::QUALIFICATION_VALIDITY,
                ],
            ],
        ],

        self::JSON_EXPANDER             => [
            Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                self::FLD_QUALIFICATION_ID      => [],
                self::FLD_HOLDER_ID             => [],
            ],
        ],

        self::FIELDS                    => [
            self::FLD_QUALIFICATION_ID      => [
                self::TYPE                      => self::TYPE_RECORD,
                self::LABEL                     => 'Qualification', // _('Qualification')
                self::CONFIG                    => [
                    self::APP_NAME                  => HumanResources_Config::APP_NAME,
                    self::MODEL_NAME                => HumanResources_Model_Qualification::MODEL_NAME_PART,
                ],
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::PRESENCE     => Zend_Filter_Input::PRESENCE_REQUIRED,
                ],
            ],
            self::FLD_HOLDER_MODEL          => [
                self::TYPE                      => self::TYPE_MODEL,
                self::LABEL                     => 'Holder type', // _('Holder type')
                self::CONFIG                    => [
                    self::AVAILABLE_MODELS          => self::HOLDER_MODELS,
                ],
                self::DEFAULT_VAL               => HumanResources_Model_Employee::class,
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::DEFAULT_VALUE => HumanResources_Model_Employee::class,
                    [Zend_Validate_InArray::class, self::HOLDER_MODELS],
                ],
            ],
            self::FLD_HOLDER_ID             => [
                self::TYPE                      => self::TYPE_DYNAMIC_RECORD,
                self::LENGTH                    => 40,
                self::LABEL                     => 'Holder', // _('Holder')
                self::CONFIG                    => [
                    self::REF_MODEL_FIELD           => self::FLD_HOLDER_MODEL,
                    self::PERSISTENT                => Tinebase_Model_Converter_DynamicRecord::REFID,
                ],
                self::FILTER_DEFINITION         => [
                    self::FILTER                    => Tinebase_Model_Filter_Id::class,
                ],
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::PRESENCE     => Zend_Filter_Input::PRESENCE_REQUIRED,
                ],
            ],
            self::FLD_STATUS                => [
                self::TYPE                      => self::TYPE_KEY_FIELD,
                self::LABEL                     => 'Status', // _('Status')
                self::NAME                      => HumanResources_Config::QUALIFICATION_ASSIGNMENT_STATUS,
                self::DEFAULT_VAL               => HumanResources_Config::QUALIFICATION_ASSIGNMENT_STATUS_ACQUIRED,
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::DEFAULT_VALUE => HumanResources_Config::QUALIFICATION_ASSIGNMENT_STATUS_ACQUIRED,
                ],
            ],
            self::FLD_ACQUIRED_DATE         => [
                self::TYPE                      => self::TYPE_DATE,
                self::LABEL                     => 'Acquired on', // _('Acquired on')
                self::NULLABLE                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_VALID_UNTIL           => [
                self::TYPE                      => self::TYPE_DATE,
                self::LABEL                     => 'Valid until', // _('Valid until')
                self::DESCRIPTION               => 'Empty: unlimited', // _('Empty: unlimited')
                self::NULLABLE                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_CERTIFICATE_NUMBER    => [
                self::TYPE                      => self::TYPE_STRING,
                self::LENGTH                    => 255,
                self::LABEL                     => 'Certificate number', // _('Certificate number')
                self::QUERY_FILTER              => true,
                self::NULLABLE                  => true,
                self::SHY                       => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_ISSUER                => [
                self::TYPE                      => self::TYPE_STRING,
                self::LENGTH                    => 255,
                self::LABEL                     => 'Issuer', // _('Issuer')
                self::QUERY_FILTER              => true,
                self::NULLABLE                  => true,
                self::SHY                       => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_COST                  => [
                self::TYPE                      => self::TYPE_MONEY,
                self::LABEL                     => 'Cost', // _('Cost')
                self::NULLABLE                  => true,
                self::SHY                       => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::INPUT_FILTERS             => [Zend_Filter_Empty::class => null],
            ],
            self::FLD_HOURS                 => [
                self::TYPE                      => self::TYPE_FLOAT,
                self::LABEL                     => 'Hours', // _('Hours')
                self::NULLABLE                  => true,
                self::SHY                       => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::INPUT_FILTERS             => [Zend_Filter_Empty::class => null],
            ],
            self::FLD_PREDECESSOR_ID        => [
                self::TYPE                      => self::TYPE_RECORD,
                self::LABEL                     => 'Predecessor', // _('Predecessor')
                self::NULLABLE                  => true,
                self::SHY                       => true,
                self::CONFIG                    => [
                    self::APP_NAME                  => HumanResources_Config::APP_NAME,
                    self::MODEL_NAME                => self::MODEL_NAME_PART,
                ],
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_DESCRIPTION           => [
                self::TYPE                      => self::TYPE_TEXT,
                self::LABEL                     => 'Description', // _('Description')
                self::QUERY_FILTER              => true,
                self::NULLABLE                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_REMINDER_SENT_TIME    => [
                self::TYPE                      => self::TYPE_DATETIME,
                self::LABEL                     => 'Reminder sent', // _('Reminder sent')
                self::NULLABLE                  => true,
                self::DISABLED                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
        ],
    ];

    /**
     * holds the configuration object (must be declared in the concrete class)
     *
     * @var Tinebase_ModelConfiguration
     */
    protected static $_configurationObject = null;

    /**
     * sets valid_until from the validity of the qualification if it isn't set yet
     */
    public function setValidUntilFromQualification(HumanResources_Model_Qualification $qualification): void
    {
        $months = (int)$qualification->{HumanResources_Model_Qualification::FLD_VALIDITY_MONTHS};
        if (empty($this->{self::FLD_VALID_UNTIL}) && $this->{self::FLD_ACQUIRED_DATE} instanceof Tinebase_DateTime && $months > 0) {
            $this->{self::FLD_VALID_UNTIL} = (clone $this->{self::FLD_ACQUIRED_DATE})->addMonth($months);
        }
    }
}
