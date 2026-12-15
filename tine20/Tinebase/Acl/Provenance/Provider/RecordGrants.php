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
 * the grants of records with their own grants table (Tinebase_Controller_Record_Grants), e.g. favorites or mail
 * accounts
 *
 * Two checks: the search (Tinebase_Container::addGrantsSql() on the grants table, like
 * Tinebase_Model_Filter_GrantsFilterGroup) and Tinebase_Controller_Record_Grants::hasGrant() (the grant rows with
 * Tinebase_Model_Grants::appliesToUser()). They differ: the admin grant implies the others only in the search, grants
 * for anyone count in hasGrant() also if they are disabled, and roles added at runtime count only in the search.
 *
 * @package     Tinebase
 * @subpackage  Acl
 */
class Tinebase_Acl_Provenance_Provider_RecordGrants extends Tinebase_Acl_Provenance_Provider_Abstract
{
    public const CHECK_SEARCH = 'Tinebase_Container::addGrantsSql';
    public const CHECK_HAS_GRANT = 'Tinebase_Controller_Record_Grants::hasGrant';

    public const STEP_GRANT = 'grant_row';

    /**
     * @param string $_objectType e.g. 'favorite'
     * @param class-string<Tinebase_Controller_Record_Grants> $_controllerClass
     * @param string $_aclTable the grants table (without prefix)
     */
    public function __construct(
        protected string $_objectType,
        protected string $_controllerClass,
        protected string $_aclTable
    ) {
    }

    public function getObjectTypes(): array
    {
        return [$this->_objectType];
    }

    public function getChecks(): array
    {
        return [self::CHECK_SEARCH, self::CHECK_HAS_GRANT];
    }

    public function forSubject(Tinebase_Acl_Provenance_Subject $subject): array
    {
        $db = Tinebase_Core::getDb();
        $select = $this->_getAclSelect();
        $roleOrigins = [];
        $rows = [];

        switch ($subject->type) {
            case Tinebase_Acl_Provenance_Subject::TYPE_USER:
                Tinebase_Container::addGrantsSql($select, $subject->id, '*', 'acl');
                $roleOrigins = Tinebase_Acl_Roles::getInstance()->getRoleMembershipOrigins($subject->id);
                $rows = $db->query($select)->fetchAll(Zend_Db::FETCH_ASSOC);
                if (Tinebase_Config::getInstance()->get(Tinebase_Config::ANYONE_ACCOUNT_DISABLED)) {
                    // the search leaves them out, hasGrant() not
                    foreach (
                        $db->query($this->_getAclSelect()->where($db->quoteIdentifier('acl.account_type')
                        . ' = ?', Tinebase_Acl_Rights::ACCOUNT_TYPE_ANYONE))->fetchAll(Zend_Db::FETCH_ASSOC) as $row
                    ) {
                        $row['_appliedBy'] = [self::CHECK_HAS_GRANT];
                        $rows[] = $row;
                    }
                }
                break;
            case Tinebase_Acl_Provenance_Subject::TYPE_GROUP:
            case Tinebase_Acl_Provenance_Subject::TYPE_ROLE:
                // what a member gets through the group / role
                $rows = $db->query($select->where($this->_getMembershipWhere($subject, 'acl')))
                    ->fetchAll(Zend_Db::FETCH_ASSOC);
                break;
            default:
                return [];
        }

        $objects = $this->_getObjects(array_unique(array_column($rows, 'record_id')));
        $result = [];
        foreach ($rows as $row) {
            if (!isset($objects[$row['record_id']])) {
                continue;
            }
            $permission = $this->_getPermission(
                $result,
                $subject,
                $objects[$row['record_id']],
                $this->_getGrantPermission($row['account_grant'])
            );
            foreach ($this->_getRowPaths($subject, $row, $roleOrigins) as $path) {
                $permission->addPath($path);
            }
        }

        $this->_addImpliedByAdminGrant($result);
        return array_values($result);
    }

    public function forObject(string $objectType, string $objectId): array
    {
        return $this->_forAclRecord($objectId, null);
    }

    /**
     * the recipients of the grants of a record (for nodes: the node with the grants)
     *
     * @param array{type: string, id: string, name?: ?string}|null $inheritedFrom
     * @return Tinebase_Acl_Provenance_EffectivePermission[]
     */
    protected function _forAclRecord(string $recordId, ?array $inheritedFrom, ?array $object = null): array
    {
        $db = Tinebase_Core::getDb();
        $object ??= $this->_getObjects([$recordId])[$recordId] ?? null;
        if (null === $object) {
            throw new Tinebase_Exception_NotFound($this->_objectType . ' ' . $recordId . ' not found');
        }

        $anyoneDisabled = (bool)Tinebase_Config::getInstance()->get(Tinebase_Config::ANYONE_ACCOUNT_DISABLED);
        $result = [];
        foreach (
            $db->query($this->_getAclSelect()->where($db->quoteIdentifier('acl.record_id') . ' = ?', $recordId))
                     ->fetchAll(Zend_Db::FETCH_ASSOC) as $row
        ) {
            $subject = new Tinebase_Acl_Provenance_Subject(
                $row['account_type'],
                (string)$row['account_id'],
                $this->_getName($row['account_type'], (string)$row['account_id'])
            );
            $permission = $this->_getPermission(
                $result,
                $subject,
                $object,
                $this->_getGrantPermission($row['account_grant'])
            );
            $isAnyone = Tinebase_Acl_Provenance_Subject::TYPE_ANYONE === $subject->type;
            $permission->addPath(new Tinebase_Acl_Provenance_Path(
                null !== $inheritedFrom ? Tinebase_Acl_Provenance_Path::SOURCE_INHERITED
                    : ($isAnyone ? Tinebase_Acl_Provenance_Path::SOURCE_ANYONE
                        : Tinebase_Acl_Provenance_Path::SOURCE_DIRECT),
                [$this->_getSubjectStep($subject), $this->_getStep(
                    self::STEP_GRANT,
                    (string)$row['acl_id'],
                    $row['account_grant']
                )],
                inheritedFrom: $inheritedFrom,
                editAt: ['type' => $this->_objectType, 'id' => $recordId],
                appliedBy: $isAnyone && $anyoneDisabled ? [self::CHECK_HAS_GRANT] : null
            ));
        }
        $this->_addImpliedByAdminGrant($result);
        return array_values($result);
    }

