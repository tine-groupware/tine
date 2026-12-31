<?php
/**
 * Tine 2.0 - http://www.tine20.org
 * 
 * @package     Tinebase
 * @subpackage  Container
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2008-2024 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Lars Kneschke <l.kneschke@metaways.de>
 */

/**
 * Test class for Tinebase_Group
 */
class Tinebase_ContainerTest extends TestCase
{
    use GetProtectedMethodTrait;

    /**
     * unit under test (UIT)
     * @var Tinebase_Container
     */
    protected $_instance;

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
        parent::setUp();
        
        $this->_instance = Tinebase_Container::getInstance();

        $this->objects['personalContainer'] = $this->_instance->addContainer(new Tinebase_Model_Container(array(
            'name'              => 'personalTine20phpunit',
            'type'              => Tinebase_Model_Container::TYPE_PERSONAL,
            'owner_id'          => Tinebase_Core::getUser(),
            'backend'           => 'Sql',
            'application_id'    => Tinebase_Application::getInstance()->getApplicationByName('Addressbook')->getId(),
            'model'             => 'Addressbook_Model_Contact'
        )));

        sleep(1);
        
        $this->objects['initialContainer'] = $this->_instance->addContainer(new Tinebase_Model_Container(array(
            'name'              => 'tine20phpunit',
            'type'              => Tinebase_Model_Container::TYPE_PERSONAL,
            'owner_id'          => Tinebase_Core::getUser(),
            'backend'           => 'Sql',
            'application_id'    => Tinebase_Application::getInstance()->getApplicationByName('Addressbook')->getId(),
            'model'             => 'Addressbook_Model_Contact'
        )));

