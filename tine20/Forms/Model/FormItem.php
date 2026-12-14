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
 * one item of a form: a question, a section or a text
 *
 * @package     Forms
 * @subpackage  Model
 */
class Forms_Model_FormItem extends Tinebase_Record_NewAbstract
{
    public const MODEL_NAME_PART = 'FormItem';
    public const TABLE_NAME = 'forms_item';

    public const FLD_FORM_ID = 'form_id';
    public const FLD_TYPE = 'type';
    public const FLD_LABEL = 'label';
    public const FLD_DESCRIPTION = 'description';
    public const FLD_REQUIRED = 'required';
    public const FLD_VISIBILITY = 'visibility';
    public const FLD_RULE_MATCH = 'rule_match';
    public const FLD_RULES = 'rules';
    public const FLD_INDENTATION = 'indentation';
    public const FLD_SORTING = 'sorting';
    public const FLD_CONFIG = 'config';
    public const FLD_CHOICES = 'choices';

    // item types - stored in the db, never change them
    public const TYPE_SECTION = 'section';
    public const TYPE_TEXT = 'text';
    public const TYPE_SHORT_TEXT = 'short_text';
    public const TYPE_LONG_TEXT = 'long_text';
    public const TYPE_NUMBER = 'number';
    public const TYPE_DATE = 'date';
    public const TYPE_SINGLE_CHOICE = 'single_choice';
    public const TYPE_MULTI_CHOICE = 'multi_choice';
    public const TYPE_DROPDOWN = 'dropdown';
    public const TYPE_CONSENT = 'consent';
    public const TYPE_FILE_ACK = 'file_ack';
    public const TYPE_FILE_UPLOAD = 'file_upload';

    /**
     * item types with choices
     */
    public const CHOICE_TYPES = [
        self::TYPE_SINGLE_CHOICE,
        self::TYPE_MULTI_CHOICE,
        self::TYPE_DROPDOWN,
    ];

    /**
     * item types without an answer
     */
    public const DISPLAY_TYPES = [
        self::TYPE_SECTION,
        self::TYPE_TEXT,
    ];

    public const REQUIRED_YES = 'yes';
    public const REQUIRED_NO = 'no';
    public const REQUIRED_IF = 'if';

    public const VISIBILITY_ALWAYS = 'always';
    public const VISIBILITY_IF = 'if';

    public const RULE_MATCH_ANY = 'any';
    public const RULE_MATCH_ALL = 'all';

