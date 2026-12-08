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
 * a form: an ordered list of items, belongs to an owner record (e.g. an event) or is a form of the app Forms (in a
 * container, with grants - also the templates). Forms of owners have no container: they are read / written through
 * their owner only, the json api of Forms works with container grants.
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
    public const FLD_CONTAINER_ID = 'container_id';
    public const FLD_DESCRIPTION = 'description';
    public const FLD_IS_PUBLIC = 'is_public';
    public const FLD_VALID_FROM = 'valid_from';
    public const FLD_VALID_UNTIL = 'valid_until';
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
        self::CONTAINER_PROPERTY        => self::FLD_CONTAINER_ID,
        self::HAS_PERSONAL_CONTAINER    => true,
        self::CONTAINER_NAME            => 'Form folder',
        self::CONTAINERS_NAME           => 'Form folders', // ngettext('Form folder', 'Form folders', n)
        self::HAS_RELATIONS             => false,
        self::HAS_CUSTOM_FIELDS         => false,
        self::HAS_NOTES                 => false,
        self::HAS_TAGS                  => false,
        self::HAS_ATTACHMENTS           => false,
        self::MODLOG_ACTIVE             => true,

        self::CREATE_MODULE             => true,
        // the json api only knows forms in containers (Forms_Frontend_Json, container grants) - forms of owners are
        // read / written through their owner
        self::EXPOSE_HTTP_API           => false,
        self::EXPOSE_JSON_API           => true,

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
            self::FLD_DESCRIPTION           => [
                self::LABEL                     => 'Description', // _('Description')
                self::TYPE                      => self::TYPE_FULLTEXT,
                self::NULLABLE                  => true,
                self::QUERY_FILTER              => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            // anyone with the link may fill in the form (without login), otherwise only users with read grant
            self::FLD_IS_PUBLIC             => [
                self::LABEL                     => 'Public link', // _('Public link')
                self::TYPE                      => self::TYPE_BOOLEAN,
                self::DEFAULT_VAL               => false,
            ],
            self::FLD_VALID_FROM            => [
                self::LABEL                     => 'Open from', // _('Open from')
                self::TYPE                      => self::TYPE_DATETIME,
                self::NULLABLE                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_VALID_UNTIL           => [
                self::LABEL                     => 'Open until', // _('Open until')
                self::TYPE                      => self::TYPE_DATETIME,
                self::NULLABLE                  => true,
                self::VALIDATORS                => [Zend_Filter_Input::ALLOW_EMPTY => true],
            ],
            self::FLD_IS_TEMPLATE           => [
                self::LABEL                     => 'Template', // _('Template')
                self::TYPE                      => self::TYPE_BOOLEAN,
                self::DEFAULT_VAL               => false,
            ],
            self::FLD_ITEMS                 => [
                // edited in the tab "Questions" of the edit dialog (Tine.Forms.FormEditPanel)
                self::UI_CONFIG                 => [self::DISABLED => true],
                self::LABEL                     => 'Items', // _('Items')
                self::TYPE                      => self::TYPE_RECORDS,
                self::CONFIG                    => [
                    self::APP_NAME                  => Forms_Config::APP_NAME,
                    self::MODEL_NAME                => Forms_Model_FormItem::MODEL_NAME_PART,
                    self::DEPENDENT_RECORDS         => true,
                    // read / written with the record - its owner checks the access
                    self::IGNORE_ACL                => true,
                    self::FILTER_OPTIONS            => [Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true],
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

    /**
     * whether the form takes responses now (open from / until)
     */
    public function isOpen(?Tinebase_DateTime $now = null): bool
    {
        $now ??= Tinebase_DateTime::now();
        $from = $this->{self::FLD_VALID_FROM};
        $until = $this->{self::FLD_VALID_UNTIL};
        if ($from && !$from instanceof Tinebase_DateTime) {
            $from = new Tinebase_DateTime($from);
        }
        if ($until && !$until instanceof Tinebase_DateTime) {
            $until = new Tinebase_DateTime($until);
        }
        return (!$from || $from <= $now) && (!$until || $until >= $now);
    }

    /**
     * Tinebase copy (Tinebase_Controller_Record_Abstract::copy()): the items and choices get their new ids here, so the
     * rules of the copied items point to the copied items / choices (rules to anything else are dropped)
     */
    public function prepareForCopy(): void
    {
        $items = $this->{self::FLD_ITEMS} instanceof Tinebase_Record_RecordSet
            ? $this->{self::FLD_ITEMS}->asArray()
            : [];
        $oldIds = [];
        foreach ($items as $item) {
            $choices = $item->{Forms_Model_FormItem::FLD_CHOICES} instanceof Tinebase_Record_RecordSet
                ? $item->{Forms_Model_FormItem::FLD_CHOICES}->asArray()
                : [];
            $oldIds[] = [$item, $item->getId(), array_map(fn($choice) => [$choice, $choice->getId()], $choices)];
        }

        parent::prepareForCopy();

        $idMap = [];
        foreach ($oldIds as [$item, $oldItemId, $choices]) {
            $item->setId($idMap[$oldItemId] = Tinebase_Record_Abstract::generateUID());
            foreach ($choices as [$choice, $oldChoiceId]) {
                $choice->setId($idMap[$oldChoiceId] = Tinebase_Record_Abstract::generateUID());
                $choice->{Forms_Model_Choice::FLD_BOOKED_PLACES} = 0;
            }
        }
        foreach ($items as $item) {
            $rules = $item->{Forms_Model_FormItem::FLD_RULES};
            if (!$rules instanceof Tinebase_Record_RecordSet) {
                continue;
            }
            foreach ($rules->asArray() as $rule) {
                $itemId = $rule->{Forms_Model_Rule::FLD_ITEM_ID};
                $choiceId = $rule->{Forms_Model_Rule::FLD_CHOICE_ID};
                if (!isset($idMap[$itemId]) || ($choiceId && !isset($idMap[$choiceId]))) {
                    $rules->removeRecord($rule);
                    continue;
                }
                $rule->{Forms_Model_Rule::FLD_ITEM_ID} = $idMap[$itemId];
                if ($choiceId) {
                    $rule->{Forms_Model_Rule::FLD_CHOICE_ID} = $idMap[$choiceId];
                }
            }
        }
    }
}
