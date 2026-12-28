<?php
/**
 * class to hold Timesheet data
 * 
 * @package     Timetracker
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Philipp Schuele <p.schuele@metaways.de>
 * @copyright   Copyright (c) 2007-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * 
 */

/**
 * class to hold Timesheet data
 * 
 * @package     Timetracker
 *
 * @property integer $accounting_time
 * @property integer $duration
 * @property Tinebase_DateTime $start_date
 * @property string $start_time
 * @property Tinebase_DateTime $end_date
 * @property string $end_time
 * @property string $correlation_id
 * @property string $timeaccount_id
 * @property string $account_id
 * @property string $accounting_time_factor
 */
class Timetracker_Model_Timesheet extends Tinebase_Record_Abstract implements Sales_Model_Billable_Interface
{
    public const TABLE_NAME = 'timetracker_timesheet';
    public const MODEL_NAME_PART = 'Timesheet';

    public const FLD_CLEARED_AMOUNT = 'cleared_amount';
    public const FLD_RECORDED_AMOUNT = 'recorded_amount';
    public const FLD_END_DATE = 'end_date';
    public const FLD_START_DATE = 'start_date';
    public const FLD_CORRELATION_ID = 'correlation_id';
    public const FLD_DURATION = 'duration';
    public const FLD_ACCOUNTING_TIME = 'accounting_time';
    public const FLD_ACCOUNTING_TIME_FACTOR = 'accounting_time_factor';
    public const FLD_WORKINGTIME_IS_CLEARED = 'workingtime_is_cleared';
    public const FLD_WORKINGTIME_CLEARED_IN = 'workingtime_cleared_in';
    public const FLD_SOURCE = 'source';
    public const FLD_SOURCE_MODEL = 'source_model';

    /**
     * holds the configuration object (must be declared in the concrete class)
     *
     * @var Tinebase_ModelConfiguration
     */
    protected static $_configurationObject = NULL;

    /**
     * Holds the model configuration (must be assigned in the concrete class)
     *
     * @var array
     */
    protected static $_modelConfiguration = array(
        'version'           => 12,
        'recordName'        => 'Timesheet', // gettext('GENDER_Timesheet')
        'recordsName'       => 'Timesheets', // ngettext('Timesheet', 'Timesheets', n)
        self::EXPOSE_JSON_API => true,
        'hasRelations'      => true,
        'hasCustomFields'   => true,
        'hasNotes'          => true,
        'hasTags'           => true,
        'modlogActive'      => true,
        'hasAttachments'    => true,
        'createModule'      => true,
        'containerProperty' => null,
        'copyEditAction'    => true,
        // we don't want to copy working time reports and other relations
        'copyRelations'     => false,
        'copyNoAppendTitle' => true,
        self::HAS_SYSTEM_CUSTOM_FIELDS => true,
        Tinebase_ModelConfiguration::RUN_CONVERT_TO_RECORD_FROM_JSON => true,

        'titleProperty'     => 'description',
        'appName'           => Timetracker_Config::APP_NAME,
        'modelName'         => self::MODEL_NAME_PART,

        'associations' => [
            \Doctrine\ORM\Mapping\ClassMetadataInfo::MANY_TO_ONE => [
                'timeaccount_id' => [
                    'targetEntity' => 'Timetracker_Model_Timeaccount',
                    'fieldName' => 'timeaccount_id',
                    'joinColumns' => [[
                        'name' => 'timeaccount_id',
                        'referencedColumnName'  => 'id'
                    ]],
                ]
            ],
        ],

        'table'             => array(
            'name'    => self::TABLE_NAME,
            'indexes' => array(
                self::FLD_START_DATE => array(
                    'columns' => array(self::FLD_START_DATE)
                ),
                'timeaccount_id' => array(
                    'columns' => array('timeaccount_id'),
                ),
                'description' => array(
                    'columns' => array('description'),
                    'flags' => array('fulltext')
                ),
            ),
        ),

        self::JSON_EXPANDER             => [
            Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                'source' => [],
                'timeaccount_id' => [
                    Tinebase_Record_Expander::EXPANDER_PROPERTY_CLASSES => [
                        Tinebase_Record_Expander::PROPERTY_CLASS_ACCOUNT_GRANTS => [],
                    ],
                ],
            ],
        ],

