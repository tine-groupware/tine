<?php

/**
 * tine Groupware
 *
 * @package     ActiveSync
 * @subpackage  Setup
 * @license     https://www.gnu.org/licenses/agpl.html AGPL3
 * @copyright   Copyright (c) 2025 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 *
 * this is 2026.11 (ONLY!)
 */
class ActiveSync_Setup_Update_19 extends Setup_Update_Abstract
{
    protected const RELEASE019_UPDATE000 = __CLASS__ . '::update000';
    protected const RELEASE019_UPDATE001 = __CLASS__ . '::update001';

    static protected $_allUpdates = [
        self::PRIO_NORMAL_APP_STRUCTURE     => [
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
        ],
    ];

    public function update000(): void
    {
        $this->addApplicationUpdate(ActiveSync_Config::APP_NAME, '19.0', self::RELEASE019_UPDATE000);
    }

    /**
     * protocol version per device: the highest version the device may use (empty: config defaultMaxProtocolVersion)
     * and the versions the device got last (OPTIONS / X-MS-RP)
     */
    public function update001(): void
    {
        if (!$this->_backend->columnExists('max_protocol_version', 'acsync_device')) {
            $this->_backend->addCol('acsync_device', new Setup_Backend_Schema_Field_Xml('<field>
                    <name>max_protocol_version</name>
                    <type>text</type>
                    <length>10</length>
                    <notnull>false</notnull>
                </field>'));
        }
        if (!$this->_backend->columnExists('announced_protocol_versions', 'acsync_device')) {
            $this->_backend->addCol('acsync_device', new Setup_Backend_Schema_Field_Xml('<field>
                    <name>announced_protocol_versions</name>
                    <type>text</type>
                    <length>255</length>
                    <notnull>false</notnull>
                </field>'));
        }
        if ($this->getTableVersion('acsync_device') < 8) {
            $this->setTableVersion('acsync_device', 8);
        }

        $this->addApplicationUpdate(ActiveSync_Config::APP_NAME, '19.1', self::RELEASE019_UPDATE001);
    }
}
