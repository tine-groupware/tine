<?php declare(strict_types=1);
/**
 * facade for AuthCodeGrant
 *
 * @package     SSO
 * @subpackage  Facade
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 * @copyright   Copyright (c) 2023-2025 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

use Idaas\OpenID\Entities\IdToken;
use Idaas\OpenID\Grant\AuthCodeGrant;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\RequestTypes\AuthorizationRequest;
use League\OAuth2\Server\ResponseTypes\ResponseTypeInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * @property SSO_Facade_OpenIdConnect_UserRepository $userRepository
 */
class SSO_Facade_OpenIdConnect_AuthCodeGrant extends AuthCodeGrant
{
    /**
     * PKCE (RFC 7636): the code challenge method plain only if the config allows it (SSO_Config::PKCE_PLAIN_ALLOWED),
     * else only S256 (RFC 9700 2.1.1, OAuth 2.1). Without code_challenge_method the method is plain (RFC 7636 4.3).
     */
    public function validateAuthorizationRequest(ServerRequestInterface $request): AuthorizationRequest
    {
        if (null !== $this->getQueryStringParameter('code_challenge', $request)
            && 'plain' === $this->getQueryStringParameter('code_challenge_method', $request, 'plain')
            && !SSO_Config::getInstance()->{SSO_Config::PKCE_PLAIN_ALLOWED}
        ) {
            throw OAuthServerException::invalidRequest('code_challenge_method', 'Code challenge method must be S256');
        }

        return parent::validateAuthorizationRequest($request);
    }

    public function respondToAccessTokenRequest(
        ServerRequestInterface $request,
        ResponseTypeInterface $responseType,
        \DateInterval $accessTokenTTL
    ): ResponseTypeInterface {

        list($clientId) = $this->getClientCredentials($request);
        /** @var SSO_Facade_OAuth2_ClientEntity $client */
        $client = $this->getClientEntityOrFail($clientId, $request);
        if ($ttl = $client->getRelyingPart()->{SSO_Model_RelyingParty::FLD_ACCESS_TOKEN_TTL}) {
            $this->idTokenTTL = $accessTokenTTL = new DateInterval('PT' . $ttl . 'M');
        }
        if ($client->isConfidential()) {
            $this->validateClient($request);
        }
        $this->_assertAuthCodeIssuedTo($request);

        /** @var \Idaas\OpenID\ResponseTypes\BearerTokenResponse $result */
        $result = parent::respondToAccessTokenRequest($request, $responseType, $accessTokenTTL);

        /** @var SSO_Facade_OAuth2_AccessTokenEntity $accessToken */
        $accessToken = $result->getAccessToken();
        /** @var SSO_Facade_OpenIdConnect_IdToken $idToken */
        $idToken = $result->getIdToken();
        $idToken->setIdentifier($accessToken->getIdentifier());

        // Idaas\OpenID\SessionInformation::fromJSON() (v0.4.3pl1) drops amr - take it from the auth code
        $authCodePayload = json_decode(
            (string)$this->decrypt((string)$this->getRequestParameter('code', $request)),
            true
        );
        $sessionInformation = json_decode((string)($authCodePayload['sessionInformation'] ?? ''), true);
        if (!empty($sessionInformation['amr'])) {
            $idToken->setAmr($sessionInformation['amr']);
        }

        $claims = $accessToken->getClaims();
        // the email address also in the ID token, not only from the userinfo endpoint: relying parties link
        // existing accounts by the (verified) email address
        foreach ($accessToken->getScopes() as $scope) {
            if ('email' === $scope->getIdentifier()) {
                $claims[] = 'email';
            }
        }

        $userEntity = $this->userRepository->getUserByIdentifier($accessToken->getUserIdentifier());
        $attributes = $this->userRepository
            ->getAttributes($userEntity, array_unique($claims), $accessToken->getScopes());
        foreach ($attributes as $claim => $value) {
            $idToken->addExtra($claim, $value);
        }

        return $result;
    }

    /**
     * the auth code is bound server side to the user and the client it was issued for - the encrypted payload
     * alone does not do
     */
    protected function _assertAuthCodeIssuedTo(ServerRequestInterface $request): void
    {
        $encryptedAuthCode = $this->getRequestParameter('code', $request, null);
        if (!is_string($encryptedAuthCode)) {
            throw OAuthServerException::invalidRequest('code');
        }
        try {
            $payload = json_decode($this->decrypt($encryptedAuthCode));
        } catch (LogicException $e) {
            throw OAuthServerException::invalidRequest('code', 'Cannot decrypt the authorization code', $e);
        }

        /** @var SSO_Facade_OAuth2_AuthCodeRepository $authCodeRepository */
        $authCodeRepository = $this->authCodeRepository;
        if (
            !is_object($payload)
            || !isset($payload->auth_code_id, $payload->user_id, $payload->client_id)
            || !$authCodeRepository->isAuthCodeIssuedTo((string) $payload->auth_code_id, (string) $payload->user_id,
                (string) $payload->client_id)
        ) {
            throw OAuthServerException::invalidGrant('Authorization code was not issued to this user and client');
        }
    }

    protected function makeIdTokenInstance()
    {
        return new SSO_Facade_OpenIdConnect_IdToken();
    }

    protected function addMoreClaimsToIdToken(IdToken $idToken)
    {
        //if (in_array('groups', $this->accessTokenRepository->getStoredClaims())) {
            $userEntity = $this->userRepository->getUserByIdentifier($idToken->getSubject());
            $result = $this->userRepository->getAttributes($userEntity, ['groups'], []);
            if ($result['groups'] ?? false) {
                $idToken->addExtra('groups', $result['groups']);
            }
        //}

        return $idToken;
    }
}