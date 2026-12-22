<?php
/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Tinebase
 * @subpackage  Acl
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2008-2014 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 */

/**
 * Test class for Tinebase_Acl_Roles
 */
class Tinebase_Acl_RolesTest extends TestCase
{
    /**
     * @var array test objects
     */
    protected $objects = array();
    
    /**
     * Sets up the fixture.
     * This method is called before a test is executed.
     *
     * @access protected
     */
    protected function setUp(): void
    {
        $db = Tinebase_Core::getDb();
        $db->delete(SQL_TABLE_PREFIX . 'accounts', 'is_deleted = 1');
        $db->delete(SQL_TABLE_PREFIX . 'groups', 'is_deleted = 1');

        parent::setUp();
        
        $this->objects['application'] = Tinebase_Application::getInstance()->getApplicationByName('Addressbook');
        $this->objects['user'] = new Tinebase_Model_FullUser(array(
            'accountLoginName'      => 'tine20phpunit',
            'accountDisplayName'    => 'tine20phpunit',
            'accountStatus'         => 'enabled',
            'accountExpires'        => NULL,
            'accountPrimaryGroup'   => Tinebase_Group::getInstance()->getDefaultGroup()->getId(),
            'accountLastName'       => 'Tine 2.0',
            'accountFirstName'      => 'PHPUnit',
            'accountEmailAddress'   => 'phpunit@' . TestServer::getPrimaryMailDomain(),
        ));
        $this->objects['role'] = new Tinebase_Model_Role(array(
            'id'                    => '10',
            'name'                  => 'phpunitrole',
            'description'           => 'test role for phpunit',
        ));
        $this->objects['role_2'] = new Tinebase_Model_Role(array(
            'id'                    => '11',
            'name'                  => 'phpunitrole 2',
            'description'           => 'test role 2 for phpunit',
        ));
        
        // add account for group / role member tests
        $this->_usernamesToDelete[] = $this->objects['user']->accountLoginName;
        try {
            $this->objects['user'] = Tinebase_User::getInstance()->getUserByLoginName('tine20phpunit');
        } catch (Tinebase_Exception_NotFound $e) {
            $this->objects['user'] = Tinebase_User::getInstance()->addUser($this->objects['user']);
        }
        Tinebase_Group::getInstance()->addGroupMember($this->objects['user']->accountPrimaryGroup, $this->objects['user']);
        
        Tinebase_Acl_Roles::getInstance()->resetClassCache();
    }

    /**
     * Tears down the fixture
     * This method is called after a test is executed.
     *
     * @access protected
     */
    protected function tearDown(): void
{
        Tinebase_Acl_Roles::getInstance()->resetClassCache();
        
        // cleanup for testHasRight/test disabled app
        if (Tinebase_Application::getInstance()->getApplicationById($this->objects['application']->getId())->status == Tinebase_Application::DISABLED) {
            Tinebase_Application::getInstance()->setApplicationStatus($this->objects['application'], Tinebase_Application::ENABLED);
        }
        parent::tearDown();
    }

    /**
     * try to add a role
     *
     */
    public function testCreateRole()
    {
        $role = Tinebase_Acl_Roles::getInstance()->createRole($this->objects['role']);
        
        $this->assertEquals($role->getId(), $this->objects['role']->getId());
    }
    
    /**
     * try to add a role membership
     *
     */
    public function testSetRoleMember()
    {
        $this->testCreateRole();
        
        $member = array(
            array(
                "type"  => 'user',
                "id"    => $this->objects['user']->getId(),
            )
        );
        Tinebase_Acl_Roles::getInstance()->setRoleMembers($this->objects['role']->getId(), $member);
        
        $members = Tinebase_Acl_Roles::getInstance()->getRoleMembers($this->objects['role']->getId());
        
        $this->assertGreaterThan(0, count($members));
    }
    
    /**
     * try to remove member from role
     */
    public function removeRoleMember()
    {
        $this->testCreateRole();
        
        Tinebase_Acl_Roles::getInstance()->removeRoleMember(10, $this->objects['user']);
        
        $members = Tinebase_Acl_Roles::getInstance()->getRoleMembers($this->objects['role']->getId());
        
        $this->assertEquals(0, count($members));
    }
    
