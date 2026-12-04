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
    protected const RELEASE019_UPDATE003 = __CLASS__ . '::update003';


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
            self::RELEASE019_UPDATE003          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update003',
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

    /**
     * replace the custom field "site" of the events by the event field event_site (Calendar): the values are copied
     * to event_site (if that is empty), the filters of favorites are replaced by an event_site filter, then the custom
     * field is removed incl. its values
     */
    public function update003(): void
    {
        $cf = Tinebase_CustomField::getInstance()->getCustomFieldByNameAndApplication(
            Calendar_Config::APP_NAME,
            'site',
            Calendar_Model_Event::class
        );
        if ($cf) {
            // on all instances: the values are copied with sql (no modlog) and favorites are not replicated
            $this->_copyEventSiteCustomFieldValues($cf);
            $this->_replaceEventSiteCustomFieldFilters($cf);
            if (! Tinebase_Core::isReplica()) {
                Tinebase_CustomField::getInstance()->deleteCustomField($cf);
            }
        }
        $this->addApplicationUpdate(CrewScheduling_Config::APP_NAME, '19.3', self::RELEASE019_UPDATE003);
    }

    protected function _copyEventSiteCustomFieldValues(Tinebase_Model_CustomField_Config $cf): void
    {
        $events = SQL_TABLE_PREFIX . Calendar_Model_Event::TABLE_NAME;
        $customfields = SQL_TABLE_PREFIX . 'customfield';
        $contacts = SQL_TABLE_PREFIX . 'addressbook';
        // only existing contacts - the value might point to a contact that was purged
        $count = $this->_db->query('UPDATE ' . $events . ' e'
            . ' JOIN ' . $customfields . ' cf ON cf.record_id = e.id AND cf.customfield_id = '
            . $this->_db->quote($cf->getId())
            . ' JOIN ' . $contacts . ' c ON c.id = cf.value'
            . ' SET e.event_site = cf.value'
            . ' WHERE e.event_site IS NULL')->rowCount();

        if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) {
            Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                . ' Copied the site custom field to event_site of ' . $count . ' events');
        }
    }

    protected function _replaceEventSiteCustomFieldFilters(Tinebase_Model_CustomField_Config $cf): void
    {
        $filterIds = $this->_db->query('SELECT id FROM ' . SQL_TABLE_PREFIX . 'filter WHERE is_deleted = 0 AND '
            . $this->_db->quoteIdentifier('filters') . ' LIKE '
            . $this->_db->quote('%"cfId":"' . $cf->getId() . '"%'))->fetchAll(Zend_Db::FETCH_COLUMN, 0);
        if (empty($filterIds)) {
            return;
        }

        $persistentFilters = Tinebase_PersistentFilter::getInstance();
        $aclChecks = $persistentFilters->doContainerACLChecks(false);
        try {
            foreach ($filterIds as $filterId) {
                try {
                    $favorite = $persistentFilters->get($filterId);
                    $changed = false;
                    foreach ($favorite->filters->getFilter('customfield', true, true) as $cfFilter) {
                        $value = $cfFilter->getValue();
                        if (($value['cfId'] ?? null) !== $cf->getId()) {
                            continue;
                        }
                        $cfFilter->getParent()->addFilter(new Tinebase_Model_Filter_ForeignId(
                            'event_site',
                            'definedBy?condition=and&setOperator=oneOf',
                            $value['value'],
                            [
                                'controller'  => Addressbook_Controller_Contact::class,
                                'filtergroup' => Addressbook_Model_ContactFilter::class,
                            ]
                        ));
                        $cfFilter->getParent()->removeFilter($cfFilter);
                        $changed = true;
                    }
                    if ($changed) {
                        $persistentFilters->update($favorite);
                    }
                } catch (Exception $e) {
                    // a broken favorite must not stop the update
                    Tinebase_Exception::log($e);
                }
            }
        } finally {
            $persistentFilters->doContainerACLChecks($aclChecks);
        }
    }
}
