<?php declare(strict_types=1);
/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     SSO
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2021-2023 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

use SAML2\Utils;

/**
 * SSO public API tests
 *
 * @package     SSO
 */
class SSO_PublicAPITest extends TestCase
{
    protected $_oldSaml2KeyCfg = null;
    protected $_oldOauth2KeyCfg = null;

    public function setUp(): void
    {
        parent::setUp();

        $config = SSO_Config::getInstance();
        $config->{SSO_Config::OAUTH2}->{SSO_Config::ENABLED} = true;
        $config->{SSO_Config::SAML2}->{SSO_Config::ENABLED} = true;

        $keys = $config->{SSO_Config::SAML2}->{SSO_Config::SAML2_KEYS};
        $this->_oldSaml2KeyCfg = is_object($keys) ? $keys->toArray() : $keys;
        if (!isset($keys[0]['privatekey']) || !is_file($keys[0]['privatekey'])) {
            $path = Tinebase_TempFile::getTempPath();
            copy(__DIR__ . '/keys/saml2.pem', $path);
            chmod($path, 0600);
            $keys[0]['privatekey'] = $path;
        }
        if (!isset($keys[0]['certificate']) || !is_file($keys[0]['certificate'])) {
            $path = Tinebase_TempFile::getTempPath();
            copy(__DIR__ . '/keys/saml2.crt', $path);
            chmod($path, 0600);
            $keys[0]['certificate'] = $path;
        }
        $config->{SSO_Config::SAML2}->{SSO_Config::SAML2_KEYS} = $keys;

        $keys = $config->{SSO_Config::OAUTH2}->{SSO_Config::OAUTH2_KEYS};
        $this->_oldOauth2KeyCfg = is_object($keys) ? $keys->toArray() : $keys;
        if (!isset($keys[0]['privatekey']) || !is_file($keys[0]['privatekey'])) {
            $path = Tinebase_TempFile::getTempPath();
            copy(__DIR__ . '/keys/private.key', $path);
            chmod($path, 0600);
            $keys[0]['privatekey'] = $path;
            $keys[0]['kid'] = 'unittestkey';
        }
        if (!isset($keys[0]['publickey']) || !is_file($keys[0]['publickey'])) {
            $path = Tinebase_TempFile::getTempPath();
            copy(__DIR__ . '/keys/public.key', $path);
            chmod($path, 0600);
            $keys[0]['publickey'] = $path;
        }
        $config->{SSO_Config::OAUTH2}->{SSO_Config::OAUTH2_KEYS} = $keys;
    }

    protected function tearDown(): void
    {
        SSO_Config::getInstance()->{SSO_Config::SAML2}->{SSO_Config::SAML2_KEYS} = $this->_oldSaml2KeyCfg;
        SSO_Config::getInstance()->{SSO_Config::OAUTH2}->{SSO_Config::OAUTH2_KEYS} = $this->_oldOauth2KeyCfg;

        parent::tearDown();
    }

    protected function _createSAML2Config(array $additionalSaml2RPConfig = []): void
    {
        SSO_Controller_RelyingParty::getInstance()->create(new SSO_Model_RelyingParty([
            SSO_Model_RelyingParty::FLD_NAME => 'https://localhost:8443/auth/saml2/sp/metadata.php',
            SSO_Model_RelyingParty::FLD_LABEL => 'moodle',
            SSO_Model_RelyingParty::FLD_DESCRIPTION => 'desc',
            SSO_Model_RelyingParty::FLD_LOGO_LIGHT => 'logo',
            SSO_Model_RelyingParty::FLD_CONFIG_CLASS => SSO_Model_Saml2RPConfig::class,
            SSO_Model_RelyingParty::FLD_CONFIG => new SSO_Model_Saml2RPConfig(array_merge([
                SSO_Model_Saml2RPConfig::FLD_NAME => 'moodle',
                SSO_Model_Saml2RPConfig::FLD_ENTITYID => 'https://localhost:8443/auth/saml2/sp/metadata.php',
                SSO_Model_Saml2RPConfig::FLD_ASSERTION_CONSUMER_SERVICE_BINDING => 'urn:oasis:names:tc:SAML:2.0:bindings:HTTP-POST',
                SSO_Model_Saml2RPConfig::FLD_ASSERTION_CONSUMER_SERVICE_LOCATION => 'https://localhost:8443/auth/saml2/sp/saml2-acs.php/localhost',
                SSO_Model_Saml2RPConfig::FLD_SINGLE_LOGOUT_SERVICE_LOCATION => 'https://localhost:8443/auth/saml2/sp/saml2-logout.php/localhost',
                SSO_Model_Saml2RPConfig::FLD_ATTRIBUTE_MAPPING => ['uid' => 'accountEmailAddress'],
                SSO_Model_Saml2RPConfig::FLD_CUSTOM_HOOKS => ['postAuthenticate' => __DIR__ . '/samlPostAuthenticateHook.php'],
            ], $additionalSaml2RPConfig)),
        ]));

    }

    public function testPublicOidAuthResponse(): void
    {
        $this->_skipIfLDAPBackend('Tinebase_Exception_NotFound: User with accountLoginName = unittestpreferred not found.');

        $exIdp = SSO_Controller_ExternalIdp::getInstance()->create(new SSO_Model_ExternalIdp([
            SSO_Model_ExternalIdp::FLD_NAME => 'unittest',
            SSO_Model_ExternalIdp::FLD_CONFIG_CLASS => SSO_Model_ExIdp_OIdConfig::class,
            SSO_Model_ExternalIdp::FLD_CONFIG => [
                SSO_Model_ExIdp_OIdConfig::FLD_PROVIDER_URL => 'provider_url',
                SSO_Model_ExIdp_OIdConfig::FLD_ISSUER => 'issuer',
                SSO_Model_ExIdp_OIdConfig::FLD_CLIENT_ID => 'client_id',
                SSO_Model_ExIdp_OIdConfig::FLD_CLIENT_SECRET => 'secret',
            ],
            SSO_Model_ExternalIdp::FLD_DOMAINS => [
                [SSO_Model_ExIdpDomain::FLD_DOMAIN => 'unittest1'],
                [SSO_Model_ExIdpDomain::FLD_DOMAIN => 'unittest2'],
            ],
        ], true));

        $raii = $this->_addCleanup(function () {
            Tinebase_Auth_Factory::$unitTestInject = null;
            unset(Tinebase_Session::getSessionNamespace()->sso_idp);
            Admin_Controller_User::getInstance()->setRequestContext([]);
        });
        Tinebase_Auth_Factory::$unitTestInject = new SSO_OICAuthAdapterMock(new SSO_OICClientMock(
            authenticated: true,
            verifiedClaims: [],
            userInfo: (object)[
                'sub' => 'unittestsub',
                'email' => 'unittestemail@' . TestServer::getPrimaryMailDomain(),
                'preferred_username' => 'unittestpreferred',
            ]
        ));
        Tinebase_Session::getSessionNamespace()->sso_idp = $exIdp->getId();

        Tinebase_Core::unsetUser();
        try {
            SSO_Controller::publicOidAuthResponse();
        } catch (Tinebase_Exception_InvalidArgument){}
        Tinebase_Core::setUser($this->_originalTestUser);

        $user = Tinebase_User::getInstance()->getUserByLoginName('unittestpreferred');
        Admin_Controller_User::getInstance()->setRequestContext(['confirm' => true]);
        Admin_Controller_User::getInstance()->delete($user->getId());

        try {
            Tinebase_User::getInstance()->getUserByLoginName('unittestpreferred', Tinebase_Model_FullUser::class);
            $this->fail('account not deleted');
        } catch (Tinebase_Exception_NotFound){}

        Tinebase_Session::getSessionNamespace()->sso_idp = $exIdp->getId();

        Tinebase_Core::unsetUser();
        try {
            SSO_Controller::publicOidAuthResponse();
        } catch (Tinebase_Exception_InvalidArgument){}
        Tinebase_Core::setUser($this->_originalTestUser);
        $user = Tinebase_User::getInstance()->getUserByLoginName('unittestpreferred', Tinebase_Model_FullUser::class);
        $this->assertSame(Tinebase_Model_User::ACCOUNT_STATUS_ENABLED, $user->accountStatus);

        $raii();
    }

