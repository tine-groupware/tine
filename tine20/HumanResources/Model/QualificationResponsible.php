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
 * user or group responsible for a qualification (gets the reminders of expiring qualifications)
 *
 * @package     HumanResources
 * @subpackage  Model
 *
 * @property string $qualification_id
 * @property string $account_type
 * @property string $account_id
 */
class HumanResources_Model_QualificationResponsible extends Tinebase_Record_NewAbstract
{
    public const MODEL_NAME_PART = 'QualificationResponsible';
    public const TABLE_NAME = 'humanresources_qualification_responsible';

    public const FLD_QUALIFICATION_ID = 'qualification_id';
    public const FLD_ACCOUNT_TYPE = 'account_type';
    public const FLD_ACCOUNT_ID = 'account_id';
    public const FLD_ACCOUNT_NAME = 'account_name';

    /**
     * Holds the model configuration (must be assigned in the concrete class)
     *
     * @var array
     */
    protected static $_modelConfiguration = [
        self::VERSION                   => 1,
        self::RECORD_NAME               => 'Responsible', // gettext('GENDER_Responsible')
        self::RECORDS_NAME              => 'Responsibles', // ngettext('Responsible', 'Responsibles', n)
        self::MODLOG_ACTIVE             => true,
        self::IS_DEPENDENT              => true,
        self::APP_NAME                  => HumanResources_Config::APP_NAME,
        self::MODEL_NAME                => self::MODEL_NAME_PART,

        self::TABLE                     => [
            self::NAME                      => self::TABLE_NAME,
            self::INDEXES                   => [
                self::FLD_QUALIFICATION_ID      => [
                    self::COLUMNS                   => [self::FLD_QUALIFICATION_ID],
                ],
            ],
        ],

        self::FIELDS                    => [
            self::FLD_QUALIFICATION_ID      => [
                self::TYPE                      => self::TYPE_RECORD,
                self::CONFIG                    => [
                    self::APP_NAME                  => HumanResources_Config::APP_NAME,
                    self::MODEL_NAME                => HumanResources_Model_Qualification::MODEL_NAME_PART,
                    self::IS_PARENT                 => true,
                ],
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::PRESENCE     => Zend_Filter_Input::PRESENCE_REQUIRED,
                ],
            ],
            self::FLD_ACCOUNT_TYPE          => [
                self::TYPE                      => self::TYPE_STRING,
                self::LENGTH                    => 32,
                self::LABEL                     => 'Type', // _('Type')
                self::DEFAULT_VAL               => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::DEFAULT_VALUE => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
                    [Zend_Validate_InArray::class, [
                        Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
                        Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP,
                    ]],
                ],
            ],
            self::FLD_ACCOUNT_ID            => [
                self::TYPE                      => self::TYPE_STRING,
                self::LENGTH                    => 40,
                self::LABEL                     => 'User or group', // _('User or group')
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::PRESENCE     => Zend_Filter_Input::PRESENCE_REQUIRED,
                ],
            ],
            self::FLD_ACCOUNT_NAME          => [
                self::TYPE                      => self::TYPE_VIRTUAL,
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
     * returns the ids of the users of the responsible (the user or the members of the group)
     *
     * @return string[]
     */
    public function getAccountIds(): array
    {
        if (Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP === $this->{self::FLD_ACCOUNT_TYPE}) {
            try {
                return Tinebase_Group::getInstance()->getGroupMembers($this->{self::FLD_ACCOUNT_ID});
            } catch (Tinebase_Exception_NotFound) {
                return [];
            }
        }
        return [$this->{self::FLD_ACCOUNT_ID}];
    }
}
