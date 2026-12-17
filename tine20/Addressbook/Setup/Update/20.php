<?php

/**
 * tine Groupware
 *
 * @package     Addressbook
 * @subpackage  Setup
 * @license     https://www.gnu.org/licenses/agpl.html AGPL3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 *
 * this is 2027.11 (ONLY!)
 */
class Addressbook_Setup_Update_20 extends Setup_Update_Abstract
{
    protected const RELEASE020_UPDATE000 = __CLASS__ . '::update000';
    protected const RELEASE020_UPDATE001 = __CLASS__ . '::update001';
    protected const RELEASE020_UPDATE002 = __CLASS__ . '::update002';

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
        ],
    ];

    public function update000(): void
    {
        $this->addApplicationUpdate(Addressbook_Config::APP_NAME, '20.0', self::RELEASE020_UPDATE000);
    }

    /**
     * contact: preferred_phone
     */
    public function update001(): void
    {
        Setup_SchemaTool::updateSchema([Addressbook_Model_Contact::class]);
        $this->addApplicationUpdate(Addressbook_Config::APP_NAME, '20.1', self::RELEASE020_UPDATE001);
    }

    /**
     * contact: preferred_phone - the preferred phone number is a phone field marked with a star (like the preferred
     * e-mail), not a number of its own (tel_prefer: the row "Prefer" of the installations since 2024.11):
     * - a number of tel_prefer another phone field of the contact has: that field is the preferred one
     * - else the number moves to the field "Other" (tel_other) if it is empty, which is the preferred one then
     * - else it stays where it is
     * The row "Prefer" (system definition tel_prefer) is removed if no contact has a number there anymore - as in the
     * installations before 2024.11, which never had it.
     */
    public function update002(): void
    {
        // NOTE: without the transaction of the update - its reads of the contacts would block the schema update of
        //       deleteCustomField (ALTER TABLE on its own connection, waiting for the metadata lock)
        Tinebase_TransactionManager::getInstance()->rollBack();

        if (self::migrateTelPreferToPreferredPhone($this->getDb())) {
            // the system custom field of the definition shows the field in the contact (applyToContactModel) -
            // without it the field is disabled as in the model (its column stays)
            $cfCtrl = Tinebase_CustomField::getInstance();
            $appId = Tinebase_Application::getInstance()->getApplicationByName(Addressbook_Config::APP_NAME)
                ->getId();
            $cfc = $cfCtrl->getCustomFieldByNameAndApplication(
                $appId,
                'tel_prefer',
                Addressbook_Model_Contact::class,
                true
            );
            if (null !== $cfc) {
                $cfCtrl->deleteCustomField($cfc);
            }
        }

        $this->addApplicationUpdate(Addressbook_Config::APP_NAME, '20.2', self::RELEASE020_UPDATE002);
    }

    /**
     * the numbers of tel_prefer as preferred phone numbers (update002)
     *
     * @param Zend_Db_Adapter_Abstract $db
     * @return bool the definition tel_prefer was removed: no contact has a number there anymore
     */
    public static function migrateTelPreferToPreferredPhone(Zend_Db_Adapter_Abstract $db): bool
    {
        $table = SQL_TABLE_PREFIX . Addressbook_Model_Contact::TABLE_NAME;
        $definitionTable = SQL_TABLE_PREFIX . Addressbook_Model_ContactProperties_Definition::TABLE_NAME;
        $columns = array_keys($db->describeTable($table));

        // the phone fields with a column of their own (inline), besides tel_prefer
        $telFields = array_values(array_intersect($columns, array_diff($db->fetchCol($db->select()
            ->from($definitionTable, ['name'])
            ->where('model = ?', Addressbook_Model_ContactProperties_Phone::class)
            ->where('link_type = ?', Addressbook_Model_ContactProperties_Definition::LINK_TYPE_INLINE)
            ->where('is_deleted = 0')), ['tel_prefer'])));

        if (!in_array('tel_prefer', $columns)) {
            return false;
        }
        $hasNumber = $db->quoteIdentifier('tel_prefer') . ' IS NOT NULL AND ' . $db->quoteIdentifier('tel_prefer')
            . " <> ''";
        foreach ($db->fetchAll($db->select()->from($table)->where($hasNumber)) as $row) {
            $preferredField = null;
            foreach ($telFields as $telField) {
                $normalized = $row[$telField . '_normalized'] ?? null;
                $sameNumber = $row[$telField] === $row['tel_prefer']
                    || (!empty($normalized) && $normalized === $row['tel_prefer_normalized']);
                if (!empty($row[$telField]) && $sameNumber) {
                    $preferredField = $telField;
                    break;
                }
            }
            $set = ['tel_prefer' => null, 'tel_prefer_normalized' => null];
            if (null === $preferredField) {
                if (!in_array('tel_other', $telFields) || !empty($row['tel_other'])) {
                    continue;
                }
                $preferredField = 'tel_other';
                $set['tel_other'] = $row['tel_prefer'];
                $set['tel_other_normalized'] = $row['tel_prefer_normalized'];
            }
            $set['preferred_phone'] = $preferredField;
            $db->update($table, $set, $db->quoteInto($db->quoteIdentifier('id') . ' = ?', $row['id']));
        }

        if (0 !== (int)$db->fetchOne($db->select()->from($table, ['COUNT(*)'])->where($hasNumber))) {
            return false;
        }
        $db->delete($definitionTable, [
            $db->quoteInto($db->quoteIdentifier('name') . ' = ?', 'tel_prefer'),
            $db->quoteInto($db->quoteIdentifier('is_system') . ' = ?', 1),
        ]);
        return true;
    }
}
