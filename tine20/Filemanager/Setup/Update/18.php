<?php

/**
 * tine Groupware
 *
 * @package     Filemanager
 * @subpackage  Setup
 * @license     http://www.gnu.org/licenses/agpl.html AGPL3
 * @copyright   Copyright (c) 2024-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 *
 * this is 2025.11 (ONLY!)
 */
class Filemanager_Setup_Update_18 extends Setup_Update_Abstract
{
    protected const RELEASE018_UPDATE000 = __CLASS__ . '::update000';
    protected const RELEASE018_UPDATE001 = __CLASS__ . '::update001';

    static protected $_allUpdates = [
        self::PRIO_NORMAL_APP_UPDATE        => [
            self::RELEASE018_UPDATE000          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update000',
            ],
            self::RELEASE018_UPDATE001          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update001',
            ],
        ],
    ];

    public function update000(): void
    {
        $this->addApplicationUpdate(Filemanager_Config::APP_NAME, '18.0', self::RELEASE018_UPDATE000);
    }

    /**
     * download links without expiry time get creation_time + default validity
     *
     * download links of Felamimail attachments were created without expiry time (wrong field name)
     */
    public function update001(): void
    {
        $days = (int) Filemanager_Config::getInstance()->{Filemanager_Config::PUBLIC_DOWNLOAD_DEFAULT_VALID_TIME};
        $count = $this->_db->update(SQL_TABLE_PREFIX . 'filemanager_downloadlink', [
            'expiry_time' => new Zend_Db_Expr('DATE_ADD(' . $this->_db->quoteIdentifier('creation_time')
                . ' , INTERVAL ' . $days . ' DAY)'),
        ], $this->_db->quoteIdentifier('expiry_time') . ' IS NULL');

        if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
            Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                . ' Set expiry time of ' . $count . ' download links without expiry time');
        }

        $this->addApplicationUpdate(Filemanager_Config::APP_NAME, '18.1', self::RELEASE018_UPDATE001);
    }
}
