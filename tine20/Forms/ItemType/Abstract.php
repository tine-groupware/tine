<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  ItemType
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * a type of form items: which value of an answer it uses, its config, validation and text representation
 *
 * the type id (Forms_Model_FormItem::TYPE_*) is stored in the db, the class name never.
 *
 * @package     Forms
 * @subpackage  ItemType
 */
abstract class Forms_ItemType_Abstract
{
    /**
     * type id => class
     */
    public const TYPES = [
        Forms_Model_FormItem::TYPE_SECTION       => Forms_ItemType_Section::class,
        Forms_Model_FormItem::TYPE_TEXT          => Forms_ItemType_Text::class,
        Forms_Model_FormItem::TYPE_SHORT_TEXT    => Forms_ItemType_ShortText::class,
        Forms_Model_FormItem::TYPE_LONG_TEXT     => Forms_ItemType_LongText::class,
        Forms_Model_FormItem::TYPE_NUMBER        => Forms_ItemType_Number::class,
        Forms_Model_FormItem::TYPE_DATE          => Forms_ItemType_Date::class,
        Forms_Model_FormItem::TYPE_SINGLE_CHOICE => Forms_ItemType_SingleChoice::class,
        Forms_Model_FormItem::TYPE_MULTI_CHOICE  => Forms_ItemType_MultiChoice::class,
        Forms_Model_FormItem::TYPE_DROPDOWN      => Forms_ItemType_Dropdown::class,
        Forms_Model_FormItem::TYPE_CONSENT       => Forms_ItemType_Consent::class,
        Forms_Model_FormItem::TYPE_FILE_ACK      => Forms_ItemType_FileAck::class,
        Forms_Model_FormItem::TYPE_FILE_UPLOAD   => Forms_ItemType_FileUpload::class,
    ];

    /**
     * @var array<string, Forms_ItemType_Abstract>
     */
    protected static array $_instances = [];

    public static function getInstance(string $type): Forms_ItemType_Abstract
    {
        if (!isset(self::TYPES[$type])) {
            throw new Tinebase_Exception_InvalidArgument('Unknown form item type: ' . $type);
        }
        return self::$_instances[$type] ??= new (self::TYPES[$type])();
    }

    /**
     * @return array<string, Forms_ItemType_Abstract>
     */
    public static function getAll(): array
    {
        return array_map(fn($type) => self::getInstance($type), array_combine(
            array_keys(self::TYPES),
            array_keys(self::TYPES)
        ));
    }

    /**
     * the field of Forms_Model_Answer that holds the value, null: the item has no answer (section, text)
     */
    abstract public function getValueField(): ?string;

    public function expectsAnswer(): bool
    {
        return null !== $this->getValueField();
    }

    public function hasChoices(): bool
    {
        return false;
    }

    /**
     * the keys of the config of an item with their defaults
     *
     * @return array<string, array{type: string, default: mixed}>
     */
    public function getConfigDefinition(): array
    {
        return [];
    }

    public function getConfigValue(Forms_Model_FormItem $item, string $key): mixed
    {
        $config = $item->{Forms_Model_FormItem::FLD_CONFIG};
        if (is_array($config) && array_key_exists($key, $config) && null !== $config[$key] && '' !== $config[$key]) {
            return $config[$key];
        }
        return $this->getConfigDefinition()[$key]['default'] ?? null;
    }

    /**
     * @param Forms_Model_FormItem|null $item the question - answers may depend on its settings (consent: yes / no)
     */
    public function isEmpty(Forms_Model_Answer $answer, ?Forms_Model_FormItem $item = null): bool
    {
        $value = $answer->{$this->getValueField()};
        return null === $value || '' === $value || (is_string($value) && '' === trim($value));
    }

    /**
     * whether the (not empty) answer fulfills a required question - a consent only with yes
     */
    public function isRequiredFulfilled(Forms_Model_Answer $answer, ?Forms_Model_FormItem $item = null): bool
    {
        return !$this->isEmpty($answer, $item);
    }

    /**
     * the value for rules with equals / greater_or_equal / ...
     *
     * @param Forms_Model_FormItem|null $item the question - answers may depend on its settings (consent: yes / no)
     */
    public function getComparableValue(Forms_Model_Answer $answer, ?Forms_Model_FormItem $item = null): mixed
    {
        return $answer->{$this->getValueField()};
    }

    /**
     * checks the value of a (not empty) answer
     *
     * @return string|null error message (translated), null: valid
     */
    public function validate(Forms_Model_FormItem $item, Forms_Model_Answer $answer): ?string
    {
        return null;
    }

    /**
     * the answer as text in the given language (for the copy in the answer, export, notifications, ...)
     */
    public function toText(Forms_Model_FormItem $item, Forms_Model_Answer $answer, string $language): string
    {
        return $this->isEmpty($answer, $item) ? '' : (string)$answer->{$this->getValueField()};
    }

    /**
     * for the client (registry)
     */
    public function toArray(): array
    {
        return [
            'expectsAnswer'     => $this->expectsAnswer(),
            'hasChoices'        => $this->hasChoices(),
            'valueField'        => $this->getValueField(),
            'config'            => $this->getConfigDefinition(),
        ];
    }

    protected function _translate(string $msg, ?string $language = null): string
    {
        $locale = $language ? new Zend_Locale($language) : null;
        return Tinebase_Translation::getTranslation(Forms_Config::APP_NAME, $locale)->_($msg);
    }
}
