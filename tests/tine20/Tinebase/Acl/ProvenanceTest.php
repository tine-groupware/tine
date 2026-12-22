<?php

declare(strict_types=1);

/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Tinebase
 * @subpackage  Acl
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

/**
 * Test class for Tinebase_Acl_Provenance: the explanation has to match the real checks
 */
class Tinebase_Acl_ProvenanceTest extends TestCase
{
    /** @var Tinebase_Model_FullUser[] */
    protected array $_users = [];
    protected Tinebase_Model_Group $_group;
    /** @var Tinebase_Model_Role[] */
    protected array $_roles = [];
    protected Tinebase_Model_Container $_container;

    /**
     * users:
     *  - 0: member of the group, which is member of role "manage accounts" (Admin manage_accounts)
     *  - 1: member of role "admin" (Admin admin)
     *  - 2: member of role "edit" (Addressbook run), which has the edit grant on the container
     *  - 3: admin grant on the container
     * container (shared addressbook): read for the group, edit for role "edit", admin for user 3, export for anyone
     */
    protected function setUp(): void
    {
        parent::setUp();

        for ($i = 0; $i < 4; $i++) {
            $this->_users[$i] = $this->_createTestUser();
        }
        $this->_group = $this->_createGroup();
        Tinebase_Group::getInstance()->addGroupMember($this->_group->getId(), $this->_users[0]->getId());

        $roles = Tinebase_Acl_Roles::getInstance();
        $adminId = Tinebase_Application::getInstance()->getApplicationByName('Admin')->getId();
        $adbId = Tinebase_Application::getInstance()->getApplicationByName('Addressbook')->getId();
        foreach (
            [
            'manage' => [[Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP, $this->_group->getId()],
                [$adminId, Admin_Acl_Rights::MANAGE_ACCOUNTS]],
            'admin' => [[Tinebase_Acl_Rights::ACCOUNT_TYPE_USER, $this->_users[1]->getId()],
                [$adminId, Tinebase_Acl_Rights::ADMIN]],
            'edit' => [[Tinebase_Acl_Rights::ACCOUNT_TYPE_USER, $this->_users[2]->getId()],
                [$adbId, Tinebase_Acl_Rights::RUN]],
            ] as $key => [$member, $right]
        ) {
            $role = $roles->createRole(new Tinebase_Model_Role(['name' => 'phpunit provenance ' . $key . ' '
                . Tinebase_Record_Abstract::generateUID(5)]));
            $roles->setRoleMembers($role->getId(), [['type' => $member[0], 'id' => $member[1]]]);
            $roles->setRoleRights($role->getId(), [['application_id' => $right[0], 'right' => $right[1]]]);
            $this->_roles[$key] = $role;
        }
        $roles->resetClassCache();

        $this->_container = Tinebase_Container::getInstance()->addContainer(new Tinebase_Model_Container([
            'name'              => 'phpunit provenance ' . Tinebase_Record_Abstract::generateUID(5),
            'type'              => Tinebase_Model_Container::TYPE_SHARED,
            'backend'           => 'Sql',
            'application_id'    => $adbId,
            'model'             => Addressbook_Model_Contact::class,
        ]), new Tinebase_Record_RecordSet(Addressbook_Model_ContactGrants::class, [
            ['account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP, 'account_id' => $this->_group->getId(),
                Tinebase_Model_Grants::GRANT_READ => true],
            ['account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_ROLE, 'account_id' => $this->_roles['edit']->getId(),
                Tinebase_Model_Grants::GRANT_EDIT => true],
            ['account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER, 'account_id' => $this->_users[3]->getId(),
                Tinebase_Model_Grants::GRANT_ADMIN => true],
            ['account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_ANYONE, 'account_id' => '0',
                Tinebase_Model_Grants::GRANT_EXPORT => true],
        ]), true);
        Tinebase_Container::getInstance()->resetClassCache();
    }

    /**
     * the explanation of every right of every application matches hasRight() - and checkRight() for Admin (both let
     * MANAGE_X imply VIEW_X)
     */
    public function testRightsMatchTheChecks(): void
    {
        $appCtrl = Tinebase_Application::getInstance();
        $mismatches = [];
        foreach ($this->_users as $i => $user) {
            $explained = $this->_byKey(Tinebase_Acl_Provenance::getInstance()->forSubject(
                Tinebase_Acl_Provenance_Subject::user($user)
            ));
            foreach ($appCtrl->getApplicationsByState(Tinebase_Application::ENABLED) as $application) {
                foreach ($appCtrl->getAllRights($application->getId()) as $right) {
                    $permission = $explained['application:' . $application->getId() . ':right:' . $right] ?? null;
                    $expected = Tinebase_Acl_Roles::getInstance()->hasRight($application, $user->getId(), $right);
                    $actual = $permission?->isGranted(Tinebase_Acl_Provenance_Provider_Rights::CHECK_HAS_RIGHT)
                        ?? false;
                    if ($expected !== $actual) {
                        $mismatches[] = "user $i {$application->name} $right: hasRight "
                            . var_export($expected, true) . ', explained ' . var_export($actual, true);
                    }
                }
            }

            // checkRight() of the controllers
            $adminId = $appCtrl->getApplicationByName('Admin')->getId();
            Tinebase_Core::setUser($user);
            try {
                foreach (
                    [Admin_Acl_Rights::VIEW_ACCOUNTS, Admin_Acl_Rights::MANAGE_ACCOUNTS,
                             Admin_Acl_Rights::VIEW_ROLES] as $right
                ) {
                    $expected = Admin_Controller::getInstance()->checkRight($right, false);
                    $actual = ($explained['application:' . $adminId . ':right:' . $right] ?? null)
                        ?->isGranted(Tinebase_Acl_Provenance_Provider_Rights::CHECK_CHECK_RIGHT) ?? false;
                    if ($expected !== $actual) {
                        $mismatches[] = "user $i Admin $right: checkRight " . var_export($expected, true)
                            . ', explained ' . var_export($actual, true);
                    }
                }
            } finally {
                Tinebase_Core::setUser($this->_originalTestUser);
            }
        }
        $this->assertSame([], $mismatches);
    }

