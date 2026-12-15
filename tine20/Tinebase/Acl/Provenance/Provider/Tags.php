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
 * the rights of shared tags (tags_acl: view / use) like Tinebase_Model_TagRight::applyAclSql(): rows of the user, its
 * groups, its roles and anyone (not if grants for anyone are disabled) - and the Admin right MANAGE_SHARED_TAGS
 * gives all shared tags
 *
 * Not here (rules, R5): personal tags (only the owner).
 *
 * @package     Tinebase
 * @subpackage  Acl
 */
class Tinebase_Acl_Provenance_Provider_Tags extends Tinebase_Acl_Provenance_Provider_Abstract
{
    public const OBJECT_TYPE = 'tag';

    public const CHECK_ACL_SQL = 'Tinebase_Model_TagRight::applyAclSql';

    public const STEP_RIGHT = 'tag_right_row';

    public function getObjectTypes(): array
    {
        return [self::OBJECT_TYPE];
    }

    public function getChecks(): array
    {
        return [self::CHECK_ACL_SQL];
    }

    public function forSubject(Tinebase_Acl_Provenance_Subject $subject): array
    {
        $db = Tinebase_Core::getDb();
        $select = $this->_getAclSelect();
        $roleOrigins = [];

        switch ($subject->type) {
            case Tinebase_Acl_Provenance_Subject::TYPE_USER:
                $groupIds = Tinebase_Group::getInstance()->getGroupMemberships($subject->id);
                $roleOrigins = Tinebase_Acl_Roles::getInstance()->getRoleMembershipOrigins($subject->id);
                // applyAclSql() ignores the rows of anyone if grants for anyone are disabled
                $where = (Tinebase_Config::getInstance()->get(Tinebase_Config::ANYONE_ACCOUNT_DISABLED) ? '' :
                    $db->quoteInto(
                        $db->quoteIdentifier('acl.account_type') . ' = ?',
                        Tinebase_Acl_Rights::ACCOUNT_TYPE_ANYONE
                    ) . ' OR ')
                    . '(' . $db->quoteInto(
                        $db->quoteIdentifier('acl.account_type') . ' = ?',
                        Tinebase_Acl_Rights::ACCOUNT_TYPE_USER
                    )
                    . $db->quoteInto(' AND ' . $db->quoteIdentifier('acl.account_id') . ' = ?', $subject->id) . ')';
                foreach (
                    [Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP => $groupIds,
                             Tinebase_Acl_Rights::ACCOUNT_TYPE_ROLE => array_keys($roleOrigins)] as $type => $ids
                ) {
                    if (!empty($ids)) {
                        $where .= ' OR (' . $db->quoteInto($db->quoteIdentifier('acl.account_type') . ' = ?', $type)
                            . $db->quoteInto(
                                ' AND ' . $db->quoteIdentifier('acl.account_id') . ' IN (?)',
                                array_map('strval', $ids)
                            ) . ')';
                    }
                }
                $select->where($where);
                break;
            case Tinebase_Acl_Provenance_Subject::TYPE_GROUP:
            case Tinebase_Acl_Provenance_Subject::TYPE_ROLE:
                $select->where($this->_getMembershipWhere($subject, 'acl'));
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
                $this->_getRightPermission($row['account_right'])
            );
            $tail = [$this->_getStep(self::STEP_RIGHT, $this->_getRowId($row), $row['account_right'])];
            $editAt = ['type' => self::OBJECT_TYPE, 'id' => (string)$row['tag_id']];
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

        if (
            Tinebase_Acl_Provenance_Subject::TYPE_USER === $subject->type && Tinebase_Acl_Roles::getInstance()
                ->hasRight('Admin', $subject->id, Admin_Acl_Rights::MANAGE_SHARED_TAGS)
        ) {
            $this->_addManageSharedTags($result, $subject);
        }

        return array_values($result);
    }

