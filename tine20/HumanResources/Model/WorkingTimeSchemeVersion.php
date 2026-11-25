<?php

/**
 * tine Groupware
 *
 * @package     HumanResources
 * @subpackage  Model
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

/**
 * version of a working time scheme: working hours and working time rules valid from a date (first day of a month) on
 *
 * the data of the working time scheme itself is valid before its first version
 *
 * @package     HumanResources
 * @subpackage  Model
 *
 * @property Tinebase_DateTime          $valid_from
 * @property array                      $json
 * @property Tinebase_Record_RecordSet  $blpipe
 */
class HumanResources_Model_WorkingTimeSchemeVersion extends Tinebase_Record_NewAbstract
{
    public const MODEL_NAME_PART = 'WorkingTimeSchemeVersion';
    public const TABLE_NAME = 'humanresources_workingtime_version';

    public const FLD_WORKING_TIME_SCHEME_ID = 'working_time_scheme_id';
    public const FLD_VALID_FROM = 'valid_from';

    /**
     * Holds the model configuration (must be assigned in the concrete class)
     *
     * @var array
     */
    protected static $_modelConfiguration = [
        self::VERSION                   => 1,
        self::APP_NAME                  => HumanResources_Config::APP_NAME,
        self::MODEL_NAME                => self::MODEL_NAME_PART,
        self::MODLOG_ACTIVE             => true,
        self::IS_DEPENDENT              => true,
        self::RECORD_NAME               => 'Working time scheme version', // gettext('GENDER_Working time scheme version')
        self::RECORDS_NAME              => 'Working time scheme versions', // ngettext('Working time scheme version', 'Working time scheme versions', n)
        self::TITLE_PROPERTY            => self::FLD_VALID_FROM,
        self::DEFAULT_SORT_INFO         => [self::FIELD => self::FLD_VALID_FROM],

        self::TABLE                     => [
            self::NAME                      => self::TABLE_NAME,
            self::INDEXES                   => [
                self::FLD_WORKING_TIME_SCHEME_ID => [
                    self::COLUMNS                   => [self::FLD_WORKING_TIME_SCHEME_ID],
                ],
            ],
        ],

        self::FIELDS                    => [
            self::FLD_WORKING_TIME_SCHEME_ID => [
                self::TYPE                      => self::TYPE_RECORD,
                self::LENGTH                    => 40,
                self::CONFIG                    => [
                    self::APP_NAME                  => HumanResources_Config::APP_NAME,
                    self::MODEL_NAME                => HumanResources_Model_WorkingTimeScheme::MODEL_NAME_PART,
                    self::IS_PARENT                 => true,
                ],
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::PRESENCE     => Zend_Filter_Input::PRESENCE_REQUIRED,
                ],
            ],
            self::FLD_VALID_FROM            => [
                self::TYPE                      => self::TYPE_DATE,
                self::LABEL                     => 'Valid from', // _('Valid from')
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::PRESENCE     => Zend_Filter_Input::PRESENCE_REQUIRED,
                ],
            ],
            HumanResources_Model_WorkingTimeScheme::FLDS_JSON => [
                self::TYPE                      => self::TYPE_JSON,
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY      => false,
                    Zend_Filter_Input::DEFAULT_VALUE    => [['days' => [0, 0, 0, 0, 0, 0, 0]]],
                    Tinebase_Record_Validator_Json::class,
                ],
            ],
            HumanResources_Model_WorkingTimeScheme::FLDS_BLPIPE => [
                self::TYPE                      => self::TYPE_RECORDS,
                self::NULLABLE                  => true,
                self::CONFIG                    => [
                    self::APP_NAME                  => HumanResources_Config::APP_NAME,
                    self::MODEL_NAME                => HumanResources_Model_BLDailyWTReport_Config::MODEL_NAME_PART,
                    self::STORAGE                   => self::TYPE_JSON,
                ],
            ],
        ],
    ];

    /**
     * holds the configuration object (must be declared in the concrete class)
     *
     * @var Tinebase_ModelConfiguration
     */
    protected static $_configurationObject = null;
}
