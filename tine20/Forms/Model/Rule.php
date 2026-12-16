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
 * a rule of a form item (visibility / required "if"): refers to another item of the same form and one of its
 * choices or a value. Stored as json in the form item.
 *
 * @package     Forms
 * @subpackage  Model
 */
class Forms_Model_Rule extends Tinebase_Record_NewAbstract
{
    public const MODEL_NAME_PART = 'Rule';

    public const FLD_ITEM_ID = 'item_id';
    public const FLD_CHOICE_ID = 'choice_id';
    public const FLD_OPERATOR = 'operator';
    public const FLD_VALUE = 'value';

    // operators - stored in the db, never change them
    public const OPERATOR_CHOSEN = 'chosen';
    public const OPERATOR_NOT_CHOSEN = 'not_chosen';
    public const OPERATOR_ANSWERED = 'answered';
    public const OPERATOR_NOT_ANSWERED = 'not_answered';
    public const OPERATOR_EQUALS = 'equals';
    public const OPERATOR_NOT_EQUALS = 'not_equals';
    public const OPERATOR_GREATER_OR_EQUAL = 'greater_or_equal';
    public const OPERATOR_LESS = 'less';

    /**
     * Holds the model configuration (must be assigned in the concrete class)
     *
     * @var array
     */
    protected static $_modelConfiguration = [
        self::RECORD_NAME               => 'Condition', // gettext('GENDER_Condition')
        self::RECORDS_NAME              => 'Conditions', // ngettext('Condition', 'Conditions', n)
        self::MODLOG_ACTIVE             => false,
        self::IS_DEPENDENT              => true,
        self::EXPOSE_JSON_API           => false,

        self::APP_NAME                  => Forms_Config::APP_NAME,
        self::MODEL_NAME                => self::MODEL_NAME_PART,

        self::FIELDS                    => [
            self::FLD_ITEM_ID               => [
                self::LABEL                     => 'Question', // _('Question')
                self::TYPE                      => self::TYPE_STRING,
                self::LENGTH                    => 40,
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::PRESENCE     => Zend_Filter_Input::PRESENCE_REQUIRED,
                ],
            ],
            self::FLD_CHOICE_ID             => [
                self::LABEL                     => 'Option', // _('Option')
                self::TYPE                      => self::TYPE_STRING,
                self::LENGTH                    => 40,
                self::NULLABLE                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_OPERATOR              => [
                self::LABEL                     => 'Operator', // _('Operator')
                self::TYPE                      => self::TYPE_KEY_FIELD,
                self::NAME                      => Forms_Config::RULE_OPERATOR,
                // values and default of the keyfield
                self::CONFIG                    => [
                    self::VALIDATE                  => true,
                ],
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_VALUE                 => [
                self::LABEL                     => 'Value', // _('Value')
                self::TYPE                      => self::TYPE_STRING,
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

    /**
     * the operators of a condition to a question of this type, the same as in the form editor (getOperators() of
     * rules.js) - none: the question expects no answer
     *
     * @return string[]
     */
    public static function getOperators(Forms_ItemType_Abstract $type): array
    {
        if (!$type->expectsAnswer()) {
            return [];
        }
        if ($type->hasChoices() || Forms_Model_Answer::FLD_VALUE_BOOL === $type->getValueField()) {
            return [self::OPERATOR_CHOSEN, self::OPERATOR_NOT_CHOSEN];
        }
        $operators = [self::OPERATOR_ANSWERED, self::OPERATOR_NOT_ANSWERED, self::OPERATOR_EQUALS,
            self::OPERATOR_NOT_EQUALS];
        if (Forms_Model_Answer::FLD_VALUE_NUMBER === $type->getValueField()) {
            $operators[] = self::OPERATOR_GREATER_OR_EQUAL;
            $operators[] = self::OPERATOR_LESS;
        }
        return $operators;
    }
}
