<?php

/**
 * tine Groupware
 *
 * @package     CrewScheduling
 * @subpackage  Setup
 * @license     https://www.gnu.org/licenses/agpl.html AGPL3
 * @copyright   Copyright (c) 2025 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 *
 * this is 2026.11 (ONLY!)
 */
class CrewScheduling_Setup_Update_19 extends Setup_Update_Abstract
{
    protected const RELEASE019_UPDATE000 = __CLASS__ . '::update000';
    protected const RELEASE019_UPDATE001 = __CLASS__ . '::update001';
    protected const RELEASE019_UPDATE002 = __CLASS__ . '::update002';
    protected const RELEASE019_UPDATE003 = __CLASS__ . '::update003';
    protected const RELEASE019_UPDATE004 = __CLASS__ . '::update004';


    static protected $_allUpdates = [
        self::PRIO_NORMAL_APP_STRUCTURE => [
            self::RELEASE019_UPDATE001          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update001',
            ],
        ],
        self::PRIO_NORMAL_APP_UPDATE        => [
            self::RELEASE019_UPDATE000          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update000',
            ],
            self::RELEASE019_UPDATE002          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update002',
            ],
            self::RELEASE019_UPDATE003          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update003',
            ],
            self::RELEASE019_UPDATE004          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update004',
            ],
        ],
    ];

    public function update000(): void
    {
        $this->addApplicationUpdate(CrewScheduling_Config::APP_NAME, '19.0', self::RELEASE019_UPDATE000);
    }

    public function update001(): void
    {
        Setup_SchemaTool::updateSchema([
            CrewScheduling_Model_EventTypeConfig::class,
        ]);
        $this->addApplicationUpdate(CrewScheduling_Config::APP_NAME, '19.1', self::RELEASE019_UPDATE001);
    }

    /**
     * remove the custom field "schedulingRole" of the lists (incl. its values) - not used anymore, the lists were
     * migrated to the required groups of the scheduling roles
     */
    public function update002(): void
    {
        if (! Tinebase_Core::isReplica()) {
            $cf = Tinebase_CustomField::getInstance()->getCustomFieldByNameAndApplication(
                Addressbook_Config::APP_NAME,
                'schedulingRole',
                Addressbook_Model_List::class
            );
            if ($cf) {
                Tinebase_CustomField::getInstance()->deleteCustomField($cf);
            }
        }
        $this->addApplicationUpdate(CrewScheduling_Config::APP_NAME, '19.2', self::RELEASE019_UPDATE002);
    }

    /**
     * replace the custom field "site" of the events by the event field event_site (Calendar): the values are copied
     * to event_site (if that is empty), the filters of favorites are replaced by an event_site filter, then the custom
     * field is removed incl. its values
     */
    public function update003(): void
    {
        $cf = Tinebase_CustomField::getInstance()->getCustomFieldByNameAndApplication(
            Calendar_Config::APP_NAME,
            'site',
            Calendar_Model_Event::class
        );
        if ($cf) {
            // on all instances: the values are copied with sql (no modlog) and favorites are not replicated
            $this->_copyEventSiteCustomFieldValues($cf);
            $this->_replaceEventSiteCustomFieldFilters($cf);
            if (! Tinebase_Core::isReplica()) {
                Tinebase_CustomField::getInstance()->deleteCustomField($cf);
            }
        }
        $this->addApplicationUpdate(CrewScheduling_Config::APP_NAME, '19.3', self::RELEASE019_UPDATE003);
    }

    protected function _copyEventSiteCustomFieldValues(Tinebase_Model_CustomField_Config $cf): void
    {
        $events = SQL_TABLE_PREFIX . Calendar_Model_Event::TABLE_NAME;
        $customfields = SQL_TABLE_PREFIX . 'customfield';
        $contacts = SQL_TABLE_PREFIX . 'addressbook';
        // only existing contacts - the value might point to a contact that was purged
        $count = $this->_db->query('UPDATE ' . $events . ' e'
            . ' JOIN ' . $customfields . ' cf ON cf.record_id = e.id AND cf.customfield_id = '
            . $this->_db->quote($cf->getId())
            . ' JOIN ' . $contacts . ' c ON c.id = cf.value'
            . ' SET e.event_site = cf.value'
            . ' WHERE e.event_site IS NULL')->rowCount();

        if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
            Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                . ' Copied the site custom field to event_site of ' . $count . ' events');
        }
    }

    protected function _replaceEventSiteCustomFieldFilters(Tinebase_Model_CustomField_Config $cf): void
    {
        $filterIds = $this->_db->query('SELECT id FROM ' . SQL_TABLE_PREFIX . 'filter WHERE is_deleted = 0 AND '
            . $this->_db->quoteIdentifier('filters') . ' LIKE '
            . $this->_db->quote('%"cfId":"' . $cf->getId() . '"%'))->fetchAll(Zend_Db::FETCH_COLUMN, 0);
        if (empty($filterIds)) {
            return;
        }

        $persistentFilters = Tinebase_PersistentFilter::getInstance();
        $aclChecks = $persistentFilters->doContainerACLChecks(false);
        try {
            foreach ($filterIds as $filterId) {
                try {
                    $favorite = $persistentFilters->get($filterId);
                    $changed = false;
                    foreach ($favorite->filters->getFilter('customfield', true, true) as $cfFilter) {
                        $value = $cfFilter->getValue();
                        if (($value['cfId'] ?? null) !== $cf->getId()) {
                            continue;
                        }
                        $cfFilter->getParent()->addFilter(new Tinebase_Model_Filter_ForeignId(
                            'event_site',
                            'definedBy?condition=and&setOperator=oneOf',
                            $value['value'],
                            [
                                'controller'  => Addressbook_Controller_Contact::class,
                                'filtergroup' => Addressbook_Model_ContactFilter::class,
                            ]
                        ));
                        $cfFilter->getParent()->removeFilter($cfFilter);
                        $changed = true;
                    }
                    if ($changed) {
                        $persistentFilters->update($favorite);
                    }
                } catch (Exception $e) {
                    // a broken favorite must not stop the update
                    Tinebase_Exception::log($e);
                }
            }
        } finally {
            $persistentFilters->doContainerACLChecks($aclChecks);
        }
    }

    /**
     * repair the event_ref of poll replies to recur instances that don't match the events of the poll any longer
     *
     * the event_ref of a recur instance is "<base_event_id>/<recurid>", but replies were stored with
     * - "null/<recurid>": logged-in participants without the read grant of the event calendar got the recur
     *   instances without base_event_id
     * - "fakeid<base_event_id>/<timestamp>" or the id of a recur exception: anonymous users got the recur instances
     *   without recurid (2025.11) - the fakeid stays in the reply when the instance becomes a recur exception later
     *
     * the refs are computed again from the events of the poll. If the participant answered the event with the correct
     * ref, too, the most recently modified reply is kept and the others are deleted. A poll that can't be repaired
     * (e.g. broken event data) is logged and skipped - it must not block the update of the instance.
     */
    public function update004(): void
    {
        $db = $this->_db;
        $refCol = $db->quoteIdentifier('r.' . CrewScheduling_Model_PollReply::FLD_EVENT_REF);

        $legacyRefConditions = array_map(
            fn(string $pattern) => $refCol . ' LIKE ' . $db->quote($pattern),
            ['null/%', 'undefined/%', '/%', 'fakeid%']
        );
        $legacyRefConditions[] = $db->quoteIdentifier('e.recurid') . ' IS NOT NULL AND '
            . $db->quoteIdentifier('e.recurid') . ' <> ' . $db->quote('');

        $pollIds = $this->_selectPollReplies([CrewScheduling_Model_PollParticipant::FLD_POLL])
            ->distinct()
            ->joinLeft(['e' => SQL_TABLE_PREFIX . 'cal_events'], $db->quoteIdentifier('e.id') . ' = ' . $refCol, [])
            ->where(implode(' OR ', $legacyRefConditions))
            ->query()->fetchAll(Zend_Db::FETCH_COLUMN);

        $oldAdbAcl = Addressbook_Controller_Contact::getInstance()->doContainerACLChecks(false);
        $oldCalAcl = Calendar_Controller_Event::getInstance()->doContainerACLChecks(false);
        $aclRaii = new Tinebase_RAII(function () use ($oldAdbAcl, $oldCalAcl) {
            Addressbook_Controller_Contact::getInstance()->doContainerACLChecks($oldAdbAcl);
            Calendar_Controller_Event::getInstance()->doContainerACLChecks($oldCalAcl);
        });

        $repaired = 0;
        $deleted = [];
        foreach ($pollIds as $pollId) {
            try {
                $repaired += $this->_repairPollReplyEventRefs($pollId, $deleted);
            } catch (Throwable $e) {
                if (! Tinebase_TransactionManager::getInstance()->hasOpenTransactions()) {
                    // the transaction of the update was rolled back - with the repairs of the polls before
                    throw $e;
                }
                Tinebase_Core::getLogger()->warn(__METHOD__ . '::' . __LINE__
                    . ' Could not repair the event_ref of the replies of poll ' . $pollId . ' - skipped');
                Tinebase_Exception::log($e);
            }
        }
        unset($aclRaii);

        if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
            Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' Repaired event_ref of ' . $repaired
                . ' poll replies, deleted ' . count($deleted) . ' superseded poll replies: ' . implode(', ', $deleted));
        }

        $this->addApplicationUpdate(CrewScheduling_Config::APP_NAME, '19.4', self::RELEASE019_UPDATE004);
    }

    /**
     * the not deleted poll replies (alias r) joined with their participants (alias p)
     */
    protected function _selectPollReplies(array $participantColumns): Zend_Db_Select
    {
        return $this->_db->select()
            ->from(['r' => SQL_TABLE_PREFIX . CrewScheduling_Model_PollReply::TABLE_NAME], [])
            ->join(
                ['p' => SQL_TABLE_PREFIX . CrewScheduling_Model_PollParticipant::TABLE_NAME],
                $this->_db->quoteIdentifier('p.id') . ' = '
                    . $this->_db->quoteIdentifier('r.' . CrewScheduling_Model_PollReply::FLD_POLL_PARTICIPANT_ID),
                $participantColumns
            )
            ->where($this->_db->quoteIdentifier('r.is_deleted') . ' = 0');
    }

    /**
     * @param string $pollId
     * @param string[] $deleted the ids of the superseded replies are added
     * @return int the number of repaired replies
     */
    protected function _repairPollReplyEventRefs(string $pollId, array &$deleted): int
    {
        $pollCtrl = CrewScheduling_Controller_Poll::getInstance();
        try {
            $poll = $pollCtrl->get($pollId, _aclProtect: false);
        } catch (Tinebase_Exception_NotFound) {
            return 0; // deleted poll
        }

        $validRefs = [];
        $refByLegacyRef = [];
        /** @var Calendar_Model_Event $event */
        foreach ($pollCtrl->getEventsForPoll($poll) as $event) {
            $ref = CrewScheduling_Model_PollReply::getEventRef($event);
            $validRefs[$ref] = true;
            if ($event->recurid) {
                $refByLegacyRef[$event->getId()] = $ref;
                // the fakeid of the computed instance: also for a recur exception that was created after the reply
                // (Calendar_Model_Rrule::addRecurrence() takes the dtstart, the original one of moved exceptions)
                $refByLegacyRef['fakeid' . $event->base_event_id . '/'
                    . $event->getOriginalDtStart()->getTimestamp()] = $ref;
                foreach (['null/', 'undefined/', '/'] as $prefix) {
                    $refByLegacyRef[$prefix . $event->recurid] = $ref;
                }
            }
        }

        // participant => event ref => replies to that event
        $repliesByEvent = [];
        $replies = $this->_selectPollReplies([])
            ->columns([
                'id',
                CrewScheduling_Model_PollReply::FLD_POLL_PARTICIPANT_ID,
                CrewScheduling_Model_PollReply::FLD_EVENT_REF,
                'creation_time',
                'last_modified_time',
            ], 'r')
            ->where(
                $this->_db->quoteIdentifier('p.' . CrewScheduling_Model_PollParticipant::FLD_POLL) . ' = ?',
                $pollId
            )
            ->query()->fetchAll(Zend_Db::FETCH_ASSOC);
        foreach ($replies as $reply) {
            $storedRef = $reply[CrewScheduling_Model_PollReply::FLD_EVENT_REF];
            $ref = isset($validRefs[$storedRef]) ? $storedRef : ($refByLegacyRef[$storedRef] ?? null);
            if (null !== $ref) {
                $repliesByEvent[$reply[CrewScheduling_Model_PollReply::FLD_POLL_PARTICIPANT_ID]][$ref][] = $reply;
            }
        }

        /** @var Tinebase_Backend_Sql $replyBackend */
        $replyBackend = CrewScheduling_Controller_PollReply::getInstance()->getBackend();
        $repaired = 0;
        foreach ($repliesByEvent as $repliesByRef) {
            foreach ($repliesByRef as $ref => $eventReplies) {
                $ref = (string)$ref;
                $hasRef = fn(array $reply) => $reply[CrewScheduling_Model_PollReply::FLD_EVENT_REF] === $ref;
                // the most recently modified reply wins (the poll status is last-write-wins), on the same time the
                // one with the correct ref (the reply the poll shows now)
                usort($eventReplies, fn(array $a, array $b) => strcmp(
                    (string)($b['last_modified_time'] ?: $b['creation_time']),
                    (string)($a['last_modified_time'] ?: $a['creation_time'])
                ) ?: ($hasRef($b) <=> $hasRef($a)) ?: strcmp($a['id'], $b['id']));
                $winner = array_shift($eventReplies);
                if ($eventReplies) {
                    $loserIds = array_column($eventReplies, 'id');
                    array_push($deleted, ...$loserIds);
                    // like a delete of the controller, but without modlog
                    $replyBackend->softDelete($loserIds);
                }
                if (! $hasRef($winner)) {
                    $this->_db->update(
                        SQL_TABLE_PREFIX . CrewScheduling_Model_PollReply::TABLE_NAME,
                        [CrewScheduling_Model_PollReply::FLD_EVENT_REF => $ref],
                        $this->_db->quoteInto($this->_db->quoteIdentifier('id') . ' = ?', $winner['id'])
                    );
                    ++$repaired;
                }
            }
        }

        return $repaired;
    }
}
