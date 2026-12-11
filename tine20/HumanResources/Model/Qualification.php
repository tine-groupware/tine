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
 * qualification / certificate / training of the qualification catalog
 *
 * the container of the qualification defines who can see it and who can maintain the qualifications (assignments) of
 * persons for it
 *
 * @package     HumanResources
 * @subpackage  Model
 *
 * @property string $container_id
 * @property string $name
 * @property string $number
 * @property string $description
 * @property string $url
 * @property string $issuer
 * @property ?int $validity_months
 * @property ?int $reminder_days
 * @property bool $allow_contacts
 * @property bool $notify_holder
 * @property Tinebase_Record_RecordSet $responsibles
 */
class HumanResources_Model_Qualification extends Tinebase_Record_NewAbstract
{
    public const MODEL_NAME_PART = 'Qualification';
    public const TABLE_NAME = 'humanresources_qualification';

    public const FLD_CONTAINER_ID = 'container_id';
    public const FLD_NAME = 'name';
    public const FLD_NUMBER = 'number';
    public const FLD_DESCRIPTION = 'description';
    public const FLD_URL = 'url';
    public const FLD_ISSUER = 'issuer';
    public const FLD_VALIDITY_MONTHS = 'validity_months';
    public const FLD_REMINDER_DAYS = 'reminder_days';
    public const FLD_ALLOW_CONTACTS = 'allow_contacts';
    public const FLD_NOTIFY_HOLDER = 'notify_holder';
    public const FLD_RESPONSIBLES = 'responsibles';

    public const DEFAULT_REMINDER_DAYS = 60;

    /**
     * Holds the model configuration (must be assigned in the concrete class)
     *
     * @var array
     */
    protected static $_modelConfiguration = [
        self::VERSION                   => 1,
        self::RECORD_NAME               => 'Qualification', // gettext('GENDER_Qualification')
        self::RECORDS_NAME              => 'Qualifications', // ngettext('Qualification', 'Qualifications', n)
        self::CONTAINER_PROPERTY        => self::FLD_CONTAINER_ID,
        self::CONTAINER_NAME            => 'Qualification Catalog',
        self::CONTAINERS_NAME           => 'Qualification Catalogs', // ngettext('Qualification Catalog', 'Qualification Catalogs', n)
        self::HAS_PERSONAL_CONTAINER    => false,
        self::TITLE_PROPERTY            => self::FLD_NAME,
        self::HAS_RELATIONS             => true,
        self::HAS_NOTES                 => true,
        self::HAS_TAGS                  => true,
        self::HAS_ATTACHMENTS           => true,
        self::HAS_CUSTOM_FIELDS         => true,
        self::MODLOG_ACTIVE             => true,
        self::CREATE_MODULE             => true,
        self::GROUP                     => 'Qualifications',
        'moduleName'                    => 'Catalog', // _('Catalog')
        self::EXPOSE_JSON_API           => true,
        self::APP_NAME                  => HumanResources_Config::APP_NAME,
        self::MODEL_NAME                => self::MODEL_NAME_PART,
        self::DEFAULT_SORT_INFO         => ['field' => self::FLD_NAME, 'direction' => 'ASC'],

        self::TABLE                     => [
            self::NAME                      => self::TABLE_NAME,
            self::INDEXES                   => [
                self::FLD_CONTAINER_ID          => [
                    self::COLUMNS                   => [self::FLD_CONTAINER_ID],
                ],
            ],
        ],

        self::JSON_EXPANDER             => [
            Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                self::FLD_RESPONSIBLES          => [],
            ],
        ],

        self::FIELDS                    => [
            self::FLD_NAME                  => [
                self::TYPE                      => self::TYPE_STRING,
                self::LENGTH                    => 255,
                self::LABEL                     => 'Name', // _('Name')
                self::QUERY_FILTER              => true,
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::PRESENCE     => Zend_Filter_Input::PRESENCE_REQUIRED,
                ],
            ],
            self::FLD_NUMBER                => [
                self::TYPE                      => self::TYPE_STRING,
                self::LENGTH                    => 64,
                self::LABEL                     => 'Abbreviation', // _('Abbreviation')
                self::QUERY_FILTER              => true,
                self::NULLABLE                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_DESCRIPTION           => [
                self::TYPE                      => self::TYPE_TEXT,
                self::LABEL                     => 'Description', // _('Description')
                self::QUERY_FILTER              => true,
                self::NULLABLE                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_URL                   => [
                self::TYPE                      => self::TYPE_STRING,
                self::LENGTH                    => 255,
                self::LABEL                     => 'URL', // _('URL')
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
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_VALIDITY_MONTHS       => [
                self::TYPE                      => self::TYPE_INTEGER,
                self::LABEL                     => 'Validity (months)', // _('Validity (months)')
                self::DESCRIPTION               => 'Empty: unlimited', // _('Empty: unlimited')
                self::NULLABLE                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::INPUT_FILTERS             => [Zend_Filter_Empty::class => null],
            ],
            self::FLD_REMINDER_DAYS         => [
                self::TYPE                      => self::TYPE_INTEGER,
                self::LABEL                     => 'Reminder (days before expiry)', // _('Reminder (days before expiry)')
                self::NULLABLE                  => true,
                self::DEFAULT_VAL               => self::DEFAULT_REMINDER_DAYS,
                self::SHY                       => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_ALLOW_CONTACTS        => [
                self::TYPE                      => self::TYPE_BOOLEAN,
                self::LABEL                     => 'Assignable to contacts', // _('Assignable to contacts')
                self::DEFAULT_VAL               => false,
                self::SHY                       => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_NOTIFY_HOLDER         => [
                self::TYPE                      => self::TYPE_BOOLEAN,
                self::LABEL                     => 'Remind holder', // _('Remind holder')
                self::DESCRIPTION               => 'The holder of the qualification is reminded of the expiry too', // _('The holder of the qualification is reminded of the expiry too')
                self::DEFAULT_VAL               => true,
                self::SHY                       => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_RESPONSIBLES          => [
                self::TYPE                      => self::TYPE_RECORDS,
                self::LABEL                     => 'Responsibles', // _('Responsibles')
                self::DESCRIPTION               => 'Users and groups reminded of expiring qualifications', // _('Users and groups reminded of expiring qualifications')
                self::NULLABLE                  => true,
                self::SHY                       => true,
                self::CONFIG                    => [
                    self::APP_NAME                  => HumanResources_Config::APP_NAME,
                    self::MODEL_NAME                => HumanResources_Model_QualificationResponsible::MODEL_NAME_PART,
                    self::REF_ID_FIELD              => HumanResources_Model_QualificationResponsible::FLD_QUALIFICATION_ID,
                    self::DEPENDENT_RECORDS         => true,
                ],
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
}
