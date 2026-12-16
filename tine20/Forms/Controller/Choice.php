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
 * controller for the choices of a form item
 *
 * the records are read / written through their owner (e.g. an event or a registration), which checks its access
 * rights - any other access gets nothing (see Forms_Controller_OwnedRecordTrait). The models expose no generic json
 * api.
 *
 * @package     Forms
 * @subpackage  Controller
 */
class Forms_Controller_Choice extends Tinebase_Controller_Record_Abstract
{
    /** @use Tinebase_Controller_SingletonTrait<Forms_Controller_Choice> */
    use Tinebase_Controller_SingletonTrait;
    use Forms_Controller_OwnedRecordTrait;

    /**
     * the constructor
     *
     * don't use the constructor. use the singleton
     */
    protected function __construct()
    {
        $this->_applicationName = Forms_Config::APP_NAME;
        $this->_modelName = Forms_Model_Choice::class;
        $this->_backend = new Tinebase_Backend_Sql([
            Tinebase_Backend_Sql::MODEL_NAME    => Forms_Model_Choice::class,
            Tinebase_Backend_Sql::TABLE_NAME    => Forms_Model_Choice::TABLE_NAME,
            Tinebase_Backend_Sql::MODLOG_ACTIVE => true,
        ]);
        $this->_purgeRecords = false;
    }

    /**
     * booked places are only maintained by reservePlaces() / releasePlaces() (the backend skips them on update)
     */
    protected function _inspectBeforeCreate(Tinebase_Record_Interface $_record)
    {
        parent::_inspectBeforeCreate($_record);
        $_record->{Forms_Model_Choice::FLD_BOOKED_PLACES} = 0;
    }

    /**
     * books one place of each choice - atomic, a full choice is not booked
     *
     * every chosen choice is counted, also without a limit (total_places empty)
     *
     * @param string[] $choiceIds
     * @param bool $ignoreLimit book also if the choice is full (e.g. an admin changes a response)
     * @return string[] ids of the choices that are full (nothing booked for them)
     */
    public function reservePlaces(array $choiceIds, bool $ignoreLimit = false): array
    {
        return $this->bookPlaces($choiceIds, [], $ignoreLimit);
    }

    /**
     * releases one place of each choice
     *
     * @param string[] $choiceIds
     */
    public function releasePlaces(array $choiceIds): void
    {
        $this->bookPlaces([], $choiceIds);
    }

    /**
     * books one place of each choice to reserve and releases one of each choice to release - in one pass in the order
     * of the ids: the rows are always locked in the same order, also when a response changes its choices (it books the
     * new ones and releases the old ones), so two responses don't deadlock
     *
     * a choice in both lists stays as it is
     *
     * @param string[] $reserveIds
     * @param string[] $releaseIds
     * @param bool $ignoreLimit book also if the choice is full (e.g. an admin changes a response)
     * @return string[] ids of the choices to reserve that are full (nothing booked for them)
     */
    public function bookPlaces(array $reserveIds, array $releaseIds, bool $ignoreLimit = false): array
    {
        $reserve = array_flip(self::_sortedIds($reserveIds));
        $release = array_flip(self::_sortedIds($releaseIds));
        $db = Tinebase_Core::getDb();
        $booked = $db->quoteIdentifier(Forms_Model_Choice::FLD_BOOKED_PLACES);
        $total = $db->quoteIdentifier(Forms_Model_Choice::FLD_TOTAL_PLACES);

        $full = [];
        foreach (self::_sortedIds(array_merge(array_keys($reserve), array_keys($release))) as $choiceId) {
            if (isset($reserve[$choiceId]) === isset($release[$choiceId])) {
                continue;
            }
            $where = [$db->quoteInto($db->quoteIdentifier('id') . ' = ?', $choiceId)];
            if (isset($release[$choiceId])) {
                $db->update(
                    SQL_TABLE_PREFIX . Forms_Model_Choice::TABLE_NAME,
                    [Forms_Model_Choice::FLD_BOOKED_PLACES => new Zend_Db_Expr(
                        'CASE WHEN ' . $booked . ' > 0 THEN ' . $booked . ' - 1 ELSE 0 END'
                    )],
                    $where
                );
                continue;
            }
            if (!$ignoreLimit) {
                $where[] = '(' . $total . ' IS NULL OR ' . $booked . ' < ' . $total . ')';
            }
            $count = $db->update(
                SQL_TABLE_PREFIX . Forms_Model_Choice::TABLE_NAME,
                [Forms_Model_Choice::FLD_BOOKED_PLACES => new Zend_Db_Expr($booked . ' + 1')],
                $where
            );
            if (0 === $count) {
                $full[] = $choiceId;
            }
        }
        return $full;
    }

