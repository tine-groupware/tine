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
 * the origin of rights and grants: which permission a user / group / role has, who has which permission on an
 * object, and why - computed live with the queries of the checks, one provider per mechanism
 *
 * @package     Tinebase
 * @subpackage  Acl
 */
class Tinebase_Acl_Provenance
{
    /** @use Tinebase_Controller_SingletonTrait<Tinebase_Acl_Provenance> */
    use Tinebase_Controller_SingletonTrait;

    public const OBJECT_TYPE_FAVORITE = 'favorite';

    /**
     * the memberships a subject can have: users can be in groups and roles, groups in roles (not in groups)
     */
    public const VALID_MEMBERSHIPS = [
        Tinebase_Acl_Provenance_Subject::TYPE_USER => [
            Tinebase_Acl_Provenance_Subject::TYPE_GROUP,
            Tinebase_Acl_Provenance_Subject::TYPE_ROLE,
        ],
        Tinebase_Acl_Provenance_Subject::TYPE_GROUP => [
            Tinebase_Acl_Provenance_Subject::TYPE_ROLE,
        ],
    ];

    /** @var Tinebase_Acl_Provenance_ProviderInterface[]|null */
    protected ?array $_providers = null;

    /**
     * the providers of Tinebase and the ones of the enabled applications (getAclProvenanceProviders() of their
     * application controller)
     *
     * @return Tinebase_Acl_Provenance_ProviderInterface[]
     */
    public function getProviders(): array
    {
        if (null === $this->_providers) {
            $this->_providers = [
                new Tinebase_Acl_Provenance_Provider_Rights(),
                new Tinebase_Acl_Provenance_Provider_Container(),
                new Tinebase_Acl_Provenance_Provider_RecordGrants(
                    self::OBJECT_TYPE_FAVORITE,
                    Tinebase_PersistentFilter::class,
                    'filter_acl'
                ),
                new Tinebase_Acl_Provenance_Provider_Node(),
                new Tinebase_Acl_Provenance_Provider_Tags(),
                new Tinebase_Acl_Provenance_Provider_CustomFields(),
            ];
            $apps = Tinebase_Application::getInstance()->getApplicationsByState(Tinebase_Application::ENABLED);
            foreach ($apps as $application) {
                if (Tinebase_Config::APP_NAME === $application->name) {
                    continue;
                }
                $controller = Tinebase_Core::getApplicationInstance($application->name, '', true);
                if (method_exists($controller, 'getAclProvenanceProviders')) {
                    foreach ($controller->getAclProvenanceProviders() as $provider) {
                        $this->_providers[] = $provider;
                    }
                }
            }
        }
        return $this->_providers;
    }

    public function registerProvider(Tinebase_Acl_Provenance_ProviderInterface $provider): void
    {
        $this->getProviders();
        $this->_providers[] = $provider;
    }

    /**
     * @throws Tinebase_Exception_NotFound
     */
    public function getProvider(string $objectType): Tinebase_Acl_Provenance_ProviderInterface
    {
        foreach ($this->getProviders() as $provider) {
            if (in_array($objectType, $provider->getObjectTypes(), true)) {
                return $provider;
            }
        }
        throw new Tinebase_Exception_NotFound('no provider for object type ' . $objectType);
    }

    /**
     * all permissions of a user (or the ones a member gets through a group / role) with their origins
     *
     * If grants for anyone are disabled (Tinebase_Config::ANYONE_ACCOUNT_DISABLED), the paths via anyone count for no
     * check: the providers show them (in the object view) with the condition anyone_disabled.
     *
     * @return Tinebase_Acl_Provenance_EffectivePermission[]
     */
    public function forSubject(Tinebase_Acl_Provenance_Subject $subject): array
    {
        $result = [];
        foreach ($this->getProviders() as $provider) {
            foreach ($provider->forSubject($subject) as $permission) {
                $result[] = $permission;
            }
        }
        return $result;
    }

    /**
     * who has which permission on the object, and why
     *
     * @return Tinebase_Acl_Provenance_EffectivePermission[]
     */
    public function forObject(string $objectType, string $objectId): array
    {
        return $this->getProvider($objectType)->forObject($objectType, $objectId);
    }

    /**
     * the effect of a membership (user in a group / role, group in a role) for the member: the permissions with a
     * path through it, and whether the member would still have them without it
     *
     * @return array<array{permission: Tinebase_Acl_Provenance_EffectivePermission, grantedWithout: bool}>
     * @throws Tinebase_Exception_InvalidArgument if the member can't have such a membership
     */
    public function getMembershipEffect(
        Tinebase_Acl_Provenance_Subject $member,
        Tinebase_Acl_Provenance_Subject $membership
    ): array {
        if (!in_array($membership->type, self::VALID_MEMBERSHIPS[$member->type] ?? [], true)) {
            throw new Tinebase_Exception_InvalidArgument(
                'a ' . $member->type . ' can not be a member of a ' . $membership->type
            );
        }
        $result = [];
        foreach ($this->forSubject($member) as $permission) {
            foreach ($permission->paths as $path) {
                if ($path->contains($membership)) {
                    $result[] = [
                        'permission' => $permission,
                        'grantedWithout' => $permission->without($membership)->isGranted(),
                    ];
                    break;
                }
            }
        }
        return $result;
    }
}
