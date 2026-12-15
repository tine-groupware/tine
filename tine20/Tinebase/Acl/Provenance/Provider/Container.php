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
 * the grants of containers (container_acl) - also the ones of records that extend a container (e.g. divisions,
 * timeaccounts, scheduling roles, calendar resources)
 *
 * For a user it runs the query of Tinebase_Container::hasGrant() (Tinebase_Container::addGrantsSql() with '*'), plus
 * the recipient of each row. The checks differ in one point: the admin grant implies all other grants in
 * addGrantsSql() (searches) and Tinebase_Model_User::hasGrant(), but not in Tinebase_Container::hasGrant().
 *
 * @package     Tinebase
 * @subpackage  Acl
 */
class Tinebase_Acl_Provenance_Provider_Container extends Tinebase_Acl_Provenance_Provider_Abstract
{
    public const OBJECT_TYPE = 'container';

    public const CHECK_SEARCH = 'Tinebase_Container::addGrantsSql';
    public const CHECK_CONTAINER_HAS_GRANT = 'Tinebase_Container::hasGrant';
    public const CHECK_USER_HAS_GRANT = 'Tinebase_Model_User::hasGrant';

    public const STEP_GRANT = 'grant_row';

    public function getObjectTypes(): array
    {
        return [self::OBJECT_TYPE];
    }

    public function getChecks(): array
    {
        return [self::CHECK_SEARCH, self::CHECK_CONTAINER_HAS_GRANT, self::CHECK_USER_HAS_GRANT];
    }

    public function forSubject(Tinebase_Acl_Provenance_Subject $subject): array
    {
        $db = Tinebase_Core::getDb();
        $select = $this->_getAclSelect();
        $roleOrigins = [];

        switch ($subject->type) {
            case Tinebase_Acl_Provenance_Subject::TYPE_USER:
                // also the rows of anyone (if not disabled) - their path gets the source anyone (_getPaths())
                Tinebase_Container::addGrantsSql($select, $subject->id, '*');
                $roleOrigins = Tinebase_Acl_Roles::getInstance()->getRoleMembershipOrigins($subject->id);
                break;
            case Tinebase_Acl_Provenance_Subject::TYPE_GROUP:
            case Tinebase_Acl_Provenance_Subject::TYPE_ROLE:
                // what a member gets through the group / role
                $select->where($this->_getMembershipWhere($subject, 'container_acl'));
                break;
            default:
                // anyone: no subject of its own, its rows are part of the permissions of every user (see above)
                return [];
        }

        $result = [];
        $containers = [];
        foreach ($db->query($select)->fetchAll(Zend_Db::FETCH_ASSOC) as $row) {
            $containers[$row['container_id']] = true;
            $permission = $this->_getPermission(
                $result,
                $subject,
                $this->_getObject($row),
                $this->_getGrantPermission($row['model'], $row['account_grant'])
            );
            $tail = [$this->_getStep(self::STEP_GRANT, $row['acl_id'], $row['account_grant'])];
            $editAt = ['type' => self::OBJECT_TYPE, 'id' => (string)$row['container_id']];
            foreach (
                $this->_getPaths(
                    $subject,
                    (string)$row['account_type'],
                    (string)$row['account_id'],
                    $roleOrigins,
                    $tail,
                    $editAt
                ) as $path
            ) {
                $permission->addPath($path);
            }
        }

        $this->_addImpliedByAdminGrant($result, array_keys($containers));
        return array_values($result);
    }

    public function forObject(string $objectType, string $objectId): array
    {
        $db = Tinebase_Core::getDb();
        $select = $this->_getAclSelect()
            ->where($db->quoteIdentifier('container.id') . ' = ?', $objectId);

        $anyoneDisabled = (bool)Tinebase_Config::getInstance()->get(Tinebase_Config::ANYONE_ACCOUNT_DISABLED);
        $result = [];
        foreach ($db->query($select)->fetchAll(Zend_Db::FETCH_ASSOC) as $row) {
            $subject = new Tinebase_Acl_Provenance_Subject(
                $row['account_type'],
                (string)$row['account_id'],
                $this->_getName($row['account_type'], (string)$row['account_id'])
            );
            $permission = $this->_getPermission(
                $result,
                $subject,
                $this->_getObject($row),
                $this->_getGrantPermission($row['model'], $row['account_grant'])
            );
            $isAnyone = Tinebase_Acl_Provenance_Subject::TYPE_ANYONE === $subject->type;
            $permission->addPath(new Tinebase_Acl_Provenance_Path(
                $isAnyone ? Tinebase_Acl_Provenance_Path::SOURCE_ANYONE : Tinebase_Acl_Provenance_Path::SOURCE_DIRECT,
                [$this->_getSubjectStep($subject), $this->_getStep(
                    self::STEP_GRANT,
                    $row['acl_id'],
                    $row['account_grant']
                )],
                editAt: ['type' => self::OBJECT_TYPE, 'id' => (string)$row['container_id']],
                // addGrantsSql() ignores the rows of anyone if they are disabled
                appliedBy: $isAnyone && $anyoneDisabled ? [] : null
            ));
            if ($isAnyone && $anyoneDisabled && empty($permission->conditions)) {
                $permission->addCondition('anyone_disabled', 'Grants for anyone are disabled', false);
            }
        }

        $this->_addImpliedByAdminGrant($result, [$objectId]);
        return array_values($result);
    }