        $this->objects['grants'] = new Tinebase_Record_RecordSet($this->objects['initialContainer']->getGrantClass(), array(
            array(
                'account_id'     => Tinebase_Core::getUser()->getId(),
                'account_type'   => 'user',
                Tinebase_Model_Grants::GRANT_READ      => true,
                Tinebase_Model_Grants::GRANT_ADD       => true,
                Tinebase_Model_Grants::GRANT_EDIT      => true,
                Tinebase_Model_Grants::GRANT_DELETE    => true,
                Tinebase_Model_Grants::GRANT_ADMIN     => true
            )
        ));
    }

    /**
     * Tears down the fixture
     * This method is called after a test is executed.
     *
     * @access protected
     */
    protected function tearDown(): void
{
        parent::tearDown();
        
        Tinebase_Config::getInstance()->set(Tinebase_Config::ANYONE_ACCOUNT_DISABLED, false);
    }
    
    /**
     * try to get container by id
     *
     */
    public function testGetContainerById()
    {
        $container = $this->_instance->getContainerById($this->objects['initialContainer']);
        
        $this->assertEquals('Tinebase_Model_Container', get_class($container), 'wrong type');
        $this->assertEquals($this->objects['initialContainer']->name, $container->name);
        $this->_validateOwnerId($container);
        $this->_validatePath($container);
        
        $cachedContainer = Tinebase_Cache_PerRequest::getInstance()->load('Tinebase_Container', 'getContainerById', $container->getId() . 'd0');
        $this->assertEquals('Tinebase_Model_Container', get_class($cachedContainer), 'wrong type');
        $this->assertEquals($cachedContainer->name, $container->name);
        
        $persistentCacheId = Tinebase_Cache_PerRequest::getInstance()->getPersistentCacheId(
            'Tinebase_Container',
            'getContainerById',
            sha1($container->getId() . 'd0'),
            Tinebase_Cache_PerRequest::VISIBILITY_SHARED
        );
        $cachedContainer = Tinebase_Core::getCache()->load($persistentCacheId);
        if (is_object($cachedContainer)) {
            $this->assertEquals('Tinebase_Model_Container', get_class($cachedContainer), 'wrong type');
            $this->assertEquals($cachedContainer->name, $container->name);
        } else {
            Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                . " No persistent cache found");
        }
    }
    
    /**
     * validate owner id
     * 
     * @param Tinebase_Model_Container $_container
     */
    protected function _validateOwnerId(Tinebase_Model_Container $_container)
    {
        if ($_container->type == Tinebase_Model_Container::TYPE_SHARED)  {
            $this->assertTrue(empty($_container->owner_id), 'shared container should not have an owner: '
                . print_r($_container->toArray(), true));
        } else {
            $this->assertTrue(! empty($_container->owner_id), 'personal container must have an owner');
        }
    }
    
    /**
     * validate path
     * 
     * @param Tinebase_Model_Container $_container
     */
    protected function _validatePath(Tinebase_Model_Container $_container)
    {
        if ($_container->type == Tinebase_Model_Container::TYPE_SHARED)  {
            $this->assertEquals("/{$_container->type}/{$_container->getId()}", $_container->path);
        } else {
            $this->assertEquals("/{$_container->type}/{$_container->owner_id}/{$_container->getId()}", $_container->path);
        }
    }
    
    /**
     * try to get container by name
     *
     */
    public function testGetContainerByName()
    {
        $container = $this->_instance->getContainerByName(
            Addressbook_Model_Contact::class,
            $this->objects['initialContainer']->name,
            $this->objects['initialContainer']->type,
            Tinebase_Core::getUser()->getId()
        );
        
        $this->assertEquals('Tinebase_Model_Container', get_class($container), 'wrong type');
        $this->assertEquals($this->objects['initialContainer']->name, $container->name);
        $this->_validateOwnerId($container);
        $this->_validatePath($container);
    }
    
    /**
     * try to set new container name
     */
    public function testSetContainerName()
    {
        $oldContainer = $this->_instance->get($this->objects['initialContainer']->getId());
        $container = $this->_instance->setContainerName($oldContainer->getId(), 'renamed container');
        
        $this->assertEquals('Tinebase_Model_Container', get_class($container), 'wrong type');
        $this->assertEquals('renamed container', $container->name);
        $this->assertEquals($oldContainer->seq + 1, $container->seq);
        $this->_validateOwnerId($container);
        $this->_validatePath($container);
    }

    /**
    * try to set readonly content seq
    */
    public function testSetContentSeq()
    {
        $container = $this->objects['initialContainer'];
        $initialContentSeq = $container->content_seq;
        $container->content_seq = 500;
        $updatedContainer = $this->_instance->update($container);
        
        $this->assertEquals($initialContentSeq, $updatedContainer->content_seq);
    }

    /**
    * try to set content seq that was NULL / test with deleted container
    */
    public function testSetNullContentSeq()
    {
        $container = $this->objects['initialContainer'];
        $db = Tinebase_Core::getDb();
        $db->update(SQL_TABLE_PREFIX . 'container', array(
            'content_seq' => NULL,
        ), $db->quoteInto($db->quoteIdentifier('id') . ' = ?', $container->getId()));
        $seq = $this->_instance->getContentSequence($container->getId());
        $this->assertEquals(NULL, $seq);
        
        $this->_instance->increaseContentSequence($container->getId());
        $seq = $this->_instance->getContentSequence($container->getId());
        $this->assertEquals(1, $seq);
        
        $this->_instance->deleteContainer($container);
        $seq = $this->_instance->getContentSequence($container->getId());
        $this->assertEquals(1, $seq);
    }
    
    /**
     * try to get a deleted container. should throw an exception
     *
     */
    public function testDeleteContainer()
    {
        $this->_instance->deleteContainer($this->objects['initialContainer']);
        
        $this->expectException('Tinebase_Exception_NotFound');
        $this->_instance->getContainerById($this->objects['initialContainer']);
    }
    
    /**
     * try to delete an existing container with a contact, contact should be gone
     */
    public function testDeleteContainerWithContact()
    {
        // add contact to container
        $contact = new Addressbook_Model_Contact(array(
            'n_family'              => 'Tester',
            'container_id'          => $this->objects['initialContainer']->getId()
        ));
        $contact = Addressbook_Controller_Contact::getInstance()->create($contact);
        
        // delete container
        $this->_instance->deleteContainer($this->objects['initialContainer']);

        $catched = false;
        try {
            $this->_instance->getContainerById($this->objects['initialContainer']);
        } catch (Tinebase_Exception_NotFound $tenf) {
            $catched = true;
        }
        static::assertTrue($catched, 'excpected Tinebase_Exception_NotFound was not thrown');

        $this->expectException('Tinebase_Exception_NotFound');
        Addressbook_Controller_Contact::getInstance()->get($contact->getId());
    }
    
    /**
     * try to get all grants of a container
     *
     */
    public function testGetGrantsOfContainer()
    {
        $this->assertTrue($this->_instance->hasGrant(Tinebase_Core::getUser(), $this->objects['initialContainer'], Tinebase_Model_Grants::GRANT_READ));

        $grants = $this->_instance->getGrantsOfContainer($this->objects['initialContainer']);
        
        $this->assertEquals('Tinebase_Record_RecordSet', get_class($grants), 'wrong type');

        $grants = $grants->toArray();
        $this->assertTrue($grants[0]["readGrant"]);
        $this->assertTrue($grants[0]["addGrant"]);
        $this->assertTrue($grants[0]["editGrant"]);
        $this->assertTrue($grants[0]["deleteGrant"]);
        $this->assertTrue($grants[0]["adminGrant"]);
                
        $this->_instance->deleteContainer($this->objects['initialContainer']);
        
        $this->expectException('Tinebase_Exception_NotFound');
        
        $this->_instance->getContainerById($this->objects['initialContainer']);
    }
    
    /**
     * try to get grants of a account on a container
     *
     */
    public function testGetGrantsOfAccount()
    {
        $this->assertTrue($this->_instance->hasGrant(Tinebase_Core::getUser(), $this->objects['initialContainer'], Tinebase_Model_Grants::GRANT_READ));

        $grants = $this->_instance->getGrantsOfAccount(Tinebase_Core::getUser(), $this->objects['initialContainer']);
        
        $this->assertEquals($this->objects['initialContainer']->getGrantClass(), get_class($grants), 'wrong type');
        $this->assertTrue($grants->{Tinebase_Model_Grants::GRANT_READ});
        $this->assertTrue($grants->{Tinebase_Model_Grants::GRANT_ADD});
        $this->assertTrue($grants->{Tinebase_Model_Grants::GRANT_EDIT});
        $this->assertTrue($grants->{Tinebase_Model_Grants::GRANT_DELETE});
        $this->assertTrue($grants->{Tinebase_Model_Grants::GRANT_ADMIN});
    }

    /**
     * one rule in all checks: the admin grant includes all other grants - except the private grant of the calendar
     * (Tinebase_Model_Grants::isImpliedByAdmin())
     */
    public function testAdminGrantIncludesAllButPrivate()
    {
        $user = $this->_createTestUser();
        $calendar = $this->_instance->addContainer(new Tinebase_Model_Container([
            'name' => 'phpunit admin grant ' . Tinebase_Record_Abstract::generateUID(5),
            'type' => Tinebase_Model_Container::TYPE_SHARED,
            'backend' => 'Sql',
            'application_id' => Tinebase_Application::getInstance()->getApplicationByName('Calendar')->getId(),
            'model' => Calendar_Model_Event::class,
        ]), new Tinebase_Record_RecordSet(Calendar_Model_EventPersonalGrants::class, [
            ['account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER, 'account_id' => $user->getId(),
                Tinebase_Model_Grants::GRANT_ADMIN => true],
        ]), true);
        $private = Calendar_Model_EventPersonalGrants::GRANT_PRIVATE;

        $implied = [Tinebase_Model_Grants::GRANT_READ, Tinebase_Model_Grants::GRANT_SYNC,
            Calendar_Model_EventPersonalGrants::GRANT_FREEBUSY];
        foreach ($implied as $grant) {
            $this->assertTrue($this->_instance->hasGrant($user, $calendar, $grant), $grant);
            $this->assertTrue($user->hasGrant($calendar, $grant), $grant);
        }
        $privateOrEdit = [$private, Tinebase_Model_Grants::GRANT_EDIT];
        $this->assertTrue($this->_instance->hasAnyGrant($user, $calendar, $privateOrEdit));
        $this->assertTrue($user->hasAnyGrant($calendar, $privateOrEdit));
        $this->assertFalse($this->_instance->hasGrant($user, $calendar, $private));
        $this->assertFalse($user->hasGrant($calendar, $private));

        // the grants of the account (also for the client)
        $grants = $this->_instance->getGrantsOfAccount($user, $calendar);
        $this->assertTrue($grants->{Tinebase_Model_Grants::GRANT_EDIT});
        $this->assertTrue($grants->{Calendar_Model_EventPersonalGrants::GRANT_FREEBUSY});
        $this->assertFalse((bool)$grants->{$private});

        // the search - the admin grant counts where it satisfies the grant expression ("&" = and, "|" = or, brackets)
        $read = Tinebase_Model_Grants::GRANT_READ;
        $edit = Tinebase_Model_Grants::GRANT_EDIT;
        $searches = [
            'read' => [$read, true],
            'private' => [$private, false],
            'read and private' => [[$read, '&' . $private], false],
            'read or private' => [[$read, '|' . $private], true],
            'private or read' => [[$private, '|' . $read], true],
            '(read or private) and edit' => [['(' . $read, '|' . $private . ')', '&' . $edit], true],
            '(read or edit) and private' => [['(' . $read, '|' . $edit . ')', '&' . $private], false],
        ];
        foreach ($searches as $name => [$grant, $expected]) {
            $select = Tinebase_Core::getDb()->select()
                ->from(['container' => SQL_TABLE_PREFIX . 'container'], ['id'])
                ->join(
                    ['container_acl' => SQL_TABLE_PREFIX . 'container_acl'],
                    'container_acl.container_id = container.id',
                    []
                )
                ->where('container.id = ?', $calendar->getId());
            Tinebase_Container::addGrantsSql($select, $user->getId(), $grant);
            $found = !empty(Tinebase_Core::getDb()->query($select)->fetchAll());
            $this->assertSame($expected, $found, 'search ' . $name);
        }

        // the grants of a record with own grants (favorites, mail accounts, file nodes)
        $recordGrant = new Tinebase_Model_Grants([
            'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            'account_id' => $user->getId(),
            Tinebase_Model_Grants::GRANT_ADMIN => true,
        ]);
        $this->assertTrue($recordGrant->userHasGrant(Tinebase_Model_Grants::GRANT_DOWNLOAD, $user));
        $this->assertFalse($recordGrant->userHasGrant($private, $user));
    }

    /**
     * a shared calendar with the given grants of the account
     */
    protected function _createCalendarWithGrants(string $accountId, array $grants): Tinebase_Model_Container
    {
        return $this->_instance->addContainer(new Tinebase_Model_Container([
            'name' => 'phpunit grants ' . Tinebase_Record_Abstract::generateUID(5),
            'type' => Tinebase_Model_Container::TYPE_SHARED,
            'backend' => 'Sql',
            'application_id' => Tinebase_Application::getInstance()->getApplicationByName('Calendar')->getId(),
            'model' => Calendar_Model_Event::class,
        ]), new Tinebase_Record_RecordSet(Calendar_Model_EventPersonalGrants::class, [
            array_merge(
                ['account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER, 'account_id' => $accountId],
                array_fill_keys($grants, true)
            ),
        ]), true);
    }

    /**
     * hasAnyGrant(): one of the grants, hasAllGrants(): each of them - the admin grant includes all others except the
     * private grant
     */
    public function testHasAnyAndAllGrants()
    {
        $user = $this->_createTestUser();
        $read = Tinebase_Model_Grants::GRANT_READ;
        $add = Tinebase_Model_Grants::GRANT_ADD;
        $edit = Tinebase_Model_Grants::GRANT_EDIT;
        $delete = Tinebase_Model_Grants::GRANT_DELETE;
        $private = Calendar_Model_EventPersonalGrants::GRANT_PRIVATE;
        $readEdit = $this->_createCalendarWithGrants($user->getId(), [$read, $edit]);
        $admin = $this->_createCalendarWithGrants($user->getId(), [Tinebase_Model_Grants::GRANT_ADMIN]);

        $cases = [
            ['read + edit', $readEdit, 'hasAnyGrant', [$add, $edit], true],
            ['read + edit', $readEdit, 'hasAnyGrant', [$add, $delete], false],
            ['read + edit', $readEdit, 'hasAllGrants', [$read, $edit], true],
            ['read + edit', $readEdit, 'hasAllGrants', [$read, $add], false],
            ['admin', $admin, 'hasAllGrants', [$read, $edit, Tinebase_Model_Grants::GRANT_SYNC], true],
            ['admin', $admin, 'hasAllGrants', [$read, $private], false],
            ['admin', $admin, 'hasAnyGrant', [$private, $edit], true],
            ['admin', $admin, 'hasAnyGrant', [$private], false],
        ];
        foreach ($cases as [$containerName, $container, $method, $grants, $expected]) {
            $name = $containerName . ': ' . $method . ' ' . implode(', ', $grants);
            $this->assertSame($expected, $this->_instance->{$method}($user, $container, $grants), $name);
            $this->assertSame($expected, $user->{$method}($container, $grants), $name);
        }

        // all grants of the account in the container are cached once - for every grant to check
        $this->assertTrue($this->_instance->hasGrant($user, $readEdit, $read));
        $this->assertFalse($this->_instance->hasGrant($user, $readEdit, $add));

        foreach ([[], ['&' . Tinebase_Model_Grants::GRANT_SYNC]] as $invalidGrants) {
            try {
                $this->_instance->hasAnyGrant($user, $readEdit, $invalidGrants);
                $this->fail('grants should be invalid: ' . print_r($invalidGrants, true));
            } catch (Tinebase_Exception_InvalidArgument) {
                // expected
            }
        }
    }

    /**
     * the searches of all actions find the records of a container with the admin grant only - the required grants
     * of the searches don't list the admin grant (the events: their grants are resolved in PHP, with the admin grant)
     */
    public function testSearchWithAdminGrantOnly()
    {
        $user = $this->_createTestUser();
        $adminOnly = [
            'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            'account_id' => $user->getId(),
            Tinebase_Model_Grants::GRANT_ADMIN => true,
        ];
        $addressbook = $this->_instance->addContainer(new Tinebase_Model_Container([
            'name' => 'phpunit admin only ' . Tinebase_Record_Abstract::generateUID(5),
            'type' => Tinebase_Model_Container::TYPE_SHARED,
            'backend' => 'Sql',
            'application_id' => Tinebase_Application::getInstance()->getApplicationByName('Addressbook')->getId(),
            'model' => Addressbook_Model_Contact::class,
        ]), new Tinebase_Record_RecordSet(Tinebase_Model_Grants::class, [$adminOnly]), true);
        $calendar = $this->_createCalendarWithGrants($user->getId(), [Tinebase_Model_Grants::GRANT_ADMIN]);

        $contactController = Addressbook_Controller_Contact::getInstance();
        $eventController = Calendar_Controller_Event::getInstance();
        $contactAcl = $contactController->doContainerACLChecks(false);
        $eventAcl = $eventController->doContainerACLChecks(false);
        try {
            $contact = $contactController->create(new Addressbook_Model_Contact([
                'n_family' => 'phpunit admin only ' . Tinebase_Record_Abstract::generateUID(5),
                'container_id' => $addressbook->getId(),
            ]), false);
            $event = $eventController->create(new Calendar_Model_Event([
                'summary' => 'phpunit admin only',
                'dtstart' => '2026-12-01 10:00:00',
                'dtend' => '2026-12-01 11:00:00',
                'container_id' => $calendar->getId(),
            ]));
        } finally {
            $contactController->doContainerACLChecks($contactAcl);
            $eventController->doContainerACLChecks($eventAcl);
        }

        $this->_setUser($user);
        foreach (['get', 'update', 'sync', 'export'] as $action) {
            foreach (['/shared', '/shared/' . $addressbook->getId()] as $path) {
                $ids = $contactController->search(new Addressbook_Model_ContactFilter([
                    ['field' => 'container_id', 'operator' => 'equals', 'value' => $path],
                    ['field' => 'n_family', 'operator' => 'equals', 'value' => $contact->n_family],
                ]), null, false, true, $action);
                $this->assertContains($contact->getId(), $ids, 'contact ' . $action . ' ' . $path);
            }
            $ids = $eventController->search(new Calendar_Model_EventFilter([
                ['field' => 'container_id', 'operator' => 'equals', 'value' => '/shared/' . $calendar->getId()],
            ]), null, false, true, $action);
            $this->assertContains($event->getId(), $ids, 'event ' . $action);
        }
    }

    /**
     * the container filter checks the required grants of a single container (its path) like the search of the
     * other paths (e.g. "/shared"): a grant expression with "&" needs all its parts
     */
    public function testContainerFilterRequiredGrantsOfPath()
    {
        $read = Tinebase_Model_Grants::GRANT_READ;
        $add = Tinebase_Model_Grants::GRANT_ADD;
        $sync = Tinebase_Model_Grants::GRANT_SYNC;
        $calendar = $this->_createCalendarWithGrants(Tinebase_Core::getUser()->getId(), [$read]);

        $isFound = function (array $requiredGrants) use ($calendar): bool {
            $filter = new Tinebase_Model_Filter_Container('container_id', 'equals', '/shared/' . $calendar->getId(), [
                'applicationName' => 'Calendar',
                'modelName' => Calendar_Model_Event::class,
            ]);
            $filter->setRequiredGrants($requiredGrants);
            return in_array($calendar->getId(), $filter->getContainerIds());
        };

        $this->assertTrue($isFound([$read]), 'read');
        $this->assertTrue($isFound([$add, $read]), 'add or read');
        $this->assertFalse($isFound([$add]), 'add');
        $this->assertFalse($isFound([$read, '&' . $sync]), 'read and sync');
        $this->assertFalse($isFound(['(' . $add, '|' . $read . ')', '&' . $sync]), '(add or read) and sync');

        $this->_instance->setGrants($calendar, new Tinebase_Record_RecordSet(
            Calendar_Model_EventPersonalGrants::class,
            [[
                'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
                'account_id' => Tinebase_Core::getUser()->getId(),
                $read => true,
                $sync => true,
            ]]
        ), true, false);
        $this->assertTrue($isFound([$read, '&' . $sync]), 'read and sync');
        $this->assertTrue($isFound(['(' . $add, '|' . $read . ')', '&' . $sync]), '(add or read) and sync');
    }

    /**
     * try to set grants
     */
    public function testSetGrants()
    {
        $grantsClass = $this->objects['initialContainer']->getGrantClass();
        $newGrants = new Tinebase_Record_RecordSet($grantsClass);
        $newGrants->addRecord(
            new $grantsClass(array(
                    'account_id'     => Tinebase_Core::getUser()->getId(),
                    'account_type'   => 'user',
                    Tinebase_Model_Grants::GRANT_READ      => true,
                    Tinebase_Model_Grants::GRANT_ADD       => false,
                    Tinebase_Model_Grants::GRANT_EDIT      => true,
                    Tinebase_Model_Grants::GRANT_DELETE    => true,
                    Tinebase_Model_Grants::GRANT_ADMIN     => true
             ))
        );
        
        // get group and add grants for it
        $lists = Addressbook_Controller_List::getInstance()->search(new Addressbook_Model_ListFilter(array(
            array('field' => 'showHidden', 'operator' => 'equals', 'value' => TRUE)
        )));
        $groupToAdd = $lists->getFirstRecord();
        if (!$groupToAdd || empty($groupToAdd->group_id)) {
            // TODO maybe add a test group in this case?
            self::markTestSkipped('no valid group/list found');
        }
        $newGrants->addRecord(
            new $grantsClass(array(
                    'account_id'     => $groupToAdd->group_id,
                    'account_type'   => 'group',
                    Tinebase_Model_Grants::GRANT_READ      => true,
                    Tinebase_Model_Grants::GRANT_ADD       => false,
                    Tinebase_Model_Grants::GRANT_EDIT      => false,
                    Tinebase_Model_Grants::GRANT_DELETE    => false,
                    Tinebase_Model_Grants::GRANT_ADMIN     => false
             ))
        );
        
        $grants = $this->_instance->setGrants($this->objects['initialContainer'], $newGrants);
        $this->assertEquals($this->objects['initialContainer']->getGrantClass(), $grants->getRecordClassName(),
            'wrong type');
        $this->assertEquals(2, count($grants));

        $grants = $grants->toArray();
        foreach ($grants as $grant) {
            if ($grant['account_id'] === Tinebase_Core::getUser()->getId()) {
                $this->assertTrue($grant["readGrant"], print_r($grant, TRUE));
                $this->assertFalse($grant["addGrant"], print_r($grant, TRUE));
                $this->assertTrue($grant["editGrant"], print_r($grant, TRUE));
                $this->assertTrue($grant["deleteGrant"], print_r($grant, TRUE));
                $this->assertTrue($grant["adminGrant"], print_r($grant, TRUE));
                $this->assertEquals(Tinebase_Acl_Rights::ACCOUNT_TYPE_USER, $grant['account_type']);
            } else {
                $this->assertTrue($grant["readGrant"], print_r($grant, TRUE));
                $this->assertEquals(Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP, $grant['account_type']);
            }
        }
    }

    /**
     * rule Tinebase.ownerKeepsAdmin: the owner of a personal container keeps its admin grant - also when the grants
     * are set without ACL and fail safe check (Admin module, setup, CLI)
     */
    public function testOwnerKeepsAdminGrant()
    {
        $container = $this->objects['initialContainer'];
        $grantsClass = $container->getGrantClass();
        $ownerId = Tinebase_Core::getUser()->getId();
        $scleverId = $this->_personas['sclever']->getId();
        $scleverAdmin = [
            'account_id' => $scleverId,
            'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            Tinebase_Model_Grants::GRANT_READ => true,
            Tinebase_Model_Grants::GRANT_ADMIN => true,
        ];

        // the owner's row without the admin grant
        $grants = $this->_instance->setGrants($container, new Tinebase_Record_RecordSet($grantsClass, [[
            'account_id' => $ownerId,
            'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            Tinebase_Model_Grants::GRANT_READ => true,
        ], $scleverAdmin]), true, false);
        $ownerGrants = $grants->find('account_id', $ownerId);
        $this->assertNotNull($ownerGrants);
        $this->assertTrue($ownerGrants->{Tinebase_Model_Grants::GRANT_READ});
        $this->assertTrue($ownerGrants->{Tinebase_Model_Grants::GRANT_ADMIN}, 'the owner keeps the admin grant');
        $this->assertTrue($grants->find('account_id', $scleverId)->{Tinebase_Model_Grants::GRANT_ADMIN});

        // no row of the owner at all
        $grants = $this->_instance->setGrants(
            $container,
            new Tinebase_Record_RecordSet($grantsClass, [$scleverAdmin]),
            true,
            false
        );
        $this->assertCount(2, $grants);
        $ownerGrants = $grants->find('account_id', $ownerId);
        $this->assertNotNull($ownerGrants, 'the owner keeps a row with the admin grant');
        $this->assertTrue($ownerGrants->{Tinebase_Model_Grants::GRANT_ADMIN});
        $this->assertTrue($this->_instance->hasGrant($ownerId, $container, Tinebase_Model_Grants::GRANT_ADMIN));

        // shared containers have no owner
        $shared = $this->_getTestContainer('Addressbook', Addressbook_Model_Contact::class, true);
        $grants = $this->_instance->setGrants(
            $shared,
            new Tinebase_Record_RecordSet($grantsClass, [$scleverAdmin]),
            true,
            false
        );
        $this->assertCount(1, $grants);
        $this->assertSame($scleverId, $grants->getFirstRecord()->account_id);

        // the account of the owner doesn't exist (any more): the personal containers of deleted users are kept
        // (Tasks: the Addressbook adds the grants of the owner when its containers are created)
        $orphan = $this->_instance->addContainer(new Tinebase_Model_Container([
            'name'              => 'orphanTine20phpunit',
            'type'              => Tinebase_Model_Container::TYPE_PERSONAL,
            'owner_id'          => Tinebase_Record_Abstract::generateUID(),
            'backend'           => 'Sql',
            'application_id'    => Tinebase_Application::getInstance()->getApplicationByName('Tasks')->getId(),
            'model'             => Tasks_Model_Task::class,
        ]), null, true);
        $grants = $this->_instance->setGrants(
            $orphan,
            new Tinebase_Record_RecordSet($orphan->getGrantClass(), [$scleverAdmin]),
            true,
            false
        );
        $this->assertCount(1, $grants);
        $this->assertSame($scleverId, $grants->getFirstRecord()->account_id);
    }

    /**
     * testDuplicateGrantsWithSetGrants
     */
    public function testDuplicateGrantsWithSetGrants()
    {
        $this->testSetGrants();
        
        $grantsClass = $this->objects['initialContainer']->getGrantClass();
        $newGrants = new Tinebase_Record_RecordSet($grantsClass);
        $newGrants->addRecord(
            new $grantsClass(array(
                    'account_id'     => Tinebase_Core::getUser()->getId(),
                    'account_type'   => 'user',
                    Tinebase_Model_Grants::GRANT_ADMIN     => true
             ))
        );
        $grants = $this->_instance->setGrants($this->objects['initialContainer'], $newGrants);
        $this->assertEquals(1, count($grants));
        
        // check num of db rows
        $stmt = Tinebase_Core::getDb()->query('select * from '.Tinebase_Core::getDb()->quoteIdentifier(SQL_TABLE_PREFIX .'container_acl') . ' where ' . Tinebase_Core::getDb()->quoteInto(Tinebase_Core::getDb()->quoteIdentifier('container_id') . ' = ?', $this->objects['initialContainer']->getId()));
        $rows = $stmt->fetchAll();
        
        $this->assertEquals(1, count($rows));
    }
    
    /**
     * testOverwriteGrantsWithAddGrants
     * 
     * -> addGrants() should create no duplicates! 
     */
    public function testOverwriteGrantsWithAddGrants()
    {
        $result = $this->_instance->addGrants($this->objects['initialContainer'], 'user', Tinebase_Core::getUser()->getId(), array(Tinebase_Model_Grants::GRANT_ADMIN));
        $this->assertTrue($result);
        
        // check num of db rows
        $stmt = Tinebase_Core::getDb()->query('select * from '.Tinebase_Core::getDb()->quoteIdentifier(SQL_TABLE_PREFIX .'container_acl') . ' where ' . Tinebase_Core::getDb()->quoteInto(Tinebase_Core::getDb()->quoteIdentifier('container_id') . ' = ?', $this->objects['initialContainer']->getId()));
        $rows = $stmt->fetchAll();
        
        $this->assertEquals(12, count($rows), print_r($rows, true));
    }
    
    /**
     * try to other users who gave grants to current account
     *
     */
    public function testGetOtherUsers()
    {
        $otherUsers = $this->_instance->getOtherUsers(Tinebase_Core::getUser(), 'Addressbook', Tinebase_Model_Grants::GRANT_READ);
        
        $this->assertEquals('Tinebase_Record_RecordSet', get_class($otherUsers), 'wrong type');
        $this->assertEquals(0, $otherUsers->filter('accountId', Tinebase_Core::getUser()->getId())->count(), 'current user must not be part of otherUsers');
    }
    
    /**
     * get shared containers
     *
     */
    public function testGetSharedContainer()
    {
        $container = $this->_instance->addContainer(new Tinebase_Model_Container(array(
            'name'           => 'containerTest' . Tinebase_Record_Abstract::generateUID(),
            'type'           => Tinebase_Model_Container::TYPE_SHARED,
            'application_id' => Tinebase_Application::getInstance()->getApplicationByName('Addressbook')->getId(),
            'backend'        => 'Sql',
            'model'          => Addressbook_Model_Contact::class,
        )));
        
        $otherUsers = $this->_instance->getOtherUsers(Tinebase_Core::getUser(), 'Addressbook', array(
            Tinebase_Model_Grants::GRANT_READ,
            Tinebase_Model_Grants::GRANT_ADMIN,
        ));
        
        $this->assertEquals('Tinebase_Record_RecordSet', get_class($otherUsers), 'wrong type');
        $this->assertEquals(0, $otherUsers->filter('accountId', Tinebase_Core::getUser()->getId())->count(), 'current user must not be part of otherUsers');
    
        $this->_instance->deleteContainer($container->getId(), TRUE);
    }

    public function testGetSharedContainerOrder()
    {
        // expected sorting is order 9, then order 20, hierarchy containerTest1 (!) then name containerTest20, then 21
        $this->_instance->addContainer(new Tinebase_Model_Container(array(
            'name'           => 'containerTest9',
            'order'          => 9,
            'type'           => Tinebase_Model_Container::TYPE_SHARED,
            'application_id' => Tinebase_Application::getInstance()->getApplicationByName('Addressbook')->getId(),
            'backend'        => 'Sql',
            'model'          => Addressbook_Model_Contact::class,
        )));

        $this->_instance->addContainer(new Tinebase_Model_Container(array(
            'name'           => 'containerTest20',
            'order'          => 20,
            'type'           => Tinebase_Model_Container::TYPE_SHARED,
            'application_id' => Tinebase_Application::getInstance()->getApplicationByName('Addressbook')->getId(),
            'backend'        => 'Sql',
            'model'          => Addressbook_Model_Contact::class,
        )));

        $this->_instance->addContainer(new Tinebase_Model_Container(array(
            'name'           => 'containerTest21',
            'order'          => 20,
            'type'           => Tinebase_Model_Container::TYPE_SHARED,
            'application_id' => Tinebase_Application::getInstance()->getApplicationByName('Addressbook')->getId(),
            'backend'        => 'Sql',
            'model'          => Addressbook_Model_Contact::class,
        )));

        $this->_instance->addContainer(new Tinebase_Model_Container(array(
            'name'           => 'containerTest22',
            'order'          => 20,
            'hierarchy'      => 'containerTest1',
            'type'           => Tinebase_Model_Container::TYPE_SHARED,
            'application_id' => Tinebase_Application::getInstance()->getApplicationByName('Addressbook')->getId(),
            'backend'        => 'Sql',
            'model'          => Addressbook_Model_Contact::class,
        )));

        $result = $this->_instance->getSharedContainer(Tinebase_Core::getUser(), Addressbook_Model_Contact::class, '*');

        while ('containerTest9' !== $result->getFirstRecord()->name) { $result->removeFirst(); }
        static::assertEquals('containerTest9', $result->getFirstRecord()->name);
        $result->removeFirst();
        static::assertEquals('containerTest22', $result->getFirstRecord()->name);
        $result->removeFirst();
        static::assertEquals('containerTest20', $result->getFirstRecord()->name);
        $result->removeFirst();
        static::assertEquals('containerTest21', $result->getFirstRecord()->name);
    }

    /**
     * testGetSearchContainerWithoutReadButWithAdminGrant
     */
    public function testGetSearchContainerWithoutReadButWithAdminGrant()
    {
        $grantsClass = $this->objects['initialContainer']->getGrantClass();
        $newGrants = new Tinebase_Record_RecordSet($grantsClass);
        $newGrants->addRecord(
            new $grantsClass(array(
                    'account_id'     => Tinebase_Core::getUser()->getId(),
                    'account_type'   => 'user',
                    Tinebase_Model_Grants::GRANT_READ      => false,
                    Tinebase_Model_Grants::GRANT_ADD       => true,
                    Tinebase_Model_Grants::GRANT_EDIT      => true,
                    Tinebase_Model_Grants::GRANT_DELETE    => true,
                    Tinebase_Model_Grants::GRANT_ADMIN     => true
             ))
        );
        $this->_instance->setGrants($this->objects['initialContainer'], $newGrants);
        
        $container = $this->_instance->getContainerById($this->objects['initialContainer']);
        $this->assertTrue(is_object($container));
        
        $containers = $this->_instance->getPersonalContainer(Tinebase_Core::getUser(), Addressbook_Model_Contact::class, Tinebase_Core::getUser(), Tinebase_Model_Grants::GRANT_READ);
        $container = $containers->find('name', $this->objects['initialContainer']->name);
        $this->assertTrue(is_object($container));
    }
    
    /**
     * try to get container by acl
     */
    public function testGetContainerByAcl()
    {
        $this->assertTrue($this->_instance->hasGrant(Tinebase_Core::getUser(), $this->objects['initialContainer'], Tinebase_Model_Grants::GRANT_READ));

        $readableContainer = $this->_instance->getContainerByACL(Tinebase_Core::getUser(), Addressbook_Model_Contact::class, Tinebase_Model_Grants::GRANT_READ);
        $this->assertEquals('Tinebase_Record_RecordSet', get_class($readableContainer), 'wrong type');
        $this->assertTrue(count($readableContainer) >= 2);
        foreach($readableContainer as $container) {
            $this->_validateOwnerId($container);
            $this->_validatePath($container);
        }
    }
    
    /**
     * test getGrantsOfRecords
     *
     */
    public function testGetGrantsOfRecords()
    {
        $userId = Tinebase_Core::getUser()->getId();
        $contact = Addressbook_Controller_Contact::getInstance()->getContactByUserId($userId);
        $records = new Tinebase_Record_RecordSet('Addressbook_Model_Contact');
        $records->addRecord($contact);
        
        $this->_instance->getGrantsOfRecords($records, $userId, 'container_id');
        
        $this->assertTrue($records[0]['container_id'] instanceof Tinebase_Model_Container, 'contaienr_id is not resolved');
        $this->assertTrue(!empty($records[0]['container_id']['path']), 'path is not added');
        $this->assertGreaterThan(0, count($records[0]['container_id']['account_grants']));
        $this->assertEquals('shared', $records[0]['container_id']['type']);
    }
    
    /**
     * try to move a contact to another container and check content sequence
     */
    public function testMoveContactToContainer()
    {
        $sharedContainer = $this->_instance->addContainer(new Tinebase_Model_Container(array(
            'name'              => 'tine20shared',
            'type'              => Tinebase_Model_Container::TYPE_SHARED,
            'owner_id'          => Tinebase_Core::getUser(),
            'backend'           => 'Sql',
            'application_id'    => Tinebase_Application::getInstance()->getApplicationByName('Addressbook')->getId(),
            'model'             => Addressbook_Model_Contact::class,
        )));
        $initialContainer = $this->_instance->get($this->objects['initialContainer']);
        $contact = new Addressbook_Model_Contact(array(
            'n_family'              => 'Tester',
            'container_id'          => $sharedContainer->getId()
        ));
        $contact = Addressbook_Controller_Contact::getInstance()->create($contact);
        
        $filter = array(array('field' => 'id', 'operator' => 'in', 'value' => array($contact->getId())));
        $containerJson = new Tinebase_Frontend_Json_Container();
        $result = $containerJson->moveRecordsToContainer($initialContainer->getId(), $filter, 'Addressbook', 'Contact');
        $this->assertGreaterThan(0, count($result['results']), 'no contacts moved');
        $this->assertEquals($contact->getId(), $result['results'][0]);
        
        $movedContact = Addressbook_Controller_Contact::getInstance()->get($contact->getId());
        
        $this->assertEquals($initialContainer->getId(), $movedContact->getIdFromProperty('container_id'), 'contact has not been moved');
        
        $contentSeqs = $this->_instance->getContentSequence(array($sharedContainer->getId(), $initialContainer->getId()));
        $this->assertEquals(2, $contentSeqs[$sharedContainer->getId()], 'content seq mismatch: ' . print_r($contentSeqs, TRUE));
        $this->assertEquals(1, $contentSeqs[$initialContainer->getId()], 'content seq mismatch: ' . print_r($contentSeqs, TRUE));
        
        // check container content
        $contentRecords = $this->_instance->getContentHistory($sharedContainer->getId());
        $this->assertEquals(2, count($contentRecords));
        $this->assertEquals($contact->getId(), $contentRecords->getFirstRecord()->record_id);
        $this->assertEquals(Tinebase_Model_ContainerContent::ACTION_CREATE, $contentRecords->getFirstRecord()->action);
    }
    
    /**
     * get not disabled users
     */
    public function testGetNotDisabledUsers()
    {
        $user = Tinebase_User::getInstance()->getUserByLoginName('jsmith');
        Tinebase_User::getInstance()->setStatus($user, 'enabled');
        
        $container = Tinebase_Container::getInstance()->getPersonalContainer(
            $user, Calendar_Model_Event::class, $user, Tinebase_Model_Grants::GRANT_READ
        )->getFirstRecord();

        $this->assertTrue($container !== null);
        $this->assertEquals($user->getId(), $container->owner_id);
        
        $oldGrants = Tinebase_Container::getInstance()->getGrantsOfContainer($container, TRUE);

        $grantClass = $container->getGrantClass();
        $newGrants = new Tinebase_Record_RecordSet($grantClass);
        $newGrants->addRecord(
            new $grantClass(
                array(
                    'account_id'    => $user->accountId,
                    'account_type'  => 'user',
                    Tinebase_Model_Grants::GRANT_READ     => true,
                    Tinebase_Model_Grants::GRANT_ADD      => true,
                    Tinebase_Model_Grants::GRANT_EDIT     => true,
                    Tinebase_Model_Grants::GRANT_DELETE   => true,
                    Tinebase_Model_Grants::GRANT_ADMIN    => true
                )
            )
        );
        $newGrants->addRecord(
            new $grantClass(
                array(
                    'account_id'    => Tinebase_Core::getUser()->getId(),
                    'account_type'  => 'user',
                    Tinebase_Model_Grants::GRANT_READ     => true,
                    Tinebase_Model_Grants::GRANT_ADD      => true,
                    Tinebase_Model_Grants::GRANT_EDIT     => true,
                    Tinebase_Model_Grants::GRANT_DELETE   => true,
                )
            )
        );

        Tinebase_Container::getInstance()->setGrants($container, $newGrants, TRUE);

        $otherUsers = Tinebase_Container::getInstance()->getOtherUsers(Tinebase_Core::getUser(), 'Calendar', array(
            Tinebase_Model_Grants::GRANT_READ
        ));
        
        $this->assertEquals(1, $otherUsers->filter('accountId', $user->accountId)->count(), 'should find jsmiths container');
        
        Tinebase_User::getInstance()->setStatus($user, 'disabled');

        Tinebase_Cache_PerRequest::getInstance()->reset();

        $otherUsers = Tinebase_Container::getInstance()->getOtherUsers(Tinebase_Core::getUser()->getId(), 'Calendar', array(
            Tinebase_Model_Grants::GRANT_READ
        ));

        // TODO move to tear down
        Tinebase_User::getInstance()->setStatus($user, 'enabled');
        Tinebase_Container::getInstance()->setGrants($container, $oldGrants, TRUE);
        
        $this->assertEquals(0, $otherUsers->filter('accountId', $user->accountId)->count(), 'should not find jsmiths container');
    }
    
    /**
     * get other users container
     *
     */
    public function testGetOtherUsersContainer()
    {
        $user1 = Tinebase_User::getInstance()->getUserByLoginName('jsmith');
        $otherUsers = Tinebase_Container::getInstance()->getOtherUsersContainer($user1, 'Calendar', array(
            Tinebase_Model_Grants::GRANT_READ
        ));
        $this->assertTrue($otherUsers->getRecordClassName() === 'Tinebase_Model_Container');
        
        foreach($otherUsers as $container) {
            $this->_validateOwnerId($container);
            $this->_validatePath($container);
        }
    }

    /**
     * search container with owner filter
     */
    public function testSearchContainerByOwner()
    {
        $filter = new Tinebase_Model_ContainerFilter(array(
            array('field' => 'owner_id', 'operator' => 'equals', 'value' => Tinebase_Core::getUser()->getId()),
            array('field' => 'application_id', 'operator' => 'equals', 'value' =>
                Tinebase_Application::getInstance()->getApplicationByName('Addressbook')->getId())
        ));
        $result = Tinebase_Container::getInstance()->search($filter);
        
        $this->assertTrue(count($result) > 0);

        /** @var Tinebase_Model_Container $container */
        foreach ($result as $container) {
            $this->assertEquals(Tinebase_Model_Container::TYPE_PERSONAL, $container->type);
            $this->assertTrue(Tinebase_Container::getInstance()->hasGrant(
                Tinebase_Core::getUser()->getId(), $container->getId(), Tinebase_Model_Grants::GRANT_ADMIN
            ), 'no admin grant:' . print_r($container->toArray(), TRUE));
        }
    }

    /**
     * testSetContainerColor
     * 
     * @see 0006274: Can no longer change calendar's color
     */
    public function testSetContainerColor()
    {
        $result = $this->_instance->setContainerColor($this->objects['initialContainer'], '#99CC00');
        $this->assertEquals('#99CC00', $result->color);
    }
    
    /**
     * testGetPersonalContainer
     * @see https://gerrit.tine20.org/tine20/#/c/862
     */
    
    public function testGetPersonalContainer()
    {
        $uid=Tinebase_Core::getUser()->getId();
        $containers = Tinebase_Container::getInstance()->getPersonalContainer($uid, 'Addressbook_Model_Contact', $uid, Tinebase_Model_Grants::GRANT_READ);
        $container = $containers->filter('name', 'tine20phpunit')->getFirstRecord();
        $this->assertEquals($container->name, 'tine20phpunit');
        $this->assertEquals($container->model, 'Addressbook_Model_Contact');
    }
    
    public function testAccountAnyoneDisabled()
    {
        $container = new Tinebase_Model_Container(array(
            'name'              => 'tine20shared',
            'type'              => Tinebase_Model_Container::TYPE_SHARED,
            'owner_id'          => Tinebase_Core::getUser(),
            'backend'           => 'Sql',
            'application_id'    => Tinebase_Application::getInstance()->getApplicationByName('Addressbook')->getId(),
            'model'             => Addressbook_Model_Contact::class,
        ));
        
        $grants = new Tinebase_Record_RecordSet($container->getGrantClass(), array(
            array(
                'account_id'      => '0',
                'account_type'    => Tinebase_Acl_Rights::ACCOUNT_TYPE_ANYONE,
                Tinebase_Model_Grants::GRANT_READ    => true,
                Tinebase_Model_Grants::GRANT_EXPORT  => true,
                Tinebase_Model_Grants::GRANT_SYNC    => true,
            )
        ), TRUE);
        
        $sharedContainer = $this->_instance->addContainer($container, $grants);
        $readGrant = $this->_instance->hasGrant(Tinebase_Core::getUser(), $sharedContainer, Tinebase_Model_Grants::GRANT_READ);
        $this->assertTrue($readGrant);
        
        Tinebase_Config::getInstance()->set(Tinebase_Config::ANYONE_ACCOUNT_DISABLED, TRUE);
        Tinebase_Core::getCache()->clean();
        $readGrant = $this->_instance->resetClassCache('hasGrant')->hasGrant(Tinebase_Core::getUser(), $sharedContainer, Tinebase_Model_Grants::GRANT_READ);
        $this->assertFalse($readGrant, 'user should not have read grant');
    }
    
    /**
     * cache invalidation needs a second 
     */
    public function testSetGrantsCacheInvalidation()
    {
        $container = $this->objects['initialContainer'];
        $sclever = Tinebase_Helper::array_value('sclever', Zend_Registry::get('personas'));
        
        $this->assertEquals(FALSE, $this->_instance->hasGrant($sclever->getId(), $container->getId(), Tinebase_Model_Grants::GRANT_READ), 'sclever should _not_ have a read grant');
        
        // have readGrant for sclever
        $this->_instance->setGrants($container, new Tinebase_Record_RecordSet($container->getGrantClass(), array(
            array(
                'account_id'    => Tinebase_Core::getUser()->getId(),
                'account_type'  => 'user',
                Tinebase_Model_Grants::GRANT_ADMIN    => true,
            ),
            array(
                'account_id'    => $sclever->getId(),
                'account_type'  => 'user',
                Tinebase_Model_Grants::GRANT_READ     => true,
        ))), TRUE);
        
        sleep(1);
        $this->assertEquals(TRUE, $this->_instance->hasGrant($sclever->getId(), $container->getId(), Tinebase_Model_Grants::GRANT_READ), 'sclever _should have_ a read grant');
        
        // remove readGrant for sclever again
        $this->_instance->setGrants($container, new Tinebase_Record_RecordSet($container->getGrantClass(), array(
            array(
                'account_id'    => Tinebase_Core::getUser()->getId(),
                'account_type'  => 'user',
                Tinebase_Model_Grants::GRANT_ADMIN    => true,
            ),
            array(
                'account_id'    => $sclever->getId(),
                'account_type'  => 'user',
                Tinebase_Model_Grants::GRANT_READ     => false,
        ))), TRUE);
        
        sleep(1);
        $this->assertEquals(FALSE, $this->_instance->hasGrant($sclever->getId(), $container->getId(), Tinebase_Model_Grants::GRANT_READ), 'sclever should _not_ have a read grant');
    }

    public function testGetSharedCalendarContainersByAddGrant()
    {
        // create container
        $container = new Tinebase_Model_Container(array(
            'name'              => 'tine20sharedcalendar',
            'type'              => Tinebase_Model_Container::TYPE_SHARED,
            'owner_id'          => null,
            'backend'           => 'Sql',
            'application_id'    => Tinebase_Application::getInstance()->getApplicationByName('Calendar')->getId(),
            'model'             => Calendar_Model_Event::class,
        ));
        $grants = new Tinebase_Record_RecordSet($container->getGrantClass(), array(
            array(
                'account_id'      => '0',
                'account_type'    => Tinebase_Acl_Rights::ACCOUNT_TYPE_ANYONE,
                Tinebase_Model_Grants::GRANT_READ    => true,
                Tinebase_Model_Grants::GRANT_ADD     => true,
                Tinebase_Model_Grants::GRANT_EXPORT  => true,
                Tinebase_Model_Grants::GRANT_SYNC    => true,
            )
        ), TRUE);

        $sharedContainer = $this->_instance->addContainer($container, $grants);

        // search only with "addGrant"
        $result = $this->_instance->getSharedContainer(
            Tinebase_Core::getUser(),
            Calendar_Model_Event::class,
            [Tinebase_Model_Grants::GRANT_ADD]
        );
        $createdContainerInResult = $result->getById($sharedContainer->getId());
        self::assertNotFalse($createdContainerInResult, 'container not in result!');

        // @todo check with "null" xprops / does not work yet - don't know why
//        $db = Tinebase_Core::getDb();
//        $db->update($this->_instance->getTablePrefix() . $this->_instance->getTableName(), [
//            'xprops' => null
//        ], $db->quoteInto('id = ?', $sharedContainer->getId()));
//        // search only with "addGrant"
//        $result = $this->_instance->getSharedContainer(
//            Tinebase_Core::getUser(),
//            Calendar_Model_Event::class,
//            [Tinebase_Model_Grants::GRANT_ADD]
//        );
//        $createdContainerInResult = $result->getById($sharedContainer->getId());
//        self::assertNotFalse($createdContainerInResult, 'container not in result!');
    }

    public function testClearContainerContent()
    {
        // create record in container
        $adbContainer = $this->_getTestContainer(Addressbook_Config::APP_NAME,
            Addressbook_Model_Contact::class);
        $contact = Addressbook_Controller_Contact::getInstance()->create(
            new Addressbook_Model_Contact([
                'n_family' => 'test',
                'container_id' => $adbContainer->getId(),
            ]));

        $containerContent = Tinebase_Container::getInstance()->getContentHistory($adbContainer);
        self::assertCount(1, $containerContent);

        // delete & purge record
        Addressbook_Controller_Contact::getInstance()->purgeRecords(true);
        Addressbook_Controller_Contact::getInstance()->delete([$contact->getId()]);
        Addressbook_Controller_Contact::getInstance()->purgeRecords(false);

        Tinebase_Container::getInstance()->clearContainerContent();

        // records should be removed
        self::assertCount(0, Tinebase_Container::getInstance()->getContentHistory($adbContainer));

        // internal contact records should not be removed
        self::assertGreaterThan(0, count(Tinebase_Container::getInstance()->getContentHistory(
            Addressbook_Controller::getDefaultInternalAddressbook())));
    }

    public static function defaultContainerNameProvider(): array
    {
        return [
            'container name of the model' => ['en', Projects_Model_Project::class, 'Projects',
                "%s's personal Project list"],
            'translated' => ['de', Projects_Model_Project::class, 'Projects', 'Projektliste von %s'],
            'translated by its app' => ['de', Crm_Model_Lead::class, 'Crm', 'Leadliste von %s'],
            'model without configuration' => ['en', SimpleFAQ_Model_Faq::class, 'SimpleFAQ',
                "%s's personal container"],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('defaultContainerNameProvider')]
    public function testDefaultContainerName(string $locale, string $model, string $app, string $expected): void
    {
        $user = Tinebase_Core::getUser();
        $method = $this->getProtectedMethod(Tinebase_Container::class, '_getDefaultContainerName');

        $name = $this->_withLocale($locale, fn() => $method->invoke($this->_instance, $model, $app, $user));

        self::assertSame(sprintf($expected, $user->accountFullName), $name);
    }

    public function testPersonalContainerNameOfNewUser(): void
    {
        $user = $this->_withLocale('de', fn() => $this->_createTestUser());

        $containers = $this->_withLocale('de', fn() => $this->_instance->getPersonalContainer(
            $user, Projects_Model_Project::class, $user, Tinebase_Model_Grants::GRANT_ADMIN));

        self::assertSame(['Projektliste von ' . $user->accountFullName], $containers->name);
    }

    protected function _withLocale(string $locale, callable $fn)
    {
        $oldLocale = Tinebase_Core::getLocale();
        Tinebase_Core::setLocale($locale);
        try {
            return $fn();
        } finally {
            Tinebase_Core::setLocale($oldLocale);
        }
    }
}
