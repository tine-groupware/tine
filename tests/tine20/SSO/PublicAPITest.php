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
     *
     * @group needsbuild
     *
     * @throws Tinebase_Exception
     * @throws Zend_Session_Exception
     */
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
     * @group nogitlabciad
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

    /**
     * @group nogitlabciad
     */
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

    /**
     * @group needsbuild
     */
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

        Tinebase_Core::setUser($this->_originalTestUser); // publicToken sets anonymous user
        Tinebase_Core::getContainer()->set(\Psr\Http\Message\RequestInterface::class,
            (new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/sso/oauth2/device/user/' . $userCode, 'POST'))
                ->withParsedBody([
                    'confirmed' => 1,
                ])
        );

        SSO_Controller::publicOAuthDeviceUser($userCode);

        Tinebase_Core::getContainer()->set(\Psr\Http\Message\RequestInterface::class,
            (new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/sso/oauth2/token', 'POST'))
                ->withParsedBody([
                    'client_id' => $clientId,
                    'device_code' => $deviceCode,
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:device_code',
                ])
        );

        $response = SSO_Controller::publicToken();
        $this->assertSame(200, $response->getStatusCode());
        $response->getBody()->rewind();
        $body = $response->getBody()->getContents();
        $bodyDecoded = json_decode($body, true);
        $this->assertIsArray($bodyDecoded, $body);
        $this->assertArrayHasKey('access_token', $bodyDecoded);
        $this->assertArrayHasKey('id_token', $bodyDecoded);
    }

    /**
     * testOAuthGetLoginMask
     *
     * @group needsbuild
     */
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
        $groups = Tinebase_Group::getInstance()->getMultiple(Tinebase_Group::getInstance()->getGroupMemberships($this->_originalTestUser->getId()))->name;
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
        $this->assertStringContainsString('"sub":"' . $this->_originalTestUser->getId() . '"', $response);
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
     * a PIN is a second knowledge factor: no mfa
     */
    public function testOAuthIdTokenOfLoginWithPin(): void
    {
        $relyingParty = $this->_createConfidentialOAuthRelyingParty();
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

    public function testWellKnownOpenIdConfiguration(): void
    {
        $response = SSO_Controller::publicGetWellKnownOpenIdConfiguration();
        $this->assertSame(200, $response->getStatusCode());
        $config = json_decode((string)$response->getBody(), true);

        $this->assertContains('S256', $config['code_challenge_methods_supported']);
        $this->assertSame([SSO_Controller::OIDC_ACR_MFA], $config['acr_values_supported']);
        foreach (['sub', 'auth_time', 'amr', 'acr', 'email', 'email_verified'] as $claim) {
            $this->assertContains($claim, $config['claims_supported']);
        }
    }

    protected function _createConfidentialOAuthRelyingParty(): SSO_Model_RelyingParty
    {
        return SSO_Controller_RelyingParty::getInstance()->create(new SSO_Model_RelyingParty([
            SSO_Model_RelyingParty::FLD_NAME => 'unittest',
            SSO_Model_RelyingParty::FLD_CONFIG_CLASS => SSO_Model_OAuthOIdRPConfig::class,
            SSO_Model_RelyingParty::FLD_CONFIG => new SSO_Model_OAuthOIdRPConfig([
                SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS   => ['https://unittest.test/uri'],
                SSO_Model_OAuthOIdRPConfig::FLD_SECRET          => 'unittest',
                SSO_Model_OAuthOIdRPConfig::FLD_IS_CONFIDENTIAL => true,
            ]),
        ]));
    }

    /**
     * authorization code flow (scope openid profile email): authorization request - with the login data as POST body
     * (login of the SSO login page) or with the existing session -, then the token request
     *
     * @return array{header: array, claims: array} the ID token
     */
    protected function _getIdTokenOfCodeFlow(SSO_Model_RelyingParty $relyingParty, ?array $loginData = null): array
    {
        $redirectUri = $relyingParty->{SSO_Model_RelyingParty::FLD_CONFIG}
            ->{SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS}[0];
        $query = [
            'response_type' => 'code',
            'scope' => 'openid profile email',
            'client_id' => $relyingParty->{SSO_Model_RelyingParty::FLD_NAME},
            'state' => 'af0ifjsldkj',
            'nonce' => 'nonce',
            'redirect_uri' => $redirectUri,
        ];
        $request = (new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/shalala?' . http_build_query($query),
            $loginData ? 'POST' : 'GET'))->withQueryParams($query);
        if ($loginData) {
            $request = $request->withParsedBody($loginData);
            Tinebase_Auth::getInstance()->setBackend();
            Tinebase_Core::unsetUser();
            unset(Tinebase_Session::getSessionNamespace()->currentAccount);
        }
        Tinebase_Core::getContainer()->set(\Psr\Http\Message\RequestInterface::class, $request);

        $response = SSO_Controller::publicAuthorize();
        $this->assertSame(302, $response->getStatusCode(), (string)$response->getBody());
        $this->assertTrue((bool)preg_match('/code=([^&]+)/', $response->getHeader('Location')[0], $m),
            'no code in the redirect url');

        Tinebase_Core::getContainer()->set(\Psr\Http\Message\RequestInterface::class,
            (new \Laminas\Diactoros\ServerRequest([], [], 'https://unittest/shalala', 'POST'))->withParsedBody([
                'grant_type' => 'authorization_code',
                'code' => $m[1],
                'client_id' => $relyingParty->{SSO_Model_RelyingParty::FLD_NAME},
                'client_secret' => 'unittest',
                'redirect_uri' => $redirectUri,
            ]));
        $response = SSO_Controller::publicToken();
        Tinebase_Core::setUser($this->_originalTestUser); // publicToken sets the anonymous user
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
