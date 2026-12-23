<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Setup
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * builds the items of a form and the answers to it by keys instead of ids - for the demo data of Forms and of the apps
 * that own forms (e.g. the events of EventManager)
 *
 * _startForm(), then _item() per item (with _choices() and _rule()), _getItems() for the items of the form, and
 * _answers() for the answers of a response to it - until the next _startForm()
 *
 * for classes extending Tinebase_Setup_DemoData_Abstract (the language of the demo data: static::$_de)
 *
 * @package     Forms
 * @subpackage  Setup
 */
trait Forms_Setup_DemoData_FormBuilderTrait
{
    /**
     * key => id of the items and choices of the form built last
     *
     * @var array<string, string>
     */
    protected array $_ids = [];

    /**
     * key => type of the items of the form built last
     *
     * @var array<string, string>
     */
    protected array $_types = [];

    /**
     * the items of the form built last
     *
     * @var array<int, array<string, mixed>>
     */
    protected array $_items = [];

    protected int $_sorting = 0;

    protected function _startForm(): void
    {
        $this->_ids = [];
        $this->_types = [];
        $this->_sorting = 0;
        $this->_items = [];
    }

    /**
     * adds an item to the form built (see _startForm())
     *
     * @param array<int, array<string, string>> $label
     * @param array<string, mixed> $data
     */
    protected function _item(string $key, string $type, array $label, array $data = []): void
    {
        $this->_ids[$key] = Tinebase_Record_Abstract::generateUID();
        $this->_types[$key] = $type;
        $this->_items[] = array_merge([
            'id'                                => $this->_ids[$key],
            Forms_Model_FormItem::FLD_SORTING   => ++$this->_sorting,
            Forms_Model_FormItem::FLD_TYPE      => $type,
            Forms_Model_FormItem::FLD_LABEL     => $label,
        ], $data);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function _getItems(): array
    {
        return $this->_items;
    }

    /**
     * the choices of an item: key => label, or key => [label, total places, price]
     *
     * @param array<string, array> $choices
     * @return array<int, array<string, mixed>>
     */
    protected function _choices(array $choices): array
    {
        $result = [];
        $sorting = 0;
        foreach ($choices as $key => $choice) {
            [$label, $places, $price] = isset($choice[0]['language']) ? [$choice, null, null] : $choice;
            $this->_ids[$key] = Tinebase_Record_Abstract::generateUID();
            $result[] = [
                'id'                                => $this->_ids[$key],
                Forms_Model_Choice::FLD_SORTING     => ++$sorting,
                Forms_Model_Choice::FLD_LABEL       => $label,
                Forms_Model_Choice::FLD_TOTAL_PLACES => $places,
                Forms_Model_Choice::FLD_PRICE       => $price,
            ];
        }
        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    protected function _rule(string $itemKey, string $operator, ?string $choiceKey = null): array
    {
        return [
            Forms_Model_Rule::FLD_ITEM_ID   => $this->_ids[$itemKey],
            Forms_Model_Rule::FLD_CHOICE_ID => null === $choiceKey ? null : $this->_ids[$choiceKey],
            Forms_Model_Rule::FLD_OPERATOR  => $operator,
        ];
    }

    /**
     * the answers of a response to the form built last
     *
     * @param array<string, mixed> $values item key => value (choices: their keys, files: the temp file id)
     * @return array<int, array<string, mixed>>
     */
    protected function _answers(array $values): array
    {
        $answers = [];
        foreach ($values as $key => $value) {
            $type = $this->_types[$key];
            $field = Forms_ItemType_Abstract::getInstance($type)->getValueField();
            if (in_array($type, Forms_Model_FormItem::CHOICE_TYPES, true)) {
                $value = array_map(fn(string $choiceKey) => $this->_ids[$choiceKey], $value);
            }
            $answers[] = [Forms_Model_Answer::FLD_ITEM_ID => $this->_ids[$key], $field => $value];
        }
        return $answers;
    }

    /**
     * a temp file (file to acknowledge of a form, uploaded file of a response), returns its id
     */
    protected function _createTempFile(string $name, string $content): string
    {
        $path = Tinebase_TempFile::getTempPath();
        file_put_contents($path, $content);
        return Tinebase_TempFile::getInstance()->createTempFile($path, $name)->getId();
    }

    /**
     * the text in the language of the demo data
     */
    protected function _t(string $de, string $en): string
    {
        return static::$_de ? $de : $en;
    }

    /**
     * a text of a form in all languages of the demo data
     *
     * @return array<int, array<string, string>>
     */
    protected function _l(string $de, string $en): array
    {
        return [
            ['language' => 'de', 'text' => $de],
            ['language' => 'en', 'text' => $en],
        ];
    }
}
