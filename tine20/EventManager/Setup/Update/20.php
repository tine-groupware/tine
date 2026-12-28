<?php

/**
 * tine Groupware
 *
 * @package     EventManager
 * @subpackage  Setup
 * @license     https://www.gnu.org/licenses/agpl.html AGPL3
 * @copyright   Copyright (c) 2027 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Philipp Schuele <p.schuele@metaways.de>
 *
 * this is 2027.11 (ONLY!)
 */
class EventManager_Setup_Update_20 extends Setup_Update_Abstract
{
    protected const RELEASE020_UPDATE000 = __CLASS__ . '::update000';
    protected const RELEASE020_UPDATE001 = __CLASS__ . '::update001';
    protected const RELEASE020_UPDATE002 = __CLASS__ . '::update002';
    protected const RELEASE020_UPDATE003 = __CLASS__ . '::update003';
    protected const RELEASE020_UPDATE004 = __CLASS__ . '::update004';
    protected const RELEASE020_UPDATE005 = __CLASS__ . '::update005';
    protected const RELEASE020_UPDATE006 = __CLASS__ . '::update006';
    protected const RELEASE020_UPDATE007 = __CLASS__ . '::update007';

    /**
     * the update of 2026.11 that gives the event folders the same grants as update 20.6 (its fix of the grants of the
     * events) - this branch gets it with the merge of 2026.11
     */
    protected const RELEASE019_UPDATE021 = 'EventManager_Setup_Update_19::update021';

