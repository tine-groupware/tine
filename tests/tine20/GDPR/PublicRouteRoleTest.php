<?php

/**
 * tine Groupware
 *
 * @package     GDPR
 * @subpackage  Test
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

declare(strict_types=1);

/**
 * the public GDPR routes run as the anonymous user with the role GDPR_Config::PUBLIC_ROLE_NAME and the ACL on: the
 * grants of the role on the subscription container are what the registration may do there
 */
class GDPR_PublicRouteRoleTest extends TestCase
{
    protected mixed $_originalRequest = null;
    protected ?GDPR_Model_DataIntendedPurpose $_dataIntendedPurpose = null;

    protected function setUp(): void
    {
        parent::setUp();
        // a denied request (expected in some tests) must not roll back the test transaction
        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);
        // the requests need the container ACL of the contacts like a new request, but an earlier test can have left
        // it off (e.g. Admin_Controller_UserTest: a user creation that fails doesn't switch it on again)
        $contactController = Addressbook_Controller_Contact::getInstance();
        $oldContactAcl = $contactController->doContainerACLChecks(true);
        $this->_addCleanup(fn () => $contactController->doContainerACLChecks($oldContactAcl));

        $this->_originalRequest = Tinebase_Core::isRegistered(Tinebase_Core::REQUEST)
            ? Tinebase_Core::get(Tinebase_Core::REQUEST)
            : null;
        if (empty(GDPR_Config::getInstance()->{GDPR_Config::JWT_SECRET})) {
            GDPR_Config::getInstance()->{GDPR_Config::JWT_SECRET} = 'test';
        }
        $this->_dataIntendedPurpose = GDPR_Controller_DataIntendedPurpose::getInstance()->create(
            new GDPR_Model_DataIntendedPurpose([
                'name' => [[
                    GDPR_Model_DataIntendedPurposeLocalization::FLD_LANGUAGE => 'en',
                    GDPR_Model_DataIntendedPurposeLocalization::FLD_TEXT => 'newsletter '
                        . Tinebase_Record_Abstract::generateUID(8),
                ]],
            ])
        );
    }

    protected function tearDown(): void
    {
        Tinebase_Core::set(Tinebase_Core::REQUEST, $this->_originalRequest);
        parent::tearDown();
    }

    public function testRegistrationRunsWithTheRouteRole(): void
    {
        $email = $this->_getEmail();
        $response = $this->_sendAnonymousRequest('POST', '/GDPR/register/' . $this->_getRegistrationToken($email), [
            'email' => $email,
            'n_given' => 'Lars',
            'n_family' => 'Kneschke',
        ]);

        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $data = json_decode((string) $response->getBody(), true);
        $this->assertSame($email, $data['current_contact']['email'] ?? null);

        $contact = $this->_searchSubscriptionContact($email);
        $this->assertNotNull($contact, 'the contact is created in the subscription container');
        $this->assertSame('Kneschke', $contact->n_family);
        $consents = GDPR_Controller_DataIntendedPurposeRecord::getInstance()->search(
            new GDPR_Model_DataIntendedPurposeRecordFilter([
                ['field' => 'record', 'operator' => 'equals', 'value' => $contact->getId()],
                [
                    'field' => 'intendedPurpose',
                    'operator' => 'equals',
                    'value' => $this->_dataIntendedPurpose->getId(),
                ],
            ])
        );
        $this->assertCount(1, $consents, 'the consent of the registration link is stored');
    }

    public function testRegistrationFailsWithoutTheGrantsOfTheRole(): void
    {
        $gdpr = GDPR_Controller::getInstance();
        $containerId = $gdpr->getSubscriptionContainerId();
        $roleId = $gdpr->getPublicRole()->getId();
        $grants = Tinebase_Container::getInstance()->getGrantsOfContainer($containerId, true);
        $this->assertCount(1, $grants->filter(fn (Tinebase_Model_Grants $grant) =>
            $grant->account_type === Tinebase_Acl_Rights::ACCOUNT_TYPE_ROLE
            && (string) $grant->account_id === (string) $roleId
            && $grant->{Tinebase_Model_Grants::GRANT_ADD}), 'the role has the add grant on the subscription container');
        Tinebase_Container::getInstance()->setGrants($containerId, $grants->filter(
            fn (Tinebase_Model_Grants $grant) => $grant->account_type !== Tinebase_Acl_Rights::ACCOUNT_TYPE_ROLE
                || (string) $grant->account_id !== (string) $roleId
        ), true);

        $email = $this->_getEmail();
        $response = $this->_sendAnonymousRequest('POST', '/GDPR/register/' . $this->_getRegistrationToken($email), [
            'email' => $email,
            'n_family' => 'Kneschke',
        ]);

        // the public API answers every error with 404
        $this->assertSame(404, $response->getStatusCode(), (string) $response->getBody());
        $this->assertNull($this->_searchSubscriptionContact($email), 'no contact without the grants of the role');
    }

    public function testManageConsentLinkIsTheCapabilityForItsContact(): void
    {
        // e.g. the recipient of a mass mailing: in an address book the role has no grants for
        $contact = Addressbook_Controller_Contact::getInstance()->create(new Addressbook_Model_Contact([
            'n_family' => 'gdpr' . Tinebase_Record_Abstract::generateUID(8),
            'email' => $this->_getEmail(),
        ]));

        $response = $this->_sendAnonymousRequest('GET', '/GDPR/manageConsent/'
            . GDPR_Controller_DataIntendedPurposeRecord::getGDPRLinkToken($contact));
        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $data = json_decode((string) $response->getBody(), true);
        $this->assertSame($contact->getId(), $data['current_contact']['id'] ?? null);

        // an old link with the bare contact id (no signed token) resolves with the grants of the role only
        $response = $this->_sendAnonymousRequest('GET', '/GDPR/manageConsent/' . $contact->getId());
        $this->assertSame(404, $response->getStatusCode(), (string) $response->getBody());
        $this->assertStringNotContainsString($contact->n_family, (string) $response->getBody());
    }

    /**
     * the update (GDPR_Setup_Update_20::update001): before the role existed, the subscription address book was
     * created in a public request with all grants for the anonymous user - the role gets the grants instead
     */
    public function testPublicRoleGrantsReplaceTheGrantsOfTheAnonymousUser(): void
    {
        $anonymous = Tinebase_User::getInstance()->getFullUserByLoginName(Tinebase_User::SYSTEM_USER_ANONYMOUS);
        $container = Tinebase_Container::getInstance()->addContainer(new Tinebase_Model_Container([
            'name' => 'GDPR Contacts ' . Tinebase_Record_Abstract::generateUID(8),
            'type' => Tinebase_Model_Container::TYPE_SHARED,
            'backend' => 'Sql',
            'application_id' => Tinebase_Application::getInstance()->getApplicationByName(
                Addressbook_Config::APP_NAME
            )->getId(),
            'model' => Addressbook_Model_Contact::class,
        ]), Addressbook_Model_ContactGrants::getPersonalGrants($anonymous->getId()), true);

        GDPR_Controller::getInstance()->setPublicRoleGrants($container->getId());

        $grants = [];
        foreach (Tinebase_Container::getInstance()->getGrantsOfContainer($container, true) as $grant) {
            $grants[$grant->account_type . ':' . $grant->account_id] = $grant;
        }
        $roleId = GDPR_Controller::getInstance()->getPublicRole()->getId();
        $roleKey = Tinebase_Acl_Rights::ACCOUNT_TYPE_ROLE . ':' . $roleId;
        $this->assertArrayNotHasKey(Tinebase_Acl_Rights::ACCOUNT_TYPE_USER . ':' . $anonymous->getId(), $grants);
        $this->assertArrayHasKey($roleKey, $grants);
        $roleGrants = [
            Tinebase_Model_Grants::GRANT_READ,
            Tinebase_Model_Grants::GRANT_ADD,
            Tinebase_Model_Grants::GRANT_EDIT,
        ];
        foreach ($roleGrants as $grantName) {
            $this->assertTrue((bool) $grants[$roleKey]->{$grantName}, $grantName);
        }
        $this->assertFalse((bool) $grants[$roleKey]->{Tinebase_Model_Grants::GRANT_ADMIN});
        $adminGroupKey = Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP . ':'
            . Tinebase_Group::getInstance()->getDefaultAdminGroup()->getId();
        $this->assertTrue(
            (bool) ($grants[$adminGroupKey] ?? null)?->{Tinebase_Model_Grants::GRANT_ADMIN},
            'the admins administrate the address book instead of the anonymous user'
        );
    }

    protected function _getEmail(): string
    {
        return 'gdpr' . Tinebase_Record_Abstract::generateUID(8) . '@mail.test';
    }

    /**
     * the token of the registration link that is sent to the email address
     */
    protected function _getRegistrationToken(string $email): string
    {
        return GDPR_Controller_DataIntendedPurposeRecord::getGDPRLinkToken(
            ['email' => $email],
            $this->_dataIntendedPurpose
        );
    }

    protected function _searchSubscriptionContact(string $email): ?Addressbook_Model_Contact
    {
        return Addressbook_Controller_Contact::getInstance()->search(new Addressbook_Model_ContactFilter([
            ['field' => 'container_id', 'operator' => 'equals',
                'value' => GDPR_Controller::getInstance()->getSubscriptionContainerId()],
            ['field' => 'email', 'operator' => 'equals', 'value' => $email],
        ]))->getFirstRecord();
    }

    /**
     * sends the request through the router like a visitor of the public pages (no user, no session); the test user
     * is the current user again afterwards
     */
    protected function _sendAnonymousRequest(
        string $method,
        string $uri,
        ?array $body = null
    ): \Psr\Http\Message\ResponseInterface {
        $content = null === $body ? '' : json_encode($body, JSON_THROW_ON_ERROR);
        $request = Tinebase_Http_Request::fromString(
            $method . ' ' . $uri . " HTTP/1.1\r\n"
            . "Host: localhost\r\n"
            . "User-Agent: Tine 2.0 UNITTEST\r\n"
            . "Content-Type: application/json\r\n"
            . "Accept: application/json\r\n"
            . 'Content-Length: ' . strlen($content) . "\r\n"
            . "\r\n"
            . $content
        );
        Tinebase_Core::set(Tinebase_Core::REQUEST, $request);
        /** @var \Symfony\Component\DependencyInjection\Container $container */
        $container = Tinebase_Core::getPreCompiledContainer();
        $container->set(
            \Psr\Http\Message\RequestInterface::class,
            \Laminas\Psr7Bridge\Psr7ServerRequest::fromZend($request)
        );
        Tinebase_Core::setContainer($container);

        try {
            Tinebase_Core::unsetUser();
            try {
                unset(Tinebase_Session::getSessionNamespace()->currentAccount);
            } catch (Zend_Session_Exception) {
                // no session yet
            }
            $emitter = new Tinebase_Server_UnittestEmitter();
            (new Tinebase_Server_Expressive($emitter))->handle($request);
        } finally {
            Tinebase_Core::setUser($this->_originalTestUser);
        }
        $emitter->response->getBody()->rewind();

        return $emitter->response;
    }
}