    /**
     * try to add member to role
     */
    public function testAddRoleMember()
    {
        $this->testCreateRole();
        
        Tinebase_Acl_Roles::getInstance()->addRoleMember($this->objects['role']->getId(), array(
            'type'     => 'user',
            'id'    => $this->objects['user']->getId()
        ));
        
        $members = Tinebase_Acl_Roles::getInstance()->getRoleMembers($this->objects['role']->getId());
        
        $this->assertGreaterThan(0, count($members));
    }
        
    /**
     * try to add member to multiple roles
     */
    public function testSetRoleMemberships()
    {
        $this->testCreateRole();
        
        // create role 2 for test
        Tinebase_Acl_Roles::getInstance()->createRole($this->objects['role_2']);
        
        // remove role members
        Tinebase_Acl_Roles::getInstance()->setRoleMembers($this->objects['role']->getId(), array());
        Tinebase_Acl_Roles::getInstance()->setRoleMembers($this->objects['role_2']->getId(), array());
        
        Tinebase_Acl_Roles::getInstance()->setRoleMemberships(
            array(
                'type'     => 'user',
                'id'     => $this->objects['user']->getId()
            ),
            array(
                $this->objects['role']->getId(),
                $this->objects['role_2']->getId()
            )
        );
        
        $members = Tinebase_Acl_Roles::getInstance()->getRoleMembers($this->objects['role']->getId());
        $members_2 = Tinebase_Acl_Roles::getInstance()->getRoleMembers($this->objects['role_2']->getId());
        
        $this->assertEquals(2, (count($members) + count($members_2)));
    }
    
    /**
     * try to add a role right
     *
     */
    public function testSetRoleRight()
    {
        $this->testCreateRole();
        
        $right = array(
            array(
                "application_id"    => $this->objects['application']->getId(),
                "right"             => Tinebase_Acl_Rights::RUN,
            )
        );
        Tinebase_Acl_Roles::getInstance()->setRoleRights($this->objects['role']->getId(), $right);
        
        $rights = Tinebase_Acl_Roles::getInstance()->getRoleRights($this->objects['role']->getId());
        
        $this->assertGreaterThan(0, count($rights));
    }
    
    /**
     * try to check getting applications
     */
    public function testGetApplications()
    {
        $result = Tinebase_Acl_Roles::getInstance()->getApplications($this->objects['user']->getId());
        
        $this->assertGreaterThan(0, count($result->toArray()));
    }

    /**
     * try to check getting applications
     */
    public function testGetApplicationRights()
    {
        $result = Tinebase_Acl_Roles::getInstance()->getApplicationRights(
            $this->objects['application']->name,
            $this->objects['user']->getId()
        );
        
        $this->assertGreaterThan(0, count($result));
    }
    
    /**
     * try to check if user with a role has right
     */
    public function testHasRight()
    {
        $result = Tinebase_Acl_Roles::getInstance()->hasRight(
            $this->objects['application'],
            $this->objects['user']->getId(),
            Tinebase_Acl_Rights::RUN
        );
        
        $this->assertTrue($result, 'has no run right');
        
        $result = Tinebase_Acl_Roles::getInstance()->hasRight(
            $this->objects['application'],
            $this->objects['user']->getId(),
            Tinebase_Acl_Rights::ADMIN
        );

        $this->assertFalse($result, 'has admin right for application ' . $this->objects['application']->name);
        
        // test for not installed application
        $result = Tinebase_Acl_Roles::getInstance()->hasRight(
            'FooBar',
            $this->objects['user']->getId(),
            Tinebase_Acl_Rights::ADMIN
        );

        $this->assertFalse($result, 'user has admin right for not installed application');
        
        // test for disabled application
        Tinebase_Application::getInstance()->setApplicationStatus($this->objects['application'], Tinebase_Application::DISABLED);
        
        $result = Tinebase_Acl_Roles::getInstance()->hasRight(
            $this->objects['application'],
            $this->objects['user']->getId(),
            Tinebase_Acl_Rights::RUN
        );

        $this->assertFalse($result, 'user has run right for disabled application');
    }

