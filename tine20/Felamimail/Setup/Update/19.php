<?php

/**
 * tine Groupware
 *
 * @package     Felamimail
 * @subpackage  Setup
 * @license     https://www.gnu.org/licenses/agpl.html AGPL3
 * @copyright   Copyright (c) 2025 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 *
 * this is 2026.11 (ONLY!)
 */
class Felamimail_Setup_Update_19 extends Setup_Update_Abstract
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
            self::RELEASE019_UPDATE002          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update002',
            ],
            self::RELEASE019_UPDATE003          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update003',
            ],
        ],
        self::PRIO_NORMAL_APP_UPDATE        => [
            self::RELEASE019_UPDATE000          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update000',
            ],
            self::RELEASE019_UPDATE004          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update004',
            ],
        ],
    ];

    public function update000(): void
    {
        $this->addApplicationUpdate(Felamimail_Config::APP_NAME, '19.0', self::RELEASE019_UPDATE000);
    }

    public function update001(): void
    {
        if (!$this->_backend->columnExists('sieve_spam_move', 'felamimail_account')) {
            $declaration = new Setup_Backend_Schema_Field_Xml('<field>
                <name>sieve_spam_move</name>
                <type>boolean</type>
                <default>false</default>
            </field>');
            $this->_backend->addCol('felamimail_account', $declaration);
        }

        if ($this->getTableVersion('felamimail_account') < 33) {
            $this->setTableVersion('felamimail_account', 33);
        }

        $this->addApplicationUpdate(Felamimail_Config::APP_NAME, '19.1', self::RELEASE019_UPDATE001);
    }

    public function update002(): void
    {
        if (!$this->_backend->columnExists('purge_date', 'felamimail_account')) {
            $this->_backend->addCol('felamimail_account', new Setup_Backend_Schema_Field_Xml(
                '<field>
                    <name>purge_date</name>
                    <type>date</type>
                    <notnull>false</notnull>
                </field>'));
            if ($this->getTableVersion('felamimail_account') < 34) {
                $this->setTableVersion('felamimail_account', 34);
            }
        }

        $this->addApplicationUpdate(Felamimail_Config::APP_NAME, '19.2', self::RELEASE019_UPDATE002);
    }

    /**
     * attachment cache: url of external images
     */
    public function update003(): void
    {
        Setup_SchemaTool::updateSchema([Felamimail_Model_AttachmentCache::class]);

        $this->addApplicationUpdate(Felamimail_Config::APP_NAME, '19.3', self::RELEASE019_UPDATE003);
    }

    /**
     * config filterEmailUris is replaced by externalImages: true (default) -> on demand, false (the browser loaded
     * the external images) -> always (loaded by the server)
     */
    public function update004(): void
    {
        $appId = Tinebase_Application::getInstance()->getApplicationByName(Felamimail_Config::APP_NAME)->getId();
        $dbValue = $this->_db->fetchOne($this->_db->select()
            ->from(SQL_TABLE_PREFIX . 'config', ['value'])
            ->where($this->_db->quoteIdentifier('application_id') . ' = ?', $appId)
            ->where($this->_db->quoteIdentifier('name') . ' = ?', 'filterEmailUris'));
        if (false !== $dbValue) {
            $filterEmailUris = json_decode((string)$dbValue, true);
        } else {
            $filterEmailUris = Felamimail_Config::getInstance()->getConfigFileSection('filterEmailUris')
                ['filterEmailUris'] ?? true;
        }

        if (false === $filterEmailUris || in_array($filterEmailUris, [0, '0', 'false'], true)) {
            $always = Felamimail_Config::EXTERNAL_IMAGES_ALWAYS;
            Felamimail_Config::getInstance()->set(Felamimail_Config::EXTERNAL_IMAGES, $always);
        }
        if (false !== $dbValue) {
            $this->_db->delete(SQL_TABLE_PREFIX . 'config', [
                $this->_db->quoteIdentifier('application_id') . ' = ?' => $appId,
                $this->_db->quoteIdentifier('name') . ' = ?' => 'filterEmailUris',
            ]);
            Felamimail_Config::getInstance()->clearCache();
        }

        $this->addApplicationUpdate(Felamimail_Config::APP_NAME, '19.4', self::RELEASE019_UPDATE004);
    }
}