    public function forObject(string $objectType, string $objectId): array
    {
        $db = Tinebase_Core::getDb();
        $anyoneDisabled = (bool)Tinebase_Config::getInstance()->get(Tinebase_Config::ANYONE_ACCOUNT_DISABLED);
        $result = [];
        foreach (
            $db->query($this->_getAclSelect()->where($db->quoteIdentifier('tags.id') . ' = ?', $objectId))
                     ->fetchAll(Zend_Db::FETCH_ASSOC) as $row
        ) {
            $subject = new Tinebase_Acl_Provenance_Subject(
                $row['account_type'],
                (string)$row['account_id'],
                $this->_getName($row['account_type'], (string)$row['account_id'])
            );
            $isAnyone = Tinebase_Acl_Provenance_Subject::TYPE_ANYONE === $subject->type;
            $permission = $this->_getPermission(
                $result,
                $subject,
                $this->_getObject($row),
                $this->_getRightPermission($row['account_right'])
            );
            $permission->addPath(new Tinebase_Acl_Provenance_Path(
                $isAnyone ? Tinebase_Acl_Provenance_Path::SOURCE_ANYONE : Tinebase_Acl_Provenance_Path::SOURCE_DIRECT,
                [$this->_getSubjectStep($subject), $this->_getStep(
                    self::STEP_RIGHT,
                    $this->_getRowId($row),
                    $row['account_right']
                )],
                editAt: ['type' => self::OBJECT_TYPE, 'id' => (string)$row['tag_id']],
                // applyAclSql() ignores the rows of anyone if grants for anyone are disabled
                appliedBy: $isAnyone && $anyoneDisabled ? [] : null
            ));
            if ($isAnyone && $anyoneDisabled && empty($permission->conditions)) {
                $permission->addCondition('anyone_disabled', 'Grants for anyone are disabled', false);
            }
        }
        return array_values($result);
    }

    /**
     * the Admin right MANAGE_SHARED_TAGS: view and use of all shared tags
     *
     * @param array<string, Tinebase_Acl_Provenance_EffectivePermission> $result
     */
    protected function _addManageSharedTags(array &$result, Tinebase_Acl_Provenance_Subject $user): void
    {
        $db = Tinebase_Core::getDb();
        $select = $db->select()
            ->from(['tags' => SQL_TABLE_PREFIX . 'tags'], ['tag_id' => 'id', 'name'])
            ->where($db->quoteIdentifier('tags.type') . ' = ?', Tinebase_Model_Tag::TYPE_SHARED)
            ->where($db->quoteIdentifier('tags.is_deleted') . ' = 0');
        foreach ($db->query($select)->fetchAll(Zend_Db::FETCH_ASSOC) as $row) {
            foreach ([Tinebase_Model_TagRight::VIEW_RIGHT, Tinebase_Model_TagRight::USE_RIGHT] as $right) {
                $this->_getPermission($result, $user, $this->_getObject($row), $this->_getRightPermission($right))
                    ->addPath(new Tinebase_Acl_Provenance_Path(
                        Tinebase_Acl_Provenance_Path::SOURCE_IMPLIED,
                        [$this->_getSubjectStep($user)],
                        ['kind' => Tinebase_Acl_Provenance_EffectivePermission::KIND_RIGHT,
                        'name' => 'Admin.' . Admin_Acl_Rights::MANAGE_SHARED_TAGS]
                    ));
            }
        }
    }

    protected function _getAclSelect(): Zend_Db_Select
    {
        $db = Tinebase_Core::getDb();
        return $db->select()
            ->distinct()
            ->from(['tags' => SQL_TABLE_PREFIX . 'tags'], ['tag_id' => 'id', 'name'])
            ->join(
                ['acl' => SQL_TABLE_PREFIX . 'tags_acl'],
                $db->quoteIdentifier('acl.tag_id') . ' = ' . $db->quoteIdentifier('tags.id'),
                ['account_type', 'account_id', 'account_right']
            )
            ->where($db->quoteIdentifier('tags.type') . ' = ?', Tinebase_Model_Tag::TYPE_SHARED)
            ->where($db->quoteIdentifier('tags.is_deleted') . ' = 0');
    }

    /**
     * tags_acl has no id column: tag, recipient and right
     */
    protected function _getRowId(array $row): string
    {
        return $row['tag_id'] . ':' . $row['account_type'] . ':' . $row['account_id'] . ':' . $row['account_right'];
    }

    protected function _getObject(array $row): array
    {
        return [
            'type'  => self::OBJECT_TYPE,
            'id'    => (string)$row['tag_id'],
            'name'  => $row['name'],
            'model' => Tinebase_Model_Tag::class,
        ];
    }

    protected function _getRightPermission(string $right): array
    {
        // labels: getAllGrantsMC() comes with the labels of all grants (R1)
        $grantsMC = method_exists(Tinebase_Model_TagRight::class, 'getAllGrantsMC')
            ? Tinebase_Model_TagRight::getAllGrantsMC() : [];
        return [
            'kind'        => Tinebase_Acl_Provenance_EffectivePermission::KIND_GRANT,
            'name'        => $right,
            'label'       => $grantsMC[$right][Tinebase_ModelConfiguration_Const::LABEL] ?? null,
            'description' => $grantsMC[$right][Tinebase_ModelConfiguration_Const::DESCRIPTION] ?? null,
        ];
    }
}
