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
 * controller for the responses to forms
 *
 * the records get the grants of their form (delegated acl, see Forms_Controller_AclTrait). The models expose no
 * generic json api.
 *
 * On create / update the answers are checked against the form (see validate()), the copies of question and answer
 * text are written and the places of the chosen choices are booked / released.
 *
 * @package     Forms
 * @subpackage  Controller
 */
class Forms_Controller_FormResponse extends Tinebase_Controller_Record_Abstract
{
    /** @use Tinebase_Controller_SingletonTrait<Forms_Controller_FormResponse> */
    use Tinebase_Controller_SingletonTrait;
    use Forms_Controller_AclTrait;

    protected bool $_doValidation = true;

    /**
     * migration of existing data (e.g. the options of EventManager): answers are taken as they are
     */
    protected bool $_migrationMode = false;

    /**
     * the constructor
     *
     * don't use the constructor. use the singleton
     */
    protected function __construct()
    {
        $this->_applicationName = Forms_Config::APP_NAME;
        $this->_modelName = Forms_Model_FormResponse::class;
        $this->_backend = new Tinebase_Backend_Sql([
            Tinebase_Backend_Sql::MODEL_NAME    => Forms_Model_FormResponse::class,
            Tinebase_Backend_Sql::TABLE_NAME    => Forms_Model_FormResponse::TABLE_NAME,
            Tinebase_Backend_Sql::MODLOG_ACTIVE => true,
        ]);
        $this->_purgeRecords = false;
    }

    /**
     * check required items, the values and the places of the choices on create / update
     *
     * off: e.g. an admin changes a response - answers of unknown / hidden items are removed anyway, choices are
     * booked also if they are full
     */
    public function doValidation(?bool $value = null): bool
    {
        $old = $this->_doValidation;
        if (null !== $value) {
            $this->_doValidation = $value;
        }
        return $old;
    }

    /**
     * migration of existing data: answers of hidden items are kept, file answers reference their existing nodes (they
     * stay where they are), values in another field than the one of the type are kept (e.g. a text that is no number),
     * no validation; new responses book no places - the migration counts them afterwards
     * (Forms_Controller_Choice::recountPlaces())
     */
    public function migrationMode(?bool $value = null): bool
    {
        $old = $this->_migrationMode;
        if (null !== $value) {
            $this->_migrationMode = $value;
        }
        return $old;
    }

    /**
     * checks the answers of a response against its form and prepares them for saving:
     * - answers of items that are not shown (rules), of sections / texts and of other forms are removed
     * - required items need an answer, the values are checked by the type of the item
     * - the copies of question and answer text (item_label, value_label) are set in the language of the response
     *
     * the places of the choices are checked on save (atomic), new files are stored on save
     *
     * @throws Forms_Exception_Validation
     */
    public function validate(Forms_Model_FormResponse $response): void
    {
        $this->_prepareAnswers(
            $response,
            $this->_getForm($response),
            true,
            $response->getId() ? $this->_getStoredAnswers($response->getId()) : null
        );
    }

    protected function _inspectBeforeCreate(Tinebase_Record_Interface $_record)
    {
        parent::_inspectBeforeCreate($_record);
        if (!$_record->getId()) {
            // uploaded files of a form of the app are attachments of the response
            $_record->setId(Tinebase_Record_Abstract::generateUID());
        }
        // the attachments are the files of the answers, never the ones a client sends
        $_record->{Tinebase_ModelConfiguration_Const::FLD_ATTACHMENTS} = null;

        $form = $this->_getForm($_record);
        $this->_prepareAnswers($_record, $form, $this->_doValidation && !$this->_migrationMode, storeFiles: true);
        if (!$this->_migrationMode) {
            $this->_bookPlaces($_record, $form, []);
        }
    }