    /**
     * the paths of the rights: via group and role, implied by manage and by admin
     */
    public function testRightPaths(): void
    {
        $adminId = Tinebase_Application::getInstance()->getApplicationByName('Admin')->getId();

        $explained = $this->_byKey(Tinebase_Acl_Provenance::getInstance()->forSubject(
            Tinebase_Acl_Provenance_Subject::user($this->_users[0])
        ));
        $manage = $explained['application:' . $adminId . ':right:' . Admin_Acl_Rights::MANAGE_ACCOUNTS];
        $this->assertSame(Tinebase_Acl_Provenance_Path::SOURCE_GROUP_ROLE, $manage->paths[0]->source);
        $this->assertSame(['user', 'group', 'role', 'right_row'], array_column($manage->paths[0]->chain, 'type'));
        $this->assertSame($this->_group->getId(), $manage->paths[0]->chain[1]['id']);
        $this->assertSame($this->_roles['manage']->getId(), $manage->paths[0]->editAt['id']);
        $view = $explained['application:' . $adminId . ':right:' . Admin_Acl_Rights::VIEW_ACCOUNTS];
        $this->assertSame(Tinebase_Acl_Provenance_Path::SOURCE_IMPLIED, $view->paths[0]->source);
        $this->assertSame(Admin_Acl_Rights::MANAGE_ACCOUNTS, $view->paths[0]->impliedBy['name']);
        $this->assertTrue($view->isGranted(Tinebase_Acl_Provenance_Provider_Rights::CHECK_HAS_RIGHT));
        $this->assertTrue($view->isGranted(Tinebase_Acl_Provenance_Provider_Rights::CHECK_CHECK_RIGHT));

        $explained = $this->_byKey(Tinebase_Acl_Provenance::getInstance()->forSubject(
            Tinebase_Acl_Provenance_Subject::user($this->_users[1])
        ));
        $viewRoles = $explained['application:' . $adminId . ':right:' . Admin_Acl_Rights::VIEW_ROLES];
        $this->assertSame(Tinebase_Acl_Provenance_Path::SOURCE_IMPLIED, $viewRoles->paths[0]->source);
        $this->assertSame(Tinebase_Acl_Rights::ADMIN, $viewRoles->paths[0]->impliedBy['name']);
        $this->assertTrue($viewRoles->isGranted(Tinebase_Acl_Provenance_Provider_Rights::CHECK_HAS_RIGHT));

        // what a member gets through the group / role
        $explained = $this->_byKey(Tinebase_Acl_Provenance::getInstance()->forSubject(
            Tinebase_Acl_Provenance_Subject::group($this->_group)
        ));
        $this->assertTrue($explained['application:' . $adminId . ':right:' . Admin_Acl_Rights::MANAGE_ACCOUNTS]
            ->isGranted());
        $this->assertArrayHasKey(
            'application:' . $adminId . ':right:' . Admin_Acl_Rights::MANAGE_ACCOUNTS,
            $this->_byKey(Tinebase_Acl_Provenance::getInstance()->forSubject(
                Tinebase_Acl_Provenance_Subject::role($this->_roles['manage'])
            ))
        );

        // who has which right in Admin
        $members = [];
        foreach (
            Tinebase_Acl_Provenance::getInstance()->forObject(
                Tinebase_Acl_Provenance_Provider_Rights::OBJECT_TYPE,
                $adminId
            ) as $permission
        ) {
            $members[$permission->subject->type . ':' . $permission->subject->id][] = $permission->permission['name'];
        }
        $this->assertContains(Admin_Acl_Rights::MANAGE_ACCOUNTS, $members['group:' . $this->_group->getId()]);
        $this->assertContains(
            Admin_Acl_Rights::VIEW_ROLES,
            $members['user:' . $this->_users[1]->getId()],
            'implied by the admin right'
        );
    }

    /**
     * the explanation of every grant of the container matches the three checks: Tinebase_Container::hasGrant()
     * (exact), Tinebase_Model_User::hasGrant() (admin grant implies all) and addGrantsSql() (searches)
     */
    public function testContainerGrantsMatchTheChecks(): void
    {
        $this->_assertContainerGrantsMatch();
    }

