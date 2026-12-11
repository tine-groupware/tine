<?php declare(strict_types=1);

/**
 * Poll controller for CrewScheduling application
 *
 * @package     CrewScheduling
 * @subpackage  Controller
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiß <c.cweiss@metaways.de>
 * @copyright   Copyright (c) 2025 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

use Tinebase_Model_Filter_Abstract as TMFA;

/**
 * Poll controller class for CrewScheduling application
 *
 * @package     CrewScheduling
 * @subpackage  Controller
 *
 * @method CrewScheduling_Model_Poll create(Tinebase_Record_Interface $_record, $_duplicateCheck = true)
 */
class CrewScheduling_Controller_Poll extends Tinebase_Controller_Record_Abstract implements
    Felamimail_Controller_MassMailingPluginInterface
{
    /** @use Tinebase_Controller_SingletonTrait<CrewScheduling_Controller_Poll> */
    use Tinebase_Controller_SingletonTrait;

    /**
     * @var array contains polls cached e. g. during prepareMassMailingMessage
     */
    protected $_cachedPolls = [];

    /**
     * the constructor
     *
     * don't use the constructor. use the singleton
     */
    protected function __construct()
    {
        $this->_applicationName = CrewScheduling_Config::APP_NAME;
        $this->_backend = new Tinebase_Backend_Sql([
            Tinebase_Backend_Sql_Abstract::MODEL_NAME => CrewScheduling_Model_Poll::class,
            Tinebase_Backend_Sql_Abstract::TABLE_NAME => CrewScheduling_Model_Poll::TABLE_NAME,
            Tinebase_Backend_Sql_Abstract::MODLOG_ACTIVE => true,
        ]);
        $this->_modelName = CrewScheduling_Model_Poll::class;
        $this->_purgeRecords = false;
        $this->_doContainerACLChecks = true;
    }

    /**
     * Removes containers where current user has no access to
     *
     * @param Tinebase_Model_Filter_FilterGroup $_filter
     * @param string $_action get|update
     */
    public function checkFilterACL(Tinebase_Model_Filter_FilterGroup $_filter, $_action = self::ACTION_GET)
    {
        if (!$this->_doContainerACLChecks) {
            return;
        }

        // for GET we do not need to check filter acl
        if (self::ACTION_GET === $_action) {
            return;
        }

        parent::checkFilterACL($_filter, CrewScheduling_Model_SchedulingRoleGrants::MANAGE_POLL);
    }


    protected function _checkGrant($_record, $_action, $_throw = TRUE, $_errorMessage = 'No Permission.', $_oldRecord = NULL)
    {
        if (!$this->_doContainerACLChecks) {
            return true;
        }

        // everybody can GET
        if (self::ACTION_GET === $_action) {
            return true;
        }

        return parent::_checkGrant($_record, CrewScheduling_Model_SchedulingRoleGrants::MANAGE_POLL, $_throw, $_errorMessage, $_oldRecord);
    }

    public function getEventsForPoll(CrewScheduling_Model_Poll $poll, array $additionalFilters = []): Tinebase_Record_RecordSet
    {
        $schedulingRoleId = $poll->getIdFromProperty(CrewScheduling_Model_Poll::FLD_SCHEDULING_ROLE);
        $from = $poll->{CrewScheduling_Model_Poll::FLD_FROM}->getClone();
        $from->hasTime(true);
        $from->setTime(0, 0);
        $until = $poll->{CrewScheduling_Model_Poll::FLD_UNTIL}->getClone();
        $until->hasTime(true);
        $until->setTime(23, 59, 59);

        $oldDoAcl = Calendar_Controller_Event::getInstance()->doContainerACLChecks(false);
        $aclRaii = new Tinebase_RAII(fn() => Calendar_Controller_Event::getInstance()->doContainerACLChecks($oldDoAcl));

        $result = Calendar_Controller_Event::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(Calendar_Model_Event::class, array_merge([
            [TMFA::FIELD => 'period', TMFA::OPERATOR => 'within', TMFA::VALUE => [
                'from' => $from->getClone(),
                'until' => $until->getClone(),
            ]],
            [TMFA::FIELD => 'class', TMFA::OPERATOR => 'notin', TMFA::VALUE => ['PRIVATE']],
            [
                Tinebase_Model_Filter_FilterGroup::CONDITION => Tinebase_Model_Filter_FilterGroup::CONDITION_OR,
                Tinebase_Model_Filter_FilterGroup::FILTERS => [
                    [TMFA::FIELD => CrewScheduling_Config::EVENT_ROLES_CONFIGS, TMFA::OPERATOR => 'definedBy', TMFA::VALUE => [
                        [TMFA::FIELD => CrewScheduling_Model_EventRoleConfig::FLD_ROLE, TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => $schedulingRoleId],
                    ]],
                    [
                        Tinebase_Model_Filter_FilterGroup::CONDITION => Tinebase_Model_Filter_FilterGroup::CONDITION_AND,
                        Tinebase_Model_Filter_FilterGroup::FILTERS => [
                            [TMFA::FIELD => CrewScheduling_Config::EVENT_ROLES_CONFIGS, TMFA::OPERATOR => 'definedBy', TMFA::VALUE => [
                                [TMFA::FIELD => 'id', TMFA::OPERATOR => 'equals', TMFA::VALUE => null],
                            ]],
                            [TMFA::FIELD => 'event_types', TMFA::OPERATOR => 'definedBy', TMFA::VALUE => [
                                [TMFA::FIELD => Calendar_Model_EventTypes::FLD_EVENT_TYPE, TMFA::OPERATOR => 'definedBy', TMFA::VALUE => [
                                    [TMFA::FIELD => CrewScheduling_Config::CS_ROLE_CONFIGS, TMFA::OPERATOR => 'definedBy', TMFA::VALUE => [
                                        [TMFA::FIELD => CrewScheduling_Model_EventTypeConfig::FLD_SCHEDULING_ROLE, TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => $schedulingRoleId],
                                    ]],
                                ]],
                            ]],
                        ],
                    ],
                ],
            ],
            [
                Tinebase_Model_Filter_FilterGroup::CONDITION => Tinebase_Model_Filter_FilterGroup::CONDITION_AND,
                Tinebase_Model_Filter_FilterGroup::FILTERS => $additionalFilters,
            ],
        ],
            $poll->{CrewScheduling_Model_Poll::FLD_SITES} !== null && $poll->{CrewScheduling_Model_Poll::FLD_SITES}->count() ? [
                [TMFA::FIELD => 'event_site', TMFA::OPERATOR => 'in', TMFA::VALUE => $poll->{CrewScheduling_Model_Poll::FLD_SITES}->getIdFromProperty(CrewScheduling_Model_PollSite::FLD_SITE)]
            ]: [],
            $poll->{CrewScheduling_Model_Poll::FLD_EVENT_TYPES} !== null && $poll->{CrewScheduling_Model_Poll::FLD_EVENT_TYPES}->count() ? [
                [TMFA::FIELD => 'event_types', TMFA::OPERATOR => 'definedBy', TMFA::VALUE => [
                    [TMFA::FIELD => Calendar_Model_EventTypes::FLD_EVENT_TYPE, TMFA::OPERATOR => 'definedBy?condition=and&setOperator=oneOf', TMFA::VALUE => [
                        [TMFA::FIELD => ':id', TMFA::OPERATOR => 'in', TMFA::VALUE => $poll->{CrewScheduling_Model_Poll::FLD_EVENT_TYPES}->getIdFromProperty(CrewScheduling_Model_PollEventType::FLD_EVENT_TYPE)],
                    ]]
                ]]
            ] : []
        )));

        $expander = new Tinebase_Record_Expander(Calendar_Model_Event::class, [
            Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                'event_site' => [],
                'event_types' => [
                    Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                        'event_type' => []
                    ]
                ]
            ],
        ]);
        $expander->expand($result);

        Calendar_Model_Rrule::mergeRecurrenceSet($result, $from, $until);
        /** @var Calendar_Model_Event $event */
        foreach ($result as $event) {
            if ($event->dtend->isEarlier($from) || $event->dtstart->isLater($until)) {
                $result->removeById($event->getId());
            }
        }

        unset($aclRaii);

        // check grants, sanitize event properties
        if (null === Tinebase_Core::getUser() || Tinebase_User::SYSTEM_USER_ANONYMOUS === Tinebase_Core::getUser()->accountLoginName) {
            $toClean = $result;
            $result = new Tinebase_Record_RecordSet(Calendar_Model_Event::class);
        } else {
            $toClean = new Tinebase_Record_RecordSet(Calendar_Model_Event::class);
            foreach ($result as $event) {
                // check a clone: without the read grant checkGrant() reduces the event to its free/busy properties,
                // but cleanEventForUnpriviledgedAccess() needs the original properties (summary, base_event_id, ...)
                $hasGrant = Calendar_Controller_Event::getInstance()
                    ->checkGrant(clone $event, Tinebase_Controller_Record_Abstract::ACTION_GET, _throw: false);
                if (!$hasGrant) {
                    $toClean->addRecord($event);
                }
            }
            $result->removeRecords($toClean);
        }

        /** @var Calendar_Model_Event $event */
        foreach ($toClean as $event) {
            $result->addRecord(static::cleanEventForUnpriviledgedAccess($event, [$schedulingRoleId => true]));
        }

        return $result;
    }

    /**
     * get all active polls the given participant takes part in
     *
     * a poll is active while it is not closed and its deadline has not passed
     *
     * @param CrewScheduling_Model_PollParticipant $participant
     * @param bool $onlyManagedPolls only polls the current user has the manage_poll grant for (admin mode)
     * @return array each entry contains: id, participantId, description, from, until, deadline
     */
    public function getActivePollsForParticipant(CrewScheduling_Model_PollParticipant $participant, bool $onlyManagedPolls = false): array
    {
        $participantIdByPoll = [];
        /** @var CrewScheduling_Model_PollParticipant $pollParticipant */
        foreach ($this->_getParticipantsOfSameContact($participant) as $pollParticipant) {
            $participantIdByPoll[$pollParticipant->getIdFromProperty(CrewScheduling_Model_PollParticipant::FLD_POLL)] = $pollParticipant->getId();
        }

        $userTimezone = Tinebase_Core::getUserTimezone();

        $result = [];
        /** @var CrewScheduling_Model_Poll $poll */
        foreach ($this->_getPolls(array_keys($participantIdByPoll), $onlyManagedPolls) as $poll) {
            if ($poll->isClosed()) {
                continue;
            }
            $poll->setTimezone($userTimezone);
            // serialize like the poll json (ISO8601LONG in the users timezone) so the client formats them consistently
            $result[] = [
                'id' => $poll->getId(),
                'participantId' => $participantIdByPoll[$poll->getId()],
                'description' => $poll->description,
                'from' => $poll->from->format(Tinebase_Record_Abstract::ISO8601LONG),
                'until' => $poll->until->format(Tinebase_Record_Abstract::ISO8601LONG),
                'deadline' => $poll->deadline->format(Tinebase_Record_Abstract::ISO8601LONG),
            ];
        }

        usort($result, fn(array $a, array $b): int => strcmp($a['deadline'], $b['deadline']));

        return $result;
    }

    /**
     * get the participant's replies to the given poll's events from other polls
     *
     * a suggested reply is the participant's most recently modified reply (in any other poll)
     * to an event that is part of the given poll
     *
     * suggestions are returned for every event of the given poll the participant has answered in
     * another poll, regardless of whether the event was already answered in the given poll.
     * Replies with the "NEEDS-ACTION" status are treated as no response and are not offered.
     *
     * @param CrewScheduling_Model_PollParticipant $participant
     * @param Tinebase_Record_RecordSet $events the events of the current poll
     * @param bool $onlyManagedPolls only replies from polls the current user has the manage_poll grant for (admin mode)
     * @return array map of event_ref => list of ['status' => string, 'pollId' => string, 'roleKey' => ?string, 'roleName' => ?string, 'roleColor' => ?string],
     *               one entry per distinct scheduling role (most recently modified reply per role), most recently modified first
     */
    public function getSuggestedRepliesForParticipant(
        CrewScheduling_Model_PollParticipant $participant,
        Tinebase_Record_RecordSet $events,
        bool $onlyManagedPolls = false
    ): array {
        $pollEventRefs = [];
        /** @var Calendar_Model_Event $event */
        foreach ($events as $event) {
            $pollEventRefs[] = CrewScheduling_Model_PollReply::getEventRef($event);
        }

        $pollIdByParticipant = [];
        /** @var CrewScheduling_Model_PollParticipant $pollParticipant */
        foreach ($this->_getParticipantsOfSameContact($participant) as $pollParticipant) {
            if ($pollParticipant->getId() !== $participant->getId()) {
                $pollIdByParticipant[$pollParticipant->getId()] = $pollParticipant->getIdFromProperty(CrewScheduling_Model_PollParticipant::FLD_POLL);
            }
        }
        if (empty($pollEventRefs) || empty($pollIdByParticipant)) {
            return [];
        }

        // only the replies to the events of the current poll - a participant may have answered a lot of other events
        $replies = CrewScheduling_Controller_PollReply::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(CrewScheduling_Model_PollReply::class, [
                [TMFA::FIELD => CrewScheduling_Model_PollReply::FLD_POLL_PARTICIPANT_ID, TMFA::OPERATOR => 'in', TMFA::VALUE => array_keys($pollIdByParticipant)],
                [TMFA::FIELD => CrewScheduling_Model_PollReply::FLD_EVENT_REF, TMFA::OPERATOR => 'in', TMFA::VALUE => array_values(array_unique($pollEventRefs))],
            ])
        );
        // a "NEEDS-ACTION" reply means the participant has not actually answered, so it is not offered as a suggestion
        $replies = $replies->filter(fn(CrewScheduling_Model_PollReply $reply) =>
            $reply->{CrewScheduling_Model_PollReply::FLD_STATUS} !== Calendar_Model_Attender::STATUS_NEEDSACTION);
        if (0 === $replies->count()) {
            return [];
        }

        // look up the polls (and their scheduling roles) of the matching replies only, so the client can show which role the answer was for
        $sourcePollIds = array_values(array_unique(array_map(
            fn(CrewScheduling_Model_PollReply $reply) => $pollIdByParticipant[$reply->getIdFromProperty(CrewScheduling_Model_PollReply::FLD_POLL_PARTICIPANT_ID)],
            $replies->asArray()
        )));
        $roleByPoll = $this->_getSchedulingRoleInfoByPoll($this->_getPolls($sourcePollIds, $onlyManagedPolls));

        // (event_ref, roleKey) => ['status' => ..., 'pollId' => ..., 'roleKey' => ..., 'roleName' => ..., 'roleColor' => ..., 'modified' => ...]
        // keep the most recently modified reply per (event, role)
        $byRefRole = [];
        /** @var CrewScheduling_Model_PollReply $reply */
        foreach ($replies as $reply) {
            $pollId = $pollIdByParticipant[$reply->getIdFromProperty(CrewScheduling_Model_PollReply::FLD_POLL_PARTICIPANT_ID)];
            if (!isset($roleByPoll[$pollId])) {
                // poll not visible for the current user (admin mode)
                continue;
            }
            $ref = (string)$reply->{CrewScheduling_Model_PollReply::FLD_EVENT_REF};
            $role = $roleByPoll[$pollId];
            $roleKey = $role['roleKey'];
            $groupKey = $ref . "\0" . ($roleKey ?? '__no_role__');
            // a just-created reply has no last_modified_time, so fall back to creation_time
            $modified = $reply->last_modified_time ?: $reply->creation_time;
            $modifiedKey = $modified ? (is_object($modified) ? $modified->format('Y-m-d H:i:s') : (string)$modified) : '';
            if (!isset($byRefRole[$groupKey]) || $modifiedKey > $byRefRole[$groupKey]['modified']) {
                $byRefRole[$groupKey] = [
                    'ref' => $ref,
                    'status' => $reply->{CrewScheduling_Model_PollReply::FLD_STATUS},
                    'pollId' => $pollId,
                    'roleKey' => $roleKey,
                    'roleName' => $role['roleName'],
                    'roleColor' => $role['roleColor'],
                    'modified' => $modifiedKey,
                ];
            }
        }

        // group the per-(event, role) entries by event, most recently modified first
        $byRef = [];
        foreach ($byRefRole as $data) {
            $byRef[$data['ref']][] = $data;
        }

        $result = [];
        foreach ($byRef as $ref => $entries) {
            usort($entries, fn(array $a, array $b): int => strcmp($b['modified'], $a['modified']));
            $result[$ref] = array_map(fn(array $entry) => [
                'status' => $entry['status'],
                'pollId' => $entry['pollId'],
                'roleKey' => $entry['roleKey'],
                'roleName' => $entry['roleName'],
                'roleColor' => $entry['roleColor'],
            ], $entries);
        }

        return $result;
    }

    /**
     * all poll participants (in any poll) with the same contact as the given participant
     */
    protected function _getParticipantsOfSameContact(CrewScheduling_Model_PollParticipant $participant): Tinebase_Record_RecordSet
    {
        return CrewScheduling_Controller_PollParticipant::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(CrewScheduling_Model_PollParticipant::class, [
                [TMFA::FIELD => CrewScheduling_Model_PollParticipant::FLD_CONTACT, TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => $participant->getIdFromProperty(CrewScheduling_Model_PollParticipant::FLD_CONTACT)],
            ])
        );
    }

    /**
     * @param array $pollIds
     * @param bool $onlyManagedPolls only polls the current user has the manage_poll grant for
     * @return Tinebase_Record_RecordSet<CrewScheduling_Model_Poll>
     */
    protected function _getPolls(array $pollIds, bool $onlyManagedPolls): Tinebase_Record_RecordSet
    {
        if (empty($pollIds)) {
            return new Tinebase_Record_RecordSet(CrewScheduling_Model_Poll::class);
        }
        $polls = $this->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(CrewScheduling_Model_Poll::class, [
            [TMFA::FIELD => 'id', TMFA::OPERATOR => 'in', TMFA::VALUE => $pollIds],
        ]));
        if ($onlyManagedPolls) {
            $polls = $polls->filter(fn(CrewScheduling_Model_Poll $poll) =>
                $this->checkGrant($poll, CrewScheduling_Model_SchedulingRoleGrants::MANAGE_POLL, false));
        }
        return $polls;
    }

    /**
     * @param Tinebase_Record_RecordSet $polls
     * @return array map of poll id => ['roleKey' => ?string, 'roleName' => ?string, 'roleColor' => ?string]
     */
    protected function _getSchedulingRoleInfoByPoll(Tinebase_Record_RecordSet $polls): array
    {
        $roleIds = array_values(array_unique(array_filter(array_map(
            fn(CrewScheduling_Model_Poll $poll) => $poll->getIdFromProperty(CrewScheduling_Model_Poll::FLD_SCHEDULING_ROLE),
            $polls->asArray()
        ))));
        $roleInfo = [];
        if (!empty($roleIds)) {
            $roles = CrewScheduling_Controller_SchedulingRole::getInstance()->search(
                Tinebase_Model_Filter_FilterGroup::getFilterForModel(CrewScheduling_Model_SchedulingRole::class, [
                    [TMFA::FIELD => 'id', TMFA::OPERATOR => 'in', TMFA::VALUE => $roleIds],
                ])
            );
            /** @var CrewScheduling_Model_SchedulingRole $role */
            foreach ($roles as $role) {
                $roleInfo[$role->getId()] = [
                    'roleKey' => $role->{CrewScheduling_Model_SchedulingRole::FLD_KEY},
                    'roleName' => $role->{CrewScheduling_Model_SchedulingRole::FLD_NAME},
                    'roleColor' => $role->{CrewScheduling_Model_SchedulingRole::FLD_COLOR},
                ];
            }
        }

        $result = [];
        /** @var CrewScheduling_Model_Poll $poll */
        foreach ($polls as $poll) {
            $result[$poll->getId()] = $roleInfo[$poll->getIdFromProperty(CrewScheduling_Model_Poll::FLD_SCHEDULING_ROLE)]
                ?? ['roleKey' => null, 'roleName' => null, 'roleColor' => null];
        }
        return $result;
    }

    public static function cleanEventForUnpriviledgedAccess(Calendar_Model_Event $event, array $schedulingRoleIds): Calendar_Model_Event
    {
        return new Calendar_Model_Event([
            'id' => $event->getId(),
            'dtstart' => $event->dtstart,
            'dtend' => $event->dtend,
            'is_all_day_event' => $event->is_all_day_event,
            'summary' => $event->summary,
            'description' => $event->description,
            'event_types' => $event->event_types,
            'event_site' => $event->event_site,
            'location' => $event->location,
            'attendee' => $event->attendee?->filter(fn($rec) => $rec->{CrewScheduling_Config::CREWSHEDULING_ROLES}?->find(fn($rec) => $schedulingRoleIds[$rec->getIdFromProperty(CrewScheduling_Model_AttendeeRole::FLD_ROLE)] ?? null, null)),
            'recurid' => $event->recurid,
            'base_event_id' => $event->base_event_id,
        ], true);
    }

    /**
     * @param Felamimail_Model_Message $_message
     * @param Tinebase_Twig $_twig
     * @return void
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_NotFound
     */
    public function prepareMassMailingMessage(Felamimail_Model_Message $_message, Tinebase_Twig $_twig, &$context): void
    {
        if (!preg_match('#/CrewScheduling/view/Poll/([a-z0-9]+)#', $_message->body, $matches)) {
            // nothing to do here
            return;
        }
        $pollId = $matches[1];

        if (!is_array($_message->to) || !isset($_message->to[0])) {
            throw new Tinebase_Exception_UnexpectedValue('bad message, no to[0] set');
        }
        // new recipient structure is array and should always have email field
        $contactId = $_message->to[0]['contact_record']['id'] ?? null;
        if (! $contactId) {
            return;
        }
        if (!isset($this->_cachedPolls[$pollId])) {
            /** @var CrewScheduling_Model_Poll $poll */
            $poll = $this->get($pollId);
            $poll->{CrewScheduling_Model_Poll::FLD_PARTICIPANTS} =
                CrewScheduling_Controller_PollParticipant::getInstance()->search(
                    Tinebase_Model_Filter_FilterGroup::getFilterForModel(
                        CrewScheduling_Model_PollParticipant::class, [
                ['field' => CrewScheduling_Model_PollParticipant::FLD_POLL, 'operator' => 'equals', 'value' => $pollId],
            ]));
            $this->_cachedPolls[$pollId] = $poll;
        } else {
            $poll = $this->_cachedPolls[$pollId];
        }

        /** @var CrewScheduling_Model_Poll $participant */
        $participant = $poll->{CrewScheduling_Model_Poll::FLD_PARTICIPANTS}->find(CrewScheduling_Model_PollParticipant::FLD_CONTACT, $contactId);
        if (! $participant) {
            return;
        }

        $_message->body = str_replace($poll->getUrl(), $poll->getUrl($participant), $_message->body);
    }
}