    static protected $_allUpdates = [
        // before the schema updates of all apps: they drop the column booked_options of the registrations
        self::PRIO_TINEBASE_BEFORE_STRUCT   => [
            self::RELEASE020_UPDATE005          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update005',
            ],
        ],
        self::PRIO_NORMAL_APP_UPDATE        => [
            self::RELEASE020_UPDATE000          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update000',
            ],
            self::RELEASE020_UPDATE001          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update001',
            ],
            self::RELEASE020_UPDATE002          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update002',
            ],
            self::RELEASE020_UPDATE003          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update003',
            ],
            self::RELEASE020_UPDATE004          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update004',
            ],
            self::RELEASE020_UPDATE006          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update006',
            ],
            self::RELEASE020_UPDATE007          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update007',
            ],
        ],
    ];

    /**
     * a replica gets the changes of the primary with the modlogs of the primary (e.g. an app the primary installs, a
     * custom field): the update of the replica applies them until $isReplicated() - the primary is updated first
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

    public function update000(): void
    {
        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '20.0', self::RELEASE020_UPDATE000);
    }

    /**
     * register contact: preferred_phone of the contact (Addressbook update 20.1)
     */
    public function update001(): void
    {
        Setup_SchemaTool::updateSchema([EventManager_Model_Register_Contact::class]);
        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '20.1', self::RELEASE020_UPDATE001);
    }

    /**
     * the form of an event and the answers of a registration are stored by the app Forms
     */
    public function update002(): void
    {
        // schema changes (DDL) must not run inside the open transaction of the update: they would wait for the
        // metadata locks of that transaction forever (on a replica: the install of Forms by the replication)
        Tinebase_TransactionManager::getInstance()->rollBack();

        if (Tinebase_Core::isReplica()) {
            // a replica can't install an app, and the custom fields are replicated: it gets both from its primary
            $this->_waitForThePrimary(
                fn () => Tinebase_Application::getInstance()->isInstalled(Forms_Config::APP_NAME)
                    && null !== EventManager_Setup_Initialize::getFormOwnerCustomField(),
                'the app Forms and the custom field ' . EventManager_Controller::FORM_OWNER_CUSTOM_FIELD
            );
            Forms_Model_Form::resetConfiguration();
        } else {
            if (!Tinebase_Application::getInstance()->isInstalled(Forms_Config::APP_NAME)) {
                // with its import / export definitions: setup imports the definitions of all apps before the app
                // updates run, Forms didn't exist then
                Setup_Controller::getInstance()->installApplications([Forms_Config::APP_NAME]);
            }
            // the forms of the events get the grants of the event
            EventManager_Setup_Initialize::addFormOwnerCustomField();
            // the roles are replicated, too
            $this->_giveTheRunRightOfFormsToTheRolesOfEventManager();
        }

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '20.2', self::RELEASE020_UPDATE002);
    }

    /**
     * the roles with the run right of EventManager get the run right of Forms: the client of EventManager needs Forms
     * (the questions and answers of the events, the list of languages of their texts) - without it, it fails. The
     * install of Forms gives its rights only to the default roles. Not the mainscreen right: Forms itself isn't added
     * to the apps of their users. Deleted roles keep their rights (e.g. the superuser role of every former update) -
     * they are skipped, Tinebase_Acl_Roles::addRoleRight() doesn't find them
     */
    protected function _giveTheRunRightOfFormsToTheRolesOfEventManager(): void
    {
        $applications = Tinebase_Application::getInstance();
        $eventManagerId = $applications->getApplicationByName(EventManager_Config::APP_NAME)->getId();
        $formsId = $applications->getApplicationByName(Forms_Config::APP_NAME)->getId();
        $db = $this->getDb();
        $roleIds = $db->fetchCol($db->select()
            ->distinct()
            ->from(['role_rights' => SQL_TABLE_PREFIX . 'role_rights'], ['role_id'])
            ->join(
                ['roles' => SQL_TABLE_PREFIX . 'roles'],
                $db->quoteIdentifier('role_rights.role_id') . ' = ' . $db->quoteIdentifier('roles.id') . ' AND '
                    . $db->quoteIdentifier('roles.is_deleted') . ' = 0',
                []
            )
            ->where($db->quoteIdentifier('role_rights.application_id') . ' = ?', $eventManagerId)
            ->where($db->quoteIdentifier('role_rights.right') . ' = ?', Tinebase_Acl_Rights::RUN));

        $roles = Tinebase_Acl_Roles::getInstance();
        foreach ($roleIds as $roleId) {
            // only if the role doesn't have it yet
            $roles->addSingleRight($roleId, $formsId, Tinebase_Acl_Rights::RUN);
        }
        $roles->clearRightsCache();
    }

    /**
     * the options of the events and the booked options of the registrations are migrated to Forms (see
     * EventManager_Setup_OptionsMigration, dry run before: EventManager.analyzeOptionsMigration)
     */
    public function update003(): void
    {
        // one transaction per event (not one for all events inside the transaction of the update): a big installation
        // doesn't need one huge transaction, a failing event doesn't roll back the others
        Tinebase_TransactionManager::getInstance()->rollBack();

        $report = (new EventManager_Setup_OptionsMigration())->migrate();
        $logger = Tinebase_Core::getLogger();
        $logger->notice(__METHOD__ . '::' . __LINE__ . sprintf(
            ' Options migrated to Forms: %d events, %d questions, %d responses, %d answers',
            $report['events'],
            $report['items'],
            $report['responses'],
            $report['answers']
        ));
        foreach (['skipped', 'unclear', 'places'] as $key) {
            foreach ($report[$key] as $text) {
                $logger->warn(__METHOD__ . '::' . __LINE__ . ' Options migration, ' . $key . ': ' . $text);
            }
        }
        if (count($report['errors']) > 0) {
            // the other events are migrated - the next run of the update migrates the failed ones (and skips the
            // others); the old options are kept until then (update004)
            throw new Tinebase_Exception_UnexpectedValue('Options migration failed for ' . count($report['errors'])
                . ' event(s), see the log; run the update again after fixing them: '
                . implode('; ', $report['errors']));
        }

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '20.3', self::RELEASE020_UPDATE003);
    }

    /**
     * the old options are migrated (update003): their tables are kept as *_legacy until the next major version, the
     * column booked_options of the registrations is dropped (the model has no column for it any more) - its copy
     * eventmanager_booked_options_legacy (update005) stays until the next major version, too
     */
    public function update004(): void
    {
        // schema changes (DDL) must not run inside the open transaction of the update: they would wait for the
        // metadata locks of that transaction forever
        Tinebase_TransactionManager::getInstance()->rollBack();

        foreach (['eventmanager_option', 'eventmanager_selection'] as $table) {
            if ($this->_backend->tableExists($table) && !$this->_backend->tableExists($table . '_legacy')) {
                $this->_backend->renameTable($table, $table . '_legacy');
            }
        }

        $registrationTable = EventManager_Model_Registration::TABLE_NAME;
        if ($this->_backend->columnExists('booked_options', $registrationTable)) {
            // copied by update005 already - this copies only what is still missing (nothing, normally)
            EventManager_Setup_OptionsMigration::keepBookedOptions($this->_backend);
            $this->_backend->dropCol($registrationTable, 'booked_options');
        }

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '20.4', self::RELEASE020_UPDATE004);
    }

    /**
     * the booked options of the registrations are copied to eventmanager_booked_options_legacy before the schema
     * updates of all apps run: on an update from 2025.11 they drop the column booked_options (Tinebase 19.6,
     * EventManager 19.7) before the migration (update003) - the migration reads the copy then
     */
    public function update005(): void
    {
        // schema changes (DDL) must not run inside the open transaction of the update: they would wait for the
        // metadata locks of that transaction forever
        Tinebase_TransactionManager::getInstance()->rollBack();

        EventManager_Setup_OptionsMigration::keepBookedOptions($this->_backend);

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '20.5', self::RELEASE020_UPDATE005);
    }

    /**
     * the events have the grants of their folder now, the registrations (with their answers) the grants of their
     * event - before, every user with the run right of EventManager had all of them. To keep that access, the group
     * of all users gets read, add, edit, delete and export on every event folder (as the folders of the setup); the
     * other grants of the folders are kept
     *
     * not if update 19.21 of 2026.11 gave the folders these grants already: the admins may have narrowed folders since
     * (its release notes ask them to), giving the grants again would undo that
     */
    public function update006(): void
    {
        if ($this->hasApplicationUpdateRan(EventManager_Config::APP_NAME, self::RELEASE019_UPDATE021)) {
            $this->addApplicationUpdate(EventManager_Config::APP_NAME, '20.6', self::RELEASE020_UPDATE006);
            return;
        }

        if (Tinebase_Core::isReplica()) {
            // the folders of the primary and their grants are replicated: they get the grant from the primary (its
            // update 20.6). The replica applies all modlogs of the primary first - then only the folders made on the
            // replica itself still lack the grant, the loop below doesn't change the folders of the primary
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

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '20.6', self::RELEASE020_UPDATE006);
    }

    /**
     * the texts of the events have the languages of Forms now (one list for the texts of an event and of its form):
     * the languages of the old list of EventManager that Forms doesn't have yet are added to the list of Forms (its
     * default language stays), the old config is removed
     */
    public function update007(): void
    {
        $formsConfig = Forms_Config::getInstance();
        $languages = $formsConfig->get(Forms_Config::LANGUAGES_AVAILABLE);
        $records = [];
        foreach ($languages->records as $record) {
            $records[] = array_filter($record->toArray(), fn ($value) => null !== $value);
        }
        $ids = array_column($records, 'id');
        $added = false;
        foreach (EventManager_Config::getOldLanguagesAvailable()[EventManager_Config::RECORDS] as $record) {
            if (!in_array($record['id'], $ids, true)) {
                $records[] = $record;
                $ids[] = $record['id'];
                $added = true;
            }
        }
        if ($added) {
            $formsConfig->set(Forms_Config::LANGUAGES_AVAILABLE, [
                Forms_Config::RECORDS       => $records,
                Forms_Config::DEFAULT_STR   => $languages->default,
            ]);
        }
        EventManager_Config::getInstance()->delete(EventManager_Config::OLD_LANGUAGES_AVAILABLE);

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '20.7', self::RELEASE020_UPDATE007);
    }
}
