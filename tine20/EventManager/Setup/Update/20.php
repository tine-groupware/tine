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
        ],
    ];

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
}