        // frontend
        'multipleEdit'      => true,
        'splitButton'       => true,
        'defaultFilter'     => self::FLD_START_DATE,

        'fields'            => array(
            'account_id'            => array(
                'label'                 => 'Account', //_('Account')
                'duplicateCheckGroup'   => 'account',
                'type'                  => 'user',
                'validators'            => array(Zend_Filter_Input::ALLOW_EMPTY => false, 'presence'=>'required'),
                self::CONVERTERS    => [
                    Tinebase_Model_Converter_CurrentUserIfEmpty::class
                ],
            ),
            'timeaccount_id'        => array(
                'label'                 => 'Time Account (Number - Title)', //_('Time Account (Number - Title)')
                'type'                  => 'record',
                'doctrineIgnore'        => true, // already defined as association
                'validators'            => array(Zend_Filter_Input::ALLOW_EMPTY => false, 'presence'=>'required'),
                'config'                => array(
                    'appName'               => 'Timetracker',
                    'modelName'             => 'Timeaccount',
                    'idProperty'            => 'id',
                    'doNotCheckModuleRight'      => true
                ),
                'filterDefinition'      => array(
                    'filter'                => 'Tinebase_Model_Filter_ForeignId',
                    'options'               => array(
                        'filtergroup'           => 'Timetracker_Model_TimeaccountFilter',
                        'controller'            => 'Timetracker_Controller_Timeaccount',
                        'useTimesheetAcl'       => true,
                        'showClosed'            => true,
                        'appName'               => 'Timetracker',
                        'modelName'             => 'Timeaccount',
                    ),
                    'jsConfig'              => array('filtertype' => 'timetracker.timeaccount')
                ),
            ),
            'is_billable'           => array(
                'label'                 => 'Project time is invoiceable', // _('Project time is invoiceable')
                'tooltip'               => 'Project time is invoiceable',
                'validators'            => array(Zend_Filter_Input::ALLOW_EMPTY => true, Zend_Filter_Input::DEFAULT_VALUE => 1),
                'type'                  => 'boolean',
                'default'               => 1,
                'shy'                   => true,
            ),
            'billed_in'             => array(
                'label'                 => 'Project time cleared in', // _('Project time cleared in')
                'tooltip'               => 'Project time cleared in',
                'validators'            => array(Zend_Filter_Input::ALLOW_EMPTY => true),
                'shy'                   => true,
                'nullable'              => true,
                'copyOmit'              => true,
            ),
            'invoice_id'            => array(
                'validators'            => array(Zend_Filter_Input::ALLOW_EMPTY => true),
                'label'                 => 'Project time Invoice', // _('Project time Invoice')
                'tooltip'               => 'Project time Invoice',
                'type'                  => 'record',
                'nullable'              => true,
                'inputFilters'          => array('Zend_Filter_Empty' => null),
                'config'                => array(
                    'appName'               => 'Sales',
                    'modelName'             => 'Document_Invoice',
                    'idProperty'            => 'id',
                ),
                self::UI_CONFIG         => [
                    self::UI_CONFIG_FEATURE     => [
                        self::APP_NAME              => 'Sales',
                        self::UI_CONFIG_FEATURE     => 'timetrackerInvoices'
                    ],
                ],
                'copyOmit'              => true,
            ),
            'is_cleared'            => array(
                'label'                 => 'Project time is cleared', // _('Project time is cleared')
                'tooltip'               => 'Project time is cleared',
                'validators'            => array(Zend_Filter_Input::ALLOW_EMPTY => true, Zend_Filter_Input::DEFAULT_VALUE => 0),
                'type'                  => 'boolean',
                'default'               => 0,
                'shy'                   => true,
                'copyOmit'              => true,
            ),
            self::FLD_CLEARED_AMOUNT => [
                self::TYPE              => self::TYPE_MONEY,
                self::LABEL             => 'Cleared amount', // _('Cleared amount')
                self::NULLABLE          => true,
            ],
            self::FLD_RECORDED_AMOUNT => [
                self::TYPE              => self::TYPE_MONEY,
                self::LABEL             => 'Recorded amount', // _('Recorded amount')
                self::DEFAULT_VAL       => 0,
            ],
            // TODO combine those three fields like this?
            // TODO create individual fields in MC and Doctrine Mapper? how to handle filter/validators/labels/...?
//            'start'            => array(
//                'label'                 => 'Date', // _('Date')
//                'validators'            => array(Zend_Filter_Input::ALLOW_EMPTY => false, 'presence'=>'required'),
//                'type'                  => 'datetime_separated',
//                // strip time information from datetime string
//                'inputFilters'          => array('Zend_Filter_PregReplace' => array('/(\d{4}-\d{2}-\d{2}).*/', '$1'))
//            ),
            self::FLD_START_DATE    => array(
                'label'                 => 'Date', // _('Date')
                'validators'            => array(Zend_Filter_Input::ALLOW_EMPTY => false, 'presence'=>'required'),
                'type'                  => 'datetime_separated_date',
            ),
            'start_time'            => array(
                'label'                 => 'Start time', // _('Start time')
                'validators'            => array(Zend_Filter_Input::ALLOW_EMPTY => true),
                'inputFilters'          => array('Zend_Filter_Empty' => null),
                'type'                  => 'time',
                // 'type'                  => 'datetime_separated_time',
                'nullable'              => true,
                'shy'                   => true
            ),
            // TODO make this work
            // TODO set user / default tz for existing/new records?
//            'start_tz'            => array(
//                'validators'            => array(Zend_Filter_Input::ALLOW_EMPTY => true),
//                'inputFilters'          => array('Zend_Filter_Empty' => null),
//                'type'                  => 'datetime_separated_tz',
//                'shy'                   => true,
//                'nullable'              => true,
//            ),
            'end_date'              => [
                self::LABEL                 => 'End date', // _('End date')
                self::TYPE                  => self::TYPE_DATETIME_SEPARATED_DATE,
                self::DOCTRINE_IGNORE       => true,
                self::SHY                   => true,
            ],
            'end_time'            => array(
                'label'                 => 'End time', // _('End time')
                'validators'            => array(Zend_Filter_Input::ALLOW_EMPTY => true),
                'inputFilters'          => array('Zend_Filter_Empty' => NULL),
                'nullable'              => true,
                'type'                  => 'time',
                'shy'                   => TRUE
            ),
            self::FLD_DURATION    => array(
                'label'                 => 'Duration', // _('Duration')
                'validators'            => array(Zend_Filter_Input::ALLOW_EMPTY => false, 'presence'=>'required'),
                'type'                  => 'integer',
                self::UNSIGNED          => true,
                'specialType'           => 'minutes',
                'default'               => '30',
            ),
            self::FLD_CORRELATION_ID => [
                self::TYPE              => self::TYPE_STRING,
                self::LENGTH            => 40,
                self::NULLABLE          => true,
                self::SHY               => true,
                self::UI_CONFIG         => [
                    self::DISABLED          => true,
                ],
            ],
            'description'           => array(
                'label'                 => 'Description', // _('Description')
                'type'                  => 'fulltext',
                'validators'            => array(Zend_Filter_Input::ALLOW_EMPTY => false, 'presence'=>'required'),
                'queryFilter'           => true
            ),
            'need_for_clarification'    => array(
                'label'                 => 'Need for Clarification', // _('Need for Clarification')
                'validators'            => array(Zend_Filter_Input::ALLOW_EMPTY => true, Zend_Filter_Input::DEFAULT_VALUE => 0),
                'type'                  => 'boolean',
                'default'               => 0
            ),
            'accounting_time_factor'    => array(
                'label'                 => 'Project Time Accounting factor', // _('Project Time Accounting factor')
                'inputFilters'          => [
                    Zend_Filter_Callback::class => [['callback' => [self::class, 'filterEmptyNonZero']]]
                ],
                'type'                  => 'float',
                'default'               => 1,
                self::UI_CONFIG         => [
                    self::FIELDS_CONFIG     => [
                        'propertyGrid'          => [
                            'readOnly' => true,
                        ],
                    ],
                ],
            ),
            self::FLD_ACCOUNTING_TIME   => array(
                'label'                 => 'Invoiceable time', // _('Invoiceable time')
                'inputFilters' => array('Zend_Filter_Empty' => 0),
                'type'                  => 'integer',
                'specialType'           => 'minutes',
                self::UNSIGNED          => true,
                'default'               => '30',
                self::UI_CONFIG         => [
                    self::FIELDS_CONFIG     => [
                        'propertyGrid'          => [
                            'readOnly' => true,
                        ],
                    ],
                ],
            ),
            'workingtime_is_cleared'    => array(
                'label'                 => 'Working time is cleared', // _('Working time is cleared')
                'validators'            => array(Zend_Filter_Input::ALLOW_EMPTY => true, Zend_Filter_Input::DEFAULT_VALUE => 0),
                'type'                  => 'boolean',
                'default'               => 0
            ),
            'workingtime_cleared_in'             => array(
                'label'                 => 'Working time cleared in', // _('Working time cleared in')
                'validators'            => array(Zend_Filter_Input::ALLOW_EMPTY => true),
                'shy'                   => true,
                'nullable'              => true,
                'copyOmit'              => true,
            ),
            'process_status'            => [
                self::LABEL                 => 'Process Status', // _('Process Status')
                self::VALIDATORS            => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::TYPE                  => self::TYPE_KEY_FIELD,
                self::NAME                  => Timetracker_Config::TS_PROCESS_STATUS,
                self::DEFAULT_VAL           => Timetracker_Config::TS_PROCESS_STATUS_ACCEPTED,
            ],
            'source'    => [
                self::LABEL         => 'Source', // _('Source')
                self::TYPE          => self::TYPE_DYNAMIC_RECORD,
                self::LENGTH        => 40,
                self::NULLABLE      => true,
                self::CONFIG        => [
                    self::REF_MODEL_FIELD               => 'source_model',
                    self::PERSISTENT                    => Tinebase_Model_Converter_DynamicRecord::REFID,
                ],
                self::FILTER_DEFINITION => [
                    self::FILTER            => Tinebase_Model_Filter_Id::class,
                ]
            ],
            'source_model' => [
                self::TYPE          => self::TYPE_MODEL,
                self::LENGTH        => 100,
                self::NULLABLE      => true,
                self::CONFIG        => [
                    self::AVAILABLE_MODELS => [],
                ]
            ],
        )
    );
    
    /**
     * returns the interval of this billable
     *
     * @return array
     */
    public function getInterval()
    {
        $startDate = clone new Tinebase_DateTime($this->start_date);
        $startDate->setTimezone(Tinebase_Core::getUserTimezone());
        $startDate->setDate($startDate->format('Y'), $startDate->format('n'), 1);
        $startDate->setTime(0,0,0);
        
        $endDate = clone $startDate;
        $endDate->addMonth(1)->subSecond(1);
        
        return array($startDate, $endDate);
    }
    
    /**
     * returns the quantity of this billable
     *
     * @return float
     */
    public function getQuantity()
    {
        return $this->accounting_time / 60;
    }
    
    /**
     * returns the unit of this billable
     *
     * @return string
     */
    public function getUnit()
    {
        return 'hour'; // _('hour')
    }

    public static function filterEmptyNonZero($data)
    {
        return $data === null || $data === false || $data === '' ? 1 : $data;
    }

    /**
     * the id of the account of the timesheet: account_id is an id, a user or (saved by the client) the data of a user
     *
     * @return string|null
     */
    public function getAccountId(): ?string
    {
        $accountId = $this->account_id;
        if (is_array($accountId)) {
            $accountId = $accountId['accountId'] ?? $accountId['id'] ?? null;
        } elseif ($accountId instanceof Tinebase_Model_User) {
            $accountId = $accountId->getId();
        }
        return $accountId ? (string) $accountId : null;
    }
}
