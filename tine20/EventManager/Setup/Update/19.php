<?php

/**
 * tine Groupware
 *
 * @package     EventManager
 * @subpackage  Setup
 * @license     https://www.gnu.org/licenses/agpl.html AGPL3
 * @copyright   Copyright (c) 2025 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 *
 * this is 2026.11 (ONLY!)
 */
class EventManager_Setup_Update_19 extends Setup_Update_Abstract
{
    protected const RELEASE019_UPDATE000 = __CLASS__ . '::update000';
    protected const RELEASE019_UPDATE001 = __CLASS__ . '::update001';
    protected const RELEASE019_UPDATE002 = __CLASS__ . '::update002';
    protected const RELEASE019_UPDATE003 = __CLASS__ . '::update003';
    protected const RELEASE019_UPDATE004 = __CLASS__ . '::update004';
    protected const RELEASE019_UPDATE005 = __CLASS__ . '::update005';
    protected const RELEASE019_UPDATE006 = __CLASS__ . '::update006';
    protected const RELEASE019_UPDATE007 = __CLASS__ . '::update007';
    protected const RELEASE019_UPDATE008 = __CLASS__ . '::update008';
    protected const RELEASE019_UPDATE009 = __CLASS__ . '::update009';
    protected const RELEASE019_UPDATE010 = __CLASS__ . '::update010';
    protected const RELEASE019_UPDATE011 = __CLASS__ . '::update011';
    protected const RELEASE019_UPDATE012 = __CLASS__ . '::update012';
    protected const RELEASE019_UPDATE013 = __CLASS__ . '::update013';
    protected const RELEASE019_UPDATE014 = __CLASS__ . '::update014';
    protected const RELEASE019_UPDATE015 = __CLASS__ . '::update015';
    protected const RELEASE019_UPDATE016 = __CLASS__ . '::update016';
    protected const RELEASE019_UPDATE017 = __CLASS__ . '::update017';
    protected const RELEASE019_UPDATE018 = __CLASS__ . '::update018';
    protected const RELEASE019_UPDATE019 = __CLASS__ . '::update019';
    protected const RELEASE019_UPDATE020 = __CLASS__ . '::update020';
    protected const RELEASE019_UPDATE021 = __CLASS__ . '::update021';

    /**
     * the update of main (2027.11) that gives the event folders the same grants as update 19.21 - see update021()
     */
    protected const RELEASE020_UPDATE006 = 'EventManager_Setup_Update_20::update006';