    /**
     * locks the rows of the choices (SELECT ... FOR UPDATE) in the order of the ids, like bookPlaces()
     *
     * Call it as the first statement of the transaction that books the places, before a read creates the read view of
     * the transaction. Otherwise MariaDB (innodb_snapshot_isolation, REPEATABLE READ) refuses to book a choice that
     * another transaction changed after that read ("1020 Record has changed since last read") - also every send that
     * waits for the row lock of another send booking the same choice. Locked first, the send waits before its first
     * read and then reads the committed counts.
     *
     * @param string[] $choiceIds
     */
    public function lockPlaces(array $choiceIds): void
    {
        $db = Tinebase_Core::getDb();
        foreach (self::_sortedIds($choiceIds) as $choiceId) {
            $db->select()
                ->forUpdate(true)
                ->from(SQL_TABLE_PREFIX . Forms_Model_Choice::TABLE_NAME, ['id'])
                ->where($db->quoteIdentifier('id') . ' = ?', $choiceId)
                ->query()
                ->fetchAll();
        }
    }

    /**
     * the ids once and sorted: the rows of the choices are always locked in the same order
     *
     * @param string[] $choiceIds
     * @return string[]
     */
    protected static function _sortedIds(array $choiceIds): array
    {
        $ids = array_values(array_unique(array_map('strval', $choiceIds)));
        sort($ids, SORT_STRING);
        return $ids;
    }

    /**
     * counts the booked places of the choices of a form again from the answers
     *
     * @return array<string, array{0: int, 1: int}> choice id => [booked places before, booked places now] of the
     *  choices whose count changed
     */
    public function recountPlaces(string $formId): array
    {
        $items = Forms_Controller_FormItem::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_FormItem::class, [
                ['field' => Forms_Model_FormItem::FLD_FORM_ID, 'operator' => 'equals', 'value' => $formId],
            ], _options: [Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true])
        );
        if (0 === $items->count()) {
            return [];
        }
        $choices = $this->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_Choice::class, [
            ['field' => Forms_Model_Choice::FLD_ITEM_ID, 'operator' => 'in', 'value' => $items->getArrayOfIds()],
        ], _options: [Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true]));
        $answers = Forms_Controller_Answer::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Forms_Model_Answer::class, [
                ['field' => Forms_Model_Answer::FLD_ITEM_ID, 'operator' => 'in', 'value' => $items->getArrayOfIds()],
            ], _options: [Tinebase_Model_Filter_FilterGroup::IGNORE_ACL => true])
        );

        $counts = array_fill_keys($choices->getArrayOfIds(), 0);
        foreach ($answers as $answer) {
            foreach (Forms_ItemType_SingleChoice::getChosenIds($answer) as $choiceId) {
                if (isset($counts[$choiceId])) {
                    $counts[$choiceId]++;
                }
            }
        }

        $db = Tinebase_Core::getDb();
        $changed = [];
        foreach ($choices as $choice) {
            $before = (int)$choice->{Forms_Model_Choice::FLD_BOOKED_PLACES};
            if ($before === $counts[$choice->getId()]) {
                continue;
            }
            $db->update(
                SQL_TABLE_PREFIX . Forms_Model_Choice::TABLE_NAME,
                [Forms_Model_Choice::FLD_BOOKED_PLACES => $counts[$choice->getId()]],
                $db->quoteInto($db->quoteIdentifier('id') . ' = ?', $choice->getId())
            );
            $changed[$choice->getId()] = [$before, $counts[$choice->getId()]];
        }
        return $changed;
    }
}