    /**
     * form and owner of a response never change, on every path (e.g. updateMultipleRecords), also for trusted code -
     * before the access check, so the grants of the stored form are checked, and the answers are checked and booked
     * against it:
     *
     * - another form is refused (like another parent of the questions, options and answers), no form: the stored one
     * - the owner (e.g. the registration of an event) is kept, like the owner of a form
     *
     * @param Forms_Model_FormResponse $_record
     * @param Forms_Model_FormResponse $_currentRecord
     * @throws Tinebase_Exception_AccessDenied
     */
    protected function _updateACLCheck($_record, $_currentRecord)
    {
        $formId = (string)$_currentRecord->getIdFromProperty(Forms_Model_FormResponse::FLD_FORM_ID);
        $newFormId = (string)$_record->getIdFromProperty(Forms_Model_FormResponse::FLD_FORM_ID);
        if ('' !== $newFormId && $newFormId !== $formId) {
            throw new Tinebase_Exception_AccessDenied('The response ' . $_record->getId()
                . ' belongs to another form');
        }
        $_record->{Forms_Model_FormResponse::FLD_FORM_ID} = $_currentRecord->{Forms_Model_FormResponse::FLD_FORM_ID};
        $_record->{Forms_Model_FormResponse::FLD_OWNER_MODEL} =
            $_currentRecord->{Forms_Model_FormResponse::FLD_OWNER_MODEL};
        $_record->{Forms_Model_FormResponse::FLD_OWNER_ID} = $_currentRecord->{Forms_Model_FormResponse::FLD_OWNER_ID};
        parent::_updateACLCheck($_record, $_currentRecord);
    }

    protected function _inspectBeforeUpdate($_record, $_oldRecord)
    {
        parent::_inspectBeforeUpdate($_record, $_oldRecord);
        // the attachments are the files of the answers, never the ones a client sends
        $_record->{Tinebase_ModelConfiguration_Const::FLD_ATTACHMENTS} = null;

        if (null === $_record->{Forms_Model_FormResponse::FLD_ANSWERS}) {
            // answers not set: they are not changed (like all dependent records), nothing to check, book or delete
            return;
        }

        $form = $this->_getForm($_record);
        $storedAnswers = $this->_getStoredAnswers($_record->getId());
        $this->_prepareAnswers($_record, $form, $this->_doValidation && !$this->_migrationMode, $storedAnswers, true);
        // a replaced / removed file answer: its file is deleted (uploads to a form of the app)
        $usedNodeIds = [];
        foreach ($_record->{Forms_Model_FormResponse::FLD_ANSWERS} as $answer) {
            if ($nodeId = $answer->{Forms_Model_Answer::FLD_VALUE_NODE_ID}) {
                $usedNodeIds[$nodeId] = true;
            }
        }
        Forms_Controller_Form::deleteUnusedAttachments($_record, $usedNodeIds);
        $this->_bookPlaces($_record, $form, $this->_getChosenIds($storedAnswers));
    }

    protected function _deleteRecord(Tinebase_Record_Interface $_record)
    {
        $chosenIds = $this->_getChosenIds($this->_getStoredAnswers($_record->getId()));
        parent::_deleteRecord($_record);
        Forms_Controller_Choice::getInstance()->releasePlaces($chosenIds);
    }

