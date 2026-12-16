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
     * the evaluation shown in the client (json api): the most frequent texts of a text question, the others are one
     * row "other answers" - a question like "Name" would send every answer otherwise
     */
    public const TEXT_LIMIT = 20;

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
     * responses per chunk of walkResponses(): the answers of a chunk are read with one query and dropped after it -
     * about 10 MB for 100 responses with 50 questions (~2 KB per answer record)
     */
    protected int $_chunkSize = 100;

    /**
     * walks the responses of the form the user may read (the read grant of the form, see Forms_Controller_AclTrait),
     * oldest first, chunk by chunk, each response with its answers - only the answers of one chunk are in memory at a
     * time
     *
     * @param callable(Tinebase_Record_RecordSet<Forms_Model_FormResponse>): void $callback gets each chunk
     * @return int the number of responses
     */
    public function walkResponses(Forms_Model_Form $form, callable $callback): int
    {
        $responseController = Forms_Controller_FormResponse::getInstance();
        $pagination = new Tinebase_Model_Pagination(['sort' => ['creation_time', 'id'], 'dir' => 'ASC']);
        // the acl check of the responses: only the ids the user may read - the chunks below load just these ids
        $responseIds = $responseController->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_FormResponse::class, [
                ['field' => Forms_Model_FormResponse::FLD_FORM_ID, 'operator' => 'equals', 'value' => $form->getId()],
            ]),
            $pagination,
            false,
            true
        );

        $count = 0;
        foreach (array_chunk($responseIds, $this->_chunkSize) as $chunkIds) {
            $responses = $this->_searchWithoutAcl($responseController, [
                ['field' => 'id', 'operator' => 'in', 'value' => $chunkIds],
            ], $pagination);
            // search() doesn't load the dependent records: the answers of the chunk with one query
            $answers = $this->_searchWithoutAcl(Forms_Controller_Answer::getInstance(), [
                ['field' => Forms_Model_Answer::FLD_RESPONSE_ID, 'operator' => 'in', 'value' => $chunkIds],
            ]);
            $answersByResponse = [];
            foreach ($answers as $answer) {
                $answersByResponse[$answer->getIdFromProperty(Forms_Model_Answer::FLD_RESPONSE_ID)][] = $answer;
            }
            foreach ($responses as $response) {
                $response->{Forms_Model_FormResponse::FLD_ANSWERS} = new Tinebase_Record_RecordSet(
                    Forms_Model_Answer::class,
                    $answersByResponse[$response->getId()] ?? []
                );
            }
            unset($answers, $answersByResponse);

            $count += $responses->count();
            $callback($responses);
        }
        return $count;
    }

    /**
     * @return Tinebase_Record_RecordSet|string[] the ids for $onlyIds
     */
    protected function _searchWithoutAcl(
        Tinebase_Controller_Record_Abstract $controller,
        array $filter,
        ?Tinebase_Model_Pagination $pagination = null,
        bool $onlyIds = false
    ): Tinebase_Record_RecordSet|array {
        $restoreAcl = Forms_Controller::setAclChecks(false);
        try {
            return $controller->search(
                Tinebase_Model_Filter_FilterGroup::getFilterForModel(
                    $controller->getModel(),
                    $filter,
                    _options: [Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true]
                ),
                $pagination,
                false,
                $onlyIds
            );
        } finally {
            $restoreAcl();
        }
    }

    /**
     * the evaluation of the answers of the responses to the current questions of the form, in the order of the form
     *
     * The responses are walked chunk by chunk (walkResponses()): per question only what its rows need is kept (the
     * counts, the numbers, the earliest and the latest date, the texts with their count), not the answers.
     *
     * rows of an item: counts (label, count, percent of the answers of the item - of the responses that showed it for
     * a single checkbox) or values (label, value, text: the value as text in the requested language)
     *
     * shown (single checkboxes only): the number of responses that showed it - the base of the percent of its rows
     *
     * @param string|null $language the requested language (e.g. of the user or the export): the generic words (yes /
     *  no, minimum, ...) and the formats of numbers and dates in it, the texts of the form in it if the form has it,
     *  else in the default language (the result's 'language')
     * @param (callable(Tinebase_Record_RecordSet<Forms_Model_FormResponse>): void)|null $onResponses gets each chunk
     *  of the responses with their answers too, e.g. for the rows of an export in the same pass
     * @param int|null $textLimit the texts of a text question: the most frequent ones, the others counted in one row
     *  "other answers" (marked with 'other' => true) - null: all texts (e.g. the exports)
     * @return array{responses: int, language: string, items: array<int, array{item_id: string, type: string,
     *  kind: string, indentation: int, label: string, answered: int, rows: array<int, array>, shown?: int}>}
     */
    public function evaluate(
        Forms_Model_Form $form,
        ?string $language = null,
        ?callable $onResponses = null,
        ?int $textLimit = null
    ): array {
        $form = Forms_Controller_Form::getInstance()->getCachedExpandedForm($form->getId());
        // one language for the generic words (yes / no, minimum, deleted option, ...) and the formats of numbers and
        // dates: the requested one - the texts of the form in the language it has (else its default language)
        $wordLanguage = $this->_getWordLanguage($language);
        $language = Forms_Controller::getAvailableLanguage($language);

        $evaluated = [];
        $checkboxIds = [];
        foreach ($this->_getSortedItems($form) as $item) {
            $kind = self::KINDS[(string)$item->{Forms_Model_FormItem::FLD_TYPE}] ?? null;
            if (null !== $kind) {
                $evaluated[$item->getId()] = $this->_startItem($item, $kind);
                if (self::KIND_YES_NO === $kind && !$evaluated[$item->getId()]['yesNo']) {
                    $checkboxIds[] = $item->getId();
                }
            }
        }

        $items = $form->{Forms_Model_Form::FLD_ITEMS};
        $responseController = Forms_Controller_FormResponse::getInstance();
        $responseCount = $this->walkResponses(
            $form,
            function (Tinebase_Record_RecordSet $responses) use (
                &$evaluated,
                $onResponses,
                $checkboxIds,
                $items,
                $responseController
            ): void {
                foreach ($responses as $response) {
                    foreach ($response->{Forms_Model_FormResponse::FLD_ANSWERS} as $answer) {
                        $itemId = $answer->getIdFromProperty(Forms_Model_Answer::FLD_ITEM_ID);
                        if (isset($evaluated[$itemId]) && self::KIND_SECTION !== $evaluated[$itemId]['kind']) {
                            $this->_addAnswer($evaluated[$itemId], $answer);
                        }
                    }
                    // single checkboxes: "No" only of the responses that showed it (not ticked sends no answer)
                    if ($checkboxIds) {
                        foreach ($responseController->getShownItemIds($items, $response, $checkboxIds) as $itemId) {
                            ++$evaluated[$itemId]['shown'];
                        }
                    }
                }
                if (null !== $onResponses) {
                    $onResponses($responses);
                }
            }
        );

        $items = [];
        foreach ($evaluated as $state) {
            $item = $state['item'];
            $evaluatedItem = [
                'item_id'       => $item->getId(),
                'type'          => (string)$item->{Forms_Model_FormItem::FLD_TYPE},
                'kind'          => $state['kind'],
                'indentation'   => (int)$item->{Forms_Model_FormItem::FLD_INDENTATION},
                'label'         => Forms_Controller::getLocalizedText(
                    $item->{Forms_Model_FormItem::FLD_LABEL},
                    $language
                ),
                'answered'      => $state['answered'],
                'rows'          => match ($state['kind']) {
                    self::KIND_CHOICES  => $this->_evaluateChoices($state, $language, $wordLanguage),
                    self::KIND_YES_NO   => $this->_evaluateYesNo($state, $wordLanguage),
                    self::KIND_NUMBER   => $this->_evaluateNumbers($state, $wordLanguage),
                    self::KIND_DATE     => $this->_evaluateDates($state, $wordLanguage),
                    // "other answers" is a generic word
                    self::KIND_TEXTS    => $this->_evaluateTexts($state, $textLimit, $wordLanguage),
                    default             => [],
                },
            ];
            if (isset($state['shown'])) {
                $evaluatedItem['shown'] = $this->_getShown($state);
            }
            $items[] = $evaluatedItem;
        }

        return [
            'responses' => $responseCount,
            'language'  => $language,
            'items'     => $items,
        ];
    }

    /**
     * the evaluation as rows of a table, e.g. for the exports of Forms and of the owners of forms
     *
     * @param array $evaluation of evaluate()
     * @param Zend_Translate_Adapter $translate of Forms, in the language of the export
     * @return array<int, array<int, string|int|float>> the header first (question, answer, count, percent, value),
     *  the number of responses, then per question the number of its answers (a single checkbox also the number of
     *  responses that showed it) and the rows of its evaluation - an empty row before each question and each section
     *  (a section stays with its first question), easier to read
     */
    public function getRows(array $evaluation, $translate): array
    {
        $responseCount = $evaluation['responses'];
        $emptyRow = ['', '', '', '', ''];
        $afterSection = false;

        $rows = [[
            // the msgids have a plural (names of the models)
            $translate->plural('Question', 'Questions', 1),
            $translate->plural('Answer', 'Answers', 1),
            $translate->_('Count'),
            $translate->_('Percent'),
            $translate->_('Value'),
        ], [
            $translate->_('Responses'), '', $responseCount, '', '',
        ]];
        foreach ($evaluation['items'] as $item) {
            $isSection = self::KIND_SECTION === $item['kind'];
            if ($isSection || !$afterSection) {
                $rows[] = $emptyRow;
            }
            $afterSection = $isSection;
            if ($isSection) {
                $rows[] = [$item['label'], '', '', '', ''];
                continue;
            }
            $rows[] = [
                $item['label'],
                $translate->_('Answered'),
                $item['answered'],
                $responseCount > 0 ? round($item['answered'] * 100 / $responseCount, 1) : 0.0,
                '',
            ];
            if (isset($item['shown'])) {
                // a single checkbox: the responses that showed it - the base of the percent of its rows
                $rows[] = [
                    $item['label'],
                    $translate->_('Shown'),
                    $item['shown'],
                    $responseCount > 0 ? round($item['shown'] * 100 / $responseCount, 1) : 0.0,
                    '',
                ];
            }
            foreach ($item['rows'] as $row) {
                $rows[] = array_key_exists('count', $row)
                    ? [$item['label'], $row['label'], $row['count'], $row['percent'], '']
                    // numbers as numbers, dates as text in the language
                    : [$item['label'], $row['label'], '', '', is_string($row['value']) ? $row['text'] : $row['value']];
            }
        }
        return $rows;
    }

    /**
     * what the evaluation of an item collects from its answers (_addAnswer()) - not the answers themselves
     *
     * @return array{item: Forms_Model_FormItem, type: ?Forms_ItemType_Abstract, kind: string, answered: int,
     *  choices?: Forms_Model_Choice[], counts?: array<string, int>, withDeletedChoice?: int, yesNo?: bool, yes?: int,
     *  shown?: int,
     *  values?: float[], earliest?: ?array{0: string, 1: Forms_Model_Answer},
     *  latest?: ?array{0: string, 1: Forms_Model_Answer}, groups?: array<string, array{label: string, count: int}>}
     */
    protected function _startItem(Forms_Model_FormItem $item, string $kind): array
    {
        $state = [
            'item'      => $item,
            'type'      => self::KIND_SECTION === $kind ? null : $item->getItemType(),
            'kind'      => $kind,
            'answered'  => 0,
        ];
        switch ($kind) {
            case self::KIND_CHOICES:
                // the options in their order, also the ones nobody chose
                $choices = $item->{Forms_Model_FormItem::FLD_CHOICES};
                $choices = $choices instanceof Tinebase_Record_RecordSet ? $choices->asArray() : [];
                usort($choices, fn($a, $b) => (int)$a->{Forms_Model_Choice::FLD_SORTING}
                    <=> (int)$b->{Forms_Model_Choice::FLD_SORTING});
                $state['choices'] = $choices;
                $state['counts'] = array_fill_keys(array_map(fn($choice) => $choice->getId(), $choices), 0);
                $state['withDeletedChoice'] = 0;
                break;
            case self::KIND_YES_NO:
                $state['yesNo'] = $state['type'] instanceof Forms_ItemType_Consent && $state['type']->isYesNo($item);
                $state['yes'] = 0;
                if (!$state['yesNo']) {
                    // single checkbox: the responses that showed it
                    $state['shown'] = 0;
                }
                break;
            case self::KIND_NUMBER:
                $state['values'] = [];
                break;
            case self::KIND_DATE:
                $state['earliest'] = null;
                $state['latest'] = null;
                break;
            case self::KIND_TEXTS:
                $state['groups'] = [];
                break;
        }
        return $state;
    }

    /**
     * adds an answer to the evaluation of its item (_startItem()) - empty answers don't count
     */
    protected function _addAnswer(array &$state, Forms_Model_Answer $answer): void
    {
        $item = $state['item'];
        $type = $state['type'];
        if ($type->isEmpty($answer, $item)) {
            return;
        }
        ++$state['answered'];

        switch ($state['kind']) {
            case self::KIND_CHOICES:
                // an answer with an option that was deleted since counts once in the row "Deleted option"
                $deleted = false;
                foreach (Forms_ItemType_SingleChoice::getChosenIds($answer) as $choiceId) {
                    if (array_key_exists($choiceId, $state['counts'])) {
                        ++$state['counts'][$choiceId];
                    } else {
                        $deleted = true;
                    }
                }
                if ($deleted) {
                    ++$state['withDeletedChoice'];
                }
                break;
            case self::KIND_YES_NO:
                if ($state['yesNo'] && true === $type->getComparableValue($answer, $item)) {
                    ++$state['yes'];
                }
                break;
            case self::KIND_NUMBER:
                $value = $type->getComparableValue($answer, $item);
                if (null !== $value) {
                    $state['values'][] = (float)$value;
                }
                break;
            case self::KIND_DATE:
                // ISO strings: compared as strings, of the same date the first answer is kept (for its text)
                $value = $type->getComparableValue($answer, $item);
                if (null === $value) {
                    break;
                }
                $value = (string)$value;
                if (null === $state['earliest'] || strcmp($value, $state['earliest'][0]) < 0) {
                    $state['earliest'] = [$value, $answer];
                }
                if (null === $state['latest'] || strcmp($value, $state['latest'][0]) > 0) {
                    $state['latest'] = [$value, $answer];
                }
                break;
            case self::KIND_TEXTS:
                // the same text in other case / with other spaces around counts as the same, the first one is shown
                $text = trim((string)$answer->{Forms_Model_Answer::FLD_VALUE_TEXT});
                $key = mb_strtolower($text);
                $state['groups'][$key] ??= ['label' => $text, 'count' => 0];
                ++$state['groups'][$key]['count'];
                break;
        }
    }

    /**
     * one row per option of the item in its order (also the options nobody chose), the answers with an option that
     * was deleted since in one row at the end
     */
    protected function _evaluateChoices(array $state, string $language, string $wordLanguage): array
    {
        $rows = [];
        foreach ($state['choices'] as $choice) {
            $rows[] = $this->_countRow(
                Forms_Controller::getLocalizedText($choice->{Forms_Model_Choice::FLD_LABEL}, $language),
                $state['counts'][$choice->getId()],
                $state['answered']
            );
        }
        if ($state['withDeletedChoice'] > 0) {
            $rows[] = $this->_countRow(
                $this->_getTranslation($wordLanguage)->_('Deleted option'),
                $state['withDeletedChoice'],
                $state['answered']
            );
        }
        return $rows;
    }

    /**
     * a consent with yes / no: the answers yes and no (of the answers of the question); a single checkbox (and a file
     * to acknowledge): ticked / not ticked of the responses that showed it (not ticked = shown without an answer, see
     * Forms_Controller_FormResponse::getShownItemIds()) - responses in which a condition hid it or sent before it
     * existed don't count
     */
    protected function _evaluateYesNo(array $state, string $language): array
    {
        // generic words, translated by Tinebase (like Forms_ItemType_Consent::toText())
        $translation = Tinebase_Translation::getTranslation(Tinebase_Config::APP_NAME, new Zend_Locale($language));
        if ($state['yesNo']) {
            return [
                $this->_countRow($translation->_('Yes'), $state['yes'], $state['answered']),
                $this->_countRow($translation->_('No'), $state['answered'] - $state['yes'], $state['answered']),
            ];
        }
        $ticked = $state['answered'];
        $shown = $this->_getShown($state);
        return [
            $this->_countRow($translation->_('Yes'), $ticked, $shown),
            $this->_countRow($translation->_('No'), $shown - $ticked, $shown),
        ];
    }

    /**
     * a single checkbox: the responses that showed it - at least the ones that ticked it
     */
    protected function _getShown(array $state): int
    {
        return max($state['shown'], $state['answered']);
    }

    protected function _evaluateNumbers(array $state, string $language): array
    {
        $values = $state['values'];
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
     * the earliest and the latest date
     */
    protected function _evaluateDates(array $state, string $language): array
    {
        if (null === $state['earliest']) {
            return [];
        }
        [$earliest, $earliestAnswer] = $state['earliest'];
        [$latest, $latestAnswer] = $state['latest'];

        $translation = $this->_getTranslation($language);
        return [
            $this->_valueRow(
                $translation->_('Earliest'),
                $earliest,
                $state['type']->toText($state['item'], $earliestAnswer, $language)
            ),
            $this->_valueRow(
                $translation->_('Latest'),
                $latest,
                $state['type']->toText($state['item'], $latestAnswer, $language)
            ),
        ];
    }

    /**
     * the texts with their count, the most frequent first - with a limit only the first ones and a row "other answers"
     * with the count of the others
     */
    protected function _evaluateTexts(array $state, ?int $limit, string $language): array
    {
        $groups = array_values($state['groups']);
        usort($groups, fn($a, $b) => [$b['count'], $a['label']] <=> [$a['count'], $b['label']]);

        $rows = [];
        $otherCount = 0;
        foreach ($groups as $index => $group) {
            if (null !== $limit && $index >= $limit) {
                $otherCount += $group['count'];
                continue;
            }
            $rows[] = $this->_countRow($group['label'], $group['count'], $state['answered']);
        }
        if ($otherCount > 0) {
            $otherTexts = count($groups) - $limit;
            // ngettext('Other answers (%d text)', 'Other answers (%d texts)', n)
            $rows[] = $this->_countRow(
                sprintf(
                    $this->_getTranslation($language)
                        ->plural('Other answers (%d text)', 'Other answers (%d texts)', $otherTexts),
                    $otherTexts
                ),
                $otherCount,
                $state['answered']
            ) + ['other' => true];
        }
        return $rows;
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
     * the language of the generic words and formats: the requested one if tine knows it as locale, else the default
     * language of Forms
     */
    protected function _getWordLanguage(?string $language): string
    {
        if ($language && Zend_Locale::isLocale($language, true)) {
            return $language;
        }
        return Forms_Controller::getDefaultLanguage();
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
