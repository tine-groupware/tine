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
 * controller for forms
 *
 * the forms of the app (in a container, no owner) have the grants of their container, the forms of an owner (e.g. an
 * event) the grants of their owner record - the delegated acl of Tinebase (see Forms_Model_Form and
 * Forms_Controller_AclTrait).
 *
 * The files of its own forms are record attachments: the files to acknowledge of the form, the uploaded files of a
 * response - with the access rights of the record, deleted with it.
 *
 * @package     Forms
 * @subpackage  Controller
 */
class Forms_Controller_Form extends Tinebase_Controller_Record_Abstract implements
    Forms_Controller_FileOwnerInterface
{
    /** @use Tinebase_Controller_SingletonTrait<Forms_Controller_Form> */
    use Tinebase_Controller_SingletonTrait;
    use Forms_Controller_AclTrait;

    /**
     * the constructor
     *
     * don't use the constructor. use the singleton
     */
    protected function __construct()
    {
        $this->_applicationName = Forms_Config::APP_NAME;
        $this->_modelName = Forms_Model_Form::class;
        $this->_backend = new Tinebase_Backend_Sql([
            Tinebase_Backend_Sql::MODEL_NAME    => Forms_Model_Form::class,
            Tinebase_Backend_Sql::TABLE_NAME    => Forms_Model_Form::TABLE_NAME,
            Tinebase_Backend_Sql::MODLOG_ACTIVE => true,
        ]);
        $this->_purgeRecords = false;
    }

    /**
     * ids of files of existing forms that may be copied by _storeFiles() (set by copy())
     *
     * @var array<string, true>
     */
    protected array $_trustedNodeIds = [];

    /**
     * migration of existing data (e.g. the options of EventManager): the files to acknowledge stay where they are
     */
    protected bool $_migrationMode = false;

    public function migrationMode(?bool $value = null): bool
    {
        $old = $this->_migrationMode;
        if (null !== $value) {
            $this->_migrationMode = $value;
        }
        return $old;
    }

    /**
     * the files of a form of the app are record attachments: of the form (files to acknowledge), of the response
     * (uploaded files) - the access to them is the access to the record, they are deleted with it
     */
    public function getFormsFileFolder(
        Forms_Model_Form|Forms_Model_FormResponse $record,
        Forms_Model_FormItem $item
    ): string {
        return Tinebase_FileSystem_RecordAttachments::getInstance()->getRecordAttachmentPath($record, true);
    }

    /**
     * deletes the attachments of a form / response that none of the given files is any more (e.g. a replaced or
     * removed file answer / file to acknowledge)
     *
     * @param array<string, true> $usedNodeIds
     */
    public static function deleteUnusedAttachments(
        Forms_Model_Form|Forms_Model_FormResponse $record,
        array $usedNodeIds
    ): void {
        if (!$record->getId()) {
            return;
        }
        // a record without other data: getRecordAttachments() sets its attachments
        $attachments = Tinebase_FileSystem_RecordAttachments::getInstance()
            ->getRecordAttachments(new ($record::class)(['id' => $record->getId()], true));
        foreach ($attachments as $node) {
            if (!isset($usedNodeIds[$node->getId()])) {
                Tinebase_FileSystem::getInstance()->deleteFileNode($node);
            }
        }
    }

    /**
     * the grants of the owner of the stored form: the owner never changes (a client can't move a form to an owner
     * whose grants it has) - Tinebase would check a new owner like a move (add grant on the new owner, delete grant
     * on the old one)
     *
     * @param Forms_Model_Form $_record
     * @param Forms_Model_Form $_currentRecord
     */
    protected function _updateACLCheck($_record, $_currentRecord)
    {
        $_record->{Forms_Model_Form::FLD_OWNER_MODEL} = $_currentRecord->{Forms_Model_Form::FLD_OWNER_MODEL};
        $_record->{Forms_Model_Form::FLD_OWNER_ID} = $_currentRecord->{Forms_Model_Form::FLD_OWNER_ID};
        parent::_updateACLCheck($_record, $_currentRecord);
    }

    /**
     * runs $fn without the access checks of Forms: the services for the owners of forms (they checked the access) -
     * see Forms_Controller::setAclChecks()
     */
    protected function _asOwner(callable $fn): mixed
    {
        $restoreAcl = Forms_Controller::setAclChecks(false);
        try {
            return $fn();
        } finally {
            $restoreAcl();
        }
    }

    /**
     * the grant of the current user for an action (get, update, delete, …) on a form - the grants of its folder or of
     * its owner record (the responses of a form have no own grants). Also while the access checks are switched off
     * (e.g. in the public api).
     *
     * @throws Tinebase_Exception_AccessDenied ($throw)
     */
    public function checkFormGrant(Forms_Model_Form $form, string $action, bool $throw = true): bool
    {
        $old = $this->doContainerACLChecks(true);
        try {
            return (bool)$this->checkGrant($form, $action, $throw, 'No permission for this form');
        } finally {
            $this->doContainerACLChecks($old);
        }
    }

    public function isFormsFileAllowed(Tinebase_Model_TempFile $tempFile, Forms_Model_FormItem $item): bool
    {
        $extension = '.' . strtolower(pathinfo((string)$tempFile->name, PATHINFO_EXTENSION));
        $allowed = array_map(
            'strtolower',
            (array)Forms_Config::getInstance()->get(Forms_Config::ALLOWED_FILE_TYPES)
        );
        return in_array($extension, $allowed, true);
    }

    /**
     * the form with its items, choices and localized texts (for the owner: it checked the access) - get() expands it
     * (JSON_EXPANDER of the model)
     */
    public function getExpandedForm(string $id): Forms_Model_Form
    {
        /** @var Forms_Model_Form $form */
        $form = $this->_asOwner(fn() => $this->get($id));
        return $form;
    }

    /**
     * the last form of getCachedExpandedForm()
     */
    protected ?Forms_Model_Form $_cachedForm = null;

    /**
     * the expanded form for reading only (don't change it): the last one is kept as long as its seq is the same, for
     * many responses of one form (export, migration, the registrations of an event) - one query instead of an
     * expansion per response
     */
    public function getCachedExpandedForm(string $id): Forms_Model_Form
    {
        if ($this->_cachedForm && $this->_cachedForm->getId() === $id) {
            $db = Tinebase_Core::getDb();
            $seq = $db->fetchOne($db->select()
                ->from(SQL_TABLE_PREFIX . Forms_Model_Form::TABLE_NAME, ['seq'])
                ->where($db->quoteIdentifier('id') . ' = ?', $id));
            if (false !== $seq && (int)$seq === (int)$this->_cachedForm->seq) {
                return $this->_cachedForm;
            }
        }
        return $this->_cachedForm = $this->getExpandedForm($id);
    }

    protected function _inspectAfterUpdate($updatedRecord, $record, $currentRecord)
    {
        parent::_inspectAfterUpdate($updatedRecord, $record, $currentRecord);
        // the seq of a rolled back update may come again with other items
        $this->_cachedForm = null;
    }

    protected function _inspectBeforeCreate(Tinebase_Record_Interface $_record)
    {
        parent::_inspectBeforeCreate($_record);
        $this->_assertOwnerOrContainer($_record);
        if (!$_record->getId()) {
            // the files of a form of the app are attachments of the form (see getFormsFileFolder())
            $_record->setId(Tinebase_Record_Abstract::generateUID());
        }
        // the attachments are the files to acknowledge (_storeFiles()), never the ones a client sends
        $_record->{Tinebase_ModelConfiguration_Const::FLD_ATTACHMENTS} = null;
        $this->_prepareNotificationRecipients($_record);
        if (!$this->_migrationMode) {
            $this->_storeFiles($_record);
        }
        $this->_assertRulesFit($_record);
    }

    /**
     * the conditions of the questions fit the questions they refer to, like the form editor offers them: a question of
     * the same form that expects an answer, an operator of its type (Forms_Model_Rule::getOperators()), one of its
     * options and a number for "at least" / "less than". A condition that doesn't fit would hide or show its question
     * always (e.g. "chosen" for a question that became a short text).
     *
     * @param array<string, string[]> $storedChoiceIds id of a question => the ids of its stored options - for the
     *  questions whose options are not sent (not changed)
     * @throws Tinebase_Exception_SystemGeneric
     */
    protected function _assertRulesFit(Forms_Model_Form $form, array $storedChoiceIds = []): void
    {
        $items = [];
        foreach ($form->{Forms_Model_Form::FLD_ITEMS} ?? [] as $item) {
            $item = is_array($item) ? $item : $item->toArray();
            if (!empty($item['id'])) {
                $items[$item['id']] = $item;
            }
        }
        foreach ($items as $item) {
            foreach ($item[Forms_Model_FormItem::FLD_RULES] ?? [] as $rule) {
                $rule = is_array($rule) ? $rule : $rule->toArray();
                if (!$this->_ruleFits($rule, $items, $storedChoiceIds)) {
                    $label = $item[Forms_Model_FormItem::FLD_LABEL] ?? null;
                    throw new Tinebase_Exception_SystemGeneric(sprintf(
                        Tinebase_Translation::getTranslation(Forms_Config::APP_NAME)->_(
                            'A condition of the question "%s" does not fit the question it refers to.'
                        ),
                        is_array($label) && is_array(reset($label)) ? (string)(reset($label)['text'] ?? '')
                            : Forms_Controller::getLocalizedText($label)
                    ));
                }
            }
        }
    }

    /**
     * @param array $rule data of Forms_Model_Rule
     * @param array<string, array> $items id => data of the questions of the form
     * @param array<string, string[]> $storedChoiceIds see _assertRulesFit()
     */
    protected function _ruleFits(array $rule, array $items, array $storedChoiceIds): bool
    {
        $refItem = $items[(string)($rule[Forms_Model_Rule::FLD_ITEM_ID] ?? '')] ?? null;
        if (null === $refItem) {
            return false;
        }
        try {
            $type = Forms_ItemType_Abstract::getInstance((string)($refItem[Forms_Model_FormItem::FLD_TYPE] ?? ''));
        } catch (Tinebase_Exception $e) {
            return false;
        }
        $operator = $rule[Forms_Model_Rule::FLD_OPERATOR] ?? null;
        $operator = is_array($operator) ? ($operator['id'] ?? null) : $operator;
        if (!in_array($operator, Forms_Model_Rule::getOperators($type), true)) {
            return false;
        }
        $choiceId = $rule[Forms_Model_Rule::FLD_CHOICE_ID] ?? null;
        if (null !== $choiceId && '' !== $choiceId) {
            $choices = $refItem[Forms_Model_FormItem::FLD_CHOICES] ?? null;
            $choiceIds = null === $choices
                ? ($storedChoiceIds[$refItem['id']] ?? [])
                : array_filter(array_map(fn($choice) => is_array($choice) ? ($choice['id'] ?? null) : null, $choices));
            if (!$type->hasChoices() || !in_array($choiceId, $choiceIds, true)) {
                return false;
            }
        }
        if (
            in_array($operator, [Forms_Model_Rule::OPERATOR_GREATER_OR_EQUAL, Forms_Model_Rule::OPERATOR_LESS], true)
            && !is_numeric($rule[Forms_Model_Rule::FLD_VALUE] ?? null)
        ) {
            return false;
        }
        return true;
    }

    /**
     * the recipients of the notifications on responses are stored as the ids of the users, each user once (the client
     * sends the users as it shows them, or the contacts of the users it just picked) - forms of owners have none: their
     * owner notifies itself (e.g. the registrations of an event)
     *
     * The id of a recipient is the id of its user: the diff of the list (modlog, history, merge of concurrent updates)
     * compares the ids - without ids, every save would remove and add all recipients, and the merge with a concurrent
     * save would add a removed recipient again. The client sends a random id for a user just picked.
     */
    protected function _prepareNotificationRecipients(Forms_Model_Form $form): void
    {
        $recipients = $form->{Forms_Model_Form::FLD_NOTIFICATION_RECIPIENTS};
        if ($form->{Forms_Model_Form::FLD_OWNER_MODEL} || null === $recipients) {
            $form->{Forms_Model_Form::FLD_NOTIFICATION_RECIPIENTS} = null;
            return;
        }

        $prepared = new Tinebase_Record_RecordSet(Forms_Model_NotificationRecipient::class);
        foreach ($recipients as $recipient) {
            $account = $recipient instanceof Forms_Model_NotificationRecipient
                ? $recipient->{Forms_Model_NotificationRecipient::FLD_ACCOUNT_ID}
                : ($recipient[Forms_Model_NotificationRecipient::FLD_ACCOUNT_ID] ?? null);
            $accountId = match (true) {
                $account instanceof Tinebase_Model_User => $account->getId(),
                // a user, or the contact of a user (the user picker of the dialog picks contacts)
                is_array($account) => $account['accountId'] ?? $account['account_id'] ?? null,
                default => $account,
            };
            if (!is_string($accountId) || '' === $accountId || $prepared->getById($accountId)) {
                continue;
            }
            $prepared->addRecord(new Forms_Model_NotificationRecipient([
                'id'                                                => $accountId,
                Forms_Model_NotificationRecipient::FLD_ACCOUNT_ID   => $accountId,
            ]));
        }
        $form->{Forms_Model_Form::FLD_NOTIFICATION_RECIPIENTS} = $prepared;
    }

    /**
     * forms of owners have no container
     */
    protected function _increaseContainerContentSequence(Tinebase_Record_Interface $record, $action = null)
    {
        if ($record->getIdFromProperty(Forms_Model_Form::FLD_CONTAINER_ID)) {
            parent::_increaseContainerContentSequence($record, $action);
        }
    }

    /**
     * forms of owners have no container - only forms of the app get the personal container as default
     */
    protected function _setContainer(Tinebase_Record_Interface $_record)
    {
        if ($_record->{Forms_Model_Form::FLD_OWNER_MODEL}) {
            return;
        }
        parent::_setContainer($_record);
    }

    /**
     * a form belongs to an owner or is a form of the app (in a container) - never both
     */
    protected function _assertOwnerOrContainer(Forms_Model_Form $form): void
    {
        if (
            $form->{Forms_Model_Form::FLD_OWNER_MODEL}
            && $form->getIdFromProperty(Forms_Model_Form::FLD_CONTAINER_ID)
        ) {
            throw new Tinebase_Exception_Record_Validation('A form of an owner has no container');
        }
    }

    /**
     * items and choices with answers can't be deleted (the answers reference them), all other changes are allowed
     */
    protected function _inspectBeforeUpdate($_record, $_oldRecord)
    {
        parent::_inspectBeforeUpdate($_record, $_oldRecord);
        // the owner of a form never changes
        $_record->{Forms_Model_Form::FLD_OWNER_MODEL} = $_oldRecord->{Forms_Model_Form::FLD_OWNER_MODEL};
        $_record->{Forms_Model_Form::FLD_OWNER_ID} = $_oldRecord->{Forms_Model_Form::FLD_OWNER_ID};
        $this->_assertOwnerOrContainer($_record);
        // the attachments are the files to acknowledge (_storeFiles()), never the ones a client sends
        $_record->{Tinebase_ModelConfiguration_Const::FLD_ATTACHMENTS} = null;
        $this->_prepareNotificationRecipients($_record);

        if (null === $_record->{Forms_Model_Form::FLD_ITEMS}) {
            // items not set: they are not changed
            return;
        }
        $this->_storeFiles($_record);
        // a removed / replaced file to acknowledge: its file is deleted (forms of the app)
        $usedNodeIds = [];
        foreach ($_record->{Forms_Model_Form::FLD_ITEMS} as $item) {
            $config = $item->{Forms_Model_FormItem::FLD_CONFIG};
            $nodeId = is_array($config) ? ($config[Forms_ItemType_FileAck::CONFIG_NODE_ID] ?? null) : null;
            if (is_string($nodeId) && '' !== $nodeId) {
                $usedNodeIds[$nodeId] = true;
            }
        }
        self::deleteUnusedAttachments($_record, $usedNodeIds);

        $newItemIds = [];
        $newChoiceIds = [];
        $keptChoicesOfItems = [];
        foreach ($_record->{Forms_Model_Form::FLD_ITEMS} as $item) {
            $item = is_array($item) ? $item : $item->toArray();
            if (!empty($item['id'])) {
                $newItemIds[] = $item['id'];
                if (null === ($item[Forms_Model_FormItem::FLD_CHOICES] ?? null)) {
                    $keptChoicesOfItems[] = $item['id'];
                }
            }
            foreach ($item[Forms_Model_FormItem::FLD_CHOICES] ?? [] as $choice) {
                if (!empty($choice['id'])) {
                    $newChoiceIds[] = $choice['id'];
                }
            }
        }

        $oldItems = Forms_Controller_FormItem::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_FormItem::class, [
                ['field' => Forms_Model_FormItem::FLD_FORM_ID, 'operator' => 'equals', 'value' => $_record->getId()],
            ], _options: [Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true])
        );
        $oldChoices = $oldItems->count() === 0
            ? new Tinebase_Record_RecordSet(Forms_Model_Choice::class)
            : Forms_Controller_Choice::getInstance()->search(
                Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_Choice::class, [
                    ['field' => Forms_Model_Choice::FLD_ITEM_ID, 'operator' => 'in',
                        'value' => $oldItems->getArrayOfIds()],
                ], _options: [Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true])
            );

        $storedChoiceIds = [];
        foreach ($oldChoices as $choice) {
            $storedChoiceIds[$choice->getIdFromProperty(Forms_Model_Choice::FLD_ITEM_ID)][] = $choice->getId();
        }
        $this->_assertRulesFit($_record, $storedChoiceIds);

        $removedItemIds = array_diff($oldItems->getArrayOfIds(), $newItemIds);
        $removedChoiceIds = [];
        foreach ($oldChoices as $choice) {
            $itemId = $choice->getIdFromProperty(Forms_Model_Choice::FLD_ITEM_ID);
            if (!in_array($choice->getId(), $newChoiceIds, true) && !in_array($itemId, $keptChoicesOfItems, true)) {
                $removedChoiceIds[] = $choice->getId();
            }
        }
        if (count($removedItemIds) === 0 && count($removedChoiceIds) === 0) {
            return;
        }

        $answers = Forms_Controller_Answer::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_Answer::class, [
                ['field' => Forms_Model_Answer::FLD_ITEM_ID, 'operator' => 'in',
                    'value' => $oldItems->getArrayOfIds()],
            ], _options: [Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true])
        );
        $translate = Tinebase_Translation::getTranslation(Forms_Config::APP_NAME);
        foreach ($answers as $answer) {
            $itemId = $answer->getIdFromProperty(Forms_Model_Answer::FLD_ITEM_ID);
            $oldItem = $oldItems->getById($itemId);
            $type = $oldItem instanceof Forms_Model_FormItem ? $oldItem->getItemType() : null;
            if (in_array($itemId, $removedItemIds, true) && $type && !$type->isEmpty($answer, $oldItem)) {
                throw new Tinebase_Exception_SystemGeneric(sprintf(
                    $translate->_('The question "%s" has answers and cannot be deleted.'),
                    $answer->{Forms_Model_Answer::FLD_ITEM_LABEL}
                ));
            }
            $removedChosen = array_intersect(Forms_ItemType_SingleChoice::getChosenIds($answer), $removedChoiceIds);
            if (count($removedChosen) > 0) {
                throw new Tinebase_Exception_SystemGeneric(sprintf(
                    $translate->_('The option "%s" has been chosen and cannot be deleted.'),
                    Forms_Controller::getLocalizedText(
                        Forms_Controller_ChoiceLocalization::getInstance()->search(
                            Tinebase_Model_Filter_FilterGroup::getFilterForModel(
                                Forms_Model_ChoiceLocalization::class,
                                [['field' => Tinebase_Record_PropertyLocalization::FLD_RECORD_ID,
                                    'operator' => 'equals', 'value' => reset($removedChosen)]]
                            )
                        )
                    )
                ));
            }
        }
    }

    /**
     * the responses of a form of the app are deleted with the form (with their answers and files) - nobody could
     * reach them any more. The responses to the form of an owner belong to the owner (e.g. the registrations of an
     * event).
     */
    protected function _deleteLinkedObjects(Tinebase_Record_Interface $_record, bool $_purgeNow = false)
    {
        parent::_deleteLinkedObjects($_record, $_purgeNow);
        if ($_record->{Forms_Model_Form::FLD_OWNER_MODEL}) {
            return;
        }

        $restoreAcl = Forms_Controller::setAclChecks(false);
        try {
            $responses = Forms_Controller_FormResponse::getInstance();
            $responseIds = $responses->search(
                Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_FormResponse::class, [
                    ['field' => Forms_Model_FormResponse::FLD_OWNER_MODEL, 'operator' => 'equals',
                        'value' => Forms_Model_Form::class],
                    ['field' => Forms_Model_FormResponse::FLD_OWNER_ID, 'operator' => 'equals',
                        'value' => $_record->getId()],
                ]),
                _onlyIds: true
            );
            if (count($responseIds) > 0) {
                $responses->delete($responseIds);
            }
        } finally {
            $restoreAcl();
        }
    }

    /**
     * the Tinebase copy of a form: new ids, rules point to the copies, no booked places (see
     * Forms_Model_Form::prepareForCopy()). With the grants of the user: the read grant of the form (of its folder or
     * its owner record), for $persist the add grant of the folder of the copy - the owners of forms copy with
     * copyForm() (they checked the access). The files to acknowledge of the source may be copied by _storeFiles() when
     * the copy is saved (in this request).
     *
     * The copy of the form of an owner keeps its owner, so it is never saved here: it would be a second form of the
     * same owner, of which Tinebase keeps only one when the owner is saved (dependent record) - copyForm() sets the new
     * owner.
     *
     * @throws Tinebase_Exception_AccessDenied
     */
    public function copy(string $id, bool $persist): Tinebase_Record_Interface
    {
        /** @var Forms_Model_Form $copy */
        $copy = parent::copy($id, false);
        $this->trustFilesOfCopy($copy);
        if ($persist) {
            if ($copy->{Forms_Model_Form::FLD_OWNER_MODEL}) {
                throw new Tinebase_Exception_AccessDenied('The form of an owner is copied with copyForm()');
            }
            $copy = $this->create($copy);
        }
        return $copy;
    }

    /**
     * the files to acknowledge of a copied form (e.g. copied with its owner) may be copied by _storeFiles() when the
     * copy is saved in this request
     */
    public function trustFilesOfCopy(Forms_Model_Form $copy): void
    {
        foreach ($copy->{Forms_Model_Form::FLD_ITEMS} ?? [] as $item) {
            $config = $item->{Forms_Model_FormItem::FLD_CONFIG};
            $nodeId = is_array($config) ? ($config[Forms_ItemType_FileAck::CONFIG_NODE_ID] ?? null) : null;
            if (is_string($nodeId) && '' !== $nodeId) {
                $this->_trustedNodeIds[$nodeId] = true;
            }
        }
    }

    /**
     * copies a form with its items and choices (new ids, rules point to the copies, no booked places)
     *
     * The copy gets own copies of the files to acknowledge in the folder of its owner. For the owner: it checks the
     * access.
     *
     * @param string|Forms_Model_Form $form id or (not expanded) record
     * @return Forms_Model_Form the created copy
     */
    public function copyForm(
        $form,
        ?string $ownerModel,
        ?string $ownerId
    ): Forms_Model_Form {
        /** @var Forms_Model_Form $copy */
        $copy = $this->_asOwner(fn() => $this->copy(is_string($form) ? $form : $form->getId(), false));
        $copy->{Forms_Model_Form::FLD_OWNER_MODEL} = $ownerModel;
        $copy->{Forms_Model_Form::FLD_OWNER_ID} = $ownerId;
        return $this->_asOwner(fn() => $this->create($copy));
    }

    /**
     * stores the files to acknowledge (config node_id of file_ack items) in the folder of the owner: uploaded files
     * (temp file ids of this session) and files of other forms (e.g. of a copied form) get an own copy
     *
     * Without an owner (see Forms_Controller::getFileOwner()) the files stay where they are, uploaded files are not
     * possible. A file the form didn't have before has to be readable by the user (or come from copy()).
     *
     * @throws Tinebase_Exception_AccessDenied the user may not read the file
     * @throws Tinebase_Exception_SystemGeneric file not allowed / not found
     */
    protected function _storeFiles(Forms_Model_Form $form): void
    {
        $items = $form->{Forms_Model_Form::FLD_ITEMS};
        if (null === $items) {
            return;
        }
        if (!$items instanceof Tinebase_Record_RecordSet) {
            $items = new Tinebase_Record_RecordSet(Forms_Model_FormItem::class, $items);
            $form->{Forms_Model_Form::FLD_ITEMS} = $items;
        }

        $fs = Tinebase_FileSystem::getInstance();
        $translate = Tinebase_Translation::getTranslation(Forms_Config::APP_NAME);
        $owner = Forms_Controller::getFileOwner($form->{Forms_Model_Form::FLD_OWNER_MODEL});
        $storedNodeIds = $form->getId() ? $this->_getNodeIds($form->getId()) : [];

        foreach ($items as $item) {
            if (Forms_Model_FormItem::TYPE_FILE_ACK !== $item->{Forms_Model_FormItem::FLD_TYPE}) {
                continue;
            }
            $config = $item->{Forms_Model_FormItem::FLD_CONFIG};
            $nodeId = is_array($config) ? ($config[Forms_ItemType_FileAck::CONFIG_NODE_ID] ?? null) : null;
            if (!is_string($nodeId) || '' === $nodeId) {
                continue;
            }

            try {
                $node = $fs->get($nodeId);
            } catch (Tinebase_Exception_NotFound) {
                $node = null;
            }

            if ($node) {
                $path = $fs->getPathOfNode($node, true);
                if (!isset($storedNodeIds[$nodeId]) && !isset($this->_trustedNodeIds[$nodeId])) {
                    // a file chosen by the user: needs read access
                    $fs->checkPathACL(Tinebase_Model_Tree_Node_Path::createFromStatPath($path), 'get');
                }
                if (null === $owner) {
                    continue;
                }
                $folder = $owner->getFormsFileFolder($form, $item);
                if (dirname($path) === $folder) {
                    continue;
                }
                $newNode = $fs->copy($path, Forms_Controller_FormResponse::getFreePath($folder, basename($path)));
            } else {
                $tempFile = Tinebase_TempFile::getInstance()->getTempFile($nodeId);
                if (null === $owner || null === $tempFile) {
                    throw new Tinebase_Exception_SystemGeneric($translate->_('Please upload the file again.'));
                }
                if (!$owner->isFormsFileAllowed($tempFile, $item)) {
                    throw new Tinebase_Exception_SystemGeneric($translate->_('This type of file is not allowed.'));
                }
                $path = Forms_Controller_FormResponse::getFreePath(
                    $owner->getFormsFileFolder($form, $item),
                    (string)$tempFile->name
                );
                $newNode = $fs->copyTempfile($tempFile, $path);
            }

            $config[Forms_ItemType_FileAck::CONFIG_NODE_ID] = $newNode->getId();
            $config[Forms_ItemType_FileAck::CONFIG_FILE_NAME] = $newNode->name;
            $item->{Forms_Model_FormItem::FLD_CONFIG} = $config;
        }
    }

    /**
     * whether a file is a file to acknowledge of the form (for the access check of the owner)
     */
    public function referencesNode(string $formId, string $nodeId): bool
    {
        return isset($this->_getNodeIds($formId)[$nodeId]);
    }

    /**
     * @return array<string, true> node ids of the files to acknowledge of the stored form
     */
    protected function _getNodeIds(string $formId): array
    {
        $items = Forms_Controller_FormItem::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_FormItem::class, [
                ['field' => Forms_Model_FormItem::FLD_FORM_ID, 'operator' => 'equals', 'value' => $formId],
                ['field' => Forms_Model_FormItem::FLD_TYPE, 'operator' => 'equals',
                    'value' => Forms_Model_FormItem::TYPE_FILE_ACK],
            ], _options: [Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true])
        );
        $nodeIds = [];
        foreach ($items as $item) {
            $config = $item->{Forms_Model_FormItem::FLD_CONFIG};
            $nodeId = is_array($config) ? ($config[Forms_ItemType_FileAck::CONFIG_NODE_ID] ?? null) : null;
            if (is_string($nodeId) && '' !== $nodeId) {
                $nodeIds[$nodeId] = true;
            }
        }
        return $nodeIds;
    }
}
