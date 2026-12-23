<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Config
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * Forms config class
 *
 * @package     Forms
 * @subpackage  Config
 */
class Forms_Config extends Tinebase_Config_Abstract
{
    /** @use Tinebase_Controller_SingletonTrait<Forms_Config> */
    use Tinebase_Controller_SingletonTrait;

    public const APP_NAME = 'Forms';

    public const LANGUAGES_AVAILABLE = 'languagesAvailable';
    public const ITEM_TYPE = 'itemType';
    public const REQUIRED_TYPE = 'requiredType';
    public const VISIBILITY_TYPE = 'visibilityType';
    public const RULE_MATCH = 'ruleMatch';
    public const RULE_OPERATOR = 'ruleOperator';
    public const ALLOWED_FILE_TYPES = 'allowedFileTypes';

    /**
     * (non-PHPdoc)
     * @see tine20/Tinebase/Config/Definition::$_properties
     */
    protected static $_properties = [
        self::ALLOWED_FILE_TYPES => [
            self::LABEL                 => 'Allowed file types', //_('Allowed file types')
            self::DESCRIPTION           => 'File extensions that may be uploaded as answer to a form of the app Forms',
            //_('File extensions that may be uploaded as answer to a form of the app Forms')
            self::TYPE                  => self::TYPE_ARRAY,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
            self::DEFAULT_STR           => ['.pdf', '.doc', '.docx', '.odt', '.txt', '.csv', '.xls', '.xlsx', '.ods',
                '.png', '.jpg', '.jpeg', '.gif'],
        ],
        self::LANGUAGES_AVAILABLE => [
            self::LABEL                 => 'Available Languages', //_('Available Languages')
            self::DESCRIPTION           => 'List of the languages in which the texts of forms (and of the events they '
                . 'belong to) are available.',
            //_('List of the languages in which the texts of forms (and of the events they belong to) are available.')
            self::TYPE                  => self::TYPE_KEYFIELD_CONFIG,
            'localeTranslationList'     => 'Language',
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => true,
            self::DEFAULT_STR           => [
                self::RECORDS               => [
                    ['id' => 'de', 'value' => 'German'],
                    ['id' => 'en', 'value' => 'English'],
                ],
                self::DEFAULT_STR           => 'de',
            ],
        ],
        self::ITEM_TYPE => [
            self::LABEL                 => 'Question Type', //_('Question Type')
            self::DESCRIPTION           => 'Types of the questions of a form', //_('Types of the questions of a form')
            self::TYPE                  => self::TYPE_KEYFIELD_CONFIG,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => false,
            self::DEFAULT_STR           => [
                self::RECORDS               => [
                    ['id' => Forms_Model_FormItem::TYPE_SECTION,       'value' => 'Section'], //_('Section')
                    ['id' => Forms_Model_FormItem::TYPE_TEXT,          'value' => 'Text'], //_('Text')
                    ['id' => Forms_Model_FormItem::TYPE_SHORT_TEXT,    'value' => 'Short answer'], //_('Short answer')
                    ['id' => Forms_Model_FormItem::TYPE_LONG_TEXT,     'value' => 'Paragraph'], //_('Paragraph')
                    ['id' => Forms_Model_FormItem::TYPE_NUMBER,        'value' => 'Number'], //_('Number')
                    ['id' => Forms_Model_FormItem::TYPE_DATE,          'value' => 'Date'], //_('Date')
                    ['id' => Forms_Model_FormItem::TYPE_SINGLE_CHOICE, 'value' => 'Single choice'], //_('Single choice')
                    ['id' => Forms_Model_FormItem::TYPE_MULTI_CHOICE,  'value' => 'Multiple choice'],
                    //_('Multiple choice')
                    ['id' => Forms_Model_FormItem::TYPE_DROPDOWN,      'value' => 'Dropdown'], //_('Dropdown')
                    ['id' => Forms_Model_FormItem::TYPE_CONSENT,       'value' => 'Consent'], //_('Consent')
                    ['id' => Forms_Model_FormItem::TYPE_FILE_ACK,      'value' => 'File to acknowledge'],
                    //_('File to acknowledge')
                    ['id' => Forms_Model_FormItem::TYPE_FILE_UPLOAD,   'value' => 'File upload'], //_('File upload')
                ],
                self::DEFAULT_STR           => Forms_Model_FormItem::TYPE_SHORT_TEXT,
            ],
        ],
        self::REQUIRED_TYPE => [
            self::LABEL                 => 'Required', //_('Required')
            self::DESCRIPTION           => 'Whether a question of a form must be answered',
            //_('Whether a question of a form must be answered')
            self::TYPE                  => self::TYPE_KEYFIELD_CONFIG,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => false,
            self::DEFAULT_STR           => [
                self::RECORDS               => [
                    ['id' => Forms_Model_FormItem::REQUIRED_YES, 'value' => 'Yes'], //_('Yes')
                    ['id' => Forms_Model_FormItem::REQUIRED_NO,  'value' => 'No'], //_('No')
                    [
                        'id'    => Forms_Model_FormItem::REQUIRED_IF,
                        'value' => 'If a condition or set of conditions is met',
                    ],
                    //_('If a condition or set of conditions is met')
                ],
                self::DEFAULT_STR           => Forms_Model_FormItem::REQUIRED_NO,
            ],
        ],
        self::VISIBILITY_TYPE => [
            self::LABEL                 => 'Visibility', //_('Visibility')
            self::DESCRIPTION           => 'When a question of a form is shown',
            //_('When a question of a form is shown')
            self::TYPE                  => self::TYPE_KEYFIELD_CONFIG,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => false,
            self::DEFAULT_STR           => [
                self::RECORDS               => [
                    ['id' => Forms_Model_FormItem::VISIBILITY_ALWAYS, 'value' => 'Always'], //_('Always')
                    [
                        'id'    => Forms_Model_FormItem::VISIBILITY_IF,
                        'value' => 'If a condition or set of conditions is met',
                    ],
                    //_('If a condition or set of conditions is met')
                ],
                self::DEFAULT_STR           => Forms_Model_FormItem::VISIBILITY_ALWAYS,
            ],
        ],
        self::RULE_MATCH => [
            self::LABEL                 => 'Condition Match', //_('Condition Match')
            self::DESCRIPTION           => 'How the conditions of a question are combined',
            //_('How the conditions of a question are combined')
            self::TYPE                  => self::TYPE_KEYFIELD_CONFIG,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => false,
            self::DEFAULT_STR           => [
                self::RECORDS               => [
                    ['id' => Forms_Model_FormItem::RULE_MATCH_ANY, 'value' => 'At least one condition is met'],
                    //_('At least one condition is met')
                    ['id' => Forms_Model_FormItem::RULE_MATCH_ALL, 'value' => 'All conditions are met'],
                    //_('All conditions are met')
                ],
                self::DEFAULT_STR           => Forms_Model_FormItem::RULE_MATCH_ANY,
            ],
        ],
        self::RULE_OPERATOR => [
            self::LABEL                 => 'Condition Operator', //_('Condition Operator')
            self::DESCRIPTION           => 'Operators of the conditions of a question',
            //_('Operators of the conditions of a question')
            self::TYPE                  => self::TYPE_KEYFIELD_CONFIG,
            self::CLIENTREGISTRYINCLUDE => true,
            self::SETBYADMINMODULE      => false,
            self::DEFAULT_STR           => [
                self::RECORDS               => [
                    ['id' => Forms_Model_Rule::OPERATOR_CHOSEN,      'value' => 'is chosen'], //_('is chosen')
                    ['id' => Forms_Model_Rule::OPERATOR_NOT_CHOSEN,  'value' => 'is not chosen'], //_('is not chosen')
                    ['id' => Forms_Model_Rule::OPERATOR_ANSWERED,    'value' => 'is answered'], //_('is answered')
                    ['id' => Forms_Model_Rule::OPERATOR_NOT_ANSWERED, 'value' => 'is not answered'],
                    //_('is not answered')
                    ['id' => Forms_Model_Rule::OPERATOR_EQUALS,      'value' => 'is'], //_('is')
                    ['id' => Forms_Model_Rule::OPERATOR_NOT_EQUALS,  'value' => 'is not'], //_('is not')
                    ['id' => Forms_Model_Rule::OPERATOR_GREATER_OR_EQUAL, 'value' => 'is at least'], //_('is at least')
                    ['id' => Forms_Model_Rule::OPERATOR_LESS,        'value' => 'is less than'], //_('is less than')
                ],
                self::DEFAULT_STR           => Forms_Model_Rule::OPERATOR_CHOSEN,
            ],
        ],
    ];

    /**
     * (non-PHPdoc)
     * @see tine20/Tinebase/Config/Abstract::$_appName
     */
    protected $_appName = self::APP_NAME;

    /**
     * (non-PHPdoc)
     * @see tine20/Tinebase/Config/Abstract::getProperties()
     */
    public static function getProperties()
    {
        return self::$_properties;
    }
}
