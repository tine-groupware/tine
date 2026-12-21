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
 * the rights of the applications: role_rights of the roles of a user (directly, via a group or added at runtime),
 * implied by the admin right of the application, MANAGE_X implies VIEW_X, implicit rights of the
 * application (hasImplicitRight()) - like Tinebase_Acl_Roles::hasRight() and Tinebase_Controller_Abstract::checkRight()
 *
 * @package     Tinebase
 * @subpackage  Acl
 */
class Tinebase_Acl_Provenance_Provider_Rights extends Tinebase_Acl_Provenance_Provider_Abstract
{
    public const OBJECT_TYPE = 'application';

    public const CHECK_HAS_RIGHT = 'Tinebase_Acl_Roles::hasRight';
    public const CHECK_CHECK_RIGHT = 'Tinebase_Controller_Abstract::checkRight';

    public const STEP_RIGHT = 'right_row';

    public function getObjectTypes(): array
    {
        return [self::OBJECT_TYPE];
    }

    public function getChecks(): array
    {
        return [self::CHECK_HAS_RIGHT, self::CHECK_CHECK_RIGHT];
    }

    public function forSubject(Tinebase_Acl_Provenance_Subject $subject): array
    {
        $roles = Tinebase_Acl_Roles::getInstance();
        $result = [];

        switch ($subject->type) {
            case Tinebase_Acl_Provenance_Subject::TYPE_USER:
                $roleOrigins = $roles->getRoleMembershipOrigins($subject->id);
                foreach (array_keys($roleOrigins) as $roleId) {
                    foreach ($roles->getRoleRights((string)$roleId) as $row) {
                        $this->_addRightRow(
                            $result,
                            $subject,
                            (string)$row['application_id'],
                            $row['right'],
                            fn (array $tail, array $editAt) => $this->_getUserPaths(
                                $subject,
                                Tinebase_Acl_Rights::ACCOUNT_TYPE_ROLE,
                                (string)$roleId,
                                $roleOrigins,
                                $tail,
                                $editAt
                            ),
                            (string)$roleId
                        );
                    }
                }
                $this->_addImplied($result);
                // no role membership: hasRight() returns false before it asks for implicit rights
                if (!empty($roleOrigins)) {
                    $this->_addImplicitRights($result, $subject);
                }
                break;

            case Tinebase_Acl_Provenance_Subject::TYPE_GROUP:
                // the rights a member gets through the group
                foreach ($roles->getRoleMemberships($subject->id, Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP) as $roleId) {
                    foreach ($roles->getRoleRights((string)$roleId) as $row) {
                        $this->_addRightRow(
                            $result,
                            $subject,
                            (string)$row['application_id'],
                            $row['right'],
                            fn (array $tail, array $editAt) => [new Tinebase_Acl_Provenance_Path(
                                Tinebase_Acl_Provenance_Path::SOURCE_GROUP_ROLE,
                                array_merge(
                                    [$this->_getSubjectStep($subject),
                                    $this->_getStep(Tinebase_Acl_Provenance_Subject::TYPE_ROLE, (string)$roleId)],
                                    $tail
                                ),
                                editAt: $editAt
                            )],
                            (string)$roleId
                        );
                    }
                }
                $this->_addImplied($result);
                break;

            case Tinebase_Acl_Provenance_Subject::TYPE_ROLE:
                foreach ($roles->getRoleRights($subject->id) as $row) {
                    $this->_addRightRow(
                        $result,
                        $subject,
                        (string)$row['application_id'],
                        $row['right'],
                        fn (array $tail, array $editAt) => [new Tinebase_Acl_Provenance_Path(
                            Tinebase_Acl_Provenance_Path::SOURCE_ROLE,
                            array_merge([$this->_getSubjectStep($subject)], $tail),
                            editAt: $editAt
                        )],
                        $subject->id
                    );
                }
                $this->_addImplied($result);
                break;
        }

        $this->_addApplicationConditions($result);
        return array_values($result);
    }