    /**
     * Holds the model configuration (must be assigned in the concrete class)
     *
     * @var array
     */
    protected static $_modelConfiguration = [
        self::VERSION                   => 1,
        self::RECORD_NAME               => 'Question', // gettext('GENDER_Question')
        self::RECORDS_NAME              => 'Questions', // ngettext('Question', 'Questions', n)
        self::TITLE_PROPERTY            => self::FLD_LABEL,
        self::DEFAULT_SORT_INFO         => [self::FIELD => self::FLD_SORTING],
        self::IS_DEPENDENT              => true,
        // the grants of the form (see Forms_Controller_AclTrait)
        self::DELEGATED_ACL_FIELD       => self::FLD_FORM_ID,
        self::HAS_RELATIONS             => false,
        self::HAS_CUSTOM_FIELDS         => false,
        self::HAS_NOTES                 => false,
        self::HAS_TAGS                  => false,
        self::HAS_ATTACHMENTS           => false,
        self::MODLOG_ACTIVE             => true,

        self::CREATE_MODULE             => false,
        self::EXPOSE_HTTP_API           => false,
        self::EXPOSE_JSON_API           => false,

        self::APP_NAME                  => Forms_Config::APP_NAME,
        self::MODEL_NAME                => self::MODEL_NAME_PART,

        self::TABLE                     => [
            self::NAME                      => self::TABLE_NAME,
            self::INDEXES                   => [
                self::FLD_FORM_ID               => [
                    self::COLUMNS                   => [self::FLD_FORM_ID],
                ],
            ],
        ],

        self::LANGUAGES_AVAILABLE       => [
            self::TYPE                      => self::TYPE_KEY_FIELD,
            self::NAME                      => Forms_Config::LANGUAGES_AVAILABLE,
            self::CONFIG                    => [
                self::APP_NAME                  => Forms_Config::APP_NAME,
            ],
        ],

        self::JSON_EXPANDER             => [
            // no account grants of the record: the client uses the grants of the form (the expansion would read the
            // form and its folder or owner for the records)
            Tinebase_Record_Expander::EXPANDER_PROPERTY_CLASSES => null,
            Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                self::FLD_CHOICES               => [
                    Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                        Forms_Model_Choice::FLD_LABEL   => [],
                    ],
                ],
            ],
        ],

        self::FIELDS                    => [
            self::FLD_FORM_ID               => [
                // edited by the form editor itself (Tine.Forms.FormEditPanel), not as field of the question
                self::UI_CONFIG                 => [self::DISABLED => true],
                self::TYPE                      => self::TYPE_RECORD,
                self::LENGTH                    => 40,
                self::DISABLED                  => true,
                self::CONFIG                    => [
                    self::APP_NAME                  => Forms_Config::APP_NAME,
                    self::MODEL_NAME                => Forms_Model_Form::MODEL_NAME_PART,
                    self::IS_PARENT                 => true,
                ],
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::PRESENCE     => Zend_Filter_Input::PRESENCE_REQUIRED,
                ],
            ],
            self::FLD_TYPE                  => [
                self::LABEL                     => 'Type', // _('Type')
                self::TYPE                      => self::TYPE_KEY_FIELD,
                self::NAME                      => Forms_Config::ITEM_TYPE,
                // a question needs a type: no default of the keyfield
                self::DEFAULT_VAL               => null,
                self::CONFIG                    => [
                    self::VALIDATE                  => true,
                    self::NO_DEFAULT_VALIDATOR      => true,
                ],
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::PRESENCE     => Zend_Filter_Input::PRESENCE_REQUIRED,
                ],
            ],
            self::FLD_LABEL                 => [
                self::LABEL                     => 'Question', // _('Question')
                self::TYPE                      => self::TYPE_LOCALIZED_STRING,
                self::CONFIG                    => [
                    self::TYPE                      => self::TYPE_FULLTEXT,
                    // the grants of the form (delegated acl) are checked for the question / option
                    self::IGNORE_ACL                => true,
                    self::FILTER_OPTIONS            => [Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true],
                ],
                self::QUERY_FILTER              => true,
                self::NULLABLE                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_DESCRIPTION           => [
                self::LABEL                     => 'Description', // _('Description')
                self::TYPE                      => self::TYPE_LOCALIZED_STRING,
                self::CONFIG                    => [
                    self::TYPE                      => self::TYPE_FULLTEXT,
                    // the grants of the form (delegated acl) are checked for the question / option
                    self::IGNORE_ACL                => true,
                    self::FILTER_OPTIONS            => [Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true],
                ],
                self::NULLABLE                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_REQUIRED              => [
                self::LABEL                     => 'Required', // _('Required')
                self::TYPE                      => self::TYPE_KEY_FIELD,
                self::NAME                      => Forms_Config::REQUIRED_TYPE,
                // values and default of the keyfield
                self::CONFIG                    => [
                    self::VALIDATE                  => true,
                ],
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_VISIBILITY            => [
                self::LABEL                     => 'Visibility', // _('Visibility')
                self::TYPE                      => self::TYPE_KEY_FIELD,
                self::NAME                      => Forms_Config::VISIBILITY_TYPE,
                // values and default of the keyfield
                self::CONFIG                    => [
                    self::VALIDATE                  => true,
                ],
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_RULE_MATCH            => [
                self::LABEL                     => 'Applies if', // _('Applies if')
                self::TYPE                      => self::TYPE_KEY_FIELD,
                self::NAME                      => Forms_Config::RULE_MATCH,
                // values and default of the keyfield
                self::CONFIG                    => [
                    self::VALIDATE                  => true,
                ],
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_RULES                 => [
                // edited by the form editor itself (Tine.Forms.FormEditPanel), not as field of the question
                self::UI_CONFIG                 => [self::DISABLED => true],
                self::LABEL                     => 'Conditions', // _('Conditions')
                self::TYPE                      => self::TYPE_RECORDS,
                self::CONFIG                    => [
                    self::APP_NAME                  => Forms_Config::APP_NAME,
                    self::MODEL_NAME                => Forms_Model_Rule::MODEL_NAME_PART,
                    self::STORAGE                   => self::TYPE_JSON,
                ],
                self::NULLABLE                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_INDENTATION           => [
                self::LABEL                     => 'Indentation', // _('Indentation')
                // the info icon of the field
                // _('The higher the number, the further the question is indented (1: not indented).')
                self::DESCRIPTION               =>
                    'The higher the number, the further the question is indented (1: not indented).',
                self::TYPE                      => self::TYPE_INTEGER,
                self::DEFAULT_VAL               => 1,
                self::UNSIGNED                  => true,
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY  => true,
                    Zend_Filter_Input::DEFAULT_VALUE => 1,
                ],
            ],
            self::FLD_SORTING               => [
                // edited by the form editor itself (Tine.Forms.FormEditPanel), not as field of the question
                self::UI_CONFIG                 => [self::DISABLED => true],
                self::LABEL                     => 'Sorting', // _('Sorting')
                self::TYPE                      => self::TYPE_INTEGER,
                self::DEFAULT_VAL               => 0,
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY  => true,
                    Zend_Filter_Input::DEFAULT_VALUE => 0,
                ],
            ],
            self::FLD_CONFIG                => [
                // edited by the form editor itself (Tine.Forms.FormEditPanel), not as field of the question
                self::UI_CONFIG                 => [self::DISABLED => true],
                self::LABEL                     => 'Settings', // _('Settings')
                self::TYPE                      => self::TYPE_JSON,
                self::NULLABLE                  => true,
                self::SHY                       => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_CHOICES               => [
                // edited by the form editor itself (Tine.Forms.FormEditPanel), not as field of the question
                self::UI_CONFIG                 => [self::DISABLED => true],
                self::LABEL                     => 'Options', // _('Options')
                self::TYPE                      => self::TYPE_RECORDS,
                self::CONFIG                    => [
                    self::APP_NAME                  => Forms_Config::APP_NAME,
                    self::MODEL_NAME                => Forms_Model_Choice::MODEL_NAME_PART,
                    self::DEPENDENT_RECORDS         => true,
                    // read / written with the record - its owner checks the access
                    self::IGNORE_ACL                => true,
                    self::FILTER_OPTIONS            => [Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true],
                    self::REF_ID_FIELD              => Forms_Model_Choice::FLD_ITEM_ID,
                    self::PAGING                    => ['sort' => Forms_Model_Choice::FLD_SORTING, 'dir' => 'ASC'],
                ],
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

    public function getItemType(): Forms_ItemType_Abstract
    {
        return Forms_ItemType_Abstract::getInstance((string)$this->{self::FLD_TYPE});
    }

    public function hasChoices(): bool
    {
        return $this->getItemType()->hasChoices();
    }

    public function expectsAnswer(): bool
    {
        return $this->getItemType()->expectsAnswer();
    }
}