    /**
     * @return Tinebase_Acl_Provenance_Path[]
     */
    protected function _getRowPaths(Tinebase_Acl_Provenance_Subject $subject, array $row, array $roleOrigins): array
    {
        $tail = [$this->_getStep(self::STEP_GRANT, (string)$row['acl_id'], $row['account_grant'])];
        $editAt = ['type' => $this->_objectType, 'id' => (string)$row['record_id']];

        if (Tinebase_Acl_Provenance_Subject::TYPE_USER === $subject->type) {
            $paths = [];
            foreach (
                $this->_getUserPaths(
                    $subject,
                    (string)$row['account_type'],
                    (string)$row['account_id'],
                    $roleOrigins,
                    $tail,
                    $editAt
                ) as $path
            ) {
                // appliesToUser() doesn't know the roles added at runtime
                $appliedBy = $row['_appliedBy'] ?? (Tinebase_Acl_Provenance_Path::SOURCE_RUNTIME === $path->source
                    ? [self::CHECK_SEARCH] : null);
                $paths[] = new Tinebase_Acl_Provenance_Path(
                    $path->source,
                    $path->chain,
                    editAt: $path->editAt,
                    appliedBy: $appliedBy
                );
            }
            return $paths;
        }
        return [$this->_getMembershipPath(
            $subject,
            (string)$row['account_type'],
            (string)$row['account_id'],
            $tail,
            $editAt
        )];
    }

    /**
     * the admin grant implies the other grants only in the search (addGrantsSql()), not in hasGrant()
     *
     * @param array<string, Tinebase_Acl_Provenance_EffectivePermission> $result
     */
    protected function _addImpliedByAdminGrant(array &$result): void
    {
        $grantsModel = $this->_getController()->getGrantsModel();
        foreach (array_values($result) as $permission) {
            if (Tinebase_Model_Grants::GRANT_ADMIN !== $permission->permission['name']) {
                continue;
            }
            foreach ($grantsModel::getAllGrants() as $grant) {
                if (Tinebase_Model_Grants::GRANT_ADMIN === $grant) {
                    continue;
                }
                $implied = $this->_getPermission(
                    $result,
                    $permission->subject,
                    $permission->object,
                    $this->_getGrantPermission($grant)
                );
                foreach ($permission->paths as $path) {
                    $appliedBy = array_values(array_intersect(
                        $path->appliedBy ?? $this->getChecks(),
                        [self::CHECK_SEARCH]
                    ));
                    $implied->addPath(new Tinebase_Acl_Provenance_Path(
                        Tinebase_Acl_Provenance_Path::SOURCE_IMPLIED,
                        $path->chain,
                        ['kind' => Tinebase_Acl_Provenance_EffectivePermission::KIND_GRANT,
                            'name' => Tinebase_Model_Grants::GRANT_ADMIN],
                        $path->inheritedFrom,
                        $path->editAt,
                        $appliedBy
                    ));
                }
            }
        }
    }

    protected function _getAclSelect(): Zend_Db_Select
    {
        return Tinebase_Core::getDb()->select()
            ->distinct()
            ->from(
                ['acl' => SQL_TABLE_PREFIX . $this->_aclTable],
                ['acl_id' => 'id', 'record_id', 'account_type', 'account_id', 'account_grant']
            );
    }

    /**
     * the objects of the records (without ACL - the explanation is about the ACL)
     *
     * @return array<string, array{type: string, id: string, name: ?string, model: string}>
     */
    protected function _getObjects(array $recordIds): array
    {
        if (empty($recordIds)) {
            return [];
        }
        $controller = $this->_getController();
        $objects = [];
        foreach ($controller->getMultiple($recordIds, true) as $record) {
            $objects[$record->getId()] = [
                'type'  => $this->_objectType,
                'id'    => (string)$record->getId(),
                'name'  => $record->getTitle(),
                'model' => $record::class,
            ];
        }
        return $objects;
    }

    protected function _getController(): Tinebase_Controller_Record_Grants
    {
        return call_user_func([$this->_controllerClass, 'getInstance']);
    }

    protected function _getGrantPermission(string $grant): array
    {
        $grantsModel = $this->_getController()->getGrantsModel();
        $grantsMC = $grantsModel::getAllGrantsMC();
        return [
            'kind'        => Tinebase_Acl_Provenance_EffectivePermission::KIND_GRANT,
            'name'        => $grant,
            'label'       => $grantsMC[$grant][Tinebase_ModelConfiguration_Const::LABEL] ?? null,
            'description' => $grantsMC[$grant][Tinebase_ModelConfiguration_Const::DESCRIPTION] ?? null,
        ];
    }
}