    public function forObject(string $objectType, string $objectId): array
    {
        $application = Tinebase_Application::getInstance()->getApplicationById($objectId);
        $roles = Tinebase_Acl_Roles::getInstance();
        $db = Tinebase_Core::getDb();
        $select = $db->select()
            ->distinct()
            ->from(['role_rights' => SQL_TABLE_PREFIX . 'role_rights'], ['role_id'])
            ->join(['r' => SQL_TABLE_PREFIX . 'roles'], 'role_rights.role_id = r.id AND r.is_deleted = 0', [])
            ->where($db->quoteIdentifier('role_rights.application_id') . ' = ?', $application->getId());

        $bySubject = [];
        foreach ($db->query($select)->fetchAll(Zend_Db::FETCH_COLUMN) as $roleId) {
            $roleId = (string)$roleId;
            foreach ($roles->getRoleMembers($roleId) as $member) {
                $subject = new Tinebase_Acl_Provenance_Subject(
                    $member['account_type'],
                    (string)$member['account_id'],
                    $this->_getName($member['account_type'], (string)$member['account_id'])
                );
                $subjectKey = $subject->type . ':' . $subject->id;
                $bySubject[$subjectKey] ??= [];
                foreach ($roles->getRoleRights($roleId) as $row) {
                    if ((string)$row['application_id'] !== (string)$application->getId()) {
                        continue;
                    }
                    $this->_addRightRow(
                        $bySubject[$subjectKey],
                        $subject,
                        (string)$row['application_id'],
                        $row['right'],
                        fn (array $tail, array $editAt) => [new Tinebase_Acl_Provenance_Path(
                            Tinebase_Acl_Provenance_Path::SOURCE_ROLE,
                            array_merge([$this->_getSubjectStep($subject),
                                $this->_getStep(Tinebase_Acl_Provenance_Subject::TYPE_ROLE, $roleId)], $tail),
                            editAt: $editAt
                        )],
                        $roleId
                    );
                }
            }
        }

        $result = [];
        foreach ($bySubject as $permissions) {
            $this->_addImplied($permissions);
            foreach ($permissions as $permission) {
                if (Tinebase_Acl_Provenance_Subject::TYPE_ANYONE === $permission->subject->type) {
                    // role members of type anyone are stored, but never resolved (getRoleMemberships())
                    $permission->addCondition(
                        'anyone_role_member',
                        'Role members of type anyone are not resolved',
                        true
                    );
                }
                $result[] = $permission;
            }
        }
        $this->_addApplicationConditions($result);
        return $result;
    }

    /**
     * @param array<string, Tinebase_Acl_Provenance_EffectivePermission> $result
     * @param callable(array $tail, array $editAt): Tinebase_Acl_Provenance_Path[] $getPaths
     */
    protected function _addRightRow(
        array &$result,
        Tinebase_Acl_Provenance_Subject $subject,
        string $applicationId,
        string $right,
        callable $getPaths,
        string $roleId
    ): void {
        try {
            $application = Tinebase_Application::getInstance()->getApplicationById($applicationId);
        } catch (Tinebase_Exception_NotFound) {
            return;
        }
        $tail = [$this->_getStep(self::STEP_RIGHT, $right, $right)];
        $editAt = ['type' => Tinebase_Acl_Provenance_Subject::TYPE_ROLE, 'id' => $roleId];
        $permission = $this->_getPermission(
            $result,
            $subject,
            $this->_getObject($application),
            $this->_getRightPermission($application, $right)
        );
        foreach ($getPaths($tail, $editAt) as $path) {
            $permission->addPath($path);
        }
    }

