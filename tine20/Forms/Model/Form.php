<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Model
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * a form: an ordered list of items, belongs to an owner record (e.g. an event) or is a template
 *
 * owners reference their form as dependent record, e.g.:
 *   TYPE => TYPE_RECORD, CONFIG => [APP_NAME => Forms, MODEL_NAME => Form, DEPENDENT_RECORDS => true,
 *   REF_ID_FIELD => owner_id, ADD_FILTERS => [owner_model equals <owner class>],
 *   FORCE_VALUES => [owner_model => <owner class>]]
 *
 * @package     Forms
 * @subpackage  Model
 */
class Forms_Model_Form extends Tinebase_Record_NewAbstract
{
    public const MODEL_NAME_PART = 'Form';
    public const TABLE_NAME = 'forms_form';

    public const FLD_OWNER_MODEL = 'owner_model';
    public const FLD_OWNER_ID = 'owner_id';
    public const FLD_NAME = 'name';
    public const FLD_IS_TEMPLATE = 'is_template';
    public const FLD_ITEMS = 'items';

    /**
     * Holds the model configuration (must be assigned in the concrete class)
     *
     * @var array
     */
    protected static $_modelConfiguration = [
        self::VERSION                   => 1,
        self::RECORD_NAME               => 'Form', // gettext('GENDER_Form')
        self::RECORDS_NAME              => 'Forms', // ngettext('Form', 'Forms', n)
        self::TITLE_PROPERTY            => self::FLD_NAME,
        self::IS_DEPENDENT              => true,
        self::HAS_RELATIONS             => false,
        self::HAS_CUSTOM_FIELDS         => false,
        self::HAS_NOTES                 => false,
        self::HAS_TAGS                  => false,
        self::HAS_ATTACHMENTS           => false,
        self::MODLOG_ACTIVE             => true,

        self::CREATE_MODULE             => false,
        // no generic api: forms are read / written through their owner (and its access rights)
        self::EXPOSE_HTTP_API           => false,
        self::EXPOSE_JSON_API           => false,

        self::APP_NAME                  => Forms_Config::APP_NAME,
        self::MODEL_NAME                => self::MODEL_NAME_PART,

        self::TABLE                     => [
            self::NAME                      => self::TABLE_NAME,
            self::INDEXES                   => [
                self::FLD_OWNER_ID              => [
                    self::COLUMNS                   => [self::FLD_OWNER_ID, self::FLD_OWNER_MODEL],
                ],
            ],
        ],

        self::JSON_EXPANDER             => [
            Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                self::FLD_ITEMS                 => [
                    Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                        Forms_Model_FormItem::FLD_LABEL         => [],
                        Forms_Model_FormItem::FLD_DESCRIPTION   => [],
                        Forms_Model_FormItem::FLD_CHOICES       => [
                            Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                                Forms_Model_Choice::FLD_LABEL           => [],
                            ],
                        ],
                    ],
                ],
            ],
        ],

        self::FIELDS                    => [
            self::FLD_OWNER_MODEL           => [
                self::TYPE                      => self::TYPE_STRING,
                self::LENGTH                    => 255,
                self::NULLABLE                  => true,
                self::DISABLED                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_OWNER_ID              => [
                self::TYPE                      => self::TYPE_STRING,
                self::LENGTH                    => 40,
                self::NULLABLE                  => true,
                self::DISABLED                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_NAME                  => [
                self::LABEL                     => 'Name', // _('Name')
                self::TYPE                      => self::TYPE_STRING,
                self::LENGTH                    => 255,
                self::NULLABLE                  => true,
                self::QUERY_FILTER              => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_IS_TEMPLATE           => [
                self::LABEL                     => 'Is Template', // _('Is Template')
                self::TYPE                      => self::TYPE_BOOLEAN,
                self::DEFAULT_VAL               => false,
            ],
            self::FLD_ITEMS                 => [
                self::LABEL                     => 'Items', // _('Items')
                self::TYPE                      => self::TYPE_RECORDS,
                self::CONFIG                    => [
                    self::APP_NAME                  => Forms_Config::APP_NAME,
                    self::MODEL_NAME                => Forms_Model_FormItem::MODEL_NAME_PART,
                    self::DEPENDENT_RECORDS         => true,
                    self::REF_ID_FIELD              => Forms_Model_FormItem::FLD_FORM_ID,
                    self::PAGING                    => ['sort' => Forms_Model_FormItem::FLD_SORTING, 'dir' => 'ASC'],
                ],
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::NULLABLE                  => true,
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
