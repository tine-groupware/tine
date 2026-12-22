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

    /** @var array<string, Tinebase_Acl_Provenance_Rule>|null */
    protected ?array $_rules = null;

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

    /**
     * all rules: the ones of Tinebase, of the enabled applications (getAclProvenanceRules() of their application
     * controller) and the ones generated from the model configurations (delegated acl, field grants)
     *
     * @return Tinebase_Acl_Provenance_Rule[]
     */
    public function getRules(): array
    {
        if (null === $this->_rules) {
            $rules = $this->_getTinebaseRules();
            $apps = Tinebase_Application::getInstance()->getApplicationsByState(Tinebase_Application::ENABLED);
            foreach ($apps as $application) {
                if (Tinebase_Config::APP_NAME === $application->name) {
                    continue;
                }
                $controller = Tinebase_Core::getApplicationInstance($application->name, '', true);
                if (method_exists($controller, 'getAclProvenanceRules')) {
                    $rules = array_merge($rules, $controller->getAclProvenanceRules());
                }
            }
            $rules = array_merge($rules, $this->_getModelConfigurationRules());

            $this->_rules = [];
            foreach ($rules as $rule) {
                $this->_rules[$rule->id] = $rule;
            }
        }
        return array_values($this->_rules);
    }

    /**
     * the rules that can apply to the records of a model (the object view)
     *
     * @return Tinebase_Acl_Provenance_Rule[]
     */
    public function getRulesForModel(string $model): array
    {
        return array_values(array_filter(
            $this->getRules(),
            fn (Tinebase_Acl_Provenance_Rule $rule) => $rule->appliesTo === $model
        ));
    }

    /**
     * the rules for a user: the ones of Tinebase and of the applications the user may run - a rule with a required
     * right applies only if the user has that right
     *
     * @return array<array{rule: Tinebase_Acl_Provenance_Rule, applies: bool}>
     */
    public function getRulesForSubject(Tinebase_Acl_Provenance_Subject $subject): array
    {
        if (Tinebase_Acl_Provenance_Subject::TYPE_USER !== $subject->type) {
            return [];
        }
        $roles = Tinebase_Acl_Roles::getInstance();
        $result = [];
        foreach ($this->getRules() as $rule) {
            if (
                Tinebase_Config::APP_NAME !== $rule->app
                && !$roles->hasRight($rule->app, $subject->id, Tinebase_Acl_Rights::RUN)
            ) {
                continue;
            }
            $result[] = [
                'rule'    => $rule,
                'applies' => null === $rule->requiredRight
                    || $roles->hasRight($rule->requiredRight[0], $subject->id, $rule->requiredRight[1]),
            ];
        }
        return $result;
    }

    /**
     * the rules of Tinebase (and of Admin)
     *
     * @return Tinebase_Acl_Provenance_Rule[]
     */
    protected function _getTinebaseRules(): array
    {
        $tinebase = Tinebase_Config::APP_NAME;
        return [
            new Tinebase_Acl_Provenance_Rule(
                'Tinebase.adminRight',
                $tinebase,
                'Admin of Tinebase', // _('Admin of Tinebase')
                'Access to all app passwords, user profiles, relations and import / export definitions.', // _('Access to all app passwords, user profiles, relations and import / export definitions.')
                Tinebase_Acl_Provenance_Rule::SOURCE_RIGHT_IMPLIES_GRANT,
                requiredRight: [$tinebase, Tinebase_Acl_Rights::ADMIN]
            ),
            new Tinebase_Acl_Provenance_Rule(
                'Tinebase.replication',
                $tinebase,
                'Replication', // _('Replication')
                'Read access to all modification logs.', // _('Read access to all modification logs.')
                Tinebase_Acl_Provenance_Rule::SOURCE_RIGHT_IMPLIES_GRANT,
                requiredRight: [$tinebase, Tinebase_Acl_Rights::REPLICATION]
            ),
            new Tinebase_Acl_Provenance_Rule(
                'Tinebase.ownFavorites',
                $tinebase,
                'Own favorites', // _('Own favorites')
                'Users see and change their own favorites.', // _('Users see and change their own favorites.')
                Tinebase_Acl_Provenance_Rule::SOURCE_RECORD_DATA,
                Tinebase_Model_PersistentFilter::class,
                [Tinebase_Model_Grants::GRANT_READ, Tinebase_Model_Grants::GRANT_EDIT,
                    Tinebase_Model_Grants::GRANT_DELETE],
                'The user is the owner of the favorite.'
            ), // _('The user is the owner of the favorite.')
            new Tinebase_Acl_Provenance_Rule(
                'Tinebase.ownerKeepsAdmin',
                $tinebase,
                'Owner of a personal container', // _('Owner of a personal container')
                'The owner of a personal container keeps its admin grant - nobody can remove it, an admin neither.', // _('The owner of a personal container keeps its admin grant - nobody can remove it, an admin neither.')
                Tinebase_Acl_Provenance_Rule::SOURCE_RECORD_DATA,
                Tinebase_Model_Container::class,
                [Tinebase_Model_Grants::GRANT_ADMIN],
                'The user is the owner of the personal container.'
            ), // _('The user is the owner of the personal container.')
            new Tinebase_Acl_Provenance_Rule(
                'Tinebase.personalTags',
                $tinebase,
                'Personal tags', // _('Personal tags')
                'Personal tags are visible to their owner only.', // _('Personal tags are visible to their owner only.')
                Tinebase_Acl_Provenance_Rule::SOURCE_RECORD_DATA,
                Tinebase_Model_Tag::class,
                [Tinebase_Model_TagRight::VIEW_RIGHT, Tinebase_Model_TagRight::USE_RIGHT],
                'The user is the owner of the tag.'
            ), // _('The user is the owner of the tag.')
            new Tinebase_Acl_Provenance_Rule(
                'Tinebase.personalFolder',
                $tinebase,
                'Personal folder', // _('Personal folder')
                'Users have all grants in their personal folders - by the path, not by grants.', // _('Users have all grants in their personal folders - by the path, not by grants.')
                Tinebase_Acl_Provenance_Rule::SOURCE_RECORD_DATA,
                Tinebase_Model_Tree_Node::class,
                [],
                'The node is in the personal folder of the user.'
            ), // _('The node is in the personal folder of the user.')
            new Tinebase_Acl_Provenance_Rule(
                'Tinebase.sharedFolderAppAdmin',
                $tinebase,
                'Admin of the application in shared folders', // _('Admin of the application in shared folders')
                'The admin right of an application gives all grants under /shared of its file system.', // _('The admin right of an application gives all grants under /shared of its file system.')
                Tinebase_Acl_Provenance_Rule::SOURCE_RIGHT_IMPLIES_GRANT,
                Tinebase_Model_Tree_Node::class,
                [],
                'The user has the admin right of the application of the folder.'
            ), // _('The user has the admin right of the application of the folder.')
            new Tinebase_Acl_Provenance_Rule(
                'Tinebase.ownAppPasswords',
                $tinebase,
                'Own app passwords and devices', // _('Own app passwords and devices')
                'Users manage their own app passwords, cloud accounts and free/busy URLs.', // _('Users manage their own app passwords, cloud accounts and free/busy URLs.')
                Tinebase_Acl_Provenance_Rule::SOURCE_RECORD_DATA
            ),
            new Tinebase_Acl_Provenance_Rule(
                'Tinebase.systemUsers',
                $tinebase,
                'System users', // _('System users')
                'The system users (cron, setup, calendar scheduling) are disabled, but members of the admin group.', // _('The system users (cron, setup, calendar scheduling) are disabled, but members of the admin group.')
                Tinebase_Acl_Provenance_Rule::SOURCE_SPECIAL
            ),
            new Tinebase_Acl_Provenance_Rule(
                'Tinebase.setupSuperUser',
                $tinebase,
                'Setup super user', // _('Setup super user')
                'The setup works as super user with a temporary role.', // _('The setup works as super user with a temporary role.')
                Tinebase_Acl_Provenance_Rule::SOURCE_SPECIAL
            ),
            new Tinebase_Acl_Provenance_Rule(
                'Tinebase.publicRouteRoles',
                $tinebase,
                'Roles of public routes', // _('Roles of public routes')
                'Public routes can add roles to a request (e.g. DFCom devices).', // _('Public routes can add roles to a request (e.g. DFCom devices).')
                Tinebase_Acl_Provenance_Rule::SOURCE_SPECIAL
            ),
            new Tinebase_Acl_Provenance_Rule(
                'Admin.manageContainers',
                'Admin',
                'Manage containers', // _('Manage containers')
                'See and change the grants of all containers.', // _('See and change the grants of all containers.')
                Tinebase_Acl_Provenance_Rule::SOURCE_RIGHT_IMPLIES_GRANT,
                Tinebase_Model_Container::class,
                [Tinebase_Model_Grants::GRANT_ADMIN],
                requiredRight: ['Admin', Admin_Acl_Rights::MANAGE_CONTAINERS],
                // sets the grants of every container - not access to the contents
                effect: Tinebase_Acl_Provenance_Rule::EFFECT_CAN_GET_ACCESS
            ),
            new Tinebase_Acl_Provenance_Rule(
                'Admin.viewContainers',
                'Admin',
                'View containers', // _('View containers')
                'See the grants of all containers.', // _('See the grants of all containers.')
                Tinebase_Acl_Provenance_Rule::SOURCE_RIGHT_IMPLIES_GRANT,
                Tinebase_Model_Container::class,
                [],
                requiredRight: ['Admin', Admin_Acl_Rights::VIEW_CONTAINERS],
                effect: Tinebase_Acl_Provenance_Rule::EFFECT_NONE
            ),
            new Tinebase_Acl_Provenance_Rule(
                'Admin.manageSharedTags',
                'Admin',
                'Manage shared tags', // _('Manage shared tags')
                'View and use all shared tags.', // _('View and use all shared tags.')
                Tinebase_Acl_Provenance_Rule::SOURCE_RIGHT_IMPLIES_GRANT,
                Tinebase_Model_Tag::class,
                [Tinebase_Model_TagRight::VIEW_RIGHT, Tinebase_Model_TagRight::USE_RIGHT],
                requiredRight: ['Admin', Admin_Acl_Rights::MANAGE_SHARED_TAGS]
            ),
        ];
    }

    /**
     * rules generated from the model configurations: delegated acl and field grants
     *
     * @return Tinebase_Acl_Provenance_Rule[]
     */
    protected function _getModelConfigurationRules(): array
    {
        $rules = [];
        foreach (Tinebase_Application::getInstance()->getModelsOfAllApplications() as $model) {
            if (!class_exists($model) || !is_callable([$model, 'getConfiguration'])) {
                continue;
            }
            try {
                $mc = $model::getConfiguration();
            } catch (Throwable) {
                continue;
            }
            if (!$mc instanceof Tinebase_ModelConfiguration) {
                continue;
            }

            if ($mc->delegateAclField) {
                $config = $mc->getFields()[$mc->delegateAclField][Tinebase_ModelConfiguration_Const::CONFIG] ?? [];
                $delegateModel = $config[Tinebase_ModelConfiguration_Const::RECORD_CLASS_NAME] ?? null;
                if (
                    !$delegateModel && isset(
                        $config[Tinebase_ModelConfiguration_Const::APP_NAME],
                        $config[Tinebase_ModelConfiguration_Const::MODEL_NAME]
                    )
                ) {
                    $delegateModel = $config[Tinebase_ModelConfiguration_Const::APP_NAME] . '_Model_'
                        . $config[Tinebase_ModelConfiguration_Const::MODEL_NAME];
                }
                $rules[] = new Tinebase_Acl_Provenance_Rule(
                    'delegated:' . $model,
                    Tinebase_Config::APP_NAME,
                    'Grants of the linked record', // _('Grants of the linked record')
                    'The grants on this record come from the record it is linked to (delegated acl).', // _('The grants on this record come from the record it is linked to (delegated acl).')
                    Tinebase_Acl_Provenance_Rule::SOURCE_DELEGATED,
                    $model,
                    [],
                    $mc->delegateAclField . ' -> ' . ($delegateModel ?? '?'),
                    translateCondition: false
                );
            }

            $fieldGrants = [];
            foreach ($mc->getFields() as $field => $fieldConfig) {
                if (!empty($fieldConfig[Tinebase_ModelConfiguration_Const::REQUIRED_GRANTS])) {
                    $fieldGrants[$field] = (array)$fieldConfig[Tinebase_ModelConfiguration_Const::REQUIRED_GRANTS];
                }
            }
            if (!empty($fieldGrants)) {
                $rules[] = new Tinebase_Acl_Provenance_Rule(
                    'fieldgrants:' . $model,
                    Tinebase_Config::APP_NAME,
                    'Fields with own grants', // _('Fields with own grants')
                    'Some fields of this record are shown only with one of their grants.', // _('Some fields of this record are shown only with one of their grants.')
                    Tinebase_Acl_Provenance_Rule::SOURCE_FIELD_GRANT,
                    $model,
                    array_values(array_unique(array_merge(...array_values($fieldGrants)))),
                    implode('; ', array_map(
                        fn ($field, $grants) => $field . ': ' . implode(' | ', $grants),
                        array_keys($fieldGrants),
                        $fieldGrants
                    )),
                    translateCondition: false
                );
            }
        }
        return $rules;
    }
}