    /**
     * the answers as text in the order of the form, e.g. for exports, notifications or the admin view
     *
     * In the language of the response the copies of question and answer text are used (the texts at the time of
     * answering), in other languages the current texts of the form.
     *
     * @param string|null $language default: language of the response
     * @param bool $includeEmpty also the items without an answer (e.g. for the columns of an export)
     * @param Forms_Model_Form|null $form the expanded form of the response, if the caller has it (many responses)
     * @return array<int, array{item_id: string, type: string, indentation: int, label: string, value: string}>
     */
    public function getAnswerList(
        Forms_Model_FormResponse $response,
        ?string $language = null,
        bool $includeEmpty = false,
        ?Forms_Model_Form $form = null
    ): array {
        $responseLanguage = $response->{Forms_Model_FormResponse::FLD_LANGUAGE}
            ?: Forms_Controller::getDefaultLanguage();
        $language = $language ?: $responseLanguage;
        $useCopies = $language === $responseLanguage;

        $answers = $response->{Forms_Model_FormResponse::FLD_ANSWERS};
        if (!$answers instanceof Tinebase_Record_RecordSet) {
            $answers = $this->_getStoredAnswers($response->getId());
        }
        $answersByItem = [];
        foreach ($answers as $answer) {
            $answersByItem[$answer->getIdFromProperty(Forms_Model_Answer::FLD_ITEM_ID)] = $answer;
        }

        $list = [];
        foreach ($this->_getSortedItems($this->_getForm($response, $form)) as $item) {
            if (!$item->expectsAnswer()) {
                continue;
            }
            $answer = $answersByItem[$item->getId()] ?? null;
            unset($answersByItem[$item->getId()]);
            $type = $item->getItemType();
            if (null === $answer || $type->isEmpty($answer, $item)) {
                if (!$includeEmpty) {
                    continue;
                }
                $value = '';
            } else {
                $value = $useCopies && null !== $answer->{Forms_Model_Answer::FLD_VALUE_LABEL}
                    ? (string)$answer->{Forms_Model_Answer::FLD_VALUE_LABEL}
                    : $type->toText($item, $answer, $language);
            }
            $label = $useCopies && $answer && null !== $answer->{Forms_Model_Answer::FLD_ITEM_LABEL}
                ? (string)$answer->{Forms_Model_Answer::FLD_ITEM_LABEL}
                : Forms_Controller::getLocalizedText($item->{Forms_Model_FormItem::FLD_LABEL}, $language);

            $list[] = [
                'item_id'       => $item->getId(),
                'type'          => $item->{Forms_Model_FormItem::FLD_TYPE},
                'indentation'   => (int)$item->{Forms_Model_FormItem::FLD_INDENTATION},
                'label'         => $label,
                'value'         => $value,
            ];
        }
        return $list;
    }

    /**
     * whether a file is the uploaded file of an answer of the response (for the access check of the owner)
     */
    public function referencesNode(string|Forms_Model_FormResponse $response, string $nodeId): bool
    {
        // a stored response with its answers (e.g. expanded with its owner) is not read again
        $answers = $response instanceof Forms_Model_FormResponse
                && $response->{Forms_Model_FormResponse::FLD_ANSWERS} instanceof Tinebase_Record_RecordSet
            ? $response->{Forms_Model_FormResponse::FLD_ANSWERS}
            : $this->_getStoredAnswers(is_string($response) ? $response : $response->getId());
        foreach ($answers as $answer) {
            if ($answer->{Forms_Model_Answer::FLD_VALUE_NODE_ID} === $nodeId) {
                return true;
            }
        }
        return false;
    }

    /**
     * a path for a new file in the folder: the name of the file, with " (2)", " (3)", ... if it exists already
     */
    public static function getFreePath(string $folder, string $fileName): string
    {
        $fs = Tinebase_FileSystem::getInstance();
        $fileName = trim(str_replace(['/', '\\'], '-', $fileName)) ?: 'file';
        $extension = pathinfo($fileName, PATHINFO_EXTENSION);
        $base = '' === $extension ? $fileName : substr($fileName, 0, -strlen($extension) - 1);

        $path = $folder . '/' . $fileName;
        for ($i = 2; $fs->fileExists($path); $i++) {
            $path = $folder . '/' . $base . ' (' . $i . ')' . ('' === $extension ? '' : '.' . $extension);
        }
        return $path;
    }

    /**
     * an answer has only the value field of the type of its question: a node id or chosen options of the client in
     * another field would be trusted later (referencesNode() for downloads, booking of places) without the checks of
     * their type
     */
    protected function _keepOnlyValueOfType(Forms_Model_Answer $answer, Forms_Model_FormItem $item): void
    {
        $valueField = $item->getItemType()->getValueField();
        foreach (Forms_Model_Answer::VALUE_FIELDS as $field) {
            if ($field !== $valueField) {
                $answer->{$field} = null;
            }
        }
    }

