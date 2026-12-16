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
 * the answer to one item of a form. The value is stored in the field that fits the type of the item. Question and
 * answer text are copied in the language of the response, so the answer stays readable when the form changes.
 *
 * @package     Forms
 * @subpackage  Model
 */
class Forms_Model_Answer extends Tinebase_Record_NewAbstract
{
    public const MODEL_NAME_PART = 'Answer';
    public const TABLE_NAME = 'forms_answer';

    public const FLD_RESPONSE_ID = 'response_id';
    public const FLD_ITEM_ID = 'item_id';
    public const FLD_VALUE_CHOICES = 'value_choices';
    public const FLD_VALUE_TEXT = 'value_text';
    public const FLD_VALUE_NUMBER = 'value_number';
    public const FLD_VALUE_BOOL = 'value_bool';
    public const FLD_VALUE_NODE_ID = 'value_node_id';
    public const FLD_ITEM_LABEL = 'item_label';
    public const FLD_VALUE_LABEL = 'value_label';

    /**
     * the fields of the value of an answer - an answer has only the one of the type of its question
     * (Forms_ItemType_Abstract::getValueField())
     */
    public const VALUE_FIELDS = [
        self::FLD_VALUE_CHOICES,
        self::FLD_VALUE_TEXT,
        self::FLD_VALUE_NUMBER,
        self::FLD_VALUE_BOOL,
        self::FLD_VALUE_NODE_ID,
    ];

    /**
     * Holds the model configuration (must be assigned in the concrete class)
     *
     * @var array
     */
    protected static $_modelConfiguration = [
        self::VERSION                   => 1,
        self::RECORD_NAME               => 'Answer', // gettext('GENDER_Answer')
        self::RECORDS_NAME              => 'Answers', // ngettext('Answer', 'Answers', n)
        self::TITLE_PROPERTY            => self::FLD_VALUE_LABEL,
        self::IS_DEPENDENT              => true,
        // the grants of the form (see Forms_Controller_AclTrait)
        self::DELEGATED_ACL_FIELD       => self::FLD_RESPONSE_ID,
        // no account grants of the record: the client uses the grants of the form (the expansion would read the
        // form and its folder or owner for the records)
        self::JSON_EXPANDER             => null,
        self::HAS_RELATIONS             => false,
        self::HAS_CUSTOM_FIELDS         => false,
        self::HAS_NOTES                 => false,
        self::HAS_TAGS                  => false,
        self::HAS_ATTACHMENTS           => false,
        // no modlog: deleted answers are really deleted, so one answer per item and response can be unique
        self::MODLOG_ACTIVE             => false,

        self::CREATE_MODULE             => false,
        self::EXPOSE_HTTP_API           => false,
        self::EXPOSE_JSON_API           => false,

        self::APP_NAME                  => Forms_Config::APP_NAME,
        self::MODEL_NAME                => self::MODEL_NAME_PART,

        self::TABLE                     => [
            self::NAME                      => self::TABLE_NAME,
            self::UNIQUE_CONSTRAINTS        => [
                self::FLD_RESPONSE_ID           => [
                    self::COLUMNS                   => [self::FLD_RESPONSE_ID, self::FLD_ITEM_ID],
                ],
            ],
            self::INDEXES                   => [
                self::FLD_ITEM_ID               => [
                    self::COLUMNS                   => [self::FLD_ITEM_ID],
                ],
            ],
        ],

        self::ASSOCIATIONS              => [
            \Doctrine\ORM\Mapping\ClassMetadataInfo::MANY_TO_ONE => [
                self::FLD_RESPONSE_ID           => [
                    self::TARGET_ENTITY             => Forms_Model_FormResponse::class,
                    self::FIELD_NAME                => self::FLD_RESPONSE_ID,
                    self::JOIN_COLUMNS              => [[
                        self::NAME                      => self::FLD_RESPONSE_ID,
                        self::REFERENCED_COLUMN_NAME    => 'id',
                        self::ON_DELETE                 => self::CASCADE,
                    ]],
                ],
            ],
        ],

        self::FIELDS                    => [
            self::FLD_RESPONSE_ID           => [
                self::TYPE                      => self::TYPE_RECORD,
                self::LENGTH                    => 40,
                self::DISABLED                  => true,
                self::CONFIG                    => [
                    self::APP_NAME                  => Forms_Config::APP_NAME,
                    self::MODEL_NAME                => Forms_Model_FormResponse::MODEL_NAME_PART,
                    self::IS_PARENT                 => true,
                ],
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::PRESENCE     => Zend_Filter_Input::PRESENCE_REQUIRED,
                ],
            ],
            self::FLD_ITEM_ID               => [
                self::LABEL                     => 'Question', // _('Question')
                self::TYPE                      => self::TYPE_RECORD,
                self::LENGTH                    => 40,
                self::CONFIG                    => [
                    self::APP_NAME                  => Forms_Config::APP_NAME,
                    self::MODEL_NAME                => Forms_Model_FormItem::MODEL_NAME_PART,
                ],
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::PRESENCE     => Zend_Filter_Input::PRESENCE_REQUIRED,
                ],
            ],
            self::FLD_VALUE_CHOICES         => [
                self::LABEL                     => 'Chosen Options', // _('Chosen Options')
                self::TYPE                      => self::TYPE_JSON,
                self::NULLABLE                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_VALUE_TEXT            => [
                self::LABEL                     => 'Text', // _('Text')
                self::TYPE                      => self::TYPE_TEXT,
                self::LENGTH                    => (16 * 1024) - 1,
                self::NULLABLE                  => true,
                self::QUERY_FILTER              => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_VALUE_NUMBER          => [
                self::LABEL                     => 'Number', // _('Number')
                self::TYPE                      => self::TYPE_FLOAT,
                self::NULLABLE                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::INPUT_FILTERS             => [Zend_Filter_Empty::class => null],
            ],
            self::FLD_VALUE_BOOL            => [
                self::LABEL                     => 'Yes / No', // _('Yes / No')
                self::TYPE                      => self::TYPE_BOOLEAN,
                self::NULLABLE                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_VALUE_NODE_ID         => [
                self::LABEL                     => 'File', // _('File')
                self::TYPE                      => self::TYPE_STRING,
                self::LENGTH                    => 40,
                self::NULLABLE                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_ITEM_LABEL            => [
                self::LABEL                     => 'Question (copy)', // _('Question (copy)')
                self::TYPE                      => self::TYPE_TEXT,
                self::LENGTH                    => (16 * 1024) - 1,
                self::NULLABLE                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_VALUE_LABEL           => [
                self::LABEL                     => 'Answer (copy)', // _('Answer (copy)')
                self::TYPE                      => self::TYPE_TEXT,
                self::LENGTH                    => (16 * 1024) - 1,
                self::NULLABLE                  => true,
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