    /**
     * @throws Tinebase_Exception
     * @throws Zend_Session_Exception
     */
    #[\PHPUnit\Framework\Attributes\Group('needsbuild')]
    public function testSaml2LoginPage()
    {
        $this->_createSAML2Config();

        $this->createSAMLRequest();
        Tinebase_Core::unsetUser();
        Tinebase_Session::getSessionNamespace()->unsetAll();

        $response = SSO_Controller::publicSaml2RedirectRequest();
        $response->getBody()->rewind();

        $this->assertSame(200, $response->getStatusCode());
        $response = $response->getBody()->getContents();
        $this->assertStringContainsString('window.initialData={"sso":{"SAMLRequest', $response);
        $this->assertStringContainsString('},"relyingParty":{', $response);
        $this->assertStringContainsString('"label":"moodle"', $response);
        $this->assertStringContainsString('"description":"desc"', $response);
        $this->assertStringContainsString('"logo_light":"logo"', $response);
    }

    protected function createSAMLRequest()
    {
        $authNRequest = new \SAML2\AuthnRequest();
        ($issuer = new \SAML2\XML\saml\Issuer())->setValue('https://localhost:8443/auth/saml2/sp/metadata.php');
        $authNRequest->setIssuer($issuer);
        $msgStr = $authNRequest->toUnsignedXML();
        $msgStr = $msgStr->ownerDocument->saveXML($msgStr);
        $msgStr = gzdeflate($msgStr);
        $msgStr = base64_encode($msgStr);

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['QUERY_STRING'] = 'SAMLRequest='.urlencode($msgStr);
        $_SERVER['REQUEST_URI'] = 'https://localhost:8443/sso/saml2/';
        $_SERVER['SERVER_NAME'] = 'localhost';
        $_GET['SAMLRequest'] = $msgStr;

        Tinebase_Core::getContainer()->set(\Psr\Http\Message\RequestInterface::class,
            (new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/shalala?SAMLRequest=' .
                urlencode($msgStr), 'GET'))
                ->withQueryParams([
                    'SAMLRequest' => $msgStr,
                ])
        );
    }

    /**
     *
     *  both tests with different NameFormats dont run after each other. each for it self works
    public function testSaml2RedirectRequestAlreadyLoggedInPersistentIdFormat()
    {
        $this->_createSAML2Config();

        $this->createSAMLRequest();

        $response = SSO_Controller::publicSaml2RedirectRequest();
        $response->getBody()->rewind();

        $this->assertSame(200, $response->getStatusCode());
        $response = $response->getBody()->getContents();
        $this->assertSame(1, preg_match('/\<input\s+type="hidden"\s+name="SAMLResponse"\s+value="([^"]+)"/', $response, $matches));
        $this->assertNotFalse($xml = base64_decode($matches[1]));
        $this->assertStringContainsString('Format="urn:oasis:names:tc:SAML:2.0:nameid-format:persistent">' .
            Tinebase_Core::getUser()->accountEmailAddress . '</saml:NameID>', $xml);
        $this->assertStringContainsString(
            '<saml:Attribute Name="Klasse" NameFormat="urn:oasis:names:tc:SAML:2.0:attrname-format:uri"><saml:AttributeValue xsi:type="xs:string">Users</saml:AttributeValue></saml:Attribute>',
            $xml);
    }*/
    #[\PHPUnit\Framework\Attributes\Group('nogitlabciad')]

    #[\PHPUnit\Framework\Attributes\Group('nogitlabciad')]
    public function testSaml2RedirectRequestAlreadyLoggedInEmailIdFormat()
    {
        $this->_createSAML2Config([
            SSO_Model_Saml2RPConfig::FLD_NAME_ID_FORMAT => 'urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress',
        ]);

        $this->createSAMLRequest();

        $response = SSO_Controller::publicSaml2RedirectRequest();
        $response->getBody()->rewind();

        $this->assertSame(200, $response->getStatusCode());
        $response = $response->getBody()->getContents();
        $this->assertSame(1, preg_match('/\<input\s+type="hidden"\s+name="SAMLResponse"\s+value="([^"]+)"/', $response, $matches));
        $this->assertNotFalse($xml = base64_decode($matches[1]));
        $this->assertStringContainsString('Format="urn:oasis:names:tc:SAML:1.1:nameid-format:emailAddress">' .
            Tinebase_Core::getUser()->accountEmailAddress . '</saml:NameID>', $xml);
        $this->assertStringContainsString(
            '<saml:Attribute Name="Klasse" NameFormat="urn:oasis:names:tc:SAML:2.0:attrname-format:uri"><saml:AttributeValue xsi:type="xs:string">Users</saml:AttributeValue></saml:Attribute>',
            $xml);
    }

    public function testGetIdToken(): void
    {
        $email = 'unittest@something.tld';
        $idToken = SSO_Controller::getOpenIdConnectServer()->getIdToken(new Tinebase_Model_FullUser([
            'accountId' => Tinebase_Core::getUser()->getId(),
            'accountEmailAddress' => $email,
        ], true), 'azp');
        $tokenParts = explode('.', $idToken);
        $jwt = json_decode(base64_decode($tokenParts[1]), true);

        $this->assertSame('azp', $jwt['azp'] ?? null);
        $this->assertSame(Tinebase_Core::getUser()->getId(), $jwt['sub']);
        $this->assertSame($email, $jwt['email']);
    }

    /**
     * the discovery document names only what the server supports
     */
    public function testWellKnownOpenIdConfiguration(): void
    {
        $response = SSO_Controller::publicGetWellKnownOpenIdConfiguration();
        $this->assertSame(200, $response->getStatusCode());
        $response->getBody()->rewind();
        $config = json_decode($response->getBody()->getContents(), true);

        $serverUrl = rtrim(Tinebase_Core::getUrl(), '/');
        $this->assertSame(SSO_Controller::getOAuthIssuer(), $config['issuer'] ?? null);
        $this->assertSame($serverUrl . '/sso/oauth2/token', $config['token_endpoint'] ?? null);
        $this->assertSame($serverUrl . '/sso/oauth2/device/auth', $config['device_authorization_endpoint'] ?? null);
        $this->assertArrayNotHasKey('registration_endpoint', $config);
        $this->assertSame(['client_secret_basic', 'client_secret_post'],
            $config['token_endpoint_auth_methods_supported'] ?? null);
        $this->assertArrayNotHasKey('token_endpoint_auth_signing_alg_values_supported', $config);
    }

    public function testOIUserInfoWithoutValidAccessToken(): void
    {
        foreach ([
            'no Authorization header' => [null, 'Bearer'],
            'invalid access token' => ['Bearer invalid', 'Bearer error="invalid_token"'],
        ] as $case => [$authorization, $wwwAuthenticate]) {
            $request = new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/shalala', 'GET');
            if ($authorization) {
                $request = $request->withHeader('Authorization', $authorization);
            }
            Tinebase_Core::getContainer()->set(\Psr\Http\Message\RequestInterface::class, $request);

            $response = SSO_Controller::publicOIUserInfo();

            $this->assertSame(401, $response->getStatusCode(), $case);
            $this->assertSame($wwwAuthenticate, $response->getHeaderLine('WWW-Authenticate'), $case);
            $this->assertSame('no-store', $response->getHeaderLine('Cache-Control'), $case);
            $stream = $response->getBody();
            $stream->rewind();
            $this->assertSame('access_denied', json_decode($stream->getContents(), true)['error'] ?? null, $case);
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('needsbuild')]
    public function testOAuthDeviceTokenCall()
    {
        $clientId = 'unittest';
        /*$relyingParty = */SSO_Controller_RelyingParty::getInstance()->create(new SSO_Model_RelyingParty([
            SSO_Model_RelyingParty::FLD_NAME => $clientId,
            SSO_Model_RelyingParty::FLD_LABEL => 'unittest label',
            SSO_Model_RelyingParty::FLD_CONFIG_CLASS => SSO_Model_OAuthOIdRPConfig::class,
            SSO_Model_RelyingParty::FLD_CONFIG => new SSO_Model_OAuthOIdRPConfig([
                SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS   => ['https://unittest.test/uri'],
                SSO_Model_OAuthOIdRPConfig::FLD_SECRET          => 'unittest',
                SSO_Model_OAuthOIdRPConfig::FLD_IS_CONFIDENTIAL => true,
                SSO_Model_OAuthOIdRPConfig::FLD_OAUTH2_GRANTS   => new Tinebase_Record_RecordSet(SSO_Model_OAuthGrant::class, [[
                    SSO_Model_OAuthGrant::FLD_GRANT => SSO_Config::OAUTH2_GRANTS_DEVICE_CODE,
                ]]),
            ]),
        ]));

        Tinebase_Core::getContainer()->set(\Psr\Http\Message\RequestInterface::class,
            (new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/sso/oauth2/device/auth', 'POST'))
                ->withParsedBody([
                    'client_id' => $clientId,
                ])
        );

        Tinebase_Core::unsetUser();
        $coreSession = Tinebase_Session::getSessionNamespace();
        if (isset($coreSession->currentAccount)) {
            unset($coreSession->currentAccount);
        }

        $response = SSO_Controller::publicOAuthDeviceAuth();
        $response->getBody()->rewind();
        $body = $response->getBody()->getContents();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertIsArray($body = json_decode($body, true));
        $this->assertArrayHasKey('device_code', $body);
        $deviceCode = $body['device_code'];
        $this->assertArrayHasKey('user_code', $body);
        $userCode = $body['user_code'];

        Tinebase_Core::getContainer()->set(\Psr\Http\Message\RequestInterface::class,
            (new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/sso/oauth2/token', 'POST'))
                ->withParsedBody([
                    'client_id' => $clientId,
                    'client_secret' => 'unittest',
                    'device_code' => $deviceCode,
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:device_code',
                ])
        );

        $response = SSO_Controller::publicToken();
        $this->assertSame(400, $response->getStatusCode());
        $response->getBody()->rewind();
        $body = $response->getBody()->getContents();
        $this->assertIsArray($body = json_decode($body, true));
        $this->assertArrayHasKey('error', $body);
        $this->assertSame('authorization_pending', $body['error']);

        // publicToken sets anonymous user - a user without the right manage_sso approves the device
        Tinebase_Core::setUser($this->_getPersona('sclever'));
        Tinebase_Core::getContainer()->set(\Psr\Http\Message\RequestInterface::class,
            (new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/sso/oauth2/device/user/' . $userCode, 'POST'))
                ->withParsedBody([
                    'confirmed' => 1,
                ])
        );

        SSO_Controller::publicOAuthDeviceUser($userCode);

        $tokenRequest = function (array $credentials) use ($deviceCode): \Psr\Http\Message\ResponseInterface {
            Tinebase_Core::getContainer()->set(\Psr\Http\Message\RequestInterface::class,
                (new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/sso/oauth2/token', 'POST'))
                    ->withParsedBody($credentials + [
                        'device_code' => $deviceCode,
                        'grant_type' => 'urn:ietf:params:oauth:grant-type:device_code',
                    ])
            );
            $response = SSO_Controller::publicToken();
            $response->getBody()->rewind();
            return $response;
        };

        // a confidential client without its secret is rejected
        $response = $tokenRequest(['client_id' => $clientId]);
        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame('invalid_client', json_decode($response->getBody()->getContents(), true)['error'] ?? null);

        $response = $tokenRequest(['client_id' => $clientId, 'client_secret' => 'unittest']);
        $this->assertSame(200, $response->getStatusCode());
        $body = $response->getBody()->getContents();
        $bodyDecoded = json_decode($body, true);
        $this->assertIsArray($bodyDecoded, $body);
        $this->assertArrayHasKey('access_token', $bodyDecoded);
        $this->assertArrayHasKey('id_token', $bodyDecoded);

        // the device code is redeemed only once
        $response = $tokenRequest(['client_id' => $clientId, 'client_secret' => 'unittest']);
        $this->assertSame(400, $response->getStatusCode());
        $this->assertSame('access_denied', json_decode($response->getBody()->getContents(), true)['error'] ?? null);
    }

    /**
     * the token endpoint authenticates the client of a device code and redeems a device code only once - a
     * confidential client with its secret, a public one with its client_id
     */
    public function testOAuthDeviceTokenClientAuthentication(): void
    {
        // without is_confidential a relying party is confidential (Tinebase_Record_Filter_NotSetDefault)
        $createRp = fn(string $name, array $config = []) => SSO_Controller_RelyingParty::getInstance()->create(
            new SSO_Model_RelyingParty([
                SSO_Model_RelyingParty::FLD_NAME => $name,
                SSO_Model_RelyingParty::FLD_CONFIG_CLASS => SSO_Model_OAuthOIdRPConfig::class,
                SSO_Model_RelyingParty::FLD_CONFIG => new SSO_Model_OAuthOIdRPConfig($config + [
                    SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS => ['https://unittest.test/uri'],
                    SSO_Model_OAuthOIdRPConfig::FLD_SECRET => $name . 'secret',
                    SSO_Model_OAuthOIdRPConfig::FLD_OAUTH2_GRANTS => new Tinebase_Record_RecordSet(
                        SSO_Model_OAuthGrant::class,
                        [[SSO_Model_OAuthGrant::FLD_GRANT => SSO_Config::OAUTH2_GRANTS_DEVICE_CODE]]
                    ),
                ]),
            ])
        );
        $confidentialRp = $createRp('unittestconfidential');
        $this->assertTrue($confidentialRp->{SSO_Model_RelyingParty::FLD_CONFIG}
            ->{SSO_Model_OAuthOIdRPConfig::FLD_IS_CONFIDENTIAL});
        $createRp('unittestother');
        $publicRp = $createRp('unittestpublic', [
            SSO_Model_OAuthOIdRPConfig::FLD_IS_CONFIDENTIAL => false,
            SSO_Model_OAuthOIdRPConfig::FLD_SECRET => null,
        ]);

        $approver = $this->_getPersona('sclever');
        $approvedDeviceCode = fn(SSO_Model_RelyingParty $rp) => SSO_Controller_OAuthDeviceCode::getInstance()
            ->createWithoutRightCheck(new SSO_Model_OAuthDeviceCode([
                SSO_Model_OAuthDeviceCode::FLD_RELYING_PARTY_ID => $rp->getId(),
                SSO_Model_OAuthDeviceCode::FLD_VALID_UNTIL => Tinebase_DateTime::now()->addMinute(3),
                SSO_Model_OAuthDeviceCode::FLD_USER_CODE => strtoupper(Tinebase_Record_Abstract::generateUID(5)
                    . '-' . Tinebase_Record_Abstract::generateUID(5)),
                SSO_Model_OAuthDeviceCode::FLD_APPROVED_BY => $approver->getId(),
            ]))->getId();

        $tokenRequest = function (array $body): array {
            Tinebase_Core::getContainer()->set(\Psr\Http\Message\RequestInterface::class,
                (new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/sso/oauth2/token', 'POST'))
                    ->withParsedBody($body + ['grant_type' => 'urn:ietf:params:oauth:grant-type:device_code'])
            );
            $response = SSO_Controller::publicToken();
            Tinebase_Core::setUser($this->_originalTestUser); // publicToken sets the anonymous user
            $response->getBody()->rewind();
            return [$response->getStatusCode(), json_decode($response->getBody()->getContents(), true)];
        };

        $deviceCode = $approvedDeviceCode($confidentialRp);
        foreach ([
            'no secret' => ['client_id' => 'unittestconfidential'],
            'wrong secret' => ['client_id' => 'unittestconfidential', 'client_secret' => 'wrong'],
            'secret of another client' => ['client_id' => 'unittestconfidential', 'client_secret' => 'unittestothersecret'],
            'unknown client' => ['client_id' => 'unittestunknown', 'client_secret' => 'unittestconfidentialsecret'],
        ] as $case => $credentials) {
            [$status, $result] = $tokenRequest($credentials + ['device_code' => $deviceCode]);
            $this->assertSame(401, $status, $case);
            $this->assertSame('invalid_client', $result['error'] ?? null, $case);
        }

        [$status, $result] = $tokenRequest(['client_id' => 'unittestother', 'client_secret' => 'unittestothersecret',
            'device_code' => $deviceCode]);
        $this->assertSame(400, $status, 'device code of another client');
        $this->assertSame('invalid_grant', $result['error'] ?? null);

        $credentials = ['client_id' => 'unittestconfidential', 'client_secret' => 'unittestconfidentialsecret',
            'device_code' => $deviceCode];
        [$status, $result] = $tokenRequest($credentials);
        $this->assertSame(200, $status, print_r($result, true));
        $this->assertArrayHasKey('access_token', $result);
        $idToken = json_decode(base64_decode(strtr(explode('.', $result['id_token'])[1], '-_', '+/')), true);
        $this->assertSame($approver->getId(), $idToken['sub'] ?? null);

        [$status, $result] = $tokenRequest($credentials);
        $this->assertSame(400, $status, 'the device code is redeemed only once');
        $this->assertSame('access_denied', $result['error'] ?? null);

        // a public client: its client_id, no secret
        $this->assertFalse($publicRp->{SSO_Model_RelyingParty::FLD_CONFIG}
            ->{SSO_Model_OAuthOIdRPConfig::FLD_IS_CONFIDENTIAL});
        [$status, $result] = $tokenRequest(['client_id' => 'unittestpublic',
            'device_code' => $approvedDeviceCode($publicRp)]);
        $this->assertSame(200, $status, print_r($result, true));
        $this->assertArrayHasKey('access_token', $result);
    }

    /**
     * the auth codes are encrypted with a random key of the instance and bound server side to user and client
     */
    public function testOAuthAuthCodeEncryptionKeyAndBinding(): void
    {
        $redirectUri = 'https://unittest.test/uri';
        $relyingParty = SSO_Controller_RelyingParty::getInstance()->create(new SSO_Model_RelyingParty([
            SSO_Model_RelyingParty::FLD_NAME => 'unittest',
            SSO_Model_RelyingParty::FLD_CONFIG_CLASS => SSO_Model_OAuthOIdRPConfig::class,
            SSO_Model_RelyingParty::FLD_CONFIG => new SSO_Model_OAuthOIdRPConfig([
                SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS => [$redirectUri],
                SSO_Model_OAuthOIdRPConfig::FLD_SECRET => 'unittest',
            ]),
        ]));
        $sclever = $this->_getPersona('sclever');

        Tinebase_Core::getContainer()->set(\Psr\Http\Message\RequestInterface::class,
            (new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/shalala', 'GET'))
                ->withQueryParams([
                    'response_type' => 'code',
                    'scope' => 'openid profile email',
                    'client_id' => $relyingParty->{SSO_Model_RelyingParty::FLD_NAME},
                    'state' => 'af0ifjsldkj',
                    'nonce' => 'nonce',
                    'redirect_uri' => $redirectUri,
                ])
        );
        Tinebase_Core::setUser($sclever);
        $response = SSO_Controller::publicAuthorize();
        Tinebase_Core::setUser($this->_originalTestUser);
        $this->assertSame(302, $response->getStatusCode());
        $this->assertTrue((bool)preg_match('/code=([^&]+)/', $response->getHeader('Location')[0], $m));
        $code = $m[1];

        $tokenRequest = function (string $code) use ($relyingParty, $redirectUri): array {
            Tinebase_Core::getContainer()->set(\Psr\Http\Message\RequestInterface::class,
                (new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/shalala', 'POST'))
                    ->withParsedBody([
                        'grant_type' => 'authorization_code',
                        'code' => $code,
                        'client_id' => $relyingParty->{SSO_Model_RelyingParty::FLD_NAME},
                        'client_secret' => 'unittest',
                        'redirect_uri' => $redirectUri,
                    ])
            );
            $response = SSO_Controller::publicToken();
            Tinebase_Core::setUser($this->_originalTestUser); // publicToken sets the anonymous user
            $response->getBody()->rewind();
            return [$response->getStatusCode(), json_decode($response->getBody()->getContents(), true)];
        };

        // the encryption key is random and kept in the config - not derived from the signing keys
        $key = SSO_Controller::getOAuth2EncryptionKey();
        $this->assertSame($key->saveToAsciiSafeString(),
            SSO_Config::getInstance()->{SSO_Config::OAUTH2_ENCRYPTION_KEY});
        $payload = json_decode(\Defuse\Crypto\Crypto::decrypt($code, $key), true);
        $this->assertSame($sclever->getId(), $payload['user_id'] ?? null);
        try {
            \Defuse\Crypto\Crypto::decryptWithPassword($code, SSO_Controller::getActiveOAuth2Key()['publickey']);
            $this->fail('the auth code must not be encrypted with the path of the public key');
        } catch (\Defuse\Crypto\Exception\WrongKeyOrModifiedCiphertextException) {
        }

        // even with the key, the code can not be redeemed for another user
        $payload['user_id'] = $this->_originalTestUser->getId();
        [$status, $result] = $tokenRequest(\Defuse\Crypto\Crypto::encrypt(json_encode($payload), $key));
        $this->assertSame(400, $status, print_r($result, true));
        $this->assertSame('invalid_grant', $result['error'] ?? null);

        [$status, $result] = $tokenRequest($code);
        $this->assertSame(200, $status, print_r($result, true));
        $idToken = json_decode(base64_decode(strtr(explode('.', $result['id_token'])[1], '-_', '+/')), true);
        $this->assertSame($sclever->getId(), $idToken['sub'] ?? null);
    }

    /**
     * PKCE (RFC 7636): a public relying party (without secret) gets a code only with a code challenge, the method S256
     * (plain only if the config allows it) - and the code only with the code verifier
     */
    public function testOAuthPkcePublicClient(): void
    {
        $redirectUri = 'https://unittest.test/uri';
        $relyingParty = SSO_Controller_RelyingParty::getInstance()->create(new SSO_Model_RelyingParty([
            SSO_Model_RelyingParty::FLD_NAME => 'unittestpublic',
            SSO_Model_RelyingParty::FLD_CONFIG_CLASS => SSO_Model_OAuthOIdRPConfig::class,
            SSO_Model_RelyingParty::FLD_CONFIG => new SSO_Model_OAuthOIdRPConfig([
                SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS => [$redirectUri],
                SSO_Model_OAuthOIdRPConfig::FLD_IS_CONFIDENTIAL => false,
            ]),
        ]));
        $verifier = bin2hex(random_bytes(32)); // RFC 7636 4.1: 43 - 128 characters
        $s256 = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $authorize = function (array $query) use ($relyingParty, $redirectUri): ?string {
            Tinebase_Core::getContainer()->set(
                \Psr\Http\Message\RequestInterface::class,
                (new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/shalala', 'GET'))
                    ->withQueryParams([
                        'response_type' => 'code',
                        'scope' => 'openid profile email',
                        'client_id' => $relyingParty->{SSO_Model_RelyingParty::FLD_NAME},
                        'state' => 'af0ifjsldkj',
                        'nonce' => 'nonce',
                        'redirect_uri' => $redirectUri,
                    ] + $query)
            );
            $response = SSO_Controller::publicAuthorize();
            if (302 !== $response->getStatusCode()) {
                $this->assertFalse($response->hasHeader('Location'));
                return null;
            }
            $this->assertTrue((bool)preg_match('/code=([^&]+)/', $response->getHeader('Location')[0], $m));
            return $m[1];
        };
        $tokenRequest = function (string $code, array $body) use ($relyingParty, $redirectUri): array {
            Tinebase_Core::getContainer()->set(
                \Psr\Http\Message\RequestInterface::class,
                (new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/shalala', 'POST'))
                    ->withParsedBody([
                        'grant_type' => 'authorization_code',
                        'code' => $code,
                        'client_id' => $relyingParty->{SSO_Model_RelyingParty::FLD_NAME},
                        'redirect_uri' => $redirectUri,
                    ] + $body)
            );
            try {
                $response = SSO_Controller::publicToken();
            } finally {
                Tinebase_Core::setUser($this->_originalTestUser); // publicToken sets the anonymous user
            }
            $response->getBody()->rewind();
            return [$response->getStatusCode(), json_decode($response->getBody()->getContents(), true)];
        };

        $this->assertNull($authorize([]), 'a public relying party needs a code challenge');
        // plain: explicit, and the default of RFC 7636 4.3 without code_challenge_method
        $this->assertNull($authorize(['code_challenge' => $verifier, 'code_challenge_method' => 'plain']));
        $this->assertNull($authorize(['code_challenge' => $verifier]));

        $code = $authorize(['code_challenge' => $s256, 'code_challenge_method' => 'S256']);
        $this->assertNotNull($code);
        [$status, $result] = $tokenRequest($code, []);
        $this->assertSame(400, $status, print_r($result, true));
        [$status, $result] = $tokenRequest($code, ['code_verifier' => $verifier . 'x']);
        $this->assertSame(400, $status, print_r($result, true));
        [$status, $result] = $tokenRequest($code, ['code_verifier' => $verifier]);
        $this->assertSame(200, $status, print_r($result, true));
        $this->assertArrayHasKey('id_token', $result);

        $config = json_decode((string)SSO_Controller::publicGetWellKnownOpenIdConfiguration()->getBody(), true);
        $this->assertSame(['S256'], $config['code_challenge_methods_supported'] ?? null);

        SSO_Config::getInstance()->set(SSO_Config::PKCE_PLAIN_ALLOWED, true);
        try {
            $code = $authorize(['code_challenge' => $verifier, 'code_challenge_method' => 'plain']);
            $this->assertNotNull($code);
            [$status, $result] = $tokenRequest($code, ['code_verifier' => $verifier]);
            $this->assertSame(200, $status, print_r($result, true));
            $config = json_decode((string)SSO_Controller::publicGetWellKnownOpenIdConfiguration()->getBody(), true);
            $this->assertSame(['S256', 'plain'], $config['code_challenge_methods_supported'] ?? null);
        } finally {
            SSO_Config::getInstance()->delete(SSO_Config::PKCE_PLAIN_ALLOWED);
        }
    }

    /**
     * testOAuthGetLoginMask
     */
    #[\PHPUnit\Framework\Attributes\Group('needsbuild')]
    public function testOAuthGetLoginMask()
    {
        $relyingParty = SSO_Controller_RelyingParty::getInstance()->create(new SSO_Model_RelyingParty([
            SSO_Model_RelyingParty::FLD_NAME => 'unittest',
            SSO_Model_RelyingParty::FLD_LABEL => 'unittest label',
            SSO_Model_RelyingParty::FLD_CONFIG_CLASS => SSO_Model_OAuthOIdRPConfig::class,
            SSO_Model_RelyingParty::FLD_CONFIG => new SSO_Model_OAuthOIdRPConfig([
                SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS   => ['https://unittest.test/uri'],
                SSO_Model_OAuthOIdRPConfig::FLD_SECRET          => 'unittest',
                SSO_Model_OAuthOIdRPConfig::FLD_IS_CONFIDENTIAL => true,
            ]),
        ]));

        Tinebase_Core::getContainer()->set(\Psr\Http\Message\RequestInterface::class,
            (new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/shalala?response_type=code' .
                '&scope=openid%20profile%20email' .
                '&client_id=' . urlencode($relyingParty->{SSO_Model_RelyingParty::FLD_NAME}) .
                '&state=af0ifjsldkj' .
                '&nonce=nonce' .
                '&redirect_uri=' . urlencode($relyingParty->{SSO_Model_RelyingParty::FLD_CONFIG}->{SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS}[0]), 'GET'))
            ->withQueryParams([
                'response_type' => 'code',
                'scope' => 'openid profile email',
                'client_id' => $relyingParty->{SSO_Model_RelyingParty::FLD_NAME},
                'state' => 'af0ifjsldkj',
                'nonce' => 'nonce',
                'redirect_uri' => $relyingParty->{SSO_Model_RelyingParty::FLD_CONFIG}->{SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS}[0]
            ])
        );

        Tinebase_Core::unsetUser();
        $coreSession = Tinebase_Session::getSessionNamespace();
        if (isset($coreSession->currentAccount)) {
            unset($coreSession->currentAccount);
        }

        $response = SSO_Controller::publicAuthorize();
        $response->getBody()->rewind();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('"label":"'. $relyingParty->{SSO_Model_RelyingParty::FLD_LABEL}, $response->getBody()->getContents());
    }

    public function testOAuthPostLoginMask()
    {
        $relyingParty = SSO_Controller_RelyingParty::getInstance()->create(new SSO_Model_RelyingParty([
            SSO_Model_RelyingParty::FLD_NAME => 'unittest',
            SSO_Model_RelyingParty::FLD_CONFIG_CLASS => SSO_Model_OAuthOIdRPConfig::class,
            SSO_Model_RelyingParty::FLD_CONFIG => new SSO_Model_OAuthOIdRPConfig([
                SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS   => ['https://unittest.test/uri'],
                SSO_Model_OAuthOIdRPConfig::FLD_SECRET          => 'unittest',
                SSO_Model_OAuthOIdRPConfig::FLD_IS_CONFIDENTIAL => true,
            ]),
        ]));

        Tinebase_Core::getContainer()->set(\Psr\Http\Message\RequestInterface::class,
            (new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/shalala?response_type=code' .
                '&scope=openid%20profile%20email' .
                '&client_id=' . urlencode($relyingParty->{SSO_Model_RelyingParty::FLD_NAME}) .
                '&state=af0ifjsldkj' .
                '&nonce=nonce' .
                '&redirect_uri=' . urlencode($relyingParty->{SSO_Model_RelyingParty::FLD_CONFIG}->{SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS}[0]), 'POST'))
                ->withQueryParams([
                    'response_type' => 'code',
                    'scope' => 'openid profile email',
                    'client_id' => $relyingParty->{SSO_Model_RelyingParty::FLD_NAME},
                    'state' => 'af0ifjsldkj',
                    'nonce' => 'nonce',
                    'redirect_uri' => $relyingParty->{SSO_Model_RelyingParty::FLD_CONFIG}->{SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS}[0],
                ])->withParsedBody([
                    'username' => TestServer::getInstance()->getTestCredentials()['username'],
                    'password' => TestServer::getInstance()->getTestCredentials()['password'],
                ])
        );

        Tinebase_Auth::getInstance()->setBackend();
        Tinebase_Core::unsetUser();
        $coreSession = Tinebase_Session::getSessionNamespace();
        if (isset($coreSession->currentAccount)) {
            unset($coreSession->currentAccount);
        }

        $response = SSO_Controller::publicAuthorize();
        $this->assertSame(302, $response->getStatusCode());
    }

    public function testOAuthAutoAuth()
    {
        $this->_testOAuthAutoAuth($this->_originalTestUser);
    }

    /**
     * the SSO server reads the relying party and writes the token records on behalf of the user
     */
    public function testOAuthAutoAuthWithoutManageSsoRight(): void
    {
        $sclever = $this->_getPersona('sclever');
        $this->assertFalse($sclever->hasRight(Admin_Config::APP_NAME, Admin_Acl_Rights::MANAGE_SSO));
        $this->_testOAuthAutoAuth($sclever);
    }

    protected function _testOAuthAutoAuth(Tinebase_Model_FullUser $user): void
    {
        try {
            $relyingParty = SSO_Controller_RelyingParty::getInstance()->create(new SSO_Model_RelyingParty([
                SSO_Model_RelyingParty::FLD_NAME => 'unittest',
                SSO_Model_RelyingParty::FLD_CONFIG_CLASS => SSO_Model_OAuthOIdRPConfig::class,
                SSO_Model_RelyingParty::FLD_CONFIG => new SSO_Model_OAuthOIdRPConfig([
                    SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS => ['https://unittest.test/uri'],
                    SSO_Model_OAuthOIdRPConfig::FLD_SECRET => 'unittest',
                ]),
            ]));
        } catch (Tinebase_Exception_AccessDenied $tead) {
            if (Tinebase_Core::isLogLevel(Zend_Log::NOTICE)) {
                Tinebase_Core::getLogger()->notice(__METHOD__ . '::' . __LINE__
                    . ' ' . $tead->getMessage());
            }
            self::markTestSkipped('Access denied on SSO app');
        }

        $this->assertTrue($relyingParty->{SSO_Model_RelyingParty::FLD_CONFIG}->{SSO_Model_OAuthOIdRPConfig::FLD_IS_CONFIDENTIAL});

        Tinebase_Core::getContainer()->set(\Psr\Http\Message\RequestInterface::class,
            (new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/shalala?response_type=code' .
                '&scope=openid%20profile%20email' .
                '&client_id=' . urlencode($relyingParty->{SSO_Model_RelyingParty::FLD_NAME}) .
                '&state=af0ifjsldkj' .
                '&nonce=nonce' .
                '&redirect_uri=' . urlencode($relyingParty->{SSO_Model_RelyingParty::FLD_CONFIG}->{SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS}[0]), 'GET'))
                ->withQueryParams([
                    'response_type' => 'code',
                    'scope' => 'openid profile email',
                    //'claims' => json_encode(['groups']),
                    'client_id' => $relyingParty->{SSO_Model_RelyingParty::FLD_NAME},
                    'state' => 'af0ifjsldkj',
                    'nonce' => 'nonce',
                    'redirect_uri' => $relyingParty->{SSO_Model_RelyingParty::FLD_CONFIG}->{SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS}[0]
                ])
        );

        Tinebase_Core::setUser($user);
        $response = SSO_Controller::publicAuthorize();
        $this->assertSame(302, $response->getStatusCode());
        $header = $response->getHeader('Location');
        $this->assertIsArray($header);
        $this->assertCount(1, $header);
        $this->assertStringContainsString('&state=af0ifjsldkj', $header[0]);
        $this->assertStringStartsWith($relyingParty->{SSO_Model_RelyingParty::FLD_CONFIG}->{SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS}[0] . '?', $header[0]);
        $this->assertTrue((bool)preg_match('/code=([^&]+)/', $header[0], $m), 'can not pregmatch code in redirect url');

        Tinebase_Core::getContainer()->set(\Psr\Http\Message\RequestInterface::class,
            (new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/shalala', 'GET'))
                ->withParsedBody([
                    'grant_type' => 'authorization_code',
                    'scope' => 'openid profile email',
                    //'claims' => ['groups'],
                    'code' => $m[1],
                    'client_id' => $relyingParty->{SSO_Model_RelyingParty::FLD_NAME},
                    'client_secret' => 'unittest',
                    'redirect_uri' => $relyingParty->{SSO_Model_RelyingParty::FLD_CONFIG}->{SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS}[0],
                ])
        );

        $response = SSO_Controller::publicToken();
        $this->assertSame(200, $response->getStatusCode());
        $stream = $response->getBody();
        $stream->rewind();
        $this->assertIsArray($response = json_decode($stream->getContents(), true));
        $this->assertArrayHasKey('id_token', $response);
        $components = explode('.', $response['id_token']);
        $claims = json_decode(base64_decode($components[1]), true);

        $this->assertArrayHasKey('groups', $claims);
        $claimGroups = $claims['groups'];
        sort($claimGroups);
        $groups = Tinebase_Group::getInstance()->getMultiple(Tinebase_Group::getInstance()->getGroupMemberships($user->getId()))->name;
        sort($groups);
        $this->assertSame($groups, $claimGroups);


        Tinebase_Core::getContainer()->set(\Psr\Http\Message\RequestInterface::class,
            (new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/shalala', 'GET'))
                ->withHeader('Authorization', 'Bearer ' . $response['id_token'])
        );

        $response = SSO_Controller::publicOIUserInfo();
        $this->assertSame(200, $response->getStatusCode());
        $stream = $response->getBody();
        $stream->rewind();
        $response = $stream->getContents();
        $this->assertStringContainsString('"sub":"' . $user->getId() . '"', $response);
        $this->assertStringContainsString('"groups":["', $response);
    }

    /**
     * authorization with the existing session of a login 5 minutes ago (password only)
     */
    public function testOAuthIdTokenOfExistingSession(): void
    {
        $relyingParty = $this->_createConfidentialOAuthRelyingParty();
        $authTime = time() - 300;
        Tinebase_Session::getSessionNamespace()->{Tinebase_Controller::SESSION_LOGIN_CONTEXT} = [
            'auth_time' => $authTime,
            'amr' => ['pwd'],
            'mfa' => false,
        ];

        $idToken = $this->_getIdTokenOfCodeFlow($relyingParty);

        $this->assertSame($authTime, $idToken['claims']['auth_time'],
            'auth_time must be the time of the login, not of the authorization');
        $this->assertSame(['pwd'], $idToken['claims']['amr']);
        $this->assertArrayNotHasKey('acr', $idToken['claims']);
        $this->assertArrayNotHasKey('sub', $idToken['header'], 'sub is a claim, not a JWS header parameter');
        $this->assertSame($this->_originalTestUser->getId(), $idToken['claims']['sub']);
        $this->assertSame($this->_originalTestUser->accountEmailAddress, $idToken['claims']['email'],
            'scope email: the email address must be in the ID token, too');
        $this->assertTrue($idToken['claims']['email_verified']);
    }

    public function testOAuthIdTokenOfLoginWithTOTP(): void
    {
        $relyingParty = $this->_createConfidentialOAuthRelyingParty();
        $totp = $this->_prepTOTP();
        $credentials = TestServer::getInstance()->getTestCredentials();
        $loginTime = time();

        $idToken = $this->_getIdTokenOfCodeFlow($relyingParty, [
            'username' => $credentials['username'],
            'password' => $credentials['password'],
            'MFAUserConfigId' => $this->_originalTestUser->mfa_configs->getFirstRecord()->getId(),
            'MFAPassword' => $totp->now(),
        ]);

        $this->assertSame(['pwd', 'otp', 'mfa'], $idToken['claims']['amr']);
        $this->assertSame(SSO_Controller::OIDC_ACR_MFA, $idToken['claims']['acr']);
        $this->assertGreaterThanOrEqual($loginTime, $idToken['claims']['auth_time']);
    }

    /**
     * a client in a network of mfa_bypass_netmasks logs in without the second factor of the login area: only pwd,
     * no acr
     */
    public function testOAuthIdTokenOfLoginWithMFABypass(): void
    {
        $relyingParty = $this->_createConfidentialOAuthRelyingParty();
        $this->_prepTOTP();
        $credentials = TestServer::getInstance()->getTestCredentials();
        $loginData = [
            'username' => $credentials['username'],
            'password' => $credentials['password'],
        ];

        $oldRealIp = $_SERVER['HTTP_X_REAL_IP'] ?? null;
        $_SERVER['HTTP_X_REAL_IP'] = '192.0.2.10';
        try {
            // outside of the bypass network the login area needs the second factor: no code
            $response = $this->_authorize($relyingParty, $loginData);
            $this->assertFalse($response->hasHeader('Location'), 'no code without the second factor');

            Tinebase_Config::getInstance()->set(Tinebase_Config::MFA_BYPASS_NETMASKS, ['192.0.2.0/24']);
            $idToken = $this->_getIdTokenOfCode($relyingParty, $this->_authorize($relyingParty, $loginData));
        } finally {
            Tinebase_Config::getInstance()->delete(Tinebase_Config::MFA_BYPASS_NETMASKS);
            if (null === $oldRealIp) {
                unset($_SERVER['HTTP_X_REAL_IP']);
            } else {
                $_SERVER['HTTP_X_REAL_IP'] = $oldRealIp;
            }
        }

        $this->assertSame(['pwd'], $idToken['claims']['amr']);
        $this->assertArrayNotHasKey('acr', $idToken['claims']);
    }

    /**
     * device code grant (RFC 8628): the ID token has auth_time and amr / acr of the login that approved the device code,
     * although the token request of the device has no session of the user
     */
    public function testOAuthDeviceCodeIdTokenOfApprovingLogin(): void
    {
        $relyingParty = $this->_createConfidentialOAuthRelyingParty(SSO_Config::OAUTH2_GRANTS_DEVICE_CODE);
        $authTime = time() - 300;
        Tinebase_Session::getSessionNamespace()->{Tinebase_Controller::SESSION_LOGIN_CONTEXT} = [
            'auth_time' => $authTime,
            'amr' => ['pwd', 'otp', 'mfa'],
            'mfa' => true,
        ];

        $idToken = $this->_getIdTokenOfDeviceFlow($relyingParty);

        $this->assertSame($authTime, $idToken['claims']['auth_time'],
            'auth_time must be the time of the login that approved the device code, not of the token');
        $this->assertSame(['pwd', 'otp', 'mfa'], $idToken['claims']['amr']);
        $this->assertSame(SSO_Controller::OIDC_ACR_MFA, $idToken['claims']['acr']);

        // a login with a PIN: no mfa
        Tinebase_Session::getSessionNamespace()->{Tinebase_Controller::SESSION_LOGIN_CONTEXT} = [
            'auth_time' => $authTime,
            'amr' => ['pwd', 'pin'],
            'mfa' => false,
        ];
        $idToken = $this->_getIdTokenOfDeviceFlow($relyingParty);
        $this->assertSame(['pwd', 'pin'], $idToken['claims']['amr']);
        $this->assertArrayNotHasKey('acr', $idToken['claims']);

        // a session without login context (e.g. from before the update): the time of the token, no amr / acr
        unset(Tinebase_Session::getSessionNamespace()->{Tinebase_Controller::SESSION_LOGIN_CONTEXT});
        $tokenTime = time();
        $idToken = $this->_getIdTokenOfDeviceFlow($relyingParty);
        $this->assertGreaterThanOrEqual($tokenTime, $idToken['claims']['auth_time']);
        $this->assertArrayNotHasKey('amr', $idToken['claims']);
        $this->assertArrayNotHasKey('acr', $idToken['claims']);
    }

    /**
     * a PIN is a second knowledge factor: no mfa
     */
    public function testOAuthIdTokenOfLoginWithPin(): void
    {
        $relyingParty = $this->_createConfidentialOAuthRelyingParty();
        $this->_prepPinLogin();
        $credentials = TestServer::getInstance()->getTestCredentials();

        $idToken = $this->_getIdTokenOfCodeFlow($relyingParty, [
            'username' => $credentials['username'],
            'password' => $credentials['password'],
            'MFAUserConfigId' => 'userpin',
            'MFAPassword' => '123456',
        ]);

        $this->assertSame(['pwd', 'pin'], $idToken['claims']['amr']);
        $this->assertArrayNotHasKey('acr', $idToken['claims']);
    }

    /**
     * prompt=login (OIDC Core 1.0, 3.1.2.1): the session of an earlier login doesn't count, the user logs in again,
     * also with the second factor. Until that is done, the session keeps its user, its login and its unlocked login
     * area (the other tabs of the session go on working if the user cancels).
     */
    public function testOAuthPromptLogin(): void
    {
        $relyingParty = $this->_createConfidentialOAuthRelyingParty();
        $authTime = $this->_prepPinSession();
        $credentials = TestServer::getInstance()->getTestCredentials();
        $query = ['prompt' => 'login'];

        $this->_assertLoginPage($this->_authorize($relyingParty, query: $query));

        $login = ['username' => $credentials['username'], 'password' => $credentials['password']];
        $this->_assertLoginFailure(630, $this->_authorize($relyingParty, $login, $query, true),
            'the second factor must be asked again');
        $this->_assertSessionUnchanged($authTime);

        $login += ['MFAUserConfigId' => 'userpin'];
        $this->_assertLoginFailure(631, $this->_authorize($relyingParty, $login + ['MFAPassword' => '654321'],
            $query, true), 'a wrong PIN must not be answered with the unlocked login area of the session');
        $this->_assertSessionUnchanged($authTime);

        $loginTime = time();
        $idToken = $this->_getIdTokenOfCode($relyingParty,
            $this->_authorize($relyingParty, $login + ['MFAPassword' => '123456'], $query, true));
        $this->assertGreaterThanOrEqual($loginTime, $idToken['claims']['auth_time'], 'auth_time of the re-login');
        $this->assertSame(['pwd', 'pin'], $idToken['claims']['amr']);
        $this->assertFalse(Tinebase_AreaLock::getInstance()->isLocked(Tinebase_Model_AreaLockConfig::AREA_LOGIN));

        // the next authorization request with prompt=login (a few seconds later) asks again
        // NOTE: a wrong password blocks the test user for the following logins, so it comes last
        $context = Tinebase_Controller::getLoginContext();
        $context['auth_time'] -= 10;
        Tinebase_Session::getSessionNamespace()->{Tinebase_Controller::SESSION_LOGIN_CONTEXT} = $context;
        $query['state'] = 'next';
        $this->_assertLoginPage($this->_authorize($relyingParty, query: $query));
        $this->_assertLoginFailure(651, $this->_authorize($relyingParty,
            ['username' => $credentials['username'], 'password' => 'wrong'], $query, true),
            'a wrong password must not be answered with the user of the session');
        $this->_assertSessionUnchanged($context['auth_time']);
    }

    /**
     * max_age (OIDC Core 1.0, 3.1.2.1): a login older than max_age doesn't count
     */
    public function testOAuthMaxAge(): void
    {
        $relyingParty = $this->_createConfidentialOAuthRelyingParty();
        $authTime = $this->_prepPinSession();

        $idToken = $this->_getIdTokenOfCode($relyingParty,
            $this->_authorize($relyingParty, query: ['max_age' => 3600]));
        $this->assertSame($authTime, $idToken['claims']['auth_time']);

        $this->_assertLoginPage($this->_authorize($relyingParty, query: ['max_age' => 60]));
        $this->_assertSessionUnchanged($authTime);
    }

    /**
     * prompt=none (OIDC Core 1.0, 3.1.2.1 / 3.1.2.6): never the login page - the code for the user of the session, else
     * the error login_required at the redirect uri of the client
     */
    public function testOAuthPromptNone(): void
    {
        $relyingParty = $this->_createConfidentialOAuthRelyingParty();
        $authTime = $this->_prepPinSession();

        $idToken = $this->_getIdTokenOfCode($relyingParty,
            $this->_authorize($relyingParty, query: ['prompt' => 'none']));
        $this->assertSame($authTime, $idToken['claims']['auth_time']);

        $this->_assertAuthorizationError('login_required',
            $this->_authorize($relyingParty, query: ['prompt' => 'none', 'max_age' => 60]));
        $this->_assertSessionUnchanged($authTime);

        $this->_assertAuthorizationError('invalid_request',
            $this->_authorize($relyingParty, query: ['prompt' => 'none login']));

        // no session user
        Tinebase_Core::unsetUser();
        unset(Tinebase_Session::getSessionNamespace()->currentAccount);
        $this->_assertAuthorizationError('login_required',
            $this->_authorize($relyingParty, query: ['prompt' => 'none']));
    }

    /**
     * PKCE (RFC 7636): S256 works, plain only if the config allows it
     */
    public function testOAuthPkce(): void
    {
        $relyingParty = $this->_createConfidentialOAuthRelyingParty();
        $this->_prepPinSession();
        $verifier = bin2hex(random_bytes(32)); // RFC 7636 4.1: 43 - 128 characters
        $s256 = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        $this->_getIdTokenOfCode($relyingParty, $this->_authorize($relyingParty, query: [
            'code_challenge' => $s256, 'code_challenge_method' => 'S256']), ['code_verifier' => $verifier]);

        // a wrong verifier
        $response = $this->_authorize($relyingParty, query: [
            'code_challenge' => $s256, 'code_challenge_method' => 'S256']);
        $this->assertSame(302, $response->getStatusCode(), (string)$response->getBody());
        $this->assertSame(400, $this->_requestToken($relyingParty, $response, ['code_verifier' => $verifier . 'x'])
            ->getStatusCode());

        // plain: explicit, and the default of RFC 7636 4.3 without code_challenge_method
        foreach ([['code_challenge_method' => 'plain'], []] as $method) {
            $response = $this->_authorize($relyingParty, query: ['code_challenge' => $verifier] + $method);
            $this->assertSame(401, $response->getStatusCode(), 'plain must be refused: ' . print_r($method, true));
            $this->assertFalse($response->hasHeader('Location'));
        }

        SSO_Config::getInstance()->set(SSO_Config::PKCE_PLAIN_ALLOWED, true);
        try {
            $this->_getIdTokenOfCode($relyingParty, $this->_authorize($relyingParty, query: [
                'code_challenge' => $verifier, 'code_challenge_method' => 'plain']), ['code_verifier' => $verifier]);
            $config = json_decode((string)SSO_Controller::publicGetWellKnownOpenIdConfiguration()->getBody(), true);
            $this->assertSame(['S256', 'plain'], $config['code_challenge_methods_supported']);
        } finally {
            SSO_Config::getInstance()->delete(SSO_Config::PKCE_PLAIN_ALLOWED);
        }
    }

    /**
     * the discovery document names the supported PKCE methods, prompt values, acr values and claims
     */
    public function testWellKnownOpenIdConfigurationSupportedValues(): void
    {
        $response = SSO_Controller::publicGetWellKnownOpenIdConfiguration();
        $this->assertSame(200, $response->getStatusCode());
        $config = json_decode((string)$response->getBody(), true);

        $this->assertSame(['S256'], $config['code_challenge_methods_supported']);
        $this->assertSame(['none', 'login'], $config['prompt_values_supported']);
        $this->assertSame([SSO_Controller::OIDC_ACR_MFA], $config['acr_values_supported']);
        foreach (['sub', 'auth_time', 'amr', 'acr', 'email', 'email_verified'] as $claim) {
            $this->assertContains($claim, $config['claims_supported']);
        }
    }

    /**
     * @param string|null $grant an OAuth2 grant of the relying party (SSO_Config::OAUTH2_GRANTS_*), null: the default
     */
    protected function _createConfidentialOAuthRelyingParty(?string $grant = null): SSO_Model_RelyingParty
    {
        $config = [
            SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS   => ['https://unittest.test/uri'],
            SSO_Model_OAuthOIdRPConfig::FLD_SECRET          => 'unittest',
            SSO_Model_OAuthOIdRPConfig::FLD_IS_CONFIDENTIAL => true,
        ];
        if ($grant) {
            $config[SSO_Model_OAuthOIdRPConfig::FLD_OAUTH2_GRANTS] = new Tinebase_Record_RecordSet(
                SSO_Model_OAuthGrant::class, [[SSO_Model_OAuthGrant::FLD_GRANT => $grant]]);
        }
        return SSO_Controller_RelyingParty::getInstance()->create(new SSO_Model_RelyingParty([
            SSO_Model_RelyingParty::FLD_NAME => 'unittest',
            SSO_Model_RelyingParty::FLD_CONFIG_CLASS => SSO_Model_OAuthOIdRPConfig::class,
            SSO_Model_RelyingParty::FLD_CONFIG => new SSO_Model_OAuthOIdRPConfig($config),
        ]));
    }

    /**
     * device code flow (RFC 8628): the device authorization request, the approval of the user code by the user of the
     * session, the token request of the device (without session)
     *
     * NOTE: the approval answers with the login page, which needs the client build (see testOAuthGetLoginMask) - its
     *       html is not checked
     *
     * @return array{header: array, claims: array} the ID token
     */
    protected function _getIdTokenOfDeviceFlow(SSO_Model_RelyingParty $relyingParty): array
    {
        $clientId = $relyingParty->{SSO_Model_RelyingParty::FLD_NAME};
        Tinebase_Core::getContainer()->set(\Psr\Http\Message\RequestInterface::class,
            (new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/sso/oauth2/device/auth', 'POST'))
                ->withParsedBody(['client_id' => $clientId]));
        $response = SSO_Controller::publicOAuthDeviceAuth();
        $this->assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $deviceAuth = json_decode((string)$response->getBody(), true);

        Tinebase_Core::getContainer()->set(\Psr\Http\Message\RequestInterface::class,
            (new \Laminas\Diactoros\ServerRequest([], [],
                'https://unittest/sso/oauth2/device/user/' . $deviceAuth['user_code'], 'POST'))
                ->withParsedBody(['confirmed' => 1]));
        SSO_Controller::publicOAuthDeviceUser($deviceAuth['user_code']);

        Tinebase_Core::getContainer()->set(\Psr\Http\Message\RequestInterface::class,
            (new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/sso/oauth2/token', 'POST'))
                ->withParsedBody([
                    'client_id' => $clientId,
                    'client_secret' => 'unittest', // see _createConfidentialOAuthRelyingParty()
                    'device_code' => $deviceAuth['device_code'],
                    'grant_type' => SSO_Facade_OpenIdConnect_DeviceCodeGrant::IDENTIFIER,
                ]));
        try {
            $response = SSO_Controller::publicToken();
        } finally {
            Tinebase_Core::setUser($this->_originalTestUser); // publicToken sets the anonymous user
        }
        return $this->_decodeIdTokenOfTokenResponse($response);
    }

    /**
     * the user has a PIN as second factor of the login area
     */
    protected function _prepPinLogin(): void
    {
        $this->_createAreaLockConfig();
        $this->_originalTestUser->mfa_configs = new Tinebase_Record_RecordSet(Tinebase_Model_MFA_UserConfig::class, [[
            Tinebase_Model_MFA_UserConfig::FLD_ID => 'userpin',
            Tinebase_Model_MFA_UserConfig::FLD_MFA_CONFIG_ID => 'pin',
            Tinebase_Model_MFA_UserConfig::FLD_CONFIG_CLASS => Tinebase_Model_MFA_PinUserConfig::class,
            Tinebase_Model_MFA_UserConfig::FLD_CONFIG => new Tinebase_Model_MFA_PinUserConfig([
                Tinebase_Model_MFA_PinUserConfig::FLD_PIN => '123456',
            ]),
        ]]);
        $this->_originalTestUser = Tinebase_User::getInstance()->updateUser($this->_originalTestUser);
    }

    /**
     * session of a login with password and PIN 5 minutes ago: its login area is unlocked
     *
     * @return int auth_time of the login
     */
    protected function _prepPinSession(): int
    {
        $this->_prepPinLogin();
        Tinebase_AreaLock::getInstance()->forceUnlock(Tinebase_Model_AreaLockConfig::AREA_LOGIN);
        $authTime = time() - 300;
        Tinebase_Session::getSessionNamespace()->{Tinebase_Controller::SESSION_LOGIN_CONTEXT} = [
            'auth_time' => $authTime,
            'amr' => ['pwd', 'pin'],
            'mfa' => false,
        ];
        return $authTime;
    }

    protected function _assertSessionUnchanged(int $authTime): void
    {
        $this->assertSame($this->_originalTestUser->getId(), Tinebase_Core::getUser()?->getId(), 'user of the session');
        $this->assertSame($authTime, Tinebase_Controller::getLoginContext()['auth_time'], 'login of the session');
        $this->assertFalse(Tinebase_AreaLock::getInstance()->isLocked(Tinebase_Model_AreaLockConfig::AREA_LOGIN),
            'the login area of the session must stay unlocked');
    }

    /**
     * NOTE: the html of the login page needs the client build (see the tests of the group needsbuild, e.g.
     *       testOAuthGetLoginMask) - without it the body is an error message, so only the answer itself is checked
     */
    protected function _assertLoginPage(\Psr\Http\Message\ResponseInterface $response): void
    {
        $this->assertSame(200, $response->getStatusCode(), 'login page expected');
        $this->assertFalse($response->hasHeader('Location'), 'login page expected, not the redirect with the code');
    }

    /**
     * authentication error response (OIDC Core 1.0, 3.1.2.6): redirect to the client with error and state, no code
     */
    protected function _assertAuthorizationError(string $error, \Psr\Http\Message\ResponseInterface $response): void
    {
        $this->assertSame(302, $response->getStatusCode(), (string)$response->getBody());
        $location = $response->getHeaderLine('Location');
        $this->assertStringStartsWith('https://unittest.test/uri?', $location);
        parse_str((string)parse_url($location, PHP_URL_QUERY), $params);
        $this->assertSame($error, $params['error'] ?? null, $location);
        $this->assertSame('af0ifjsldkj', $params['state'] ?? null, 'state of the authorization request: ' . $location);
        $this->assertArrayNotHasKey('code', $params, $location);
    }

    protected function _assertLoginFailure(int $code, \Psr\Http\Message\ResponseInterface $response,
                                           string $message): void
    {
        $body = (string)$response->getBody();
        $this->assertSame($code, json_decode($body, true)['error']['data']['code'] ?? null, $message . ': ' . $body);
    }

    /**
     * authorization request of the code flow (scope openid profile email) - with the login data as POST body (login of
     * the SSO login page) or with the existing session
     *
     * @param bool $keepSession login data: the session keeps its user (re-login), else the login page of a new session
     */
    protected function _authorize(SSO_Model_RelyingParty $relyingParty, ?array $loginData = null, array $query = [],
                                  bool $keepSession = false): \Psr\Http\Message\ResponseInterface
    {
        $query = array_merge([
            'response_type' => 'code',
            'scope' => 'openid profile email',
            'client_id' => $relyingParty->{SSO_Model_RelyingParty::FLD_NAME},
            'state' => 'af0ifjsldkj',
            'nonce' => 'nonce',
            'redirect_uri' => $relyingParty->{SSO_Model_RelyingParty::FLD_CONFIG}
                ->{SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS}[0],
        ], $query);
        $request = (new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/shalala?' . http_build_query($query),
            $loginData ? 'POST' : 'GET'))->withQueryParams($query);
        if ($loginData) {
            $request = $request->withParsedBody($loginData);
            Tinebase_Auth::getInstance()->setBackend();
            if (!$keepSession) {
                Tinebase_Core::unsetUser();
                unset(Tinebase_Session::getSessionNamespace()->currentAccount);
            }
        }
        Tinebase_Core::getContainer()->set(\Psr\Http\Message\RequestInterface::class, $request);

        return SSO_Controller::publicAuthorize();
    }

    /**
     * authorization code flow (scope openid profile email): authorization request - with the login data as POST body
     * (login of the SSO login page) or with the existing session -, then the token request
     *
     * @return array{header: array, claims: array} the ID token
     */
    protected function _getIdTokenOfCodeFlow(SSO_Model_RelyingParty $relyingParty, ?array $loginData = null): array
    {
        return $this->_getIdTokenOfCode($relyingParty, $this->_authorize($relyingParty, $loginData));
    }

    /**
     * token request with the code of the answer of the authorization request
     *
     * @return array{header: array, claims: array} the ID token
     */
    /**
     * the token request for the code of the redirect of an authorization response
     */
    protected function _requestToken(SSO_Model_RelyingParty $relyingParty,
                                     \Psr\Http\Message\ResponseInterface $authorizeResponse,
                                     array $tokenParams = []): \Psr\Http\Message\ResponseInterface
    {
        $this->assertTrue((bool)preg_match('/code=([^&]+)/', $authorizeResponse->getHeader('Location')[0] ?? '', $m),
            'no code in the redirect url');

        Tinebase_Core::getContainer()->set(\Psr\Http\Message\RequestInterface::class,
            (new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/shalala', 'POST'))->withParsedBody([
                'grant_type' => 'authorization_code',
                'code' => $m[1],
                'client_id' => $relyingParty->{SSO_Model_RelyingParty::FLD_NAME},
                'client_secret' => 'unittest',
                'redirect_uri' => $relyingParty->{SSO_Model_RelyingParty::FLD_CONFIG}
                    ->{SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS}[0],
            ] + $tokenParams));
        try {
            return SSO_Controller::publicToken();
        } finally {
            Tinebase_Core::setUser($this->_originalTestUser); // publicToken sets the anonymous user
        }
    }

    protected function _getIdTokenOfCode(SSO_Model_RelyingParty $relyingParty,
                                         \Psr\Http\Message\ResponseInterface $response,
                                         array $tokenParams = []): array
    {
        $this->assertSame(302, $response->getStatusCode(), (string)$response->getBody());
        return $this->_decodeIdTokenOfTokenResponse($this->_requestToken($relyingParty, $response, $tokenParams));
    }

    /**
     * @return array{header: array, claims: array} the ID token of the answer of a token request
     */
    protected function _decodeIdTokenOfTokenResponse(\Psr\Http\Message\ResponseInterface $response): array
    {
        $this->assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $tokenResponse = json_decode((string)$response->getBody(), true);
        $this->assertArrayHasKey('id_token', $tokenResponse);

        [$header, $claims] = explode('.', $tokenResponse['id_token']);
        return [
            'header' => json_decode(base64_decode(strtr($header, '-_', '+/')), true),
            'claims' => json_decode(base64_decode(strtr($claims, '-_', '+/')), true),
        ];
    }
}