    /**
     * @param bool $storeFiles store the new uploaded files in the folder of the owner (only if there are no errors)
     * @throws Forms_Exception_Validation
     */
    protected function _prepareAnswers(
        Forms_Model_FormResponse $response,
        Forms_Model_Form $form,
        bool $validate,
        ?Tinebase_Record_RecordSet $storedAnswers = null,
        bool $storeFiles = false
    ): void {
        $translate = Tinebase_Translation::getTranslation(Forms_Config::APP_NAME);
        $language = $response->{Forms_Model_FormResponse::FLD_LANGUAGE} ?: Forms_Controller::getDefaultLanguage();
        $items = $form->{Forms_Model_Form::FLD_ITEMS};

        $answers = $response->{Forms_Model_FormResponse::FLD_ANSWERS};
        if (!$answers instanceof Tinebase_Record_RecordSet) {
            $answers = new Tinebase_Record_RecordSet(Forms_Model_Answer::class, is_array($answers) ? $answers : []);
            $response->{Forms_Model_FormResponse::FLD_ANSWERS} = $answers;
        }

        $errors = [];
        $filesToStore = [];
        $answersByItem = [];
        foreach ($answers->asArray() as $answer) {
            $itemId = (string)$answer->getIdFromProperty(Forms_Model_Answer::FLD_ITEM_ID);
            $item = $items->getById($itemId);
            if (!$item || !$item->expectsAnswer() || isset($answersByItem[$itemId])) {
                if ($validate && (!$item || isset($answersByItem[$itemId]))) {
                    $errors[$itemId] = $translate->_('This answer does not belong to the form.');
                }
                $answers->removeRecord($answer);
                continue;
            }
            if (!$this->_migrationMode) {
                $this->_keepOnlyValueOfType($answer, $item);
            }
            $answersByItem[$itemId] = $answer;
        }

        $visible = [];
        foreach ($this->_getSortedItems($form) as $item) {
            if (!$item->expectsAnswer()) {
                continue;
            }
            $answer = $answersByItem[$item->getId()] ?? null;
            if (!$this->_migrationMode && !$this->_isVisible($item, $items, $answersByItem, $visible)) {
                if ($answer) {
                    $answers->removeRecord($answer);
                }
                continue;
            }

            $type = $item->getItemType();
            if (
                $answer && !$this->_migrationMode
                && Forms_Model_FormItem::TYPE_FILE_UPLOAD === $item->{Forms_Model_FormItem::FLD_TYPE}
            ) {
                $error = $this->_checkFile($response, $item, $answer, $storedAnswers, $filesToStore);
                if (null !== $error) {
                    $errors[$item->getId()] = $error;
                    continue;
                }
            }

            if ($validate) {
                $isEmpty = null === $answer || $type->isEmpty($answer, $item);
                $isRequired = $this->_isRequired($item, $items, $answersByItem, $visible);
                if ($isEmpty && $isRequired) {
                    $errors[$item->getId()] = $translate->_('Please answer this question.');
                } elseif (!$isEmpty && $isRequired && !$type->isRequiredFulfilled($answer, $item)) {
                    // a required consent answered with no
                    $errors[$item->getId()] = $translate->_('Please give your consent to send the form.');
                } elseif (!$isEmpty && null !== ($error = $type->validate($item, $answer))) {
                    $errors[$item->getId()] = $error;
                }
            }

            if ($answer) {
                $answer->{Forms_Model_Answer::FLD_ITEM_LABEL} =
                    Forms_Controller::getLocalizedText($item->{Forms_Model_FormItem::FLD_LABEL}, $language);
                $answer->{Forms_Model_Answer::FLD_VALUE_LABEL} = $type->toText($item, $answer, $language);
            }
        }

        if (count($errors) > 0) {
            throw new Forms_Exception_Validation($errors);
        }
        if ($storeFiles) {
            $this->_storeFiles($response, $filesToStore);
        }
    }

