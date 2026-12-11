<?php
/**
 * tine Groupware
 * 
 * MAIN controller for CrewScheduling, does event and container handling
 *
 * @package     CrewScheduling
 * @subpackage  Controller
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Stefanie Stamer <s.stamer@metaways.de>
 * @copyright   Copyright (c) 2007-2025 Metaways Infosystems GmbH (https://www.metaways.de)
 * 
 */

use Psr\Http\Message\ResponseInterface;

/**
 * main controller for CrewScheduling
 *
 * @package     CrewScheduling
 * @subpackage  Controller
 */
class CrewScheduling_Controller extends Tinebase_Controller_Event implements
    Felamimail_Controller_MassMailingPluginInterface
{
    /**
     * holds the instance of the singleton
     *
     * @var CrewScheduling_Controller
     */
    private static $_instance = NULL;


    
    /**
     * constructor (get current user)
     */
    private function __construct() {
        $this->_applicationName = 'CrewScheduling';
    }

    /**
     * don't clone. Use the singleton.
     *
     */
    private function __clone() 
    {
    }
    
    /**
     * the singleton pattern
     *
     * @return CrewScheduling_Controller
     */
    public static function getInstance() 
    {
        if (self::$_instance === NULL) {
            self::$_instance = new CrewScheduling_Controller;
        }
        
        return self::$_instance;
    }


    /**
     * get core data for this application
     *
     * @return Tinebase_Record_RecordSet
     */
    public function getCoreDataForApplication()
    {
        $result = parent::getCoreDataForApplication();

        $application = Tinebase_Application::getInstance()->getApplicationByName($this->_applicationName);

        $result->addRecord(new CoreData_Model_CoreData(array(
            'id' => 'cs_scheduling_role',
            'application_id' => $application,
            'model' => 'CrewScheduling_Model_SchedulingRole',
            'label' => 'Scheduling Roles' // _('Scheduling Roles')
        )));

        return $result;
    }

    public static function addFastRoutes(\FastRoute\RouteCollector $r): void
    {
        $r->addGroup('/CrewScheduling', function (\FastRoute\RouteCollector $routeCollector) {
            $routeCollector->addRoute(['GET'], '/view/Poll/{pollId}[/{participantId}]', (new Tinebase_Expressive_RouteHandler(
                self::class, 'publicGetPollClient', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_NONE],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS => Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                // _('Poll page for participants')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'Poll page for participants',
                Tinebase_Expressive_RouteHandler::UNAUTHORIZED_REDIRECT_LOGIN => true,
            ]))->toArray());
            $routeCollector->addRoute(['GET'], '/Poll/active/{participantId}', (new Tinebase_Expressive_RouteHandler(
                self::class, 'publicGetActivePolls', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_TOKEN],
                Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                    CrewScheduling_Model_PollParticipant::class => 'read',
                    CrewScheduling_Model_Poll::class => 'read',
                    Addressbook_Model_Contact::class => 'read',
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS => Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                // _('Active polls of a participant')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'Active polls of a participant',
            ]))->toArray());
            $routeCollector->addRoute(['GET'], '/Poll/{pollId}[/{participantId}]', (new Tinebase_Expressive_RouteHandler(
                self::class, 'publicGetPoll', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_TOKEN],
                Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                    CrewScheduling_Model_Poll::class => 'read',
                    CrewScheduling_Model_PollParticipant::class => 'read',
                    Calendar_Model_Event::class => 'read',
                    CrewScheduling_Model_PollReply::class => 'read',
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS => Tinebase_Expressive_RouteHandler::ACTS_AS_ANONYMOUS,
                // _('Poll with its events for a participant')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'Poll with its events for a participant',
            ]))->toArray());
            $routeCollector->addRoute(['POST'], '/Poll/{pollId}/{participantId}', (new Tinebase_Expressive_RouteHandler(
                self::class, 'publicPostPoll', [
                Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
                Tinebase_Expressive_RouteHandler::PUBLIC_SECURED_BY =>
                    [Tinebase_Expressive_RouteHandler::SECURED_BY_TOKEN],
                Tinebase_Expressive_RouteHandler::PUBLIC_MODELS => [
                    CrewScheduling_Model_PollReply::class => 'write',
                ],
                Tinebase_Expressive_RouteHandler::PUBLIC_ACTS_AS => [
                    Tinebase_Expressive_RouteHandler::ACTS_AS_LINK_CREATOR,
                    Tinebase_Expressive_RouteHandler::ACTS_AS_TOKEN_USER,
                ],
                // _('Saves the replies of a poll participant')
                Tinebase_Expressive_RouteHandler::PUBLIC_DESCRIPTION => 'Saves the replies of a poll participant',
            ]))->toArray());
        });
    }

    public static function publicGetPollClient(string $pollId, ?string $participantId = null): ResponseInterface
    {
        $locale = Tinebase_Core::getLocale();

        $jsFiles = [
            "index.php?method=Tinebase.getJsTranslations&locale={$locale}&app=all",
            'CrewScheduling/js/pollClient/src/index.es6.js'
        ];

        return Tinebase_Frontend_Http_SinglePageApplication::getClientHTML($jsFiles, CrewScheduling_Config::APP_NAME, context: [
            'initialData' => [
                'pollId' => $pollId,
                'participantId' => $participantId,
                // for live updates of the carried-over reply badges (see PollClient.vue):
                // the SPA opens its own broadcasthub websocket and needs a json key to fetch an auth token
                'jsonKey' => Tinebase_Core::get('jsonKey'),
                // only for logged-in users (the auth token needs a session); the client registry config can't be
                // used here as it requires a user. Only the client-relevant (CLIENTREGISTRYINCLUDE) properties are passed.
                'broadcasthubConfig' => null === Tinebase_Core::getUser() ? [] : [
                    Tinebase_Config::BROADCASTHUB_ACTIVE => (bool) Tinebase_Config::getInstance()->{Tinebase_Config::BROADCASTHUB}->{Tinebase_Config::BROADCASTHUB_ACTIVE},
                    Tinebase_Config::BROADCASTHUB_URL => Tinebase_Config::getInstance()->{Tinebase_Config::BROADCASTHUB}->{Tinebase_Config::BROADCASTHUB_URL},
                ],
            ],
            'requiredPublicPagesConfig' => true,
        ]);
    }

    /**
     * get all active polls the given participant takes part in
     *
     * @param string $participantId
     * @return ResponseInterface
     * @throws Tinebase_Exception_AccessDenied
     * @throws Tinebase_Exception_NotFound
     */
    public static function publicGetActivePolls(string $participantId): ResponseInterface
    {
        $oldDoAcl = Addressbook_Controller_Contact::getInstance()->doContainerACLChecks(false);
        $aclRaii = new Tinebase_RAII(fn() => Addressbook_Controller_Contact::getInstance()->doContainerACLChecks($oldDoAcl));

        $participant = CrewScheduling_Controller_PollParticipant::getInstance()->get($participantId);
        /** @var CrewScheduling_Model_Poll $poll */
        $poll = CrewScheduling_Controller_Poll::getInstance()->get($participant->getIdFromProperty(CrewScheduling_Model_PollParticipant::FLD_POLL), _aclProtect: false);

        $onlyManagedPolls = self::isManagingOnBehalfOf($participant, $poll);
        if (!self::checkParticipantAccess($participant, $poll)) {
            throw new Tinebase_Exception_AccessDenied('not allowed');
        }

        $polls = CrewScheduling_Controller_Poll::getInstance()->getActivePollsForParticipant($participant, $onlyManagedPolls);

        unset($aclRaii);

        $response = new \Laminas\Diactoros\Response(headers: [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'no-store',
        ]);
        $response->getBody()->write(json_encode([
            'polls' => $polls,
        ]));

        return $response;
    }

    /**
     * check that the current user is allowed to act as the given participant
     *
     * - account participant: the current user needs to be that account or have manage_poll on the poll
     * - non-account participant: anonymous usage
     * without a logged-in user, the anonymous user is set as current user
     *
     * @param CrewScheduling_Model_PollParticipant $participant
     * @param CrewScheduling_Model_Poll $poll
     * @return bool false if the current user is not allowed to act as the participant
     */
    private static function checkParticipantAccess(CrewScheduling_Model_PollParticipant $participant, CrewScheduling_Model_Poll $poll): bool
    {
        if (null === Tinebase_Core::getUser()) {
            Tinebase_Core::setUser(Tinebase_User::getInstance()->getFullUserByLoginName(Tinebase_User::SYSTEM_USER_ANONYMOUS));
            return true;
        }

        return Addressbook_Model_Contact::CONTACTTYPE_USER !== $participant->{CrewScheduling_Model_PollParticipant::FLD_CONTACT}->type
            || Tinebase_Core::getUser()->getId() === $participant->{CrewScheduling_Model_PollParticipant::FLD_CONTACT}->getIdFromProperty('account_id')
            || CrewScheduling_Controller_Poll::getInstance()->checkGrant($poll, CrewScheduling_Model_SchedulingRoleGrants::MANAGE_POLL, false);
    }

    /**
     * the logged-in user acts on behalf of another participant by means of their manage_poll grant on the poll
     * (admin mode) - then the participant's other polls may only be shown as far as the user may manage them, too
     *
     * must be called before checkParticipantAccess() (which sets the anonymous user if nobody is logged in)
     *
     * @param CrewScheduling_Model_PollParticipant $participant
     * @param CrewScheduling_Model_Poll $poll
     * @return bool
     */
    private static function isManagingOnBehalfOf(CrewScheduling_Model_PollParticipant $participant, CrewScheduling_Model_Poll $poll): bool
    {
        $currentUser = Tinebase_Core::getUser();
        return null !== $currentUser
            && $currentUser->getId() !== $participant->{CrewScheduling_Model_PollParticipant::FLD_CONTACT}->getIdFromProperty('account_id')
            && CrewScheduling_Controller_Poll::getInstance()->checkGrant($poll, CrewScheduling_Model_SchedulingRoleGrants::MANAGE_POLL, false);
    }

    public static function publicGetPoll(string $pollId, ?string $participantId = null): ResponseInterface
    {
        $oldDoAcl = Addressbook_Controller_Contact::getInstance()->doContainerACLChecks(false);
        $aclRaii = new Tinebase_RAII(fn() => Addressbook_Controller_Contact::getInstance()->doContainerACLChecks($oldDoAcl));

        $poll = CrewScheduling_Controller_Poll::getInstance()->get($pollId);
        $onlyManagedPolls = false;
        if (null === $participantId) { // no participantId => user must habe manage_poll
            $user = Tinebase_Core::getUser();
            if (null === $user || Tinebase_User::SYSTEM_USER_ANONYMOUS === $user->accountLoginName) {
                // the client redirects to the login on 403 -> come back to the poll after login
                Tinebase_Expressive_Middleware_CheckRouteAuth::loginFor(
                    Tinebase_Core::getUrl() . '/CrewScheduling/view/Poll/' . $poll->getId()
                );
                throw new Tinebase_Exception_AccessDenied('not allowed');
            }
            if (!CrewScheduling_Controller_Poll::getInstance()->checkGrant($poll, CrewScheduling_Model_SchedulingRoleGrants::MANAGE_POLL, false)) {
                return self::getFixedParticipantResponse($poll);
            }
        } else {
            // participantId needs to exist on poll
            if (!($participant = $poll->{CrewScheduling_Model_Poll::FLD_PARTICIPANTS}->getById($participantId))) {
                throw new Tinebase_Exception_AccessDenied('not allowed');
            }

            $onlyManagedPolls = self::isManagingOnBehalfOf($participant, $poll);
            if (!self::checkParticipantAccess($participant, $poll)) {
                return self::getFixedParticipantResponse($poll);
            }
        }
        unset($aclRaii);

        $events = CrewScheduling_Controller_Poll::getInstance()->getEventsForPoll($poll);

        // carried-over replies: the viewed participant's answers to these events in other polls
        $suggestedReplies = [];
        if (isset($participant)) {
            $suggestedReplies = CrewScheduling_Controller_Poll::getInstance()->getSuggestedRepliesForParticipant($participant, $events, $onlyManagedPolls);
        }

        $response = new \Laminas\Diactoros\Response(headers: [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'no-store',
        ]);
        $poll->setTimezone(Tinebase_Core::getUserTimezone());
        $events->setTimezone(Tinebase_Core::getUserTimezone());
        $response->getBody()->write(json_encode([
            'poll' => $poll->toArray(), // TODO FIXME should we resolve created_by / last_modified_by? also for public usage?
            'events' => $events->toArray(),
            // map event_ref => suggestions: cast so an empty map is encoded as {} and not as []
            'suggestedReplies' => (object) $suggestedReplies,
        ]));

        return $response;
    }

    public static function publicPostPoll(string $pollId, string $participantId): ResponseInterface
    {
        Tinebase_Core::getLogger()->debug('Poll posted');
        /** @var \Psr\Http\Message\RequestInterface $request */
        $request = Tinebase_Core::getContainer()->get(\Psr\Http\Message\RequestInterface::class);

        if (null === ($pollReplyJson = json_decode($request->getBody()->getContents(), true))) {
            throw new Tinebase_Exception_Expressive_HttpStatus('no json body', 400);
        }
        $pollReply = new CrewScheduling_Model_PollReply(_bypassFilters: true);
        $pollReply->setFromJsonInUsersTimezone($pollReplyJson);

        /** @var CrewScheduling_Model_Poll $poll */
        $poll = CrewScheduling_Controller_Poll::getInstance()->get($pollId, _aclProtect: false);
        if (!($participant = $poll->{CrewScheduling_Model_Poll::FLD_PARTICIPANTS}->getById($participantId))) {
            throw new Tinebase_Exception_AccessDenied('not allowed');
        }
        if ($poll->isClosed()) {
            throw new Tinebase_Exception_Expressive_HttpStatus('poll is closed', 403);
        }

        $oldDoAcl = Addressbook_Controller_Contact::getInstance()->doContainerACLChecks(false);
        $oldCalEventAcl = Calendar_Controller_Event::getInstance()->doContainerACLChecks(false);
        $oldReplyAcl = CrewScheduling_Controller_PollReply::getInstance()->doContainerACLChecks(false);
        $oldParticipantAcl = CrewScheduling_Controller_PollParticipant::getInstance()->doContainerACLChecks(false);
        $aclRaii = new Tinebase_RAII(fn() =>
            Addressbook_Controller_Contact::getInstance()->doContainerACLChecks($oldDoAcl) &
            CrewScheduling_Controller_PollReply::getInstance()->doContainerACLChecks($oldReplyAcl) &
            CrewScheduling_Controller_PollParticipant::getInstance()->doContainerACLChecks($oldParticipantAcl) &
            Calendar_Controller_Event::getInstance()->doContainerACLChecks($oldCalEventAcl)
        );

        // if participant is an account, current user needs to be that account (or have manage_poll to act on their behalf)
        $resetUser = false;
        if (Addressbook_Model_Contact::CONTACTTYPE_USER === $participant->{CrewScheduling_Model_PollParticipant::FLD_CONTACT}->type) {
            $participantUser = Tinebase_User::getInstance()->getFullUserById($participant->{CrewScheduling_Model_PollParticipant::FLD_CONTACT}->account_id);
            $currentUser = Tinebase_Core::getUser();
            if ($currentUser && $currentUser->getId() !== $participantUser->getId() &&
                !CrewScheduling_Controller_Poll::getInstance()->checkGrant($poll, CrewScheduling_Model_SchedulingRoleGrants::MANAGE_POLL, false)
            ) {
                throw new Tinebase_Exception_AccessDenied('Current user is not the participant');
            }
            if (null === Tinebase_Core::getUser()) {
                Tinebase_Core::setUser($participantUser);
                $resetUser = true;
            }
        } else {
            if (null === Tinebase_Core::getUser()) {
                Tinebase_Core::setUser(Tinebase_User::getInstance()->getFullUserById($poll->getIdFromProperty('created_by')));
            }
        }
        $transaction = Tinebase_RAII::getTransactionManagerRAII();

        $pollReply->{CrewScheduling_Model_PollReply::FLD_POLL_PARTICIPANT_ID} = $participant->getId();
        $pollReplyCtrl = CrewScheduling_Controller_PollReply::getInstance();

        // upsert: a participant has at most one (non-deleted) reply per event, so look it up by
        // (poll_participant_id, event_ref) and update it instead of inserting a duplicate
        $existing = $pollReplyCtrl->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(CrewScheduling_Model_PollReply::class, [
            [Tinebase_Model_Filter_Abstract::FIELD => CrewScheduling_Model_PollReply::FLD_POLL_PARTICIPANT_ID, Tinebase_Model_Filter_Abstract::OPERATOR => Tinebase_Model_Filter_Abstract::OP_EQUALS, Tinebase_Model_Filter_Abstract::VALUE => $participant->getId()],
            [Tinebase_Model_Filter_Abstract::FIELD => CrewScheduling_Model_PollReply::FLD_EVENT_REF, Tinebase_Model_Filter_Abstract::OPERATOR => Tinebase_Model_Filter_Abstract::OP_EQUALS, Tinebase_Model_Filter_Abstract::VALUE => $pollReply->{CrewScheduling_Model_PollReply::FLD_EVENT_REF}],
        ]))->getFirstRecord();
        if ($existing !== null) {
            // apply the new status to the freshly loaded record (with its current last_modified_time)
            // instead of the client's possibly stale object, so a concurrent change does not raise a
            // spurious concurrency conflict (the poll status is last-write-wins)
            $existing->{CrewScheduling_Model_PollReply::FLD_STATUS} = $pollReply->{CrewScheduling_Model_PollReply::FLD_STATUS};
            $pollReplyCtrl->update($existing);
        } else {
            $pollReplyCtrl->create($pollReply);
        }

        $transaction->release();
        if ($resetUser) {
            Tinebase_Core::unSetUser();
        }

        unset($aclRaii);

        $response = new \Laminas\Diactoros\Response(headers: [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'no-store',
        ]);
        $response->getBody()->write(json_encode([
            'success' => true,
        ]));

        return $response;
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
        CrewScheduling_Controller_Poll::getInstance()->prepareMassMailingMessage($_message, $_twig, $context);
    }

    /**
     * Get response for corrected poll URL
     *
     * @param Tinebase_Record_Interface $poll
     * @return ResponseInterface
     * @throws Tinebase_Exception_AccessDenied
     */
    private static function getFixedParticipantResponse(Tinebase_Record_Interface $poll): ResponseInterface
    {
        $user = Tinebase_Core::getUser();
        $newParticipantId = null;
        foreach ($poll->participants as $participant) {
            if ($participant->{CrewScheduling_Model_PollParticipant::FLD_CONTACT}->getId() === $user->contact_id) {
                $newParticipantId = $participant->getId();
            }
        }
        if (null === $newParticipantId) {
            throw new Tinebase_Exception_AccessDenied('not allowed');
        }

        $response = new \Laminas\Diactoros\Response(headers: [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'no-store',
        ]);
        $response->getBody()->write(json_encode([
            'participantId' => $newParticipantId,
        ]));

        // See Other
        return $response->withStatus(303);
    }

    /**
     * the rules of the origin of rights and grants (Tinebase_Acl_Provenance): permissions that come from the data of
     * the records, from rights or from special logic - not from grants
     *
     * @return Tinebase_Acl_Provenance_Rule[]
     */
    public function getAclProvenanceRules(): array
    {
        return [
            new Tinebase_Acl_Provenance_Rule(
                'CrewScheduling.openRoles',
                'CrewScheduling',
                'Scheduling roles', // _('Scheduling roles')
                'Everybody can get the scheduling roles.', // _('Everybody can get the scheduling roles.')
                Tinebase_Acl_Provenance_Rule::SOURCE_OPEN,
                CrewScheduling_Model_SchedulingRole::class,
                [Tinebase_Model_Grants::GRANT_READ]
            ),
        ];
    }
}
