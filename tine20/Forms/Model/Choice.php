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
 * one possible answer of a choice item, with optional price and capacity
 *
 * @package     Forms
 * @subpackage  Model
 */
class Forms_Model_Choice extends Tinebase_Record_NewAbstract
{
    public const MODEL_NAME_PART = 'Choice';
    public const TABLE_NAME = 'forms_choice';

    public const FLD_ITEM_ID = 'item_id';
    public const FLD_LABEL = 'label';
    public const FLD_SORTING = 'sorting';
    public const FLD_PRICE = 'price';
    public const FLD_TOTAL_PLACES = 'total_places';
    public const FLD_BOOKED_PLACES = 'booked_places';

    /**
     * Holds the model configuration (must be assigned in the concrete class)
     *
     * @var array
     */
    protected static $_modelConfiguration = [
        self::VERSION                   => 1,
        self::RECORD_NAME               => 'Option', // gettext('GENDER_Option')
        self::RECORDS_NAME              => 'Options', // ngettext('Option', 'Options', n)
        self::TITLE_PROPERTY            => self::FLD_LABEL,
        self::DEFAULT_SORT_INFO         => [self::FIELD => self::FLD_SORTING],
        self::IS_DEPENDENT              => true,
        // the grants of the form (see Forms_Controller_AclTrait)
        self::DELEGATED_ACL_FIELD       => self::FLD_ITEM_ID,
        // no account grants of the record: the client uses the grants of the form (the expansion would read the
        // form and its folder or owner for the records)
        self::JSON_EXPANDER             => null,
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
                self::FLD_ITEM_ID               => [
                    self::COLUMNS                   => [self::FLD_ITEM_ID],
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

        self::FIELDS                    => [
            self::FLD_ITEM_ID               => [
                self::TYPE                      => self::TYPE_RECORD,
                self::LENGTH                    => 40,
                self::DISABLED                  => true,
                self::CONFIG                    => [
                    self::APP_NAME                  => Forms_Config::APP_NAME,
                    self::MODEL_NAME                => Forms_Model_FormItem::MODEL_NAME_PART,
                    self::IS_PARENT                 => true,
                ],
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY  => false,
                    Zend_Filter_Input::PRESENCE     => Zend_Filter_Input::PRESENCE_REQUIRED,
                ],
            ],
            self::FLD_LABEL                 => [
                self::LABEL                     => 'Option', // _('Option')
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
            self::FLD_SORTING               => [
                self::LABEL                     => 'Sorting', // _('Sorting')
                self::TYPE                      => self::TYPE_INTEGER,
                self::DEFAULT_VAL               => 0,
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY  => true,
                    Zend_Filter_Input::DEFAULT_VALUE => 0,
                ],
            ],
            self::FLD_PRICE                 => [
                self::LABEL                     => 'Price', // _('Price')
                self::TYPE                      => self::TYPE_MONEY,
                self::NULLABLE                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::INPUT_FILTERS             => [Zend_Filter_Empty::class => null],
            ],
            self::FLD_TOTAL_PLACES          => [
                self::LABEL                     => 'Total Places', // _('Total Places')
                self::DESCRIPTION               => 'Leave empty for an unlimited number of places.',
                // _('Leave empty for an unlimited number of places.')
                self::TYPE                      => self::TYPE_INTEGER,
                self::UNSIGNED                  => true,
                self::NULLABLE                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
                self::INPUT_FILTERS             => [Zend_Filter_Empty::class => null],
            ],
            self::FLD_BOOKED_PLACES         => [
                self::LABEL                     => 'Booked Places', // _('Booked Places')
                self::TYPE                      => self::TYPE_INTEGER,
                self::UNSIGNED                  => true,
                self::DEFAULT_VAL               => 0,
                // maintained by the server (atomic counting), never taken from the client
                self::READ_ONLY                 => true,
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY  => true,
                    Zend_Filter_Input::DEFAULT_VALUE => 0,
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

    /**
     * @return int|null null: unlimited
     */
    public function getAvailablePlaces(): ?int
    {
        if (null === $this->{self::FLD_TOTAL_PLACES} || '' === $this->{self::FLD_TOTAL_PLACES}) {
            return null;
        }
        return max(0, (int)$this->{self::FLD_TOTAL_PLACES} - (int)$this->{self::FLD_BOOKED_PLACES});
    }
}