    /**
     * a file answer references the file it had before or a new uploaded temp file of this session - never any other
     * node of the filesystem (the owner gives access to the files of its answers)
     *
     * @param array<int, array{answer: Forms_Model_Answer, item: Forms_Model_FormItem,
     *  tempFile: Tinebase_Model_TempFile, owner: Forms_Controller_FileOwnerInterface}> $filesToStore
     *  the new files are added
     * @return string|null error
     */
    protected function _checkFile(
        Forms_Model_FormResponse $response,
        Forms_Model_FormItem $item,
        Forms_Model_Answer $answer,
        ?Tinebase_Record_RecordSet $storedAnswers,
        array &$filesToStore
    ): ?string {
        $nodeId = $answer->{Forms_Model_Answer::FLD_VALUE_NODE_ID};
        if (null === $nodeId || '' === $nodeId) {
            return null;
        }

        $storedAnswer = $storedAnswers?->find(
            fn($stored) => $stored->getIdFromProperty(Forms_Model_Answer::FLD_ITEM_ID) === $item->getId(),
            null
        );
        if ($storedAnswer && $nodeId === $storedAnswer->{Forms_Model_Answer::FLD_VALUE_NODE_ID}) {
            // the name of the file is set by the server only
            $answer->{Forms_Model_Answer::FLD_VALUE_LABEL} = $storedAnswer->{Forms_Model_Answer::FLD_VALUE_LABEL};
            return null;
        }

        $translate = Tinebase_Translation::getTranslation(Forms_Config::APP_NAME);
        $owner = Forms_Controller::getFileOwner($response->{Forms_Model_FormResponse::FLD_OWNER_MODEL});
        $tempFile = is_string($nodeId) ? Tinebase_TempFile::getInstance()->getTempFile($nodeId) : null;
        if (null === $owner || null === $tempFile) {
            return $translate->_('Please upload the file again.');
        }
        if (!$owner->isFormsFileAllowed($tempFile, $item)) {
            return $translate->_('This type of file is not allowed.');
        }

        $answer->{Forms_Model_Answer::FLD_VALUE_LABEL} = $tempFile->name;
        $filesToStore[] = ['answer' => $answer, 'item' => $item, 'tempFile' => $tempFile, 'owner' => $owner];
        return null;
    }

    /**
     * copies the uploaded temp files into the folders of the owner, the answers get the ids of the new nodes
     *
     * @param array<int, array{answer: Forms_Model_Answer, item: Forms_Model_FormItem,
     *  tempFile: Tinebase_Model_TempFile, owner: Forms_Controller_FileOwnerInterface}> $filesToStore
     */
    protected function _storeFiles(Forms_Model_FormResponse $response, array $filesToStore): void
    {
        $fs = Tinebase_FileSystem::getInstance();
        foreach ($filesToStore as $file) {
            $path = self::getFreePath(
                $file['owner']->getFormsFileFolder($response, $file['item']),
                (string)$file['tempFile']->name
            );
            $node = $fs->copyTempfile($file['tempFile'], $path);
            $file['answer']->{Forms_Model_Answer::FLD_VALUE_NODE_ID} = $node->getId();
            $file['answer']->{Forms_Model_Answer::FLD_VALUE_LABEL} = basename($path);
        }
    }

    /**
     * the questions (of $itemIds) shown in the response: answered in it, or existing when it was sent or last changed
     * and visible by their conditions (the current ones, with the answers of the response) - e.g. for the single
     * checkboxes of the evaluation: not ticked = shown without an answer (a checkbox not ticked sends no answer)
     *
     * @param Tinebase_Record_RecordSet<Forms_Model_FormItem> $items all items of the form (with their rules)
     * @param string[] $itemIds
     * @return string[] the ids of the shown ones
     */
    public function getShownItemIds(
        Tinebase_Record_RecordSet $items,
        Forms_Model_FormResponse $response,
        array $itemIds
    ): array {
        $answersByItem = [];
        $answers = $response->{Forms_Model_FormResponse::FLD_ANSWERS};
        foreach ($answers instanceof Tinebase_Record_RecordSet ? $answers : [] as $answer) {
            $answersByItem[(string)$answer->getIdFromProperty(Forms_Model_Answer::FLD_ITEM_ID)] = $answer;
        }
        // sent or last changed: a response changed after a question was added was edited with that question
        $sent = $response->last_modified_time ?: $response->creation_time;

        $visible = [];
        $shown = [];
        foreach ($itemIds as $itemId) {
            $item = $items->getById($itemId);
            if (!$item) {
                continue;
            }
            if (isset($answersByItem[$itemId])) {
                $shown[] = $itemId;
                continue;
            }
            $created = $item->creation_time;
            if ($created instanceof DateTime && $sent instanceof DateTime && $created > $sent) {
                // added after the response was sent / last changed
                continue;
            }
            if ($this->_isVisible($item, $items, $answersByItem, $visible)) {
                $shown[] = $itemId;
            }
        }
        return $shown;
    }