    protected function _assertContainerGrantsMatch(): void
    {
        $db = Tinebase_Core::getDb();
        $containerId = $this->_container->getId();
        $mismatches = [];
        foreach ($this->_users as $i => $user) {
            $explained = $this->_byKey(Tinebase_Acl_Provenance::getInstance()->forSubject(
                Tinebase_Acl_Provenance_Subject::user($user)
            ));
            foreach (Addressbook_Model_ContactGrants::getAllGrants() as $grant) {
                $permission = $explained['container:' . $containerId . ':grant:' . $grant] ?? null;

                $select = $db->select()
                    ->from(['container' => SQL_TABLE_PREFIX . 'container'], ['id'])
                    ->join(
                        ['container_acl' => SQL_TABLE_PREFIX . 'container_acl'],
                        'container_acl.container_id = container.id',
                        []
                    )
                    ->where('container.id = ?', $containerId);
                Tinebase_Container::addGrantsSql($select, $user->getId(), $grant);

                foreach (
                    [
                    Tinebase_Acl_Provenance_Provider_Container::CHECK_CONTAINER_HAS_GRANT =>
                        Tinebase_Container::getInstance()->hasGrant($user->getId(), $containerId, $grant),
                    Tinebase_Acl_Provenance_Provider_Container::CHECK_USER_HAS_GRANT =>
                        $user->hasGrant($containerId, $grant),
                    Tinebase_Acl_Provenance_Provider_Container::CHECK_SEARCH =>
                        !empty($db->query($select)->fetchAll()),
                    ] as $check => $expected
                ) {
                    $actual = $permission?->isGranted($check) ?? false;
                    if ($expected !== $actual) {
                        $mismatches[] = "user $i $grant $check: check " . var_export($expected, true)
                            . ', explained ' . var_export($actual, true);
                    }
                }
            }
        }
        $this->assertSame([], $mismatches);
    }

    /**
     * the paths of the container grants, the recipients of the container and the effect of a membership
     */
    public function testContainerPathsAndMembershipEffect(): void
    {
        $containerKey = 'container:' . $this->_container->getId() . ':grant:';
        $provenance = Tinebase_Acl_Provenance::getInstance();

        $explained = $this->_byKey($provenance->forSubject(Tinebase_Acl_Provenance_Subject::user($this->_users[0])));
        $read = $explained[$containerKey . Tinebase_Model_Grants::GRANT_READ];
        $this->assertSame(Tinebase_Acl_Provenance_Path::SOURCE_GROUP, $read->paths[0]->source);
        $export = $explained[$containerKey . Tinebase_Model_Grants::GRANT_EXPORT];
        $this->assertSame(Tinebase_Acl_Provenance_Path::SOURCE_ANYONE, $export->paths[0]->source);

        $explained = $this->_byKey($provenance->forSubject(Tinebase_Acl_Provenance_Subject::user($this->_users[2])));
        $edit = $explained[$containerKey . Tinebase_Model_Grants::GRANT_EDIT];
        $this->assertSame(Tinebase_Acl_Provenance_Path::SOURCE_ROLE, $edit->paths[0]->source);

        $explained = $this->_byKey($provenance->forSubject(Tinebase_Acl_Provenance_Subject::user($this->_users[3])));
        $read = $explained[$containerKey . Tinebase_Model_Grants::GRANT_READ];
        $this->assertSame(Tinebase_Acl_Provenance_Path::SOURCE_IMPLIED, $read->paths[0]->source);
        foreach (
            [Tinebase_Acl_Provenance_Provider_Container::CHECK_SEARCH,
                Tinebase_Acl_Provenance_Provider_Container::CHECK_CONTAINER_HAS_GRANT,
                Tinebase_Acl_Provenance_Provider_Container::CHECK_USER_HAS_GRANT] as $check
        ) {
            $this->assertTrue($read->isGranted($check), 'the admin grant includes read in ' . $check);
        }
        $this->assertArrayNotHasKey(
            $containerKey . Calendar_Model_EventPersonalGrants::GRANT_PRIVATE,
            $explained,
            'the admin grant does not include the private grant'
        );

        // the recipients of the container (the rows, without the grants implied by the admin grant)
        $recipients = [];
        foreach (
            $provenance->forObject(
                Tinebase_Acl_Provenance_Provider_Container::OBJECT_TYPE,
                $this->_container->getId()
            ) as $permission
        ) {
            $rows = array_filter(
                $permission->paths,
                fn ($path) => Tinebase_Acl_Provenance_Path::SOURCE_IMPLIED !== $path->source
            );
            if (
                $rows
                && $permission->isGranted(Tinebase_Acl_Provenance_Provider_Container::CHECK_CONTAINER_HAS_GRANT)
            ) {
                $recipients[] = $permission->subject->type . ':' . $permission->permission['name'];
            }
        }
        sort($recipients);
        $this->assertSame([
            'anyone:' . Tinebase_Model_Grants::GRANT_EXPORT,
            'group:' . Tinebase_Model_Grants::GRANT_READ,
            'role:' . Tinebase_Model_Grants::GRANT_EDIT,
            'user:' . Tinebase_Model_Grants::GRANT_ADMIN,
        ], $recipients);

        // what a member gets through the group
        $groupKeys = array_keys($this->_byKey($provenance->forSubject(
            Tinebase_Acl_Provenance_Subject::group($this->_group)
        )));
        $this->assertContains($containerKey . Tinebase_Model_Grants::GRANT_READ, $groupKeys);

        // user 0 has read only through the group, export also without it (anyone)
        $effect = [];
        foreach (
            $provenance->getMembershipEffect(
                Tinebase_Acl_Provenance_Subject::user($this->_users[0]),
                Tinebase_Acl_Provenance_Subject::group($this->_group)
            ) as $item
        ) {
            $effect[$item['permission']->getKey()] = $item['grantedWithout'];
        }
        $this->assertFalse($effect[$containerKey . Tinebase_Model_Grants::GRANT_READ]);
        $this->assertArrayNotHasKey($containerKey . Tinebase_Model_Grants::GRANT_EXPORT, $effect);
    }

