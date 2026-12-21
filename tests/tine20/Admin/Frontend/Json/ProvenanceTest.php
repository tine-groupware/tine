<?php

declare(strict_types=1);

/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Admin
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

/**
 * Test class for the API of the origin of rights and grants in Admin_Frontend_Json
 */
class Admin_Frontend_Json_ProvenanceTest extends TestCase
{
    protected Admin_Frontend_Json $_json;
    /** @var Tinebase_Model_FullUser[] */
    protected array $_users = [];
    protected Tinebase_Model_Group $_group;
    protected Tinebase_Model_Container $_container;

    /**
     * users 0, 2, 3: members of the group (read on the container); user 1: admin grant on the container; user 4: none
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->_json = new Admin_Frontend_Json();

        for ($i = 0; $i < 5; $i++) {
            $this->_users[$i] = $this->_createTestUser();
        }
        $this->_group = $this->_createGroup();
        foreach ([0, 2, 3] as $i) {
            Tinebase_Group::getInstance()->addGroupMember($this->_group->getId(), $this->_users[$i]->getId());
        }

        $this->_container = Tinebase_Container::getInstance()->addContainer(new Tinebase_Model_Container([
            'name'              => 'phpunit provenance ' . Tinebase_Record_Abstract::generateUID(5),
            'type'              => Tinebase_Model_Container::TYPE_SHARED,
            'backend'           => 'Sql',
            'application_id'    => Tinebase_Application::getInstance()->getApplicationByName('Addressbook')->getId(),
            'model'             => Addressbook_Model_Contact::class,
        ]), new Tinebase_Record_RecordSet(Addressbook_Model_ContactGrants::class, [
            ['account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP, 'account_id' => $this->_group->getId(),
                Tinebase_Model_Grants::GRANT_READ => true],
            ['account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER, 'account_id' => $this->_users[1]->getId(),
                Tinebase_Model_Grants::GRANT_ADMIN => true],
        ]), true);
        Tinebase_Container::getInstance()->resetClassCache();
    }

    /**
     * the views need VIEW_ACCOUNTS + VIEW_ROLES + VIEW_CONTAINERS, the admins of a container see its permissions
     */
    public function testRightChecks(): void
    {
        $this->assertNotEmpty($this->_json->getEffectivePermissions('user', $this->_users[0]->getId())['results']);

        Tinebase_Core::setUser($this->_users[0]);
        try {
            foreach (
                [
                fn () => $this->_json->getEffectivePermissions('user', $this->_users[0]->getId()),
                fn () => $this->_json->getMembershipEffect('group', $this->_group->getId()),
                fn () => $this->_json->getPermissionRules(),
                fn () => $this->_json->getObjectPermissions('container', $this->_container->getId()),
                ] as $i => $call
            ) {
                try {
                    $call();
                    $this->fail('call ' . $i . ' should be denied without the Admin rights');
                } catch (Tinebase_Exception_AccessDenied) {
                }
            }
        } finally {
            Tinebase_Core::setUser($this->_originalTestUser);
        }

        // the admin of the container sees the permissions of it, but not of another container
        $otherContainer = Tinebase_Container::getInstance()->getDefaultContainer(
            Addressbook_Model_Contact::class,
            $this->_originalTestUser->getId()
        );
        Tinebase_Core::setUser($this->_users[1]);
        try {
            $this->assertNotEmpty($this->_json->getObjectPermissions(
                'container',
                $this->_container->getId()
            )['results']);
            $this->expectException(Tinebase_Exception_AccessDenied::class);
            $this->_json->getObjectPermissions('container', $otherContainer->getId());
        } finally {
            Tinebase_Core::setUser($this->_originalTestUser);
        }
    }

    public function testEffectivePermissionsStructure(): void
    {
        $response = $this->_json->getEffectivePermissions(
            'user',
            $this->_users[0]->getId(),
            ['objectType' => 'container']
        );
        $this->assertSame(count($response['results']), $response['totalcount']);
        $read = null;
        foreach ($response['results'] as $result) {
            $this->assertSame('container', $result['object']['type']);
            $this->assertEquals(
                ['subject', 'object', 'permission', 'granted', 'paths', 'conditions'],
                array_keys($result)
            );
            if (
                $result['object']['id'] === $this->_container->getId()
                && Tinebase_Model_Grants::GRANT_READ === $result['permission']['name']
            ) {
                $read = $result;
            }
        }
        $this->assertNotNull($read, 'read on the container');
        $this->assertTrue($read['granted']);
        $this->assertSame(Tinebase_Acl_Provenance_Path::SOURCE_GROUP, $read['paths'][0]['source']);
        $this->assertNotEmpty($response['rules']);
        $this->assertArrayHasKey('applies', $response['rules'][0]);
    }

