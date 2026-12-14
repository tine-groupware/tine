<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Controller
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * the evaluation of the answers of a form: per question how often each option was chosen, the numbers (minimum,
 * maximum, average, median, sum), the dates (earliest, latest) and the texts with their count - for the tab
 * "Evaluation" of the edit dialog (Forms_Frontend_Json::getFormEvaluation()) and the exports (Forms_Export_*)
 *
 * No access checks: the caller checks the grant of the form (or of its owner) first.
 *
 * @package     Forms
 * @subpackage  Controller
 */
class Forms_Controller_Evaluation
{
    /** @use Tinebase_Controller_SingletonTrait<Forms_Controller_Evaluation> */
    use Tinebase_Controller_SingletonTrait;

    // how the answers of an item are evaluated
    public const KIND_SECTION = 'section';
    public const KIND_CHOICES = 'choices';
    public const KIND_YES_NO = 'yes_no';
    public const KIND_NUMBER = 'number';
    public const KIND_DATE = 'date';
    public const KIND_TEXTS = 'texts';
    public const KIND_FILES = 'files';

    /**
     * item type => kind of the evaluation, items of other types (texts without answer) are not evaluated
     */
    public const KINDS = [
        Forms_Model_FormItem::TYPE_SECTION       => self::KIND_SECTION,
        Forms_Model_FormItem::TYPE_SHORT_TEXT    => self::KIND_TEXTS,
        Forms_Model_FormItem::TYPE_LONG_TEXT     => self::KIND_TEXTS,
        Forms_Model_FormItem::TYPE_NUMBER        => self::KIND_NUMBER,
        Forms_Model_FormItem::TYPE_DATE          => self::KIND_DATE,
        Forms_Model_FormItem::TYPE_SINGLE_CHOICE => self::KIND_CHOICES,
        Forms_Model_FormItem::TYPE_MULTI_CHOICE  => self::KIND_CHOICES,
        Forms_Model_FormItem::TYPE_DROPDOWN      => self::KIND_CHOICES,
        Forms_Model_FormItem::TYPE_CONSENT       => self::KIND_YES_NO,
        Forms_Model_FormItem::TYPE_FILE_ACK      => self::KIND_YES_NO,
        Forms_Model_FormItem::TYPE_FILE_UPLOAD   => self::KIND_FILES,
    ];

    /**
     * responses per query of their answers
     */
    protected const ANSWERS_CHUNK_SIZE = 500;