    /**
     * the effect of a group in a role, and the memberships a subject can't have
     */
    public function testMembershipEffectOfGroupInRole(): void
    {
        $provenance = Tinebase_Acl_Provenance::getInstance();
        $group = Tinebase_Acl_Provenance_Subject::group($this->_group);
        $role = Tinebase_Acl_Provenance_Subject::role($this->_roles['manage']);
        $adminId = Tinebase_Application::getInstance()->getApplicationByName('Admin')->getId();

        // the group has manage_accounts only through the role "manage"
        $effect = [];
        foreach ($provenance->getMembershipEffect($group, $role) as $item) {
            $effect[$item['permission']->getKey()] = $item['grantedWithout'];
        }
        $this->assertFalse($effect['application:' . $adminId . ':right:' . Admin_Acl_Rights::MANAGE_ACCOUNTS]);

        // users can be in groups and roles, groups in roles - nothing else
        $user = Tinebase_Acl_Provenance_Subject::user($this->_users[0]);
        $anyone = Tinebase_Acl_Provenance_Subject::anyone();
        foreach (
            [
                [$group, $group],
                [$role, $role],
                [$anyone, $role],
                [$user, Tinebase_Acl_Provenance_Subject::user($this->_users[1])],
                [$user, $anyone],
            ] as [$member, $membership]
        ) {
            try {
                $provenance->getMembershipEffect($member, $membership);
                $this->fail('a ' . $member->type . ' should not be a member of a ' . $membership->type);
            } catch (Tinebase_Exception_InvalidArgument) {
                // expected
            }
        }
    }

    /**
     * favorites: the explanation matches hasGrant() of the record grants and the search (addGrantsSql())
     */
    public function testFavoriteGrantsMatchTheChecks(): void
    {
        $this->_assertFavoriteGrantsMatch();
    }

    protected function _assertFavoriteGrantsMatch(): Tinebase_Model_PersistentFilter
    {
        $filter = new Tinebase_Model_PersistentFilter(
            Tinebase_Frontend_Json_PersistentFilterTest::getPersistentFilterData()
        );
        $filter->account_id = null;
        $filter->grants = new Tinebase_Record_RecordSet(
            Tinebase_Model_PersistentFilterGrant::class,
            $this->_getRecordGrants([Tinebase_Model_Grants::GRANT_READ, Tinebase_Model_Grants::GRANT_EDIT,
            Tinebase_Model_Grants::GRANT_DELETE])
        );
        $filter = Tinebase_PersistentFilter::getInstance()->create($filter);

        $this->_assertRecordGrantsMatch(
            Tinebase_Acl_Provenance::OBJECT_TYPE_FAVORITE,
            $filter->getId(),
            'filter_acl',
            Tinebase_Model_PersistentFilterGrant::getAllGrants(),
            fn (Tinebase_Model_FullUser $user, string $grant) =>
            Tinebase_PersistentFilter::getInstance()->hasGrant($filter, $grant, $user)
        );
        return $filter;
    }

    /**
     * file system nodes: the grants of the folder count for the folder below (acl_node), the explanation matches
     * Tinebase_FileSystem::hasGrant() and the search
     */
    public function testNodeGrantsMatchTheChecks(): void
    {
        $fs = Tinebase_FileSystem::getInstance();
        $path = $fs->getApplicationBasePath('Filemanager', Tinebase_FileSystem::FOLDER_TYPE_SHARED)
            . '/phpunit provenance ' . Tinebase_Record_Abstract::generateUID(5);
        $grants = $this->_getRecordGrants(
            [Tinebase_Model_Grants::GRANT_READ, Tinebase_Model_Grants::GRANT_EDIT],
            Tinebase_Model_Grants::GRANT_ADMIN,
            false
        );
        $aclNode = $fs->createAclNode($path, new Tinebase_Record_RecordSet(Tinebase_Model_Grants::class, $grants));
        $subNode = $fs->mkdir($path . '/sub');
        $this->assertSame($aclNode->getId(), $subNode->acl_node);

        $this->_assertRecordGrantsMatch(
            Tinebase_Acl_Provenance_Provider_Node::OBJECT_TYPE,
            $aclNode->getId(),
            'tree_node_acl',
            Tinebase_Model_Grants::getAllGrants(),
            fn (Tinebase_Model_FullUser $user, string $grant) => $fs->hasGrant($user, $subNode, $grant)
        );

        // the folder below inherits the grants
        $permissions = Tinebase_Acl_Provenance::getInstance()->forObject(
            Tinebase_Acl_Provenance_Provider_Node::OBJECT_TYPE,
            $subNode->getId()
        );
        $this->assertNotEmpty($permissions);
        foreach ($permissions as $permission) {
            $this->assertSame($subNode->getId(), $permission->object['id']);
            foreach ($permission->paths as $path) {
                // implied: the other grants under the inherited admin grant of user 3
                $this->assertContains($path->source, [Tinebase_Acl_Provenance_Path::SOURCE_INHERITED,
                    Tinebase_Acl_Provenance_Path::SOURCE_IMPLIED]);
                $this->assertSame($aclNode->getId(), $path->inheritedFrom['id']);
            }
        }
    }