    /**
     * @param array<string, Forms_Model_Answer> $answersByItem
     * @param array<string, bool> $visible cache, false while it is computed (rules in a cycle: not visible)
     */
    protected function _isVisible(
        Forms_Model_FormItem $item,
        Tinebase_Record_RecordSet $items,
        array $answersByItem,
        array &$visible
    ): bool {
        if (isset($visible[$item->getId()])) {
            return $visible[$item->getId()];
        }
        if (Forms_Model_FormItem::VISIBILITY_IF !== $item->{Forms_Model_FormItem::FLD_VISIBILITY}) {
            return $visible[$item->getId()] = true;
        }
        $visible[$item->getId()] = false;
        return $visible[$item->getId()] = $this->_rulesMatch($item, $items, $answersByItem, $visible) ?? true;
    }

    protected function _isRequired(
        Forms_Model_FormItem $item,
        Tinebase_Record_RecordSet $items,
        array $answersByItem,
        array &$visible
    ): bool {
        return match ($item->{Forms_Model_FormItem::FLD_REQUIRED}) {
            Forms_Model_FormItem::REQUIRED_YES => true,
            Forms_Model_FormItem::REQUIRED_IF => (bool)$this->_rulesMatch($item, $items, $answersByItem, $visible),
            default => false,
        };
    }

    /**
     * @return bool|null null: the item has no rules
     */
    protected function _rulesMatch(
        Forms_Model_FormItem $item,
        Tinebase_Record_RecordSet $items,
        array $answersByItem,
        array &$visible
    ): ?bool {
        $rules = $item->{Forms_Model_FormItem::FLD_RULES};
        if (!$rules instanceof Tinebase_Record_RecordSet || 0 === $rules->count()) {
            return null;
        }

        $matchAll = Forms_Model_FormItem::RULE_MATCH_ALL === $item->{Forms_Model_FormItem::FLD_RULE_MATCH};
        foreach ($rules as $rule) {
            $matches = $this->_ruleMatches($rule, $items, $answersByItem, $visible);
            if ($matchAll && !$matches) {
                return false;
            }
            if (!$matchAll && $matches) {
                return true;
            }
        }
        return $matchAll;
    }