    /**
     * new for a user without access, already there for the admin of the container
     */
    public function testMembershipEffectPreview(): void
    {
        $alreadyThere = function (int $i): ?bool {
            $response = $this->_json->getMembershipEffect('group', $this->_group->getId(), $this->_users[$i]->getId());
            foreach ($response['results'] as $result) {
                if (
                    $result['permission']['object']['id'] === $this->_container->getId()
                    && Tinebase_Model_Grants::GRANT_READ === $result['permission']['permission']['name']
                ) {
                    return $result['alreadyThere'];
                }
            }
            return null;
        };
        $this->assertFalse($alreadyThere(4), 'user 4 gets read only through the group');
        $this->assertFalse($alreadyThere(0), 'user 0 is member, read only through the group');
        $this->assertTrue($alreadyThere(1), 'user 1 has read as admin of the container');
    }

    public function testObjectPermissionsMembersPaginated(): void
    {
        $response = $this->_json->getObjectPermissions('container', $this->_container->getId(), true, 0, 2);
        $members = $response['members']['group:' . $this->_group->getId()];
        $this->assertSame(3, $members['totalcount']);
        $this->assertCount(2, $members['results']);
        $this->assertSame('user', $members['results'][0]['type']);

        $rest = $this->_json->getObjectPermissions('container', $this->_container->getId(), true, 2, 2);
        $this->assertCount(1, $rest['members']['group:' . $this->_group->getId()]['results']);
        $this->assertContains('Addressbook.ownContact', array_column($response['rules'], 'id'));
    }