    /**
     * with grants for anyone disabled, all checks ignore the rows of anyone: the searches (addGrantsSql()), hasGrant()
     * of the record grants and the tag rights - the explanation has to match all of them
     */
    public function testChecksWithAnyoneDisabled(): void
    {
        $config = Tinebase_Config::getInstance();
        $old = $config->get(Tinebase_Config::ANYONE_ACCOUNT_DISABLED);
        $config->set(Tinebase_Config::ANYONE_ACCOUNT_DISABLED, true);
        $this->_addCleanup(fn () => $config->set(Tinebase_Config::ANYONE_ACCOUNT_DISABLED, $old));

        $this->_assertContainerGrantsMatch();
        $filter = $this->_assertFavoriteGrantsMatch();
        $tag = $this->_assertTagRightsMatch(true);

        // the recipient anyone is shown, but counts for no check
        foreach (
            [
                [Tinebase_Acl_Provenance_Provider_Container::OBJECT_TYPE, $this->_container->getId(),
                    [Tinebase_Acl_Provenance_Provider_Container::CHECK_SEARCH]],
                [Tinebase_Acl_Provenance::OBJECT_TYPE_FAVORITE, $filter->getId(),
                    [Tinebase_Acl_Provenance_Provider_RecordGrants::CHECK_SEARCH,
                        Tinebase_Acl_Provenance_Provider_RecordGrants::CHECK_HAS_GRANT]],
                [Tinebase_Acl_Provenance_Provider_Tags::OBJECT_TYPE, $tag->getId(),
                    [Tinebase_Acl_Provenance_Provider_Tags::CHECK_ACL_SQL]],
            ] as [$objectType, $objectId, $checks]
        ) {
            $anyone = array_filter(
                Tinebase_Acl_Provenance::getInstance()->forObject($objectType, $objectId),
                fn (Tinebase_Acl_Provenance_EffectivePermission $permission) =>
                    Tinebase_Acl_Provenance_Subject::TYPE_ANYONE === $permission->subject->type
            );
            $this->assertNotEmpty($anyone, $objectType);
            foreach ($anyone as $permission) {
                foreach ($checks as $check) {
                    $this->assertFalse($permission->isGranted($check), "$objectType $check");
                }
                $this->assertSame('anyone_disabled', $permission->conditions[0]['type'], $objectType);
            }
        }
    }

    /**
     * shared tags: the explanation matches Tinebase_Model_TagRight::applyAclSql(), also the Admin right
     * MANAGE_SHARED_TAGS (user 1 is admin of Admin)
     */
    public function testTagRightsMatchTheCheck(): void
    {
        $tag = $this->_assertTagRightsMatch();

        $explained = $this->_byKey(Tinebase_Acl_Provenance::getInstance()->forSubject(
            Tinebase_Acl_Provenance_Subject::user($this->_users[1])
        ));
        $use = $explained['tag:' . $tag->getId() . ':grant:' . Tinebase_Model_TagRight::USE_RIGHT];
        $this->assertSame('Admin.' . Admin_Acl_Rights::MANAGE_SHARED_TAGS, $use->paths[0]->impliedBy['name']);
    }

    /**
     * a shared tag with rights for a group, a role, a user and anyone (view, with $anyoneCanUse also use): the
     * explanation matches applyAclSql() - users 2 and 3 can use it only via anyone
     */
    protected function _assertTagRightsMatch(bool $anyoneCanUse = false): Tinebase_Model_Tag
    {
        $tags = Tinebase_Tags::getInstance();
        $tag = $tags->createTag(new Tinebase_Model_Tag([
            'type'  => Tinebase_Model_Tag::TYPE_SHARED,
            'name'  => 'phpunit provenance ' . Tinebase_Record_Abstract::generateUID(5),
            'color' => '#009B31',
        ]), true);
        $tags->setRights(new Tinebase_Record_RecordSet(Tinebase_Model_TagRight::class, [
            ['tag_id' => $tag->getId(), 'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP,
                'account_id' => $this->_group->getId(), 'view_right' => true, 'use_right' => true],
            ['tag_id' => $tag->getId(), 'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_ROLE,
                'account_id' => $this->_roles['edit']->getId(), 'view_right' => true, 'use_right' => false],
            ['tag_id' => $tag->getId(), 'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
                'account_id' => $this->_users[3]->getId(), 'view_right' => true, 'use_right' => false],
            ['tag_id' => $tag->getId(), 'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_ANYONE,
                'account_id' => '0', 'view_right' => true, 'use_right' => $anyoneCanUse],
        ]));

        $mismatches = [];
        foreach ($this->_users as $i => $user) {
            $explained = $this->_byKey(Tinebase_Acl_Provenance::getInstance()->forSubject(
                Tinebase_Acl_Provenance_Subject::user($user)
            ));
            Tinebase_Core::setUser($user);
            try {
                foreach ([Tinebase_Model_TagRight::VIEW_RIGHT, Tinebase_Model_TagRight::USE_RIGHT] as $right) {
                    $select = Tinebase_Core::getDb()->select()
                        ->from(['tags' => SQL_TABLE_PREFIX . 'tags'], ['id'])
                        ->where('tags.id = ?', $tag->getId());
                    Tinebase_Model_TagRight::applyAclSql($select, $right, 'tags.id');
                    $expected = !empty(Tinebase_Core::getDb()->query($select)->fetchAll());
                    $actual = ($explained['tag:' . $tag->getId() . ':grant:' . $right] ?? null)
                        ?->isGranted(Tinebase_Acl_Provenance_Provider_Tags::CHECK_ACL_SQL) ?? false;
                    if ($expected !== $actual) {
                        $mismatches[] = "user $i $right: check " . var_export($expected, true) . ', explained '
                            . var_export($actual, true);
                    }
                }
            } finally {
                Tinebase_Core::setUser($this->_originalTestUser);
            }
        }
        $this->assertSame([], $mismatches);
        return $tag;
    }