    protected function _ruleMatches(
        Forms_Model_Rule $rule,
        Tinebase_Record_RecordSet $items,
        array $answersByItem,
        array &$visible
    ): bool {
        $refItem = $items->getById($rule->{Forms_Model_Rule::FLD_ITEM_ID});
        if (!$refItem instanceof Forms_Model_FormItem || !$refItem->expectsAnswer()) {
            return false;
        }
        // answers of items that are not shown don't count
        $answer = $this->_isVisible($refItem, $items, $answersByItem, $visible)
            ? ($answersByItem[$refItem->getId()] ?? null)
            : null;
        $type = $refItem->getItemType();
        $isEmpty = null === $answer || $type->isEmpty($answer, $refItem);
        $value = $isEmpty ? null : $type->getComparableValue($answer, $refItem);
        $ruleValue = $rule->{Forms_Model_Rule::FLD_VALUE};
        $choiceId = $rule->{Forms_Model_Rule::FLD_CHOICE_ID};

        switch ($rule->{Forms_Model_Rule::FLD_OPERATOR}) {
            case Forms_Model_Rule::OPERATOR_CHOSEN:
            case Forms_Model_Rule::OPERATOR_NOT_CHOSEN:
                // a consent is chosen with yes (ticked), not with no
                $chosen = !$isEmpty && ($choiceId
                    ? is_array($value) && in_array($choiceId, $value, true)
                    : (!is_bool($value) || $value));
                return Forms_Model_Rule::OPERATOR_CHOSEN === $rule->{Forms_Model_Rule::FLD_OPERATOR}
                    ? $chosen
                    : !$chosen;
            case Forms_Model_Rule::OPERATOR_ANSWERED:
                return !$isEmpty;
            case Forms_Model_Rule::OPERATOR_NOT_ANSWERED:
                return $isEmpty;
            case Forms_Model_Rule::OPERATOR_EQUALS:
                return !$isEmpty && $this->_valueEquals($value, $choiceId ?: $ruleValue);
            case Forms_Model_Rule::OPERATOR_NOT_EQUALS:
                return $isEmpty || !$this->_valueEquals($value, $choiceId ?: $ruleValue);
            case Forms_Model_Rule::OPERATOR_GREATER_OR_EQUAL:
                return is_numeric($value) && is_numeric($ruleValue) && (float)$value >= (float)$ruleValue;
            case Forms_Model_Rule::OPERATOR_LESS:
                return is_numeric($value) && is_numeric($ruleValue) && (float)$value < (float)$ruleValue;
        }
        return false;
    }

    protected function _valueEquals(mixed $value, mixed $ruleValue): bool
    {
        if (is_array($value)) {
            return in_array((string)$ruleValue, $value, true);
        }
        if (is_bool($value)) {
            return $value === filter_var($ruleValue, FILTER_VALIDATE_BOOLEAN);
        }
        if (is_numeric($value) && is_numeric($ruleValue)) {
            return (float)$value === (float)$ruleValue;
        }
        return mb_strtolower(trim((string)$value)) === mb_strtolower(trim((string)$ruleValue));
    }

    /**
     * books the newly chosen choices, releases the ones not chosen any more
     *
     * @param string[] $oldChosenIds
     * @throws Forms_Exception_Validation a choice is full
     */
    protected function _bookPlaces(
        Forms_Model_FormResponse $response,
        Forms_Model_Form $form,
        array $oldChosenIds
    ): void {
        // only choices of the form count
        $choiceItems = [];
        foreach ($form->{Forms_Model_Form::FLD_ITEMS} as $item) {
            foreach ($item->{Forms_Model_FormItem::FLD_CHOICES} ?? [] as $choice) {
                $choiceItems[$choice->getId()] = $item;
            }
        }
        $newChosenIds = array_values(array_filter(
            $this->_getChosenIds($response->{Forms_Model_FormResponse::FLD_ANSWERS}),
            fn($id) => isset($choiceItems[$id])
        ));
        $oldChosenIds = array_values(array_filter($oldChosenIds, fn($id) => isset($choiceItems[$id])));

        // one pass in the order of the ids: no deadlock with a response that changes its choices the other way round
        $full = Forms_Controller_Choice::getInstance()->bookPlaces(
            array_diff($newChosenIds, $oldChosenIds),
            array_diff($oldChosenIds, $newChosenIds),
            !$this->_doValidation || $this->_migrationMode
        );
        if (count($full) > 0) {
            $translate = Tinebase_Translation::getTranslation(Forms_Config::APP_NAME);
            $language = $response->{Forms_Model_FormResponse::FLD_LANGUAGE};
            $errors = [];
            foreach ($full as $choiceId) {
                $item = $choiceItems[$choiceId];
                $errors[$item->getId()] = sprintf(
                    $translate->_('There are no places left for "%s".'),
                    Forms_Controller::getLocalizedText(
                        $item->{Forms_Model_FormItem::FLD_CHOICES}->getById($choiceId)->{Forms_Model_Choice::FLD_LABEL},
                        $language
                    )
                );
            }
            // the places booked / released so far are restored by the rollback of the transaction
            throw new Forms_Exception_Validation($errors);
        }
    }

