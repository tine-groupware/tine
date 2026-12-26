<?php

/**
 * tine Groupware
 *
 * @package     Addressbook
 * @subpackage  Setup
 * @license     https://www.gnu.org/licenses/agpl.html AGPL3
 * @copyright   Copyright (c) 2024-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 *
 * this is 2025.11 (ONLY!)
 */
class Addressbook_Setup_Update_18 extends Setup_Update_Abstract
{
    protected const RELEASE018_UPDATE000 = __CLASS__ . '::update000';
    protected const RELEASE018_UPDATE001 = __CLASS__ . '::update001';
    protected const RELEASE018_UPDATE002 = __CLASS__ . '::update002';
    protected const RELEASE018_UPDATE003 = __CLASS__ . '::update003';
    protected const RELEASE018_UPDATE004 = __CLASS__ . '::update004';
    protected const RELEASE018_UPDATE005 = __CLASS__ . '::update005';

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
            self::RELEASE018_UPDATE003          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update003',
            ],
        ],
        self::PRIO_NORMAL_APP_UPDATE        => [
            self::RELEASE018_UPDATE000          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update000',
            ],
            self::RELEASE018_UPDATE004          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update004',
            ],
            self::RELEASE018_UPDATE005          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update005',
            ],
        ],
    ];

    public function update000()
    {
        $this->addApplicationUpdate(Addressbook_Config::APP_NAME, '18.0', self::RELEASE018_UPDATE000);
    }

    public function update001()
    {
        Setup_SchemaTool::updateSchema([
            Addressbook_Model_Contact::class,
        ]);

        $this->addApplicationUpdate(Addressbook_Config::APP_NAME, '18.1', self::RELEASE018_UPDATE001);
    }

    public function update002()
    {
        Setup_SchemaTool::updateSchema([
            Addressbook_Model_Contact::class,
        ]);

        $this->addApplicationUpdate(Addressbook_Config::APP_NAME, '18.2', self::RELEASE018_UPDATE002);
    }

    public function update003()
    {
        Setup_SchemaTool::updateSchema([
            Addressbook_Model_Contact::class,
        ]);

        $this->addApplicationUpdate(Addressbook_Config::APP_NAME, '18.3', self::RELEASE018_UPDATE003);
    }

    public function update004()
    {
        Tinebase_TransactionManager::getInstance()->rollBack();

        $db = $this->getDb();

        $result = $db->query(
            'select id from ' . SQL_TABLE_PREFIX .
            Addressbook_Model_Contact::TABLE_NAME .
            " where (adr_one_countryname != '' OR adr_two_countryname != '') AND is_deleted = 0"
        );

        $contactIds = $result->fetchAll(Zend_Db::FETCH_COLUMN, 0);
        $acl = Addressbook_Controller_Contact::getInstance()->doContainerACLChecks(false);

        foreach ($contactIds as $contact_id) {
            $countryValues = ['adr_one_countryname', 'adr_two_countryname'];
            try {
                $contact = Addressbook_Controller_Contact::getInstance()->get($contact_id);
            } catch (Exception $e) {
                continue;
            }
            foreach ($countryValues as $adr_country) {
                $countryName = $contact->$adr_country;

                if (empty($countryName)) {
                    continue;
                }

                $ISOCode = Tinebase_Translation::getRegionCodeByCountryName($countryName);

                if ($ISOCode && $countryName !== $ISOCode) {
                    $db->query(
                        'UPDATE ' . SQL_TABLE_PREFIX . Addressbook_Model_Contact::TABLE_NAME .
                        ' SET ' . $adr_country . ' = ' . $db->quote($ISOCode) .
                        ' WHERE id = ' . $db->quote($contact_id)
                    );
                }
            }
        }

        Addressbook_Controller_Contact::getInstance()->doContainerACLChecks($acl);

        $this->addApplicationUpdate(Addressbook_Config::APP_NAME, '18.4',
            self::RELEASE018_UPDATE004);
    }

    /**
     * phone properties of the contacts: apply changes that had no effect, remove what deleted ones left behind
     */
    public function update005(): void
    {
        // NOTE: without the transaction of the update - its reads of the contacts would block the schema updates of
        //       the custom fields (ALTER TABLE on its own connection, waiting for the metadata lock)
        Tinebase_TransactionManager::getInstance()->rollBack();

        self::repairPhoneProperties();

        $this->addApplicationUpdate(Addressbook_Config::APP_NAME, '18.5', self::RELEASE018_UPDATE005);
    }

    /**
     * NOTE: a schema update drops each column that is not in the model. The two custom fields of an existing property
     *       must be there all the time, otherwise the numbers of the contacts are lost: only their definition is
     *       updated here (Addressbook_Model_ContactProperties_Definition::applyToContactModel), they are never deleted
     *       and added again.
     */
    public static function repairPhoneProperties(): void
    {
        if (Tinebase_Core::isReplica()) {
            // it gets the custom fields from the primary
            return;
        }

        $db = Tinebase_Core::getDb();
        $cfCtrl = Tinebase_CustomField::getInstance();
        $appId = Tinebase_Application::getInstance()->getApplicationByName(Addressbook_Config::APP_NAME)->getId();
        $getCustomField = fn(string $name): ?Tinebase_Model_CustomField_Config =>
            $cfCtrl->getCustomFieldByNameAndApplication($appId, $name, Addressbook_Model_Contact::class, true, true);
        $definitions = Addressbook_Controller_ContactProperties_Definition::getInstance()->getBackend()->getAll();

        // the normalized numbers of deleted properties. First, a new property may have the name of a deleted one
        $deletedNames = $db->fetchCol($db->select()->distinct()
            ->from(SQL_TABLE_PREFIX . Addressbook_Model_ContactProperties_Definition::TABLE_NAME, ['name'])
            ->where('model = ?', Addressbook_Model_ContactProperties_Phone::class)
            ->where('is_deleted = 1'));
        foreach ($deletedNames as $name) {
            $normalizedName = Addressbook_Model_ContactProperties_Phone::getNormalizedFieldName($name);
            $customField = $getCustomField($normalizedName);
            if (
                null !== $customField && null === $getCustomField($name)
                && !$definitions->find(Addressbook_Model_ContactProperties_Definition::FLD_NAME, $normalizedName)
            ) {
                $cfCtrl->deleteCustomField($customField);
            }
        }

        /** @var Addressbook_Model_ContactProperties_Definition $definition */
        foreach ($definitions as $definition) {
            if (
                $definition->{Addressbook_Model_ContactProperties_Definition::FLD_IS_APPLIED}
                || Addressbook_Model_ContactProperties_Phone::class !==
                    $definition->{Addressbook_Model_ContactProperties_Definition::FLD_MODEL}
            ) {
                continue;
            }
            try {
                $definition->applyToContactModel();
            } catch (Exception $e) {
                // it stays as it is, an admin can save it again
                Tinebase_Exception::log($e);
            }
        }
    }
}