    /**
     * custom fields: the explanation matches Tinebase_CustomField_Config::getByAcl()
     */
    public function testCustomFieldGrantsMatchTheCheck(): void
    {
        $cfCtrl = Tinebase_CustomField::getInstance();
        $cf = $cfCtrl->addCustomField(new Tinebase_Model_CustomField_Config([
            'application_id' => Tinebase_Application::getInstance()->getApplicationByName('Addressbook')->getId(),
            'name'           => 'phpunitprovenance' . Tinebase_Record_Abstract::generateUID(5),
            'model'          => Addressbook_Model_Contact::class,
            'definition'     => ['label' => 'provenance', 'type' => 'string',
                'uiconfig' => ['xtype' => 'textfield', 'length' => 10]],
        ]));
        $cfCtrl->setGrants(
            $cf,
            [Tinebase_Model_CustomField_Grant::GRANT_READ],
            Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP,
            $this->_group->getId()
        );
        $cfCtrl->setGrants(
            $cf,
            [Tinebase_Model_CustomField_Grant::GRANT_READ],
            Tinebase_Acl_Rights::ACCOUNT_TYPE_ROLE,
            $this->_roles['edit']->getId(),
            false
        );
        $cfCtrl->setGrants(
            $cf,
            [Tinebase_Model_CustomField_Grant::GRANT_READ,
            Tinebase_Model_CustomField_Grant::GRANT_WRITE],
            Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            $this->_users[3]->getId(),
            false
        );

        $backend = new Tinebase_CustomField_Config();
        $mismatches = [];
        foreach ($this->_users as $i => $user) {
            $explained = $this->_byKey(Tinebase_Acl_Provenance::getInstance()->forSubject(
                Tinebase_Acl_Provenance_Subject::user($user)
            ));
            foreach (Tinebase_Model_CustomField_Grant::getAllGrants() as $grant) {
                $expected = in_array($cf->getId(), $backend->getByAcl($grant, $user->getId()));
                $actual = ($explained['customfield:' . $cf->getId() . ':grant:' . $grant] ?? null)
                    ?->isGranted(Tinebase_Acl_Provenance_Provider_CustomFields::CHECK_GET_BY_ACL) ?? false;
                if ($expected !== $actual) {
                    $mismatches[] = "user $i $grant: check " . var_export($expected, true) . ', explained '
                        . var_export($actual, true);
                }
            }
        }
        $this->assertSame([], $mismatches);
    }