    static protected $_allUpdates = [
        self::PRIO_NORMAL_APP_UPDATE        => [
            self::RELEASE019_UPDATE000          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update000',
            ],
            self::RELEASE019_UPDATE001          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update001',
            ],
            self::RELEASE019_UPDATE019          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update019',
            ],
            self::RELEASE019_UPDATE020          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update020',
            ],
            self::RELEASE019_UPDATE021          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update021',
            ],
        ],
        self::PRIO_NORMAL_APP_STRUCTURE     => [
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
            self::RELEASE019_UPDATE005          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update005',
            ],
            self::RELEASE019_UPDATE006          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update006',
            ],
            self::RELEASE019_UPDATE007          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update007',
            ],
            self::RELEASE019_UPDATE008          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update008',
            ],
            self::RELEASE019_UPDATE009          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update009',
            ],
            self::RELEASE019_UPDATE010          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update010',
            ],
            self::RELEASE019_UPDATE011          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update011',
            ],
            self::RELEASE019_UPDATE012          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update012',
            ],
            self::RELEASE019_UPDATE013          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update013',
            ],
            self::RELEASE019_UPDATE014          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update014',
            ],
            self::RELEASE019_UPDATE015          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update015',
            ],
            self::RELEASE019_UPDATE016          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update016',
            ],
            self::RELEASE019_UPDATE017          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update017',
            ],
            self::RELEASE019_UPDATE018          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update018',
            ],
        ],
    ];

    public function update000(): void
    {
        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '19.0', self::RELEASE019_UPDATE000);
    }

    public function update001()
    {
        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '19.1', self::RELEASE019_UPDATE001);
    }

    public function update002()
    {
        Setup_SchemaTool::updateSchema([
            EventManager_Model_Event::class,
        ]);

        // location has been moved to location_record -> we remove the value
        $db = $this->getDb();
        $db->query('UPDATE ' . SQL_TABLE_PREFIX . EventManager_Model_Event::TABLE_NAME . ' set location = ""');

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '19.2', self::RELEASE019_UPDATE002);
    }

    public function update003()
    {
        Setup_SchemaTool::updateSchema([
            EventManager_Model_Option::class,
        ]);

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '19.3', self::RELEASE019_UPDATE003);
    }

    public function update004()
    {
        Setup_SchemaTool::updateSchema([
            EventManager_Model_Event::class,
        ]);

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '19.4', self::RELEASE019_UPDATE004);
    }

    public function update005()
    {
        Setup_SchemaTool::updateSchema([
            EventManager_Model_Event::class,
        ]);

        $container = $this->_getOrCreateSharedEventContainer();

        $db = $this->getDb();
        $eventTableName = SQL_TABLE_PREFIX . EventManager_Model_Event::TABLE_NAME;
        $db->update(
            $eventTableName,
            ['container_id' => $container->getId()],
            $db->quoteInto('container_id IS NULL OR container_id = ?', '')
        );

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '19.5', self::RELEASE019_UPDATE005);
    }

    protected function _getOrCreateSharedEventContainer()
    {
        $containerName = EventManager_Config::getInstance()->get(EventManager_Config::EVENT_SHARED_CONTAINER_NAME);

        try {
            $container = Tinebase_Container::getInstance()->getContainerByName(
                EventManager_Model_Event::class,
                $containerName,
                Tinebase_Model_Container::TYPE_SHARED
            );
        } catch (Tinebase_Exception_NotFound $e) {
            $container = new Tinebase_Model_Container([
                'name'           => $containerName,
                'type'           => Tinebase_Model_Container::TYPE_SHARED,
                'backend'        => 'Sql',
                'owner_id'       => Tinebase_Core::getUser(),
                'application_id' => Tinebase_Application::getInstance()
                    ->getApplicationByName(EventManager_Config::APP_NAME)->getId(),
                'model'          => EventManager_Model_Event::class,
            ]);
            $container = Tinebase_Container::getInstance()->addContainer($container);

            $grants = new Tinebase_Record_RecordSet(Tinebase_Model_Grants::class, [[
                'account_id'   => Tinebase_Group::getInstance()->getDefaultGroup()->getId(),
                'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP,
                Tinebase_Model_Grants::GRANT_READ   => true,
                Tinebase_Model_Grants::GRANT_ADD    => true,
                Tinebase_Model_Grants::GRANT_EDIT   => true,
                Tinebase_Model_Grants::GRANT_DELETE => true,
            ], [
                'account_id'   => Tinebase_Group::getInstance()->getDefaultAdminGroup()->getId(),
                'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP,
                Tinebase_Model_Grants::GRANT_READ   => true,
                Tinebase_Model_Grants::GRANT_ADD    => true,
                Tinebase_Model_Grants::GRANT_EDIT   => true,
                Tinebase_Model_Grants::GRANT_DELETE => true,
                Tinebase_Model_Grants::GRANT_ADMIN => true,
            ]]);
            Tinebase_Container::getInstance()->setGrants($container->getId(), $grants, true, false);
        }

        return $container;
    }

    public function update006()
    {
        Setup_SchemaTool::updateSchema([
            EventManager_Model_Event::class,
        ]);

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '19.6', self::RELEASE019_UPDATE006);
    }

    public function update007()
    {
        Setup_SchemaTool::updateSchema([
            EventManager_Model_Registration::class,
        ]);

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '19.7', self::RELEASE019_UPDATE007);
    }

    public function update008()
    {
        Setup_SchemaTool::updateSchema([
            EventManager_Model_Event::class,
        ]);

        try {
            EventManager_Setup_EventTemplates::getInstance()->createTemplates();
        } catch (Tinebase_Exception_NotFound $tenf) {
            $this->applyPrimaryModlogs();
            EventManager_Setup_EventTemplates::getInstance()->createTemplates();
        }

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '19.8', self::RELEASE019_UPDATE008);
    }

    public function update009()
    {
        try {
            EventManager_Setup_Initialize::initializeCostCenterCostBearer();
        } catch (Exception $e) {
            Tinebase_Exception::log($e);
        }

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '19.9', self::RELEASE019_UPDATE009);
    }

    public function update010()
    {
        Setup_SchemaTool::updateSchema([
            EventManager_Model_Registration::class,
        ]);

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '19.10', self::RELEASE019_UPDATE010);
    }

    public function update011()
    {
        Setup_SchemaTool::updateSchema([
            EventManager_Model_ImageMetadata::class,
        ]);

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '19.11', self::RELEASE019_UPDATE011);
    }

    public function update012()
    {
        Tinebase_TransactionManager::getInstance()->rollBack();

        Setup_SchemaTool::updateSchema([
            EventManager_Model_Option::class,
        ]);

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '19.12', self::RELEASE019_UPDATE012);
    }

    public function update013()
    {
        Setup_SchemaTool::updateSchema([
            EventManager_Model_Event::class,
        ]);

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '19.13', self::RELEASE019_UPDATE013);
    }

    public function update014()
    {
        Setup_SchemaTool::updateSchema([
            EventManager_Model_Option::class,
        ]);

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '19.14', self::RELEASE019_UPDATE014);
    }

    /**
     * @throws Tinebase_Exception_NotFound
     */
    public function update015()
    {
        EventManager_Setup_Initialize::getContactEventContainer();

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '19.15', self::RELEASE019_UPDATE015);
    }

    /**
     * registration status 4 'Awaiting parent consent' - for installations with a customized status keyfield
     */
    public function update016()
    {
        $config = EventManager_Config::getInstance();
        $status = $config->get(EventManager_Config::REGISTRATION_STATUS);
        if (!$status->records->getById(EventManager_Model_Registration::STATUS_AWAITING_PARENT_CONSENT)) {
            $data = $status->toArray();
            $data['records'][] = [
                'id' => (int) EventManager_Model_Registration::STATUS_AWAITING_PARENT_CONSENT,
                'value' => 'Awaiting parent consent',
            ];
            $config->set(EventManager_Config::REGISTRATION_STATUS, $data);
        }

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '19.16', self::RELEASE019_UPDATE016);
    }

    /**
     * scheduler task deleting registrations that awaited the parent consent for too long
     */
    public function update017()
    {
        EventManager_Scheduler_Task::addDeleteExpiredParentConsentsTask(Tinebase_Core::getScheduler());

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '19.17', self::RELEASE019_UPDATE017);
    }

    /**
     * the registrant is denormalized per event, not per registration: all registrations of an event that a contact
     * registered share one register contact (EventManager_Model_Registration::FLD_REGISTRANT) - the columns, the data
     * follows in update019 (a data change after the schema change fails in the same transaction)
     */
    public function update018()
    {
        Setup_SchemaTool::updateSchema([
            EventManager_Model_Register_Contact::class,
            EventManager_Model_Registration::class,
        ]);

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '19.18', self::RELEASE019_UPDATE018);
    }

    /**
     * registrant per event (see update018): the registrant copies of the registrations are moved to their event, the
     * newest copy of a contact in an event is kept and used by all its registrations, the other copies are deleted
     */
    public function update019()
    {
        $db = $this->getDb();
        $rcTable = SQL_TABLE_PREFIX . EventManager_Model_Register_Contact::TABLE_NAME;
        $regTable = SQL_TABLE_PREFIX . EventManager_Model_Registration::TABLE_NAME;

        $rows = $db->select()
            ->from(['rc' => $rcTable], [
                'id',
                'original_id',
                'is_deleted',
                'registration_id',
                'mtime' => new Zend_Db_Expr('COALESCE(rc.last_modified_time, rc.creation_time)'),
            ])
            ->join(['r' => $regTable], 'r.id = rc.registration_id', ['event_id', 'reg_deleted' => 'is_deleted'])
            ->where('rc.registration_type = ?', EventManager_Model_Registration::FLD_REGISTRANT)
            ->query()->fetchAll(Zend_Db::FETCH_ASSOC);

        // the newest copies first, deleted ones last
        usort($rows, fn (array $a, array $b) => [(int) $a['is_deleted'], $b['mtime']]
            <=> [(int) $b['is_deleted'], $a['mtime']]);

        $registrantByRegistration = [];
        $registrantByEventContact = [];
        $obsoleteIds = [];
        foreach ($rows as $row) {
            if (isset($registrantByRegistration[$row['registration_id']])) {
                // more than one copy of a registration: the newest one is used
                if (!$row['is_deleted']) {
                    $obsoleteIds[] = $row['id'];
                }
                continue;
            }
            $registrantId = $row['id'];
            if (!$row['is_deleted'] && !$row['reg_deleted'] && !empty($row['original_id'])) {
                $key = $row['event_id'] . '|' . $row['original_id'];
                if (isset($registrantByEventContact[$key])) {
                    $obsoleteIds[] = $row['id'];
                    $registrantId = $registrantByEventContact[$key];
                } else {
                    $registrantByEventContact[$key] = $registrantId;
                }
            }
            $registrantByRegistration[$row['registration_id']] = $registrantId;
        }

        $db->query('UPDATE ' . $db->quoteIdentifier($rcTable) . ' AS rc JOIN ' . $db->quoteIdentifier($regTable)
            . ' AS r ON r.id = rc.registration_id SET rc.event_id = r.event_id, rc.registration_id = NULL'
            . $db->quoteInto(' WHERE rc.registration_type = ?', EventManager_Model_Registration::FLD_REGISTRANT));

        $registrationsByRegistrant = [];
        foreach ($registrantByRegistration as $registrationId => $registrantId) {
            $registrationsByRegistrant[$registrantId][] = $registrationId;
        }
        foreach ($registrationsByRegistrant as $registrantId => $registrationIds) {
            foreach (array_chunk($registrationIds, 500) as $ids) {
                $db->update($regTable, [EventManager_Model_Registration::FLD_REGISTRANT => $registrantId],
                    $db->quoteInto('id IN (?)', $ids));
            }
        }

        $deleted = [
            'is_deleted' => 1,
            'deleted_time' => new Zend_Db_Expr('NOW()'),
            'deleted_by' => Tinebase_Core::getUser()?->getId(),
        ];
        $addressTable = SQL_TABLE_PREFIX . EventManager_Model_Register_ContactPropertiesAddress::TABLE_NAME;
        foreach (array_chunk($obsoleteIds, 500) as $ids) {
            $db->update($rcTable, $deleted, $db->quoteInto('id IN (?)', $ids));
            $db->update($addressTable, $deleted, $db->quoteInto('is_deleted = 0 AND contact_id IN (?)', $ids));
        }

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '19.19', self::RELEASE019_UPDATE019);
    }

    /**
     * the event templates set the same, public secret for the tokens of the registrants on every installation (on
     * install and in update008): it is replaced by a random one. A secret of its own (e.g. set by the admin) stays.
     * Links with tokens signed with the former secret (e.g. of the e-mail verification or of a parent consent) are
     * no longer valid.
     */
    public function update020()
    {
        if (
            'jwtSecretCreatedFromEventManagerTemplates'
            === EventManager_Config::getInstance()->get(EventManager_Config::JWT_SECRET)
        ) {
            EventManager_Setup_Initialize::setRandomJwtSecret();
        }

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '19.20', self::RELEASE019_UPDATE020);
    }

    /**
     * the events have the grants of their folder now, the registrations, options, appointments, images and texts the
     * grants of their event - before, every user with the run right of EventManager had all of them. To keep that
     * access, the group of all users gets read, add, edit, delete and export on every event folder (as the folders of
     * the setup); the other grants of the folders are kept
     */
    public function update021(): void
    {
        // main gives the folders the same grants with its update 20.6. If that ran first (an installation of main
        // before this update was merged up), the admins may have narrowed folders since: giving the grants again
        // would undo that
        if ($this->hasApplicationUpdateRan(EventManager_Config::APP_NAME, self::RELEASE020_UPDATE006)) {
            $this->addApplicationUpdate(EventManager_Config::APP_NAME, '19.21', self::RELEASE019_UPDATE021);
            return;
        }

        if (Tinebase_Core::isReplica()) {
            // the folders of the primary and their grants are replicated: they get the grant from the primary (its
            // update 19.21). The replica applies all modlogs of the primary first - then only the folders made on the
            // replica itself still lack the grant, the loop doesn't change the folders of the primary
            $position = false; // not read yet (the state can be null)
            $this->_waitForThePrimary(function () use (&$position): bool {
                $current = Tinebase_Application::getInstance()->getApplicationState(
                    Tinebase_Config::APP_NAME,
                    Tinebase_Application::STATE_REPLICATION_MASTER_ID
                );
                $caughtUp = false !== $position && $current === $position;
                $position = $current;
                return $caughtUp;
            }, 'all changes');
        }
        $this->_grantAllUsersTheEventFolders();

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '19.21', self::RELEASE019_UPDATE021);
    }

    /**
     * a replica gets the changes of the primary with the modlogs of the primary (e.g. the grants of a folder): the
     * update of the replica applies them until $isReplicated() - the primary is updated first
     *
     * @param callable(): bool $isReplicated
     * @param string $what what the replica waits for (message of the exception)
     * @throws Setup_Exception not replicated (the primary isn't updated yet) or the replication failed
     */
    protected function _waitForThePrimary(callable $isReplicated, string $what): void
    {
        // applyPrimaryModlogs() reads 1000 modlogs of the primary per try
        $maxTries = 100;
        $isReplicatedNow = function () use ($isReplicated): bool {
            // the replication changes them in this process
            Tinebase_Application::getInstance()->resetClassCache();
            Tinebase_CustomField::getInstance()->clearCacheForConfig();
            return $isReplicated();
        };
        for ($tries = 0; !$isReplicatedNow(); ++$tries) {
            if ($tries >= $maxTries) {
                throw new Setup_Exception('This replica has not got ' . $what . ' from its primary yet: update the'
                    . ' primary first, then run the update of this replica again');
            }
            if (!$this->applyPrimaryModlogs()) {
                throw new Setup_Exception('The replication of the primary failed (see the log), this replica needs '
                    . $what . ' from it: run the update again after fixing the replication');
            }
        }
    }

    protected function _grantAllUsersTheEventFolders(): void
    {
        $defaultGroupId = (string) Tinebase_Group::getInstance()->getDefaultGroup()->getId();
        $allGrants = [
            Tinebase_Model_Grants::GRANT_READ,
            Tinebase_Model_Grants::GRANT_ADD,
            Tinebase_Model_Grants::GRANT_EDIT,
            Tinebase_Model_Grants::GRANT_DELETE,
            Tinebase_Model_Grants::GRANT_EXPORT,
        ];
        $containerController = Tinebase_Container::getInstance();
        // all event folders, not only those the user who runs the update (the setup user) may read
        $searchAclFilter = $containerController->doSearchAclFilter(false);
        try {
            $containers = $containerController->search(new Tinebase_Model_ContainerFilter([
                ['field' => 'application_id', 'operator' => 'equals', 'value' => Tinebase_Application::getInstance()
                    ->getApplicationByName(EventManager_Config::APP_NAME)->getId()],
                ['field' => 'model', 'operator' => 'equals', 'value' => EventManager_Model_Event::class],
            ]));
        } finally {
            $containerController->doSearchAclFilter($searchAclFilter);
        }
        foreach ($containers as $container) {
            $grants = $containerController->getGrantsOfContainer($container, true);
            $groupGrant = $grants->find(fn ($grant) =>
                Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP === $grant->account_type
                && $defaultGroupId === (string) $grant->account_id, null);
            if (null === $groupGrant) {
                $grantModel = $grants->getRecordClassName();
                $groupGrant = new $grantModel([
                    'account_id'    => $defaultGroupId,
                    'account_type'  => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP,
                ]);
                $grants->addRecord($groupGrant);
            }
            $changed = false;
            foreach ($allGrants as $grant) {
                if (!$groupGrant->{$grant}) {
                    $groupGrant->{$grant} = true;
                    $changed = true;
                }
            }
            if ($changed) {
                $containerController->setGrants($container, $grants, true, false);
            }
        }
    }
}
