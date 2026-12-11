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
 * helpers of the providers: the steps of the paths and the memberships of a user
 *
 * @package     Tinebase
 * @subpackage  Acl
 */
abstract class Tinebase_Acl_Provenance_Provider_Abstract implements Tinebase_Acl_Provenance_ProviderInterface
{
    /** @var array<string, ?string> */
    protected array $_names = [];

    /**
     * the paths of a user to a stored recipient (e.g. a grant row): the user itself, a group of the user, a role of
     * the user (directly, via a group or added at runtime) or anyone
     *
     * @param array<string, array<array{type: string, id?: string}>> $roleOrigins of the user, see
     *   Tinebase_Acl_Roles::getRoleMembershipOrigins()
     * @param array<array{type: string, id: string, name?: ?string}> $tail steps after the recipient (e.g. the
     *   grant row)
     * @return Tinebase_Acl_Provenance_Path[]
     */
    protected function _getUserPaths(
        Tinebase_Acl_Provenance_Subject $user,
        string $accountType,
        string $accountId,
        array $roleOrigins,
        array $tail,
        ?array $editAt
    ): array {
        $userStep = $this->_getStep(Tinebase_Acl_Provenance_Subject::TYPE_USER, $user->id);
        switch ($accountType) {
            case Tinebase_Acl_Rights::ACCOUNT_TYPE_USER:
                return [new Tinebase_Acl_Provenance_Path(
                    Tinebase_Acl_Provenance_Path::SOURCE_DIRECT,
                    array_merge([$userStep], $tail),
                    editAt: $editAt
                )];
            case Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP:
                return [new Tinebase_Acl_Provenance_Path(
                    Tinebase_Acl_Provenance_Path::SOURCE_GROUP,
                    array_merge(
                        [$userStep, $this->_getStep(Tinebase_Acl_Provenance_Subject::TYPE_GROUP, $accountId)],
                        $tail
                    ),
                    editAt: $editAt
                )];
            case Tinebase_Acl_Rights::ACCOUNT_TYPE_ROLE:
                $paths = [];
                $roleStep = $this->_getStep(Tinebase_Acl_Provenance_Subject::TYPE_ROLE, $accountId);
                foreach ($roleOrigins[$accountId] ?? [] as $origin) {
                    $paths[] = match ($origin['type']) {
                        Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP => new Tinebase_Acl_Provenance_Path(
                            Tinebase_Acl_Provenance_Path::SOURCE_GROUP_ROLE,
                            array_merge([$userStep,
                                $this->_getStep(Tinebase_Acl_Provenance_Subject::TYPE_GROUP, $origin['id']), $roleStep],
                                $tail),
                            editAt: $editAt
                        ),
                        'runtime' => new Tinebase_Acl_Provenance_Path(
                            Tinebase_Acl_Provenance_Path::SOURCE_RUNTIME,
                            array_merge([$userStep, $roleStep], $tail), editAt: $editAt
                        ),
                        default => new Tinebase_Acl_Provenance_Path(
                            Tinebase_Acl_Provenance_Path::SOURCE_ROLE,
                            array_merge([$userStep, $roleStep], $tail),
                            editAt: $editAt
                        ),
                    };
                }
                return $paths;
            case Tinebase_Acl_Rights::ACCOUNT_TYPE_ANYONE:
                return [new Tinebase_Acl_Provenance_Path(
                    Tinebase_Acl_Provenance_Path::SOURCE_ANYONE,
                    array_merge(
                        [$userStep, $this->_getStep(Tinebase_Acl_Provenance_Subject::TYPE_ANYONE, '0')],
                        $tail
                    ),
                    editAt: $editAt
                )];
        }
        return [];
    }

