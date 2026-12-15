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
 * uninitialization of Forms
 *
 * The uninstall of Forms itself needs nothing of its own: Tinebase removes the folders (containers), the configs and
 * the files of the app (the record attachments of forms and responses).
 *
 * @package     Forms
 * @subpackage  Setup
 */
class Forms_Setup_Uninitialize extends Setup_Uninitialize
{
    /**
     * another app is uninstalled: the forms it owns (e.g. EventManager_Model_Event) and the responses it owns (e.g.
     * EventManager_Model_Registration) are deleted with their questions, options and answers - without their owner
     * nobody can read them any more, and the answers are personal data
     *
     * Plain SQL: the controllers of Forms would ask the owner (its controller, its files), which isn't installed any
     * more. Also the modlog of the records (it has the old values of the answers) and the record attachments (files of
     * answers to a form of the app) are deleted. The models of Forms have no notes, relations, tags or custom fields,
     * and the forms of owners have no container (no content history).
     */
    public static function applicationUninstalled(Tinebase_Model_Application $app): void
    {
        $db = Tinebase_Core::getDb();
        $prefix = $app->name . '_';

        $ownerModels = [];
        foreach ([Forms_Model_Form::class, Forms_Model_FormResponse::class] as $model) {
            $select = $db->select()->distinct()->from(self::_getTable($model), [$model::FLD_OWNER_MODEL]);
            foreach ($db->fetchCol($select) as $ownerModel) {
                if (is_string($ownerModel) && str_starts_with($ownerModel, $prefix)) {
                    $ownerModels[$ownerModel] = $ownerModel;
                }
            }
        }
        if (count($ownerModels) === 0) {
            return;
        }
        $ownerModels = array_values($ownerModels);

        $formIds = self::_selectIds(Forms_Model_Form::class, Forms_Model_Form::FLD_OWNER_MODEL, $ownerModels);
        $responseIds = array_values(array_unique(array_merge(
            self::_selectIds(Forms_Model_FormResponse::class, Forms_Model_FormResponse::FLD_OWNER_MODEL, $ownerModels),
            self::_selectIds(Forms_Model_FormResponse::class, Forms_Model_FormResponse::FLD_FORM_ID, $formIds)
        )));
        $itemIds = self::_selectIds(Forms_Model_FormItem::class, Forms_Model_FormItem::FLD_FORM_ID, $formIds);
        $choiceIds = self::_selectIds(Forms_Model_Choice::class, Forms_Model_Choice::FLD_ITEM_ID, $itemIds);

        Setup_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' App ' . $app->name . ' uninstalled: deleting '
            . count($formIds) . ' forms and ' . count($responseIds) . ' responses of ' . implode(', ', $ownerModels));

        $localizationRecordId = Tinebase_Record_PropertyLocalization::FLD_RECORD_ID;
        $deletedIds = [
            Forms_Model_Form::class                 => $formIds,
            Forms_Model_FormItem::class             => $itemIds,
            Forms_Model_FormItemLocalization::class => self::_selectIds(
                Forms_Model_FormItemLocalization::class,
                $localizationRecordId,
                $itemIds
            ),
            Forms_Model_Choice::class               => $choiceIds,
            Forms_Model_ChoiceLocalization::class   => self::_selectIds(
                Forms_Model_ChoiceLocalization::class,
                $localizationRecordId,
                $choiceIds
            ),
            Forms_Model_FormResponse::class         => $responseIds,
            Forms_Model_Answer::class               => self::_selectIds(
                Forms_Model_Answer::class,
                Forms_Model_Answer::FLD_RESPONSE_ID,
                $responseIds
            ),
        ];
        foreach ([Forms_Model_Form::class, Forms_Model_FormResponse::class] as $model) {
            self::_deleteAttachments($model, $deletedIds[$model]);
        }
        foreach ($deletedIds as $model => $ids) {
            self::_deleteModlog($model, $ids);
        }

        self::_deleteIds(Forms_Model_Answer::class, Forms_Model_Answer::FLD_RESPONSE_ID, $responseIds);
        self::_deleteIds(Forms_Model_FormResponse::class, 'id', $responseIds);
        self::_deleteIds(Forms_Model_ChoiceLocalization::class, $localizationRecordId, $choiceIds);
        self::_deleteIds(Forms_Model_Choice::class, 'id', $choiceIds);
        self::_deleteIds(Forms_Model_FormItemLocalization::class, $localizationRecordId, $itemIds);
        self::_deleteIds(Forms_Model_FormItem::class, 'id', $itemIds);
        self::_deleteIds(Forms_Model_Form::class, 'id', $formIds);
    }

    /**
     * @param class-string<Tinebase_Record_Interface> $model
     */
    protected static function _getTable(string $model): string
    {
        return SQL_TABLE_PREFIX . $model::getConfiguration()->getTableName();
    }

    /**
     * @param class-string<Tinebase_Record_Interface> $model
     * @param string[] $values
     * @return string[] the ids of the records with one of the values in the column
     */
    protected static function _selectIds(string $model, string $column, array $values): array
    {
        $db = Tinebase_Core::getDb();
        $ids = [];
        foreach (array_chunk($values, 500) as $chunk) {
            $select = $db->select()->from(self::_getTable($model), ['id'])
                ->where($db->quoteIdentifier($column) . ' IN (?)', $chunk);
            $ids = array_merge($ids, $db->fetchCol($select));
        }
        return $ids;
    }

    /**
     * the modlog of the deleted records (it has their old values, e.g. of the answers)
     *
     * @param class-string<Tinebase_Record_Interface> $model
     * @param string[] $ids
     */
    protected static function _deleteModlog(string $model, array $ids): void
    {
        $db = Tinebase_Core::getDb();
        foreach (array_chunk($ids, 500) as $chunk) {
            $db->delete(
                SQL_TABLE_PREFIX . 'timemachine_modlog',
                $db->quoteInto($db->quoteIdentifier('record_type') . ' = ?', $model) . ' AND '
                    . $db->quoteInto($db->quoteIdentifier('record_id') . ' IN (?)', $chunk)
            );
        }
    }

    /**
     * the record attachments of the deleted records (the files of a form of the app and of the answers to it)
     *
     * @param class-string<Tinebase_Record_Interface> $model
     * @param string[] $ids
     */
    protected static function _deleteAttachments(string $model, array $ids): void
    {
        if (!Tinebase_Core::isFilesystemAvailable()) {
            return;
        }
        $attachments = Tinebase_FileSystem_RecordAttachments::getInstance();
        $fs = Tinebase_FileSystem::getInstance();
        foreach ($ids as $id) {
            $record = new $model(['id' => $id], true);
            try {
                if ($fs->isDir($attachments->getRecordAttachmentPath($record))) {
                    $attachments->deleteRecordAttachments($record);
                }
            } catch (Exception $e) {
                Tinebase_Exception::log($e);
            }
        }
    }

    /**
     * @param class-string<Tinebase_Record_Interface> $model
     * @param string[] $values
     */
    protected static function _deleteIds(string $model, string $column, array $values): void
    {
        $db = Tinebase_Core::getDb();
        foreach (array_chunk($values, 500) as $chunk) {
            $db->delete(self::_getTable($model), $db->quoteInto($db->quoteIdentifier($column) . ' IN (?)', $chunk));
        }
    }
}