    /**
     * the responses of the form, oldest first, with their answers
     *
     * @return Tinebase_Record_RecordSet<Forms_Model_FormResponse>
     */
    public function getResponses(Forms_Model_Form $form): Tinebase_Record_RecordSet
    {
        $restoreAcl = Forms_Controller::setAclChecks(false);
        try {
            $responses = Forms_Controller_FormResponse::getInstance()->search(
                Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_FormResponse::class, [
                    ['field' => Forms_Model_FormResponse::FLD_FORM_ID, 'operator' => 'equals',
                        'value' => $form->getId()],
                ], _options: [Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true]),
                new Tinebase_Model_Pagination(['sort' => ['creation_time', 'id'], 'dir' => 'ASC'])
            );

            // the answers of many responses at once (search() doesn't load the dependent records)
            $answersByResponse = [];
            foreach (array_chunk($responses->getArrayOfIds(), self::ANSWERS_CHUNK_SIZE) as $responseIds) {
                $answers = Forms_Controller_Answer::getInstance()->search(
                    Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_Answer::class, [
                        ['field' => Forms_Model_Answer::FLD_RESPONSE_ID, 'operator' => 'in', 'value' => $responseIds],
                    ], _options: [Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true])
                );
                foreach ($answers as $answer) {
                    $answersByResponse[$answer->getIdFromProperty(Forms_Model_Answer::FLD_RESPONSE_ID)][] = $answer;
                }
            }
        } finally {
            $restoreAcl();
        }

        foreach ($responses as $response) {
            $response->{Forms_Model_FormResponse::FLD_ANSWERS} = new Tinebase_Record_RecordSet(
                Forms_Model_Answer::class,
                $answersByResponse[$response->getId()] ?? []
            );
        }
        return $responses;
    }

    /**
     * the evaluation of the answers of the responses to the current questions of the form, in the order of the form
     *
     * rows of an item: counts (label, count, percent of the answers of the item - of all responses for yes / no) or
     * values (label, value, text: the value as text in the language)
     *
     * @param string|null $language of the texts of the form, default: the default language
     * @param Tinebase_Record_RecordSet|null $responses of getResponses(), if the caller has them
     * @return array{responses: int, language: string, items: array<int, array{item_id: string, type: string,
     *  kind: string, indentation: int, label: string, answered: int, rows: array<int, array>}>}
     */
    public function evaluate(
        Forms_Model_Form $form,
        ?string $language = null,
        ?Tinebase_Record_RecordSet $responses = null
    ): array {
        $form = Forms_Controller_Form::getInstance()->getCachedExpandedForm($form->getId());
        $language = Forms_Controller::getAvailableLanguage($language);
        $responses ??= $this->getResponses($form);
        $responseCount = $responses->count();

        $answersByItem = [];
        foreach ($responses as $response) {
            foreach ($response->{Forms_Model_FormResponse::FLD_ANSWERS} ?? [] as $answer) {
                $answersByItem[$answer->getIdFromProperty(Forms_Model_Answer::FLD_ITEM_ID)][] = $answer;
            }
        }

        $items = [];
        foreach ($this->_getSortedItems($form) as $item) {
            $kind = self::KINDS[(string)$item->{Forms_Model_FormItem::FLD_TYPE}] ?? null;
            if (null === $kind) {
                continue;
            }
            $result = [
                'item_id'       => $item->getId(),
                'type'          => (string)$item->{Forms_Model_FormItem::FLD_TYPE},
                'kind'          => $kind,
                'indentation'   => (int)$item->{Forms_Model_FormItem::FLD_INDENTATION},
                'label'         => Forms_Controller::getLocalizedText(
                    $item->{Forms_Model_FormItem::FLD_LABEL},
                    $language
                ),
                'answered'      => 0,
                'rows'          => [],
            ];
            if (self::KIND_SECTION !== $kind) {
                $type = $item->getItemType();
                $answers = array_values(array_filter(
                    $answersByItem[$item->getId()] ?? [],
                    fn(Forms_Model_Answer $answer) => !$type->isEmpty($answer, $item)
                ));
                $result['answered'] = count($answers);
                $result['rows'] = match ($kind) {
                    self::KIND_CHOICES  => $this->_evaluateChoices($item, $answers, $language),
                    self::KIND_YES_NO   => $this->_evaluateYesNo($item, $answers, $responseCount, $language),
                    self::KIND_NUMBER   => $this->_evaluateNumbers($item, $answers, $language),
                    self::KIND_DATE     => $this->_evaluateDates($item, $answers, $language),
                    self::KIND_TEXTS    => $this->_evaluateTexts($answers),
                    default             => [],
                };
            }
            $items[] = $result;
        }

        return [
            'responses' => $responseCount,
            'language'  => $language,
            'items'     => $items,
        ];
    }

    /**
     * one row per option of the item in its order (also the options nobody chose), the answers with an option that
     * was deleted since in one row at the end
     *
     * @param Forms_Model_Answer[] $answers
     */
    protected function _evaluateChoices(Forms_Model_FormItem $item, array $answers, string $language): array
    {
        $choices = $item->{Forms_Model_FormItem::FLD_CHOICES};
        $choices = $choices instanceof Tinebase_Record_RecordSet ? $choices->asArray() : [];
        usort($choices, fn($a, $b) => (int)$a->{Forms_Model_Choice::FLD_SORTING}
            <=> (int)$b->{Forms_Model_Choice::FLD_SORTING});

        $counts = [];
        foreach ($choices as $choice) {
            $counts[$choice->getId()] = 0;
        }
        $withDeletedChoice = 0;
        foreach ($answers as $answer) {
            $deleted = false;
            foreach (Forms_ItemType_SingleChoice::getChosenIds($answer) as $choiceId) {
                if (array_key_exists($choiceId, $counts)) {
                    ++$counts[$choiceId];
                } else {
                    $deleted = true;
                }
            }
            if ($deleted) {
                ++$withDeletedChoice;
            }
        }

        $rows = [];
        foreach ($choices as $choice) {
            $rows[] = $this->_countRow(
                Forms_Controller::getLocalizedText($choice->{Forms_Model_Choice::FLD_LABEL}, $language),
                $counts[$choice->getId()],
                count($answers)
            );
        }
        if ($withDeletedChoice > 0) {
            $rows[] = $this->_countRow(
                $this->_getTranslation($language)->_('Deleted option'),
                $withDeletedChoice,
                count($answers)
            );
        }
        return $rows;
    }

    /**
     * a consent with yes / no: the answers yes and no (of the answers of the question); a single checkbox (and a file
     * to acknowledge): ticked / not ticked of all responses (not ticked = no answer)
     *
     * @param Forms_Model_Answer[] $answers
     */
    protected function _evaluateYesNo(
        Forms_Model_FormItem $item,
        array $answers,
        int $responseCount,
        string $language
    ): array {
        // generic words, translated by Tinebase (like Forms_ItemType_Consent::toText())
        $translation = Tinebase_Translation::getTranslation(Tinebase_Config::APP_NAME, new Zend_Locale($language));
        $type = $item->getItemType();
        if ($type instanceof Forms_ItemType_Consent && $type->isYesNo($item)) {
            $yes = count(array_filter($answers, fn($answer) => true === $type->getComparableValue($answer, $item)));
            return [
                $this->_countRow($translation->_('Yes'), $yes, count($answers)),
                $this->_countRow($translation->_('No'), count($answers) - $yes, count($answers)),
            ];
        }
        $ticked = count($answers);
        return [
            $this->_countRow($translation->_('Yes'), $ticked, $responseCount),
            $this->_countRow($translation->_('No'), max(0, $responseCount - $ticked), $responseCount),
        ];
    }

    /**
     * @param Forms_Model_Answer[] $answers
     */
    protected function _evaluateNumbers(Forms_Model_FormItem $item, array $answers, string $language): array
    {
        $type = $item->getItemType();
        $values = [];
        foreach ($answers as $answer) {
            $value = $type->getComparableValue($answer, $item);
            if (null !== $value) {
                $values[] = (float)$value;
            }
        }
        $count = count($values);
        if (0 === $count) {
            return [];
        }
        sort($values);
        $sum = array_sum($values);
        $median = $count % 2
            ? $values[intdiv($count, 2)]
            : ($values[$count / 2 - 1] + $values[$count / 2]) / 2;

        return [
            $this->_numberRow($this->_getTranslation($language)->_('Minimum'), $values[0], $language),
            $this->_numberRow($this->_getTranslation($language)->_('Maximum'), $values[$count - 1], $language),
            $this->_numberRow($this->_getTranslation($language)->_('Average'), $sum / $count, $language),
            $this->_numberRow($this->_getTranslation($language)->_('Median'), $median, $language),
            $this->_numberRow($this->_getTranslation($language)->_('Sum'), $sum, $language),
        ];
    }

    /**
     * the earliest and the latest date (the values are ISO strings: sorted as strings)
     *
     * @param Forms_Model_Answer[] $answers
     */
    protected function _evaluateDates(Forms_Model_FormItem $item, array $answers, string $language): array
    {
        $type = $item->getItemType();
        $byValue = [];
        foreach ($answers as $answer) {
            $value = $type->getComparableValue($answer, $item);
            if (null !== $value) {
                $byValue[(string)$value] ??= $answer;
            }
        }
        if (0 === count($byValue)) {
            return [];
        }
        ksort($byValue, SORT_STRING);
        $earliest = array_key_first($byValue);
        $latest = array_key_last($byValue);

        $translation = $this->_getTranslation($language);
        return [
            $this->_valueRow(
                $translation->_('Earliest'),
                $earliest,
                $type->toText($item, $byValue[$earliest], $language)
            ),
            $this->_valueRow(
                $translation->_('Latest'),
                $latest,
                $type->toText($item, $byValue[$latest], $language)
            ),
        ];
    }

    /**
     * the texts with their count, the most frequent first - the same text in other case / with other spaces around
     * counts as the same
     *
     * @param Forms_Model_Answer[] $answers
     */
    protected function _evaluateTexts(array $answers): array
    {
        $groups = [];
        foreach ($answers as $answer) {
            $text = trim((string)$answer->{Forms_Model_Answer::FLD_VALUE_TEXT});
            $key = mb_strtolower($text);
            $groups[$key] ??= ['label' => $text, 'count' => 0];
            ++$groups[$key]['count'];
        }
        $groups = array_values($groups);
        usort($groups, fn($a, $b) => [$b['count'], $a['label']] <=> [$a['count'], $b['label']]);

        return array_map(fn($group) => $this->_countRow($group['label'], $group['count'], count($answers)), $groups);
    }

    protected function _countRow(string $label, int $count, int $total): array
    {
        return [
            'label'     => $label,
            'count'     => $count,
            'percent'   => $total > 0 ? round($count * 100 / $total, 1) : 0.0,
        ];
    }

    protected function _numberRow(string $label, float $value, string $language): array
    {
        $value = round($value, 2);
        $formatter = new NumberFormatter($language, NumberFormatter::DECIMAL);
        $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, 2);
        return $this->_valueRow(
            $label,
            floor($value) === $value ? (int)$value : $value,
            (string)$formatter->format($value)
        );
    }

    protected function _valueRow(string $label, int|float|string $value, string $text): array
    {
        return [
            'label' => $label,
            'value' => $value,
            'text'  => $text,
        ];
    }

    /**
     * @return Forms_Model_FormItem[]
     */
    protected function _getSortedItems(Forms_Model_Form $form): array
    {
        $items = $form->{Forms_Model_Form::FLD_ITEMS} instanceof Tinebase_Record_RecordSet
            ? $form->{Forms_Model_Form::FLD_ITEMS}->asArray()
            : [];
        usort($items, fn($a, $b) => (int)$a->{Forms_Model_FormItem::FLD_SORTING}
            <=> (int)$b->{Forms_Model_FormItem::FLD_SORTING});
        return $items;
    }

    /**
     * the translation of Forms - langHelper (xgettext) extracts the texts of the calls of its method _()
     *
     * @return Zend_Translate_Adapter as Tinebase_Translation::getTranslation() (a Zend_Translate, which forwards the
     *  calls to its adapter)
     */
    protected function _getTranslation(string $language)
    {
        return Tinebase_Translation::getTranslation(Forms_Config::APP_NAME, new Zend_Locale($language));
    }
}