    /**
     * the where clause for the rows a member gets through a group (its rows and the ones of its roles) or a role
     *
     * @param string $alias of the acl table (columns account_type, account_id)
     */
    protected function _getMembershipWhere(Tinebase_Acl_Provenance_Subject $subject, string $alias): string
    {
        $db = Tinebase_Core::getDb();
        $type = $db->quoteIdentifier($alias . '.account_type');
        $id = $db->quoteIdentifier($alias . '.account_id');
        if (Tinebase_Acl_Provenance_Subject::TYPE_ROLE === $subject->type) {
            return $db->quoteInto($type . ' = ?', Tinebase_Acl_Rights::ACCOUNT_TYPE_ROLE)
                . $db->quoteInto(' AND ' . $id . ' = ?', $subject->id);
        }
        $where = '(' . $db->quoteInto($type . ' = ?', Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP)
            . $db->quoteInto(' AND ' . $id . ' = ?', $subject->id) . ')';
        $roleIds = Tinebase_Acl_Roles::getInstance()->getRoleMemberships(
            $subject->id,
            Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP
        );
        if (!empty($roleIds)) {
            $where .= ' OR (' . $db->quoteInto($type . ' = ?', Tinebase_Acl_Rights::ACCOUNT_TYPE_ROLE)
                . $db->quoteInto(' AND ' . $id . ' IN (?)', array_map('strval', $roleIds)) . ')';
        }
        return $where;
    }

    /**
     * the path of a group / role subject to the recipient of a row (the group itself, a role of the group, the role)
     */
    protected function _getMembershipPath(
        Tinebase_Acl_Provenance_Subject $subject,
        string $accountType,
        string $accountId,
        array $tail,
        ?array $editAt
    ): Tinebase_Acl_Provenance_Path {
        $chain = [$this->_getSubjectStep($subject)];
        if ($accountType !== $subject->type) {
            $chain[] = $this->_getStep($accountType, $accountId);
            $source = Tinebase_Acl_Provenance_Path::SOURCE_GROUP_ROLE;
        } else {
            $source = Tinebase_Acl_Provenance_Subject::TYPE_GROUP === $subject->type
                ? Tinebase_Acl_Provenance_Path::SOURCE_GROUP : Tinebase_Acl_Provenance_Path::SOURCE_ROLE;
        }
        return new Tinebase_Acl_Provenance_Path($source, array_merge($chain, $tail), editAt: $editAt);
    }

    /**
     * a step of a path: an account (user, group, role, anyone) or a stored row (e.g. right_row, grant_row)
     */
    protected function _getStep(string $type, string $id, ?string $name = null): array
    {
        return ['type' => $type, 'id' => $id, 'name' => $name ?? $this->_getName($type, $id)];
    }

    protected function _getName(string $type, string $id): ?string
    {
        $key = $type . ':' . $id;
        if (array_key_exists($key, $this->_names)) {
            return $this->_names[$key];
        }
        try {
            $name = match ($type) {
                Tinebase_Acl_Provenance_Subject::TYPE_USER =>
                    Tinebase_User::getInstance()->getUserByPropertyFromSqlBackend('accountId', $id)
                        ->accountDisplayName,
                Tinebase_Acl_Provenance_Subject::TYPE_GROUP => Tinebase_Group::getInstance()->getGroupById($id)->name,
                Tinebase_Acl_Provenance_Subject::TYPE_ROLE => Tinebase_Acl_Roles::getInstance()->getRoleById($id)->name,
                default => null,
            };
        } catch (Tinebase_Exception_NotFound) {
            $name = null;
        }
        return $this->_names[$key] = $name;
    }

    /**
     * the subject as the first step of a path
     */
    protected function _getSubjectStep(Tinebase_Acl_Provenance_Subject $subject): array
    {
        return $this->_getStep($subject->type, $subject->id, $subject->name);
    }

    /**
     * get or create the permission in the result (keyed by subject, object and permission)
     *
     * @param array<string, Tinebase_Acl_Provenance_EffectivePermission> $result
     */
    protected function _getPermission(
        array &$result,
        Tinebase_Acl_Provenance_Subject $subject,
        array $object,
        array $permission
    ): Tinebase_Acl_Provenance_EffectivePermission {
        $ep = new Tinebase_Acl_Provenance_EffectivePermission($subject, $object, $permission);
        $key = $subject->type . ':' . $subject->id . ':' . $ep->getKey();
        return $result[$key] ??= $ep;
    }
}
