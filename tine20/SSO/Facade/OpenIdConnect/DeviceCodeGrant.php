<?php declare(strict_types=1);
/**
 * facade for DeviceCodeGrant
 *
 * @package     SSO
 * @subpackage  Facade
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 * @copyright   Copyright (c) 2025 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\RequestEvent;
use League\OAuth2\Server\ResponseTypes\ResponseTypeInterface;
use Psr\Http\Message\ServerRequestInterface;

class SSO_Facade_OpenIdConnect_DeviceCodeGrant extends SSO_Facade_OpenIdConnect_AuthCodeGrant
{
    public const IDENTIFIER = 'urn:ietf:params:oauth:grant-type:device_code';

    public function getIdentifier(): string
    {
        return self::IDENTIFIER;
    }

    public function canRespondToAuthorizationRequest(ServerRequestInterface $request): bool
    {
        return false;
    }

    public function canRespondToAccessTokenRequest(ServerRequestInterface $request): bool
    {
        $requestParameters = (array)$request->getParsedBody();

        if ('urn:ietf:params:oauth:grant-type:device_code' !== ($requestParameters['grant_type'] ?? null)) {
            return false;
        }

        if (!$requestParameters['device_code'] ?? false) {
            throw OAuthServerException::invalidRequest('device_code');
        }

        if (!$request instanceof \Laminas\Diactoros\ServerRequest) {
            throw new Tinebase_Exception_Backend('unsupported server request implemenation');
        }

        return true;
    }

    public function respondToAccessTokenRequest(
            ServerRequestInterface $request,
            ResponseTypeInterface $responseType,
            \DateInterval $accessTokenTTL
        ): ResponseTypeInterface
    {
        $requestParameters = (array)$request->getParsedBody();

        $client = $this->_validateDeviceCodeClient($request);

        try {
            $deviceCode = SSO_Controller_OAuthDeviceCode::getInstance()->getWithoutRightCheck($requestParameters['device_code']);
            if ($deviceCode->{SSO_Model_OAuthDeviceCode::FLD_VALID_UNTIL}->isEarlier(Tinebase_DateTime::now())) {
                throw new Tinebase_Exception_NotFound('');
            }
        } catch (Tinebase_Exception_NotFound) {
            throw new OAuthServerException('device_code is not valid', 0, 'access_denied');
        }

        $rp = $client->getRelyingPart();
        if ($deviceCode->getIdFromProperty(SSO_Model_OAuthDeviceCode::FLD_RELYING_PARTY_ID) !== $rp->getId()) {
            throw OAuthServerException::invalidGrant('device_code was issued to another client');
        }
        if (null === $deviceCode->{SSO_Model_OAuthDeviceCode::FLD_APPROVED_BY}) {
            throw new OAuthServerException('device_code is not yet authroized, try again', 0, 'authorization_pending');
        }
        // the device code is redeemed only once - a parallel request that consumed it first wins
        if (! SSO_Controller_OAuthDeviceCode::getInstance()->consumeWithoutRightCheck($deviceCode)) {
            throw new OAuthServerException('device_code is not valid', 0, 'access_denied');
        }

        $rp->{SSO_Model_RelyingParty::FLD_CONFIG}->{SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS} = ['/'];

        return $this->getAccessTokenReponse(
            Tinebase_User::getInstance()->getFullUserById(
                $deviceCode->getIdFromProperty(SSO_Model_OAuthDeviceCode::FLD_APPROVED_BY)
            ),
            $rp,
            $responseType,
            $accessTokenTTL,
            loginContext: $deviceCode->{SSO_Model_OAuthDeviceCode::FLD_LOGIN_CONTEXT}
        );
    }

    /**
     * the client authenticates like for the other grants: a confidential client with its secret, a public client
     * with its client_id - and the device code grant has to be enabled for it
     */
    protected function _validateDeviceCodeClient(ServerRequestInterface $request): SSO_Facade_OAuth2_ClientEntity
    {
        [$clientId, $clientSecret] = $this->getClientCredentials($request);

        $clientRepository = new SSO_Facade_OAuth2_ClientRepository(SSO_Config::OAUTH2_GRANTS_DEVICE_CODE);
        $client = $clientRepository->getClientEntity($clientId);
        if (
            null === $client
            || ($client->isConfidential() && (null === $clientSecret
                || ! $clientRepository->validateClient($clientId, $clientSecret, $this->getIdentifier())))
        ) {
            $this->getEmitter()->emit(new RequestEvent(RequestEvent::CLIENT_AUTHENTICATION_FAILED, $request));
            throw OAuthServerException::invalidClient($request);
        }

        return $client;
    }

    /**
     * @param array|null $loginContext the login of the user (Tinebase_Controller::getLoginContext()) for auth_time and
     *                                 amr / acr of the ID token - null: auth_time is now, no amr / acr
     */
    public function getAccessTokenReponse(
        Tinebase_Model_FullUser $account,
        SSO_Model_RelyingParty $rp,
        ResponseTypeInterface $responseType,
        \DateInterval $accessTokenTTL,
        ?array $claims = null,
        ?array $loginContext = null
    ): ResponseTypeInterface {
        $rp->{SSO_Model_RelyingParty::FLD_CONFIG}->{SSO_Model_OAuthOIdRPConfig::FLD_REDIRECT_URLS} = ['/'];
        $clientEntity = new SSO_Facade_OAuth2_ClientEntity($rp);

        $authRequest = new \Idaas\OpenID\RequestTypes\AuthenticationRequest();
        $authRequest->setAuthorizationApproved(true);
        $authRequest->setClient($clientEntity);
        $authRequest->setUser(new SSO_Facade_OAuth2_UserEntity($account));
        $authRequest->setRedirectUri('/');
        $authRequest->setResponseType('code');
        $authRequest->setClaims($claims ?? ['email']);

        // the auth code carries auth_time (from the session of the grant) and amr / acr (session information) to the
        // ID token, see SSO_Controller::_answerOIdAuthRequest() for the auth code grant
        $session = $this->session;
        if ($loginContext) {
            $authRequest->setSessionInformation(SSO_Controller::getOIdSessionInformation($loginContext));
            if (isset($loginContext['auth_time'])) {
                $this->session = new SSO_Facade_OpenIdConnect_Session((int)$loginContext['auth_time']);
            }
        }
        try {
            $response = $this->completeAuthorizationRequest($authRequest)
                ->generateHttpResponse(new \Laminas\Diactoros\Response());
        } finally {
            $this->session = $session;
        }
        $token = substr(current($response->getHeader('location')), 7);

        $request = new \Laminas\Diactoros\ServerRequest(parsedBody: [
            'code' => $token,
            'client_id' => $clientEntity->getIdentifier(),
            'client_secret' => $rp->{SSO_Model_RelyingParty::FLD_CONFIG}->{SSO_Model_OAuthOIdRPConfig::FLD_SECRET},
            'redirect_uri' => '/',
        ]);

        $this->setClientRepository(new SSO_Facade_OAuth2_ClientRepositoryStatic($clientEntity));
        $this->setUserRepository(new SSO_Facade_OpenIdConnect_UserRepositoryStatic(new SSO_Facade_OAuth2_UserEntity($account)));

        return parent::respondToAccessTokenRequest($request, $responseType, $accessTokenTTL);
    }


}