    /**
     * manage_<resource> includes view_<resource> - in hasRight(), checkRight() of the controllers and in the rights
     * the client gets
     */
    public function testManageRightIncludesViewRight(): void
    {
        $roles = Tinebase_Acl_Roles::getInstance();
        $user = $this->objects['user'];
        $adminAppId = Tinebase_Application::getInstance()->getApplicationByName('Admin')->getId();
        $role = $roles->createRole($this->objects['role']);
        foreach (
            [Tinebase_Acl_Rights::RUN, Admin_Acl_Rights::MANAGE_ACCOUNTS, Admin_Acl_Rights::MANAGE_SHARED_TAGS] as $right
        ) {
            $roles->addRoleRight($role->getId(), $adminAppId, $right);
        }
        $roles->addRoleMember(
            $role->getId(),
            ['type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER, 'id' => $user->getId()]
        );

        $this->assertTrue($roles->hasRight('Admin', $user->getId(), Admin_Acl_Rights::VIEW_ACCOUNTS));
        // the old right name without underscore (viewshared_tags)
        $this->assertTrue($roles->hasRight('Admin', $user->getId(), Admin_Acl_Rights::VIEW_SHARED_TAGS));
        $this->assertFalse($roles->hasRight('Admin', $user->getId(), Admin_Acl_Rights::VIEW_ROLES));
        $this->assertFalse($roles->hasRight('Admin', $user->getId(), Admin_Acl_Rights::VIEW_QUOTA_USAGE));

        $rights = $roles->getApplicationRights('Admin', $user->getId());
        $this->assertContains(Admin_Acl_Rights::VIEW_ACCOUNTS, $rights);
        $this->assertContains(Admin_Acl_Rights::VIEW_SHARED_TAGS, $rights);
        $this->assertNotContains(Admin_Acl_Rights::VIEW_ROLES, $rights);

        // checkRight() - also of a view right that has no manage right
        $currentUser = Tinebase_Core::getUser();
        Tinebase_Core::setUser($user);
        try {
            $this->assertTrue(Admin_Controller::getInstance()->checkRight(Admin_Acl_Rights::VIEW_ACCOUNTS, false));
            $this->assertFalse(Admin_Controller::getInstance()->checkRight(Admin_Acl_Rights::VIEW_ROLES, false));
            $this->assertFalse(Admin_Controller::getInstance()->checkRight(Admin_Acl_Rights::VIEW_QUOTA_USAGE, false));
        } finally {
            Tinebase_Core::setUser($currentUser);
        }
    }

    /**
     * try to delete a role
     *
     */
    public function testDeleteRole()
    {
        $this->testSetRoleMemberships();
        
        // remove role members and rights first
        Tinebase_Acl_Roles::getInstance()->setRoleRights($this->objects['role']->getId(), array());
        
        Tinebase_Acl_Roles::getInstance()->setRoleMembers($this->objects['role']->getId(), array());
        Tinebase_Acl_Roles::getInstance()->setRoleMembers($this->objects['role_2']->getId(), array());
        
        Tinebase_Acl_Roles::getInstance()->deleteRoles(array($this->objects['role']->getId(), $this->objects['role_2']->getId()));

        $this->assertEquals("1", Tinebase_Core::getDb()->query('select count(*) from ' . SQL_TABLE_PREFIX . 'roles where id = "' .
            $this->objects['role']->getId() .'"')->fetchColumn(0));

        $this->expectException('Tinebase_Exception_NotFound');
        Tinebase_Acl_Roles::getInstance()->getRoleById($this->objects['role']->getId());
    }

    /**
     * the cached results of checkRight() are cleared when a user can lose a right: role and group memberships
     * change, the right is removed from the role, the group or the role is deleted
     */
    public function testRightsCacheClearedOnMembershipChanges(): void
    {
        $roles = Tinebase_Acl_Roles::getInstance();
        $groups = Tinebase_Group::getInstance();
        $user = $this->objects['user'];
        $tinebaseId = Tinebase_Core::getTinebaseId();
        $hasRight = function () use ($user): bool {
            $currentUser = Tinebase_Core::getUser();
            Tinebase_Core::setUser($user);
            try {
                return Tinebase_Controller::getInstance()->checkRight(Tinebase_Acl_Rights::REPLICATION, false);
            } finally {
                Tinebase_Core::setUser($currentUser);
            }
        };

        $role = $roles->createRole($this->objects['role']);
        $roles->addRoleRight($role->getId(), $tinebaseId, Tinebase_Acl_Rights::REPLICATION);
        $this->assertFalse($hasRight(), 'no member of the role');

        $member = ['type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER, 'id' => $user->getId()];
        $roles->addRoleMember($role->getId(), $member);
        $this->assertTrue($hasRight(), 'member of the role');
        $roles->removeRoleMember($role->getId(), $member);
        $this->assertFalse($hasRight(), 'removed from the role');
        $roles->setRoleMembers($role->getId(), [$member]);
        $this->assertTrue($hasRight(), 'role members set');
        $roles->setRoleMembers($role->getId(), []);
        $this->assertFalse($hasRight(), 'role members set without the user');

        // the role via a group
        $group = $groups->addGroup(new Tinebase_Model_Group(['name' => 'phpunit rights cache group']));
        $roles->setRoleMembers($role->getId(), [
            ['type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP, 'id' => $group->getId()],
        ]);
        $groups->addGroupMember($group->getId(), $user->getId());
        $this->assertTrue($hasRight(), 'member of the group');
        $groups->removeGroupMember($group->getId(), $user->getId());
        $this->assertFalse($hasRight(), 'removed from the group');
        $groups->setGroupMembers($group->getId(), [$user->getId()]);
        $this->assertTrue($hasRight(), 'group members set');
        $groups->setGroupMembers($group->getId(), []);
        $this->assertFalse($hasRight(), 'group members set without the user');
        $groups->addGroupMember($group->getId(), $user->getId());
        $this->assertTrue($hasRight(), 'member of the group again');
        $groups->deleteGroups($group->getId());
        $this->assertFalse($hasRight(), 'group deleted');

        // the right or the role goes away
        $roles->setRoleMembers($role->getId(), [$member]);
        $this->assertTrue($hasRight(), 'member of the role again');
        $roles->deleteRoleRight($role->getId(), $tinebaseId, Tinebase_Acl_Rights::REPLICATION);
        $this->assertFalse($hasRight(), 'right removed from the role');
        $roles->addRoleRight($role->getId(), $tinebaseId, Tinebase_Acl_Rights::REPLICATION);
        $this->assertTrue($hasRight(), 'right added again');
        $roles->deleteRoles($role->getId());
        $this->assertFalse($hasRight(), 'role deleted');
    }

    /**
     * the roles of a public route (RouteHandler::PUBLIC_USER_ROLES) give the user their grants during the request
     * only: they must not stay in the grant caches of the user
     */
    public function testRouteRoleGrantsStayOutOfTheGrantCaches()
    {
        $roles = Tinebase_Acl_Roles::getInstance();
        $containers = Tinebase_Container::getInstance();
        $role = $roles->createRole(new Tinebase_Model_Role([
            'name' => 'phpunit route role ' . Tinebase_Record_Abstract::generateUID(8),
        ]));
        $container = $containers->addContainer(new Tinebase_Model_Container([
            'name' => 'phpunit route role container',
            'type' => Tinebase_Model_Container::TYPE_SHARED,
            'backend' => 'Sql',
            'application_id' => $this->objects['application']->getId(),
            'model' => Addressbook_Model_Contact::class,
        ]), new Tinebase_Record_RecordSet(Addressbook_Model_ContactGrants::class, [[
            'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_ROLE,
            'account_id' => $role->getId(),
            Tinebase_Model_Grants::GRANT_READ => true,
        ], [
            'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP,
            'account_id' => Tinebase_Group::getInstance()->getDefaultAdminGroup()->getId(),
            Tinebase_Model_Grants::GRANT_READ => true,
            Tinebase_Model_Grants::GRANT_ADMIN => true,
        ]], true), true);
        $routeHandler = new Tinebase_Expressive_RouteHandler(Tinebase_Controller::class, 'getFavicon', [
            Tinebase_Expressive_RouteHandler::IS_PUBLIC => true,
            Tinebase_Expressive_RouteHandler::PUBLIC_USER_ROLES => [$role->name],
        ]);
        $user = Tinebase_User::getInstance()->getFullUserById($this->objects['user']->getId());
        $canRead = fn () => [
            $containers->hasGrant($user, $container, Tinebase_Model_Grants::GRANT_READ),
            (bool) $containers->getGrantsOfAccount($user, $container)->{Tinebase_Model_Grants::GRANT_READ},
        ];

        $this->assertSame([false, false], $canRead(), 'no grant without the role');
        Tinebase_Core::setUser($user);
        $routeHandler->setPublicRoles();
        try {
            $this->assertSame([true, true], $canRead(), 'grant of the route role');
        } finally {
            $routeHandler->unsetPublicRoles();
            Tinebase_Core::setUser($this->_originalTestUser);
        }
        $this->assertSame([false, false], $canRead(), 'the grant of the route role stayed in a cache');
    }
}
