<?php

/**
 * tine Groupware
 *
 * @package     SSO
 * @subpackage  Setup
 * @license     http://www.gnu.org/licenses/agpl.html AGPL3
 * @copyright   Copyright (c) 2024 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 *
 * this is 2025.11 (ONLY!)
 */
class SSO_Setup_Update_18 extends Setup_Update_Abstract
{
    protected const RELEASE018_UPDATE000 = __CLASS__ . '::update000';
    protected const RELEASE018_UPDATE001 = __CLASS__ . '::update001';
    protected const RELEASE018_UPDATE002 = __CLASS__ . '::update002';
    protected const RELEASE018_UPDATE003 = __CLASS__ . '::update003';
    protected const RELEASE018_UPDATE004 = __CLASS__ . '::update004';
    protected const RELEASE018_UPDATE005 = __CLASS__ . '::update005';
    protected const RELEASE018_UPDATE006 = __CLASS__ . '::update006';
    protected const RELEASE018_UPDATE007 = __CLASS__ . '::update007';
    protected const RELEASE018_UPDATE008 = __CLASS__ . '::update008';
    protected const RELEASE018_UPDATE009 = __CLASS__ . '::update009';
    protected const RELEASE018_UPDATE010 = __CLASS__ . '::update010';

    static protected $_allUpdates = [
        self::PRIO_NORMAL_APP_STRUCTURE     => [
            self::RELEASE018_UPDATE001          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update001',
            ],
            self::RELEASE018_UPDATE002          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update002',
            ],
            self::RELEASE018_UPDATE004          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update004',
            ],
            self::RELEASE018_UPDATE006          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update006',
            ],
            self::RELEASE018_UPDATE007          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update007',
            ],
            self::RELEASE018_UPDATE008          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update008',
            ],
        ],
        self::PRIO_NORMAL_APP_UPDATE        => [
            self::RELEASE018_UPDATE000          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update000',
            ],
            self::RELEASE018_UPDATE003          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update003',
            ],
            self::RELEASE018_UPDATE004          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update004',
            ],
            self::RELEASE018_UPDATE005          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update005',
            ],
            self::RELEASE018_UPDATE009          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update009',
            ],
            self::RELEASE018_UPDATE010          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update010',
            ],
        ],
    ];

    public function update000(): void
    {
        $this->addApplicationUpdate(SSO_Config::APP_NAME, '18.0', self::RELEASE018_UPDATE000);
    }

    public function update001()
    {
        Setup_SchemaTool::updateSchema([
            SSO_Model_OAuthDeviceCode::class,
        ]);
        $this->addApplicationUpdate(SSO_Config::APP_NAME, '18.1', self::RELEASE018_UPDATE001);
    }

    public function update002()
    {
        Tinebase_TransactionManager::getInstance()->rollBack();

        foreach ($this->_backend->getOwnForeignKeys(SSO_Model_OAuthDeviceCode::TABLE_NAME) as $fKey) {
            $this->_backend->dropForeignKey(SSO_Model_OAuthDeviceCode::TABLE_NAME, $fKey['constraint_name']);
        }

        Setup_SchemaTool::updateSchema([
            SSO_Model_OAuthDeviceCode::class,
        ]);
        
        $this->_backend->dropTable('sso_oauth_device', SSO_Config::APP_NAME);

        $this->addApplicationUpdate(SSO_Config::APP_NAME, '18.2', self::RELEASE018_UPDATE002);
    }

    public function update003()
    {
        foreach (SSO_Controller_RelyingParty::getInstance()->getAll() as $rp) {
            $rp->{SSO_Model_RelyingParty::FLD_CONFIG}->isValid(); // set new default values re oauth grants
            SSO_Controller_RelyingParty::getInstance()->update($rp);
        }

        $this->addApplicationUpdate(SSO_Config::APP_NAME, '18.3', self::RELEASE018_UPDATE003);
    }

    public function update004()
    {
        Setup_SchemaTool::updateSchema([
            SSO_Model_RelyingParty::class,
        ]);
        $this->addApplicationUpdate(SSO_Config::APP_NAME, '18.4', self::RELEASE018_UPDATE004);
    }

    public function update005()
    {

        $this->_db->query('UPDATE ' . SQL_TABLE_PREFIX . SSO_Model_Token::TABLE_NAME . ' SET `ttl` = "' . Tinebase_DateTime::now()->addDay(7)->toString() . '" WHERE `ttl` IS NULL');

        SSO_Scheduler_Task::addDeleteExpiredTokensTask(Tinebase_Core::getScheduler());

        $this->addApplicationUpdate(SSO_Config::APP_NAME, '18.5', self::RELEASE018_UPDATE005);
    }


    public function update006(): void
    {
        Setup_SchemaTool::updateSchema([
            SSO_Model_ExternalIdp::class,
        ]);

        $this->addApplicationUpdate(SSO_Config::APP_NAME, '18.6', self::RELEASE018_UPDATE006);
    }

    public function update007(): void
    {
        Setup_SchemaTool::updateSchema([
            SSO_Model_ExternalIdp::class,
        ]);

        $this->addApplicationUpdate(SSO_Config::APP_NAME, '18.7', self::RELEASE018_UPDATE007);
    }

    public function update008(): void
    {
        Setup_SchemaTool::updateSchema([
            SSO_Model_ExternalIdp::class,
        ]);

        $this->addApplicationUpdate(SSO_Config::APP_NAME, '18.8', self::RELEASE018_UPDATE008);
    }

    /**
     * a random OAuth2 encryption key per instance - the authorization codes issued before are invalid then (they
     * are valid for some minutes only)
     */
    public function update009(): void
    {
        if (empty(SSO_Config::getInstance()->{SSO_Config::OAUTH2_ENCRYPTION_KEY})) {
            SSO_Controller::createOAuth2EncryptionKey();
        }

        $this->addApplicationUpdate(SSO_Config::APP_NAME, '18.9', self::RELEASE018_UPDATE009);
    }

    /**
     * the secrets of the OAuth2 relying parties go into the shared credential cache (as the converter of
     * SSO_Model_OAuthOIdRPConfig::FLD_SECRET does), the modification log and the system notes of the relying parties
     * keep no secret
     */
    public function update010(): void
    {
        // the secrets per relying party - to remove them from the notes
        $secrets = [];

        $rpTable = SQL_TABLE_PREFIX . SSO_Model_RelyingParty::TABLE_NAME;
        $cc = Tinebase_Auth_CredentialCache::getInstance();
        $adapter = explode('_', $cc->getCacheAdapter()::class);
        $adapter = end($adapter);
        try {
            $cc->setCacheAdapter('Shared');
            // also the deleted relying parties
            foreach ($this->_db->select()->from($rpTable, ['id', 'config'])
                    ->where($this->_db->quoteIdentifier(SSO_Model_RelyingParty::FLD_CONFIG_CLASS) . ' = ?',
                        SSO_Model_OAuthOIdRPConfig::class)
                    ->query()->fetchAll(Zend_Db::FETCH_ASSOC) as $row) {
                $config = json_decode((string) $row['config'], true);
                if (
                    ! is_array($config)
                    || ! is_string($secret = $config[SSO_Model_OAuthOIdRPConfig::FLD_SECRET] ?? null)
                    || '' === $secret
                ) {
                    continue;
                }
                $secrets[$row['id']][] = $secret;
                $sharedCredentials = $cc->cacheCredentials(null, $secret, null, true /* save in DB */,
                    Tinebase_DateTime::now()->addYear(100));
                $oldCcId = $config[SSO_Model_OAuthOIdRPConfig::FLD_SECRET_CCID] ?? null;
                $config[SSO_Model_OAuthOIdRPConfig::FLD_SECRET] = null;
                $config[SSO_Model_OAuthOIdRPConfig::FLD_SECRET_CCID] = $sharedCredentials->getId();
                $this->_db->update($rpTable, ['config' => json_encode($config)],
                    $this->_db->quoteInto($this->_db->quoteIdentifier('id') . ' = ?', $row['id']));
                if ($oldCcId) {
                    $cc->delete($oldCcId);
                }
            }
        } finally {
            $cc->setCacheAdapter($adapter);
        }

        $modlogTable = SQL_TABLE_PREFIX . 'timemachine_modlog';
        // Tinebase update 19.7 drops old_value: it exists only if this update runs before it (update from 2025.11)
        $valueColumns = $this->_backend->columnExists('old_value', 'timemachine_modlog')
            ? ['old_value', 'new_value'] : ['new_value'];
        foreach ($this->_db->select()->from($modlogTable, array_merge(['id', 'record_id'], $valueColumns))
                ->where($this->_db->quoteIdentifier('record_type') . ' = ?', SSO_Model_RelyingParty::class)
                ->query()->fetchAll(Zend_Db::FETCH_ASSOC) as $row) {
            $data = [];
            foreach ($valueColumns as $column) {
                if (! is_string($row[$column]) || ! str_contains($row[$column], SSO_Model_OAuthOIdRPConfig::FLD_SECRET)) {
                    continue;
                }
                $value = json_decode($row[$column], true);
                $found = [];
                if (is_array($value) && $this->_removeRelyingPartySecrets($value, $found)) {
                    $data[$column] = json_encode($value);
                    $secrets[$row['record_id']] = array_merge($secrets[$row['record_id']] ?? [], $found);
                }
            }
            if (!empty($data)) {
                $this->_db->update($modlogTable, $data,
                    $this->_db->quoteInto($this->_db->quoteIdentifier('id') . ' = ?', $row['id']));
            }
        }

        // the system notes (created, changed) list the changed fields with their values
        $notesTable = SQL_TABLE_PREFIX . 'notes';
        foreach ($secrets as $rpId => $rpSecrets) {
            $rpSecrets = array_unique($rpSecrets);
            // the longer ones first - a secret may contain another one
            usort($rpSecrets, fn($a, $b) => strlen($b) <=> strlen($a));
            foreach ($this->_db->select()->from($notesTable, ['id', Tinebase_Model_Note::FLD_NOTE])
                    ->where($this->_db->quoteIdentifier(Tinebase_Model_Note::FLD_RECORD_MODEL) . ' = ?',
                        SSO_Model_RelyingParty::class)
                    ->where($this->_db->quoteIdentifier(Tinebase_Model_Note::FLD_RECORD_ID) . ' = ?', $rpId)
                    ->query()->fetchAll(Zend_Db::FETCH_ASSOC) as $row) {
                $note = str_replace($rpSecrets, '********', (string) $row[Tinebase_Model_Note::FLD_NOTE]);
                if ($note !== $row[Tinebase_Model_Note::FLD_NOTE]) {
                    $this->_db->update($notesTable, [Tinebase_Model_Note::FLD_NOTE => $note],
                        $this->_db->quoteInto($this->_db->quoteIdentifier('id') . ' = ?', $row['id']));
                }
            }
        }

        $this->addApplicationUpdate(SSO_Config::APP_NAME, '18.10', self::RELEASE018_UPDATE010);
    }

    /**
     * replaces the secrets in the (diff) data of a relying party like the modlog does for password fields
     *
     * @param array $found the replaced secrets
     * @return bool true if a secret was replaced
     */
    protected function _removeRelyingPartySecrets(array &$data, array &$found): bool
    {
        $replaced = false;
        foreach ($data as $key => &$value) {
            if (
                SSO_Model_OAuthOIdRPConfig::FLD_SECRET === $key && is_string($value) && '' !== $value
                && '********' !== $value
            ) {
                $found[] = $value;
                $value = '********';
                $replaced = true;
            } elseif (is_array($value)) {
                $replaced = $this->_removeRelyingPartySecrets($value, $found) || $replaced;
            }
        }
        return $replaced;
    }
}