    /**
     * The object view is no bridge to the rights to view groups and roles: the admin of a container (only the admin
     * grant, no Admin rights) sees which group / role has a grant, but not their members - only the right that is
     * missing. With the right to view accounts (and groups) the members of the group are shown, the role still needs
     * the right to view roles.
     */
    public function testMembersNeedTheViewRights(): void
    {
        $roles = Tinebase_Acl_Roles::getInstance();
        $role = $roles->createRole(new Tinebase_Model_Role([
            'name' => 'phpunit provenance members ' . Tinebase_Record_Abstract::generateUID(5),
        ]));
        $roles->setRoleMembers($role->getId(), [
            ['type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER, 'id' => $this->_users[4]->getId()],
        ]);
        Tinebase_Container::getInstance()->addGrants(
            $this->_container,
            Tinebase_Acl_Rights::ACCOUNT_TYPE_ROLE,
            $role->getId(),
            [Tinebase_Model_Grants::GRANT_READ],
            true
        );
        $groupKey = 'group:' . $this->_group->getId();
        $roleKey = 'role:' . $role->getId();
        $members = function (): array {
            Tinebase_Core::setUser($this->_users[1]);
            try {
                return (new Tinebase_Frontend_Json_Container())
                    ->getContainerPermissions($this->_container->getId(), true)['members'];
            } finally {
                Tinebase_Core::setUser($this->_originalTestUser);
            }
        };

        $response = $members();
        $this->assertSame(['missingRight' => Admin_Acl_Rights::VIEW_ACCOUNTS], $response[$groupKey]);
        $this->assertSame(['missingRight' => Admin_Acl_Rights::VIEW_ROLES], $response[$roleKey]);

        // the right to view accounts (and groups) for user 1
        $viewAccounts = $roles->createRole(new Tinebase_Model_Role([
            'name' => 'phpunit provenance view accounts ' . Tinebase_Record_Abstract::generateUID(5),
        ]));
        $roles->setRoleMembers($viewAccounts->getId(), [
            ['type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER, 'id' => $this->_users[1]->getId()],
        ]);
        $adminId = Tinebase_Application::getInstance()->getApplicationByName('Admin')->getId();
        $roles->setRoleRights($viewAccounts->getId(), [
            ['application_id' => $adminId, 'right' => Tinebase_Acl_Rights::RUN],
            ['application_id' => $adminId, 'right' => Admin_Acl_Rights::VIEW_ACCOUNTS],
        ]);
        $roles->resetClassCache();

        $response = $members();
        $this->assertSame(3, $response[$groupKey]['totalcount']);
        $this->assertSame(['missingRight' => Admin_Acl_Rights::VIEW_ROLES], $response[$roleKey]);

        // with all Admin rights (the test user): the members of the role too
        $response = $this->_json->getObjectPermissions('container', $this->_container->getId(), true);
        $this->assertSame(1, $response['members'][$roleKey]['totalcount']);
        $this->assertSame($this->_users[4]->getId(), $response['members'][$roleKey]['results'][0]['id']);
    }

    /**
     * the three groups of the object view: the people with the right of a rule that gives access or lets them give
     * themselves grants (right → role → members), the rules that depend on the single record as a hint - the people
     * only with the right to view roles
     */
    public function testObjectViewGroupsOfRules(): void
    {
        $response = $this->_json->getObjectPermissions('container', $this->_container->getId());
        $effects = array_column($response['rules'], 'effect', 'id');
        // the rules of the container itself and of its contents (contacts)
        $this->assertSame(Tinebase_Acl_Provenance_Rule::EFFECT_CAN_GET_ACCESS, $effects['Admin.manageContainers']);
        $this->assertSame(Tinebase_Acl_Provenance_Rule::EFFECT_NONE, $effects['Admin.viewContainers']);
        $this->assertSame(Tinebase_Acl_Provenance_Rule::EFFECT_PER_RECORD, $effects['Addressbook.ownContact']);

        // the admin group holds all Admin rights (admin role) - its members can give themselves grants
        $holders = [];
        foreach ($response['ruleAccess'] as $access) {
            $this->assertArrayNotHasKey('missingRight', $access);
            if ('Admin.manageContainers' === $access['rule']) {
                $this->assertSame(Tinebase_Acl_Provenance_Rule::EFFECT_CAN_GET_ACCESS, $access['effect']);
                $this->assertTrue($access['permission']['granted']);
                $this->assertSame(Admin_Acl_Rights::MANAGE_CONTAINERS, $access['permission']['permission']['name']);
                $holders[] = $access['permission']['subject']['type'] . ':' . $access['permission']['subject']['id'];
            }
        }
        $this->assertContains('group:' . Tinebase_Group::getInstance()->getDefaultAdminGroup()->getId(), $holders);

        // the admin of the container without the right to view roles: the rule, not the people
        Tinebase_Core::setUser($this->_users[1]);
        try {
            $response = (new Tinebase_Frontend_Json_Container())->getContainerPermissions($this->_container->getId());
        } finally {
            Tinebase_Core::setUser($this->_originalTestUser);
        }
        $this->assertContains([
            'rule' => 'Admin.manageContainers',
            'effect' => Tinebase_Acl_Provenance_Rule::EFFECT_CAN_GET_ACCESS,
            'missingRight' => Admin_Acl_Rights::VIEW_ROLES,
        ], $response['ruleAccess']);
        foreach ($response['ruleAccess'] as $access) {
            $this->assertArrayNotHasKey('permission', $access);
        }
    }

    /**
     * the JSON server offers the methods - a docblock type it doesn't know (e.g. string|null) makes it skip the
     * method and all methods of the class after it
     */
    public function testJsonApiInServiceMap(): void
    {
        $apis = [
            Admin_Frontend_Json::class => ['Admin', ['getEffectivePermissions', 'getMembershipEffect',
                'getObjectPermissions', 'getPermissionRules']],
            Tinebase_Frontend_Json_Container::class => ['Tinebase_Container', ['getContainerPermissions']],
        ];
        foreach ($apis as $class => [$namespace, $methods]) {
            $server = new Tinebase_Server_ZendJsonWrapper();
            $server->setClass($class, $namespace);
            $services = array_keys($server->getServiceMap()->getServices());
            foreach ($methods as $method) {
                $this->assertContains($namespace . '.' . $method, $services);
            }
        }
    }

    /**
     * the admins of a container get its permissions through Tinebase_Container - they usually have no Admin app,
     * so they can't call Admin.getObjectPermissions
     */
    public function testContainerPermissionsForContainerAdmins(): void
    {
        $containerJson = new Tinebase_Frontend_Json_Container();
        Tinebase_Core::setUser($this->_users[1]);
        try {
            $response = $containerJson->getContainerPermissions($this->_container->getId(), true);
            $this->assertSame(count($response['results']), $response['totalcount']);
            $subjects = [];
            foreach ($response['results'] as $result) {
                $subjects[] = $result['subject']['type'] . ':' . $result['subject']['id'];
            }
            $this->assertContains('group:' . $this->_group->getId(), $subjects);
            $this->assertContains('user:' . $this->_users[1]->getId(), $subjects);
            // without the right to view groups: the group, but not its members (testMembersNeedTheViewRights)
            $this->assertSame(
                ['missingRight' => Admin_Acl_Rights::VIEW_ACCOUNTS],
                $response['members']['group:' . $this->_group->getId()]
            );
        } finally {
            Tinebase_Core::setUser($this->_originalTestUser);
        }

        Tinebase_Core::setUser($this->_users[4]);
        try {
            $this->expectException(Tinebase_Exception_AccessDenied::class);
            $containerJson->getContainerPermissions($this->_container->getId());
        } finally {
            Tinebase_Core::setUser($this->_originalTestUser);
        }
    }
}
