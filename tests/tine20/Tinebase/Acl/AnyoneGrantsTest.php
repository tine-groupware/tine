<?php
/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Tinebase
 * @subpackage  Acl
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * grants of the account type "anyone" apply to the accounts of the installation, but not to the anonymous user (the
 * helper account of requests that are not authenticated, see Tinebase_User::isAnonymousUser())
 */
class Tinebase_Acl_AnyoneGrantsTest extends TestCase
{
    protected ?Tinebase_Model_FullUser $_anonymousUser = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->_anonymousUser = Tinebase_User::createSystemUser(Tinebase_User::SYSTEM_USER_ANONYMOUS);
    }

    public function testIsAnonymousUser(): void
    {
        $this->assertTrue(Tinebase_User::isAnonymousUser($this->_anonymousUser));
        // account id of the anonymous user while another user is the current user: looked up in the database
        $this->assertTrue(Tinebase_User::isAnonymousUser($this->_anonymousUser->getId()));
        $this->assertFalse(Tinebase_User::isAnonymousUser($this->_personas['sclever']));
        $this->assertFalse(Tinebase_User::isAnonymousUser($this->_personas['sclever']->getId()));
        $this->assertFalse(Tinebase_User::isAnonymousUser(Tinebase_Core::getUser()->getId()));
        $this->assertFalse(Tinebase_User::isAnonymousUser(null));

        // the other system users keep the grants of anyone
        $this->assertFalse(Tinebase_User::isAnonymousUser(
            Tinebase_User::createSystemUser(Tinebase_User::SYSTEM_USER_CRON)));
    }

    public function testContainerGrantOfAnyone(): void
    {
        $container = $this->_getTestContainer('Addressbook', Addressbook_Model_Contact::class, true);
        $this->_setAnyoneReadGrant($container);
        $containerController = Tinebase_Container::getInstance();

        $this->assertTrue($containerController->hasGrant($this->_personas['sclever'], $container,
            Tinebase_Model_Grants::GRANT_READ), 'anyone grant should apply to sclever');
        $this->assertContains($container->getId(), $containerController->getSharedContainer(
            $this->_personas['sclever'], Addressbook_Model_Contact::class, Tinebase_Model_Grants::GRANT_READ)
            ->getArrayOfIds());

        // account id of the anonymous user (another user is the current user)
        $this->assertFalse($containerController->hasGrant($this->_anonymousUser->getId(), $container,
            Tinebase_Model_Grants::GRANT_READ), 'anyone grant should not apply to the anonymous user');

        // the anonymous user is the current user, like in an unauthenticated request
        Tinebase_Core::setUser($this->_anonymousUser);
        $this->assertNotContains($container->getId(), $containerController->getSharedContainer(
            $this->_anonymousUser, Addressbook_Model_Contact::class, Tinebase_Model_Grants::GRANT_READ)
            ->getArrayOfIds());
        $this->assertNotContains($container->getId(), $containerController->getContainerByACL(
            $this->_anonymousUser, Addressbook_Model_Contact::class, Tinebase_Model_Grants::GRANT_READ, true));
    }

    /**
     * the custom field configs keep the grant of anyone for the anonymous user: the system custom fields are part of
     * the models (e.g. the contact of a public poll attendee, Calendar_Controller_PollTest)
     */
    public function testSystemCustomFieldsOfAnonymousUser(): void
    {
        Tinebase_Core::setUser($this->_anonymousUser);

        $systemCFs = Tinebase_CustomField::getInstance()->getCustomFieldsForApplication(Addressbook_Config::APP_NAME,
            Addressbook_Model_Contact::class, Tinebase_Model_CustomField_Grant::GRANT_READ, true);
        $this->assertContains('adr_one', $systemCFs->name);

        $mc = Addressbook_Model_Contact::getConfiguration();
        $this->assertArrayHasKey('adr_one', $mc->getFields());
        // filled by the model config hook of the system custom field adr_one (Addressbook_Controller_Contact)
        $this->assertNotEmpty($mc->filterModel['email_query']['options']['fields']);
    }

    public function testCalendarEventGrantOfAnyone(): void
    {
        $container = $this->_getTestContainer('Calendar', Calendar_Model_Event::class, true);
        $this->_setAnyoneReadGrant($container);
        $event = Calendar_Controller_Event::getInstance()->create(new Calendar_Model_Event([
            'summary'      => 'anyone grants',
            'dtstart'      => '2026-12-01 10:00:00',
            'dtend'        => '2026-12-01 11:00:00',
            'container_id' => $container->getId(),
            'organizer'    => Tinebase_Core::getUser()->contact_id,
        ]));
        $backend = new Calendar_Backend_Sql();

        // the effective grants of the event are computed in the select for the current user
        Tinebase_Core::setUser($this->_personas['sclever']);
        $this->assertEquals(1, $backend->get($event->getId())->{Tinebase_Model_Grants::GRANT_READ},
            'anyone grant should apply to sclever');

        Tinebase_Core::setUser($this->_anonymousUser);
        $this->assertEquals(0, $backend->get($event->getId())->{Tinebase_Model_Grants::GRANT_READ},
            'anyone grant should not apply to the anonymous user');
    }

    public function testResourceGrantOfAnyone(): void
    {
        $resource = Calendar_Controller_Resource::getInstance()->create(new Calendar_Model_Resource([
            'name'        => 'anyone grants room',
            'email'       => 'anyone-grants-room@example.com',
            'is_location' => true,
            'grants'      => [[
                'account_id'   => Tinebase_Core::getUser()->getId(),
                'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
                Calendar_Model_ResourceGrants::RESOURCE_ADMIN => true,
            ], [
                'account_id'   => '0',
                'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_ANYONE,
                Calendar_Model_ResourceGrants::EVENTS_FREEBUSY => true,
            ]],
        ]));

        // shared calendars of the resources the user may see the free/busy of (Calendar_Model_ResourceGrants)
        $this->assertContains($resource->container_id, Tinebase_Container::getInstance()->getSharedContainer(
            $this->_personas['sclever'], Calendar_Model_Event::class, Tinebase_Model_Grants::GRANT_READ)
            ->getArrayOfIds(), 'anyone grant should apply to sclever');

        Tinebase_Core::setUser($this->_anonymousUser);
        $this->assertNotContains($resource->container_id, Tinebase_Container::getInstance()->getSharedContainer(
            $this->_anonymousUser, Calendar_Model_Event::class, Tinebase_Model_Grants::GRANT_READ)
            ->getArrayOfIds(), 'anyone grant should not apply to the anonymous user');
    }

    public function testTagRightOfAnyone(): void
    {
        $tagName = 'anyone grants tag ' . Tinebase_Record_Abstract::generateUID(8);
        $tag = Tinebase_Tags::getInstance()->createTag(new Tinebase_Model_Tag([
            'type'  => Tinebase_Model_Tag::TYPE_SHARED,
            'name'  => $tagName,
            'color' => '#009B31',
        ]));
        Tinebase_Tags::getInstance()->setRights(new Tinebase_Model_TagRight([
            'tag_id'       => $tag->getId(),
            'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_ANYONE,
            'account_id'   => '0',
            'view_right'   => true,
            'use_right'    => true,
        ]));
        $filter = new Tinebase_Model_TagFilter([
            'name'  => $tagName,
            'grant' => Tinebase_Model_TagRight::VIEW_RIGHT,
            'type'  => Tinebase_Model_Tag::TYPE_SHARED,
        ]);

        Tinebase_Core::setUser($this->_personas['sclever']);
        $this->assertEquals([$tag->getId()], Tinebase_Tags::getInstance()->searchTags($filter)->getArrayOfIds(),
            'anyone right should apply to sclever');

        Tinebase_Core::setUser($this->_anonymousUser);
        $this->assertCount(0, Tinebase_Tags::getInstance()->searchTags($filter),
            'anyone right should not apply to the anonymous user');
    }

    public function testRecordGrantOfAnyone(): void
    {
        $anyoneGrant = new Tinebase_Model_PersistentFilterGrant([
            'account_id'   => '0',
            'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_ANYONE,
            Tinebase_Model_Grants::GRANT_READ => true,
        ]);
        $this->assertTrue($anyoneGrant->appliesToUser($this->_personas['sclever']));
        $this->assertFalse($anyoneGrant->appliesToUser($this->_anonymousUser));

        $filter = new Tinebase_Model_PersistentFilter([
            'name'   => 'anyone grants filter',
            'grants' => new Tinebase_Record_RecordSet(Tinebase_Model_PersistentFilterGrant::class, [$anyoneGrant]),
        ], true);
        $controller = Tinebase_PersistentFilter::getInstance();
        $this->assertTrue((bool) $controller->getGrantsOfAccount($this->_personas['sclever'], $filter, false)
            ->{Tinebase_Model_Grants::GRANT_READ}, 'anyone grant should apply to sclever');
        $this->assertFalse((bool) $controller->getGrantsOfAccount($this->_anonymousUser, $filter, false)
            ->{Tinebase_Model_Grants::GRANT_READ}, 'anyone grant should not apply to the anonymous user');
    }

    protected function _setAnyoneReadGrant(Tinebase_Model_Container $container): void
    {
        $grantClass = $container->getGrantClass();
        Tinebase_Container::getInstance()->setGrants($container, new Tinebase_Record_RecordSet($grantClass, [[
            'account_id'   => Tinebase_Core::getUser()->getId(),
            'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
            Tinebase_Model_Grants::GRANT_READ   => true,
            Tinebase_Model_Grants::GRANT_ADD    => true,
            Tinebase_Model_Grants::GRANT_EDIT   => true,
            Tinebase_Model_Grants::GRANT_DELETE => true,
            Tinebase_Model_Grants::GRANT_ADMIN  => true,
        ], [
            'account_id'   => '0',
            'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_ANYONE,
            Tinebase_Model_Grants::GRANT_READ => true,
        ]]), true);
    }
}
