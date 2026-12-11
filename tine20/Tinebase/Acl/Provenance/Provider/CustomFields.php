<?php

declare(strict_types=1);

/**
 * Tine 2.0
 *
 * @package     Tinebase
 * @subpackage  Acl
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * the grants of custom fields (customfield_acl: read / write) - for a user with the query of
 * Tinebase_CustomField_Config::getByAcl() (Tinebase_Container::addGrantsSql() on customfield_acl)
 *
 * @package     Tinebase
 * @subpackage  Acl
 */
class Tinebase_Acl_Provenance_Provider_CustomFields extends Tinebase_Acl_Provenance_Provider_Abstract
{
    public const OBJECT_TYPE = 'customfield';

    public const CHECK_GET_BY_ACL = 'Tinebase_CustomField_Config::getByAcl';

    public const STEP_GRANT = 'grant_row';

    public function getObjectTypes(): array
    {
        return [self::OBJECT_TYPE];
    }

    public function getChecks(): array
    {
        return [self::CHECK_GET_BY_ACL];
    }

    public function forSubject(Tinebase_Acl_Provenance_Subject $subject): array
    {
        $db = Tinebase_Core::getDb();
        $select = $this->_getAclSelect();
        $roleOrigins = [];

        switch ($subject->type) {
            case Tinebase_Acl_Provenance_Subject::TYPE_USER:
                Tinebase_Container::addGrantsSql($select, $subject->id, '*', 'customfield_acl');
                $roleOrigins = Tinebase_Acl_Roles::getInstance()->getRoleMembershipOrigins($subject->id);
                break;
            case Tinebase_Acl_Provenance_Subject::TYPE_GROUP:
            case Tinebase_Acl_Provenance_Subject::TYPE_ROLE:
                $select->where($this->_getMembershipWhere($subject, 'customfield_acl'));
                break;
            default:
                return [];
        }

        $result = [];
        foreach ($db->query($select)->fetchAll(Zend_Db::FETCH_ASSOC) as $row) {
            $permission = $this->_getPermission(
                $result,
                $subject,
                $this->_getObject($row),
                $this->_getGrantPermission($row['account_grant'])
            );
            $tail = [$this->_getStep(self::STEP_GRANT, (string)$row['acl_id'], $row['account_grant'])];
            $editAt = ['type' => self::OBJECT_TYPE, 'id' => (string)$row['customfield_id']];
            $paths = Tinebase_Acl_Provenance_Subject::TYPE_USER === $subject->type
                ? $this->_getUserPaths(
                    $subject,
                    (string)$row['account_type'],
                    (string)$row['account_id'],
                    $roleOrigins,
                    $tail,
                    $editAt
                )
                : [$this->_getMembershipPath(
                    $subject,
                    (string)$row['account_type'],
                    (string)$row['account_id'],
                    $tail,
                    $editAt
                )];
            foreach ($paths as $path) {
                $permission->addPath($path);
            }
        }
        return array_values($result);
    }

    public function forObject(string $objectType, string $objectId): array
    {
        $db = Tinebase_Core::getDb();
        $anyoneDisabled = (bool)Tinebase_Config::getInstance()->get(Tinebase_Config::ANYONE_ACCOUNT_DISABLED);
        $result = [];
        foreach (
            $db->query($this->_getAclSelect()->where(
                $db->quoteIdentifier('customfield_config.id') . ' = ?',
                $objectId
            ))->fetchAll(Zend_Db::FETCH_ASSOC) as $row
        ) {
            $subject = new Tinebase_Acl_Provenance_Subject(
                $row['account_type'],
                (string)$row['account_id'],
                $this->_getName($row['account_type'], (string)$row['account_id'])
            );
            $isAnyone = Tinebase_Acl_Provenance_Subject::TYPE_ANYONE === $subject->type;
            $this->_getPermission(
                $result,
                $subject,
                $this->_getObject($row),
                $this->_getGrantPermission($row['account_grant'])
            )
                ->addPath(new Tinebase_Acl_Provenance_Path(
                    $isAnyone ? Tinebase_Acl_Provenance_Path::SOURCE_ANYONE
                        : Tinebase_Acl_Provenance_Path::SOURCE_DIRECT,
                    [$this->_getSubjectStep($subject), $this->_getStep(
                        self::STEP_GRANT,
                        (string)$row['acl_id'],
                        $row['account_grant']
                    )],
                    editAt: ['type' => self::OBJECT_TYPE, 'id' => (string)$row['customfield_id']],
                    // addGrantsSql() ignores the rows of anyone if they are disabled
                    appliedBy: $isAnyone && $anyoneDisabled ? [] : null
                ));
        }
        return array_values($result);
    }

    protected function _getAclSelect(): Zend_Db_Select
    {
        $db = Tinebase_Core::getDb();
        return $db->select()
            ->distinct()
            ->from(
                ['customfield_config' => SQL_TABLE_PREFIX . 'customfield_config'],
                ['customfield_id' => 'id', 'name', 'model', 'application_id']
            )
            ->join(
                ['customfield_acl' => SQL_TABLE_PREFIX . 'customfield_acl'],
                $db->quoteIdentifier('customfield_acl.customfield_id') . ' = '
                    . $db->quoteIdentifier('customfield_config.id'),
                ['acl_id' => 'id', 'account_type', 'account_id', 'account_grant']
            );
    }

    protected function _getObject(array $row): array
    {
        try {
            $app = Tinebase_Application::getInstance()->getApplicationById($row['application_id'])->name;
        } catch (Tinebase_Exception_NotFound) {
            $app = null;
        }
        return [
            'type'  => self::OBJECT_TYPE,
            'id'    => (string)$row['customfield_id'],
            'name'  => $row['name'],
            'app'   => $app,
            'model' => $row['model'],
        ];
    }

    protected function _getGrantPermission(string $grant): array
    {
        // labels: getAllGrantsMC() comes with the labels of all grants (R1)
        $grantsMC = method_exists(Tinebase_Model_CustomField_Grant::class, 'getAllGrantsMC')
            ? Tinebase_Model_CustomField_Grant::getAllGrantsMC() : [];
        return [
            'kind'        => Tinebase_Acl_Provenance_EffectivePermission::KIND_GRANT,
            'name'        => $grant,
            'label'       => $grantsMC[$grant][Tinebase_ModelConfiguration_Const::LABEL] ?? null,
            'description' => $grantsMC[$grant][Tinebase_ModelConfiguration_Const::DESCRIPTION] ?? null,
        ];
    }
}