    /**
     * grants for the group, role "edit", user 3 and anyone (read)
     *
     * @param string[] $grants of role "edit" and user 3 (the group gets the first one)
     */
    protected function _getRecordGrants(array $grants, ?string $user3Grant = null, bool $anyone = true): array
    {
        $grantsOf = fn (array $names) => array_fill_keys($names, true);
        $result = [
            ['account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP, 'account_id' => $this->_group->getId()]
                + $grantsOf([$grants[0]]),
            ['account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_ROLE, 'account_id' => $this->_roles['edit']->getId()]
                + $grantsOf($grants),
            ['account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER, 'account_id' => $this->_users[3]->getId()]
                + $grantsOf($user3Grant ? [$user3Grant] : $grants),
        ];
        if ($anyone) {
            $result[] = ['account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_ANYONE, 'account_id' => '0']
                + $grantsOf([Tinebase_Model_Grants::GRANT_READ]);
        }
        return $result;
    }

    /**
     * the explanation of the record grants matches hasGrant() (given) and the search (addGrantsSql() on the table)
     *
     * @param callable(Tinebase_Model_FullUser $user, string $grant): bool $hasGrant
     */
    protected function _assertRecordGrantsMatch(
        string $objectType,
        string $recordId,
        string $aclTable,
        array $grants,
        callable $hasGrant
    ): void {
        $db = Tinebase_Core::getDb();
        $mismatches = [];
        foreach ($this->_users as $i => $user) {
            $explained = $this->_byKey(Tinebase_Acl_Provenance::getInstance()->forSubject(
                Tinebase_Acl_Provenance_Subject::user($user)
            ));
            foreach ($grants as $grant) {
                $select = $db->select()
                    ->from(['acl' => SQL_TABLE_PREFIX . $aclTable], ['record_id'])
                    ->where('acl.record_id = ?', $recordId);
                Tinebase_Container::addGrantsSql($select, $user->getId(), $grant, 'acl');
                $permission = $explained[$objectType . ':' . $recordId . ':grant:' . $grant] ?? null;
                foreach (
                    [
                    Tinebase_Acl_Provenance_Provider_RecordGrants::CHECK_HAS_GRANT => $hasGrant($user, $grant),
                    Tinebase_Acl_Provenance_Provider_RecordGrants::CHECK_SEARCH =>
                        !empty($db->query($select)->fetchAll()),
                    ] as $check => $expected
                ) {
                    $actual = $permission?->isGranted($check) ?? false;
                    if ($expected !== $actual) {
                        $mismatches[] = "user $i $grant $check: check " . var_export($expected, true)
                            . ', explained ' . var_export($actual, true);
                    }
                }
            }
        }
        $this->assertSame([], $mismatches);
    }

    /**
     * one path, one result: a path counts for all checks of its provider (or, e.g. via anyone if grants for anyone
     * are disabled, for none) - except the known differences of _isKnownCheckDifference()
     */
    public function testPathsCountForAllChecks(): void
    {
        $provenance = Tinebase_Acl_Provenance::getInstance();
        $permissions = $provenance->forObject(
            Tinebase_Acl_Provenance_Provider_Container::OBJECT_TYPE,
            $this->_container->getId()
        );
        foreach ($this->_users as $user) {
            $permissions = array_merge(
                $permissions,
                $provenance->forSubject(Tinebase_Acl_Provenance_Subject::user($user))
            );
        }

        $differences = [];
        foreach ($permissions as $permission) {
            foreach ($permission->paths as $path) {
                if (null !== $path->appliedBy && [] !== $path->appliedBy && !$this->_isKnownCheckDifference($path)) {
                    $differences[] = $permission->getKey() . ' (' . $path->source . '): only '
                        . implode(', ', $path->appliedBy);
                }
            }
        }
        $this->assertSame([], $differences, 'a path has to count for all checks of its provider: change the checks'
            . ' so that they agree, or add the difference with its reason to _isKnownCheckDifference()');
    }

    /**
     * the known differences between the checks of a provider (a path that counts only for some of them), each with
     * its reason
     */
    protected function _isKnownCheckDifference(Tinebase_Acl_Provenance_Path $path): bool
    {
        // the roles added at runtime count only in the search: Tinebase_Model_Grants::appliesToUser() doesn't know
        // them - it isn't decided yet whether they count in every check
        if (
            Tinebase_Acl_Provenance_Path::SOURCE_RUNTIME === $path->source
            && [Tinebase_Acl_Provenance_Provider_RecordGrants::CHECK_SEARCH] === $path->appliedBy
        ) {
            return true;
        }
        // MANAGE_X implies VIEW_X only in checkRight() - as long as Tinebase_Acl_Roles::hasRight() doesn't apply it
        return Tinebase_Acl_Provenance_Path::SOURCE_IMPLIED === $path->source
            && str_starts_with((string)($path->impliedBy['name'] ?? ''), 'manage_')
            && [Tinebase_Acl_Provenance_Provider_Rights::CHECK_CHECK_RIGHT] === $path->appliedBy;
    }

    /**
     * every check the provenance explains (Tinebase_Acl_Provenance_ProviderInterface::getChecks()) with the methods
     * that decide it and a fingerprint of their code (_getFingerprint())
     *
     * A changed fingerprint means a changed check: explain every new gate / condition of it in the provenance - as a
     * path of the permission or as a condition (Tinebase_Acl_Provenance_EffectivePermission::addCondition()) that is
     * the same for all checks of the provider -, cover it in the tests above, then put the new fingerprint here.
     */
    protected const CHECKS = [
        'Tinebase_Acl_Roles::hasRight' => [
            'Tinebase_Acl_Roles::hasRight' => 'afeb69c34833',
        ],
        'Tinebase_Controller_Abstract::checkRight' => [
            'Tinebase_Controller_Abstract::checkRight' => '504acc460953',
        ],
        'Tinebase_Container::addGrantsSql' => [
            'Tinebase_Container::addGrantsSql' => 'f816cbd05302',
        ],
        'Tinebase_Container::hasGrant' => [
            'Tinebase_Container::hasGrant' => '223aaccd4a49',
            'Tinebase_Container::_getAccountGrantsOfContainer' => 'bf1d130a0806',
        ],
        'Tinebase_Model_User::hasGrant' => [
            'Tinebase_Model_User::hasGrant' => '78f832a6ebd9',
        ],
        'Tinebase_Controller_Record_Grants::hasGrant' => [
            'Tinebase_Controller_Record_Grants::hasGrant' => '140093c00515',
            'Tinebase_Model_Grants::userHasGrant' => '60e5aaf4297e',
            'Tinebase_Model_Grants::appliesToUser' => '64402b49a7fe',
            // the nodes (Tinebase_Acl_Provenance_Provider_Node): the grants of the acl node and the area lock (PIN)
            'Tinebase_FileSystem::hasGrant' => 'e96fbe9216b2',
            'Tinebase_FileSystem::_checkAreaLock' => '45ada5a43d02',
        ],
        'Tinebase_Model_TagRight::applyAclSql' => [
            'Tinebase_Model_TagRight::applyAclSql' => 'f950f5fd5ddc',
        ],
        'Tinebase_CustomField_Config::getByAcl' => [
            'Tinebase_CustomField_Config::getByAcl' => 'e70429efeb73',
        ],
    ];

    /**
     * a new gate of a check without an explanation fails: every check of the providers is in self::CHECKS, and the
     * code that decides it is unchanged
     */
    public function testChecksAreExplained(): void
    {
        $problems = [];
        foreach (Tinebase_Acl_Provenance::getInstance()->getProviders() as $provider) {
            foreach ($provider->getChecks() as $check) {
                if (!isset(self::CHECKS[$check])) {
                    $problems[$check] = $check . ' (' . $provider::class . '): new check, add it with the methods that'
                        . ' decide it to self::CHECKS';
                }
            }
        }
        foreach (self::CHECKS as $check => $methods) {
            foreach ($methods as $method => $fingerprint) {
                $actual = $this->_getFingerprint($method);
                if ($actual !== $fingerprint) {
                    $problems[$method] = $check . ': ' . $method . ' changed, fingerprint now ' . $actual;
                }
            }
        }
        $this->assertSame([], array_values($problems), 'explain every new gate / condition of the changed checks in'
            . ' the provenance, then update self::CHECKS (see its description)');
    }

    /**
     * the first 12 characters of the sha1 of the code of the method, without comments and whitespace
     */
    protected function _getFingerprint(string $method): string
    {
        [$class, $name] = explode('::', $method);
        $reflection = new ReflectionMethod($class, $name);
        $lines = array_slice(
            file((string)$reflection->getFileName()),
            $reflection->getStartLine() - 1,
            $reflection->getEndLine() - $reflection->getStartLine() + 1
        );
        $code = [];
        foreach (token_get_all('<?php ' . implode('', $lines)) as $token) {
            if (is_array($token) && in_array($token[0], [T_OPEN_TAG, T_COMMENT, T_DOC_COMMENT, T_WHITESPACE], true)) {
                continue;
            }
            $code[] = is_array($token) ? $token[1] : $token;
        }
        return substr(sha1(implode(' ', $code)), 0, 12);
    }

    /**
     * the rules: declared by Tinebase and the applications, generated from the model configurations (delegated acl,
     * field grants) - each one complete and consistent with the applications, models and rights
     */
    public function testRules(): void
    {
        $provenance = Tinebase_Acl_Provenance::getInstance();
        $appCtrl = Tinebase_Application::getInstance();
        $rules = [];
        $problems = [];
        foreach ($provenance->getRules() as $rule) {
            $rules[$rule->id] = $rule;
            $array = $rule->toArray();
            if (empty($array['label']) || empty($array['description'])) {
                $problems[] = $rule->id . ': no label / description';
            }
            if (!$appCtrl->isInstalled($rule->app)) {
                $problems[] = $rule->id . ': application not installed: ' . $rule->app;
            }
            if (null !== $rule->appliesTo && !class_exists($rule->appliesTo)) {
                $problems[] = $rule->id . ': unknown model ' . $rule->appliesTo;
            }
            if (null !== $rule->requiredRight) {
                [$app, $right] = $rule->requiredRight;
                if (!in_array($right, $appCtrl->getAllRights($appCtrl->getApplicationByName($app)->getId()), true)) {
                    $problems[] = $rule->id . ': unknown right ' . $app . '.' . $right;
                }
            }
        }
        $this->assertSame([], $problems);

        $this->assertArrayHasKey('Tinebase.ownFavorites', $rules);
        $this->assertContains(
            Addressbook_Model_ContactGrants::GRANT_PRIVATE_DATA,
            $rules['fieldgrants:' . Addressbook_Model_Contact::class]->permissions
        );
        if ($appCtrl->isInstalled('HumanResources', true)) {
            $this->assertSame(
                'division_id -> ' . HumanResources_Model_Division::class,
                $rules['delegated:' . HumanResources_Model_Employee::class]->condition
            );
        }
        if ($appCtrl->isInstalled('Calendar', true)) {
            $this->assertContains('Calendar.organizer', array_map(
                fn (Tinebase_Acl_Provenance_Rule $rule) => $rule->id,
                $provenance->getRulesForModel(Calendar_Model_Event::class)
            ));
        }

        // the rules for a user: of Tinebase and the applications the user may run, with a required right only if
        // the user has it
        $getRules = function (int $i) use ($provenance): array {
            $result = [];
            foreach ($provenance->getRulesForSubject(Tinebase_Acl_Provenance_Subject::user($this->_users[$i])) as $item) {
                $result[$item['rule']->id] = $item['applies'];
            }
            return $result;
        };
        $user0 = $getRules(0);
        $this->assertTrue($user0['Tinebase.ownFavorites']);
        $this->assertFalse($user0['Admin.manageContainers'] ?? false, 'user 0 has no Admin right manage containers');
        $user1 = $getRules(1);
        $this->assertTrue($user1['Admin.manageContainers'], 'user 1 is admin of Admin');
    }

    /**
     * @param Tinebase_Acl_Provenance_EffectivePermission[] $permissions
     * @return array<string, Tinebase_Acl_Provenance_EffectivePermission>
     */
    protected function _byKey(array $permissions): array
    {
        $result = [];
        foreach ($permissions as $permission) {
            $result[$permission->getKey()] = $permission;
        }
        return $result;
    }
}
