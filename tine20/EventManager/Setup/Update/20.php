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

    static protected $_allUpdates = [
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
     * to the apps of their users
     */
    protected function _giveTheRunRightOfFormsToTheRolesOfEventManager(): void
    {
        $applications = Tinebase_Application::getInstance();
        $eventManagerId = $applications->getApplicationByName(EventManager_Config::APP_NAME)->getId();
        $formsId = $applications->getApplicationByName(Forms_Config::APP_NAME)->getId();
        $db = $this->getDb();
        $roleIds = $db->fetchCol($db->select()
            ->distinct()
            ->from(SQL_TABLE_PREFIX . 'role_rights', ['role_id'])
            ->where($db->quoteIdentifier('application_id') . ' = ?', $eventManagerId)
            ->where($db->quoteIdentifier('right') . ' = ?', Tinebase_Acl_Rights::RUN));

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

        $this->addApplicationUpdate(EventManager_Config::APP_NAME, '20.3', self::RELEASE020_UPDATE003);
    }
}
