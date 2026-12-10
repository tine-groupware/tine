<?php

/**
 * tine Groupware
 *
 * @package     CrewScheduling
 * @subpackage  Setup
 * @license     https://www.gnu.org/licenses/agpl.html AGPL3
 * @copyright   Copyright (c) 2025 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 *
 * this is 2026.11 (ONLY!)
 */
class CrewScheduling_Setup_Update_19 extends Setup_Update_Abstract
{
    protected const RELEASE019_UPDATE000 = __CLASS__ . '::update000';
    protected const RELEASE019_UPDATE001 = __CLASS__ . '::update001';
    protected const RELEASE019_UPDATE002 = __CLASS__ . '::update002';


    static protected $_allUpdates = [
        self::PRIO_NORMAL_APP_STRUCTURE => [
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
            self::RELEASE019_UPDATE002          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update002',
            ],
        ],
    ];

    public function update000(): void
    {
        $this->addApplicationUpdate(CrewScheduling_Config::APP_NAME, '19.0', self::RELEASE019_UPDATE000);
    }

    public function update001(): void
    {
        Setup_SchemaTool::updateSchema([
            CrewScheduling_Model_EventTypeConfig::class,
        ]);
        $this->addApplicationUpdate(CrewScheduling_Config::APP_NAME, '19.1', self::RELEASE019_UPDATE001);
    }

    /**
     * remove the custom field "schedulingRole" of the lists (incl. its values) - not used anymore, the lists were
     * migrated to the required groups of the scheduling roles
     */
    public function update002(): void
    {
        if (! Tinebase_Core::isReplica()) {
            $cf = Tinebase_CustomField::getInstance()->getCustomFieldByNameAndApplication(
                Addressbook_Config::APP_NAME,
                'schedulingRole',
                Addressbook_Model_List::class
            );
            if ($cf) {
                Tinebase_CustomField::getInstance()->deleteCustomField($cf);
            }
        }
        $this->addApplicationUpdate(CrewScheduling_Config::APP_NAME, '19.2', self::RELEASE019_UPDATE002);
    }
}