    /**
     * locks the places a save of a response can book or release (Forms_Controller_Choice::lockPlaces()): the choices
     * of the form chosen in the answers to save or in the stored answers of the response
     *
     * Call it as the first statement of the transaction of the save, with the form and the stored answers read before
     * the transaction (each read in the transaction creates its read view). Stored answers that another save changes
     * meanwhile are not locked - booking them can still fail with a retryable error (Forms_Controller::
     * retryOnDbConflict()).
     *
     * @param Forms_Model_Form $form the expanded form (getCachedExpandedForm())
     * @param iterable<Forms_Model_Answer|array<string, mixed>> $answers the answers to save
     * @param iterable<Forms_Model_Answer|array<string, mixed>>|null $storedAnswers the stored answers of the response
     */
    public function lockPlaces(Forms_Model_Form $form, iterable $answers, ?iterable $storedAnswers = null): void
    {
        $formChoiceIds = [];
        foreach ($form->{Forms_Model_Form::FLD_ITEMS} ?? [] as $item) {
            foreach ($item->{Forms_Model_FormItem::FLD_CHOICES} ?? [] as $choice) {
                $formChoiceIds[$choice->getId()] = true;
            }
        }
        if (count($formChoiceIds) === 0) {
            return;
        }

        $chosenIds = [];
        foreach ([$answers, $storedAnswers ?? []] as $list) {
            foreach ($list as $answer) {
                if (is_array($answer)) {
                    $answer = new Forms_Model_Answer([
                        Forms_Model_Answer::FLD_VALUE_CHOICES => $answer[Forms_Model_Answer::FLD_VALUE_CHOICES] ?? null,
                    ], true);
                }
                if (!$answer instanceof Forms_Model_Answer) {
                    continue;
                }
                foreach (Forms_ItemType_SingleChoice::getChosenIds($answer) as $choiceId) {
                    // only choices of the form: the answers of a request are not checked yet
                    if (isset($formChoiceIds[$choiceId])) {
                        $chosenIds[] = $choiceId;
                    }
                }
            }
        }
        Forms_Controller_Choice::getInstance()->lockPlaces($chosenIds);
    }

    /**
     * @return string[]
     */
    protected function _getChosenIds(?Tinebase_Record_RecordSet $answers): array
    {
        $ids = [];
        foreach ($answers ?? [] as $answer) {
            $ids = array_merge($ids, Forms_ItemType_SingleChoice::getChosenIds($answer));
        }
        return array_values(array_unique($ids));
    }

    protected function _getStoredAnswers(?string $responseId): Tinebase_Record_RecordSet
    {
        if (null === $responseId) {
            return new Tinebase_Record_RecordSet(Forms_Model_Answer::class);
        }
        return Forms_Controller_Answer::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_Answer::class, [
                ['field' => Forms_Model_Answer::FLD_RESPONSE_ID, 'operator' => 'equals', 'value' => $responseId],
            ], _options: [Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true])
        );
    }

    /**
     * the expanded form of the response (read only), $form if it is that form (expanded by the caller)
     */
    protected function _getForm(Forms_Model_FormResponse $response, ?Forms_Model_Form $form = null): Forms_Model_Form
    {
        $formId = $response->getIdFromProperty(Forms_Model_FormResponse::FLD_FORM_ID);
        if (!$formId) {
            throw new Tinebase_Exception_Record_Validation('Response without form');
        }
        if (
            $form && $form->getId() === $formId
            && $form->{Forms_Model_Form::FLD_ITEMS} instanceof Tinebase_Record_RecordSet
        ) {
            return $form;
        }
        return Forms_Controller_Form::getInstance()->getCachedExpandedForm($formId);
    }

    /**
     * @return Forms_Model_FormItem[]
     */
    protected function _getSortedItems(Forms_Model_Form $form): array
    {
        $items = $form->{Forms_Model_Form::FLD_ITEMS}->asArray();
        usort($items, fn($a, $b) => (int)$a->{Forms_Model_FormItem::FLD_SORTING}
            <=> (int)$b->{Forms_Model_FormItem::FLD_SORTING});
        return $items;
    }
}