    /**
     * the admin right implies all rights of the application, MANAGE_X implies VIEW_X (Tinebase_Acl_Roles::hasRight())
     *
     * @param array<string, Tinebase_Acl_Provenance_EffectivePermission> $result
     */
    protected function _addImplied(array &$result): void
    {
        $appCtrl = Tinebase_Application::getInstance();
        foreach (array_values($result) as $permission) {
            if (Tinebase_Acl_Rights::ADMIN !== $permission->permission['name'] || empty($permission->paths)) {
                continue;
            }
            $application = $appCtrl->getApplicationById($permission->object['id']);
            foreach ($appCtrl->getAllRights($application->getId()) as $right) {
                if (Tinebase_Acl_Rights::ADMIN === $right) {
                    continue;
                }
                $implied = $this->_getPermission(
                    $result,
                    $permission->subject,
                    $permission->object,
                    $this->_getRightPermission($application, $right)
                );
                foreach ($permission->paths as $path) {
                    $implied->addPath(new Tinebase_Acl_Provenance_Path(
                        Tinebase_Acl_Provenance_Path::SOURCE_IMPLIED,
                        $path->chain,
                        ['kind' => Tinebase_Acl_Provenance_EffectivePermission::KIND_RIGHT,
                        'name' => Tinebase_Acl_Rights::ADMIN],
                        editAt: $path->editAt
                    ));
                }
            }
        }

        foreach (array_values($result) as $permission) {
            /** @var Tinebase_Acl_Provenance_EffectivePermission $permission */
            $right = $permission->permission['name'];
            if (!str_starts_with($right, 'manage_') || empty($permission->paths)) {
                continue;
            }
            $application = $appCtrl->getApplicationById($permission->object['id']);
            foreach ($appCtrl->getAllRights($application->getId()) as $viewRight) {
                if (Tinebase_Acl_Roles::getManageRightOfViewRight((string) $viewRight) !== $right) {
                    continue;
                }
                $implied = $this->_getPermission(
                    $result,
                    $permission->subject,
                    $permission->object,
                    $this->_getRightPermission($application, $viewRight)
                );
                foreach ($permission->paths as $path) {
                    $implied->addPath(new Tinebase_Acl_Provenance_Path(
                        Tinebase_Acl_Provenance_Path::SOURCE_IMPLIED,
                        $path->chain,
                        ['kind' => Tinebase_Acl_Provenance_EffectivePermission::KIND_RIGHT,
                        'name' => $right],
                        editAt: $path->editAt
                    ));
                }
            }
        }
    }

    /**
     * rights an application grants on its own (hasImplicitRight() of the application controller, e.g. EFile) -
     * hasRight() asks for them only if the roles don't grant the right
     *
     * @param array<string, Tinebase_Acl_Provenance_EffectivePermission> $result
     */
    protected function _addImplicitRights(array &$result, Tinebase_Acl_Provenance_Subject $user): void
    {
        $appCtrl = Tinebase_Application::getInstance();
        foreach ($appCtrl->getApplicationsByState(Tinebase_Application::ENABLED) as $application) {
            $controller = Tinebase_Core::getApplicationInstance($application->name, '', true);
            if (!method_exists($controller, 'hasImplicitRight')) {
                continue;
            }
            foreach ($appCtrl->getAllRights($application->getId()) as $right) {
                $permission = $this->_getPermission(
                    $result,
                    $user,
                    $this->_getObject($application),
                    $this->_getRightPermission($application, $right)
                );
                if (
                    $permission->isGranted(self::CHECK_HAS_RIGHT)
                    || !$controller->hasImplicitRight($user->id, $right)
                ) {
                    continue;
                }
                $permission->addPath(new Tinebase_Acl_Provenance_Path(
                    Tinebase_Acl_Provenance_Path::SOURCE_IMPLIED,
                    [$this->_getSubjectStep($user)],
                    ['kind' => 'implicit',
                    'name' => $controller::class . '::hasImplicitRight']
                ));
            }
        }
        // remove the permissions created only to look them up
        $result = array_filter($result, fn (Tinebase_Acl_Provenance_EffectivePermission $p) => !empty($p->paths));
    }

    /**
     * hasRight() is false for disabled applications
     *
     * @param array<Tinebase_Acl_Provenance_EffectivePermission> $result
     */
    protected function _addApplicationConditions(array $result): void
    {
        foreach ($result as $permission) {
            $application = Tinebase_Application::getInstance()->getApplicationById($permission->object['id']);
            if (Tinebase_Application::ENABLED !== $application->status) {
                $permission->addCondition('app_disabled', 'The application is disabled', true);
            }
        }
    }

    protected function _getObject(Tinebase_Model_Application $application): array
    {
        return [
            'type' => self::OBJECT_TYPE,
            'id'   => (string)$application->getId(),
            'name' => $application->name,
            'app'  => $application->name,
        ];
    }

    protected function _getRightPermission(Tinebase_Model_Application $application, string $right): array
    {
        $descriptions = Tinebase_Application::getInstance()->getAllRightDescriptions($application->getId());
        return [
            'kind'        => Tinebase_Acl_Provenance_EffectivePermission::KIND_RIGHT,
            'name'        => $right,
            'label'       => $descriptions[$right]['text'] ?? null,
            'description' => $descriptions[$right]['description'] ?? null,
        ];
    }
}