    /**
     * the paths of the subject to the recipient of a row
     *
     * @return Tinebase_Acl_Provenance_Path[]
     */
    protected function _getPaths(
        Tinebase_Acl_Provenance_Subject $subject,
        string $accountType,
        string $accountId,
        array $roleOrigins,
        array $tail,
        array $editAt
    ): array {
        if (Tinebase_Acl_Provenance_Subject::TYPE_USER === $subject->type) {
            return $this->_getUserPaths($subject, $accountType, $accountId, $roleOrigins, $tail, $editAt);
        }
        return [$this->_getMembershipPath($subject, $accountType, $accountId, $tail, $editAt)];
    }

    /**
     * the admin grant implies all other grants of the grants model - in addGrantsSql() and
     * Tinebase_Model_User::hasGrant(), not in Tinebase_Container::hasGrant()
     *
     * @param array<string, Tinebase_Acl_Provenance_EffectivePermission> $result
     */
    protected function _addImpliedByAdminGrant(array &$result, array $containerIds): void
    {
        $containers = empty($containerIds) ? [] : Tinebase_Container::getInstance()->getMultiple($containerIds);
        foreach (array_values($result) as $permission) {
            if (Tinebase_Model_Grants::GRANT_ADMIN !== $permission->permission['name']) {
                continue;
            }
            /** @var Tinebase_Model_Container $container */
            $container = $containers->getById($permission->object['id']);
            if (!$container) {
                continue;
            }
            $grantsModel = $container->getGrantClass();
            foreach ($grantsModel::getAllGrants() as $grant) {
                if (Tinebase_Model_Grants::GRANT_ADMIN === $grant) {
                    continue;
                }
                $implied = $this->_getPermission(
                    $result,
                    $permission->subject,
                    $permission->object,
                    $this->_getGrantPermission($container->model, $grant, $grantsModel)
                );
                foreach ($permission->paths as $path) {
                    $implied->addPath(new Tinebase_Acl_Provenance_Path(
                        Tinebase_Acl_Provenance_Path::SOURCE_IMPLIED,
                        $path->chain,
                        ['kind' => Tinebase_Acl_Provenance_EffectivePermission::KIND_GRANT,
                            'name' => Tinebase_Model_Grants::GRANT_ADMIN],
                        editAt: $path->editAt,
                        appliedBy: null === $path->appliedBy
                            ? [self::CHECK_SEARCH, self::CHECK_USER_HAS_GRANT]
                        : array_values(array_diff($path->appliedBy, [self::CHECK_CONTAINER_HAS_GRANT]))
                    ));
                }
            }
        }
    }

    protected function _getAclSelect(): Zend_Db_Select
    {
        $db = Tinebase_Core::getDb();
        return $db->select()
            ->distinct()
            ->from(['container' => SQL_TABLE_PREFIX . 'container'], ['container_id' => 'id', 'name', 'model',
                'application_id', 'type'])
            ->join(
                ['container_acl' => SQL_TABLE_PREFIX . 'container_acl'],
                $db->quoteIdentifier('container_acl.container_id') . ' = ' . $db->quoteIdentifier('container.id'),
                ['acl_id' => 'id', 'account_type', 'account_id', 'account_grant']
            )
            ->where($db->quoteIdentifier('container.is_deleted') . ' = 0');
    }

    protected function _getObject(array $row): array
    {
        try {
            $app = Tinebase_Application::getInstance()->getApplicationById($row['application_id'])->name;
        } catch (Tinebase_Exception_NotFound) {
            $app = null;
        }
        return [
            'type'          => self::OBJECT_TYPE,
            'id'            => (string)$row['container_id'],
            'name'          => $row['name'],
            'app'           => $app,
            'model'         => $row['model'],
            'containerType' => $row['type'],
        ];
    }

    protected function _getGrantPermission(?string $model, string $grant, ?string $grantsModel = null): array
    {
        if (null === $grantsModel) {
            $grantsModel = $model && class_exists($model . 'Grants') ? $model . 'Grants' : Tinebase_Model_Grants::class;
        }
        $grantsMC = $grantsModel::getAllGrantsMC();
        return [
            'kind'        => Tinebase_Acl_Provenance_EffectivePermission::KIND_GRANT,
            'name'        => $grant,
            'label'       => $grantsMC[$grant][Tinebase_ModelConfiguration_Const::LABEL] ?? null,
            'description' => $grantsMC[$grant][Tinebase_ModelConfiguration_Const::DESCRIPTION] ?? null,
        ];
    }
}
