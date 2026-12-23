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
 * the responses of one owner record (e.g. a registration) to a form: one answer per item
 *
 * @package     Forms
 * @subpackage  Model
 */
class Forms_Model_FormResponse extends Tinebase_Record_NewAbstract
{
    public const MODEL_NAME_PART = 'FormResponse';
    public const TABLE_NAME = 'forms_response';

    public const FLD_FORM_ID = 'form_id';
    public const FLD_OWNER_MODEL = 'owner_model';
    public const FLD_OWNER_ID = 'owner_id';
    public const FLD_LANGUAGE = 'language';
    public const FLD_ANSWERS = 'answers';

    /**
     * Holds the model configuration (must be assigned in the concrete class)
     *
     * @var array
     */
    protected static $_modelConfiguration = [
        self::VERSION                   => 1,
        self::RECORD_NAME               => 'Form Response', // gettext('GENDER_Form Response')
        self::RECORDS_NAME              => 'Form Responses', // ngettext('Form Response', 'Form Responses', n)
        self::IS_DEPENDENT              => true,
        // the grants of the form (see Forms_Controller_AclTrait)
        self::DELEGATED_ACL_FIELD       => self::FLD_FORM_ID,
        self::HAS_RELATIONS             => false,
        self::HAS_CUSTOM_FIELDS         => false,
        self::HAS_NOTES                 => false,
        self::HAS_TAGS                  => false,
        // the uploaded files of a response to a form of the app (Forms_Controller_Form::getFormsFileFolder())
        self::HAS_ATTACHMENTS           => true,
        self::MODLOG_ACTIVE             => true,

        self::CREATE_MODULE             => false,
        // no generic api: responses are read / written through their owner (and its access rights)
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
                self::FLD_FORM_ID               => [
                    self::COLUMNS                   => [self::FLD_FORM_ID],
                ],
            ],
        ],

        self::JSON_EXPANDER             => [
            // no account grants of the record: the client uses the grants of the form (the expansion would read the
            // form and its folder or owner for the records)
            Tinebase_Record_Expander::EXPANDER_PROPERTY_CLASSES => null,
            Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                self::FLD_ANSWERS               => [],
            ],
        ],

        self::FIELDS                    => [
            self::FLD_FORM_ID               => [
                self::TYPE                      => self::TYPE_RECORD,
                self::LENGTH                    => 40,
                self::CONFIG                    => [
                    self::APP_NAME                  => Forms_Config::APP_NAME,
                    self::MODEL_NAME                => Forms_Model_Form::MODEL_NAME_PART,
                ],
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::PRESENCE     => Zend_Filter_Input::PRESENCE_REQUIRED,
                ],
            ],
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
                self::CONFIG                    => [
                    // the parent of the response as dependent record of its owner, e.g. a registration (the refId
                    // guard of Tinebase) - the owner never changes, Forms_Controller_FormResponse::_updateACLCheck()
                    // keeps it
                    self::IS_PARENT                 => true,
                ],
                self::NULLABLE                  => true,
                self::DISABLED                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_LANGUAGE              => [
                self::LABEL                     => 'Language', // _('Language')
                // one of the languages of the texts of forms (default: the default language)
                self::TYPE                      => self::TYPE_KEY_FIELD,
                self::NAME                      => Forms_Config::LANGUAGES_AVAILABLE,
                self::CONFIG                    => [
                    self::VALIDATE                  => true,
                ],
                self::NULLABLE                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_ANSWERS               => [
                self::LABEL                     => 'Answers', // _('Answers')
                self::TYPE                      => self::TYPE_RECORDS,
                self::CONFIG                    => [
                    self::APP_NAME                  => Forms_Config::APP_NAME,
                    self::MODEL_NAME                => Forms_Model_Answer::MODEL_NAME_PART,
                    self::DEPENDENT_RECORDS         => true,
                    // read / written with the record - its owner checks the access
                    self::IGNORE_ACL                => true,
                    self::FILTER_OPTIONS            => [Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true],
                    self::REF_ID_FIELD              => Forms_Model_Answer::FLD_RESPONSE_ID,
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
}
