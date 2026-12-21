<?php declare(strict_types=1);

/**
 * facade for AuthCodeRepository
 *
 * @package     SSO
 * @subpackage  Facade
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 * @copyright   Copyright (c) 2021 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

class SSO_Facade_OAuth2_AuthCodeRepository implements \League\OAuth2\Server\Repositories\AuthCodeRepositoryInterface
{
    public function getNewAuthCode(): \League\OAuth2\Server\Entities\AuthCodeEntityInterface
    {
        return new SSO_Facade_OAuth2_AuthCodeEntity();
    }

    public function persistNewAuthCode(\League\OAuth2\Server\Entities\AuthCodeEntityInterface $authCodeEntity): void
    {
        $token = new SSO_Model_Token([
            'token' => $authCodeEntity->getIdentifier(),
            SSO_Model_Token::FLD_TYPE => SSO_Model_Token::TYPE_AUTH,
            // the code is bound server side to the user and the client it is issued for
            SSO_Model_Token::FLD_DATA => [
                'user_id' => (string) $authCodeEntity->getUserIdentifier(),
                'client_id' => (string) $authCodeEntity->getClient()->getIdentifier(),
            ],
            SSO_Model_Token::FLD_TTL    => (new Tinebase_DateTime($authCodeEntity->getExpiryDateTime()))->setTimezone('UTC'),
        ]);

        SSO_Controller_Token::getInstance()->createWithoutRightCheck($token);
    }

    protected function getFilterForToken($token): Tinebase_Model_Filter_FilterGroup
    {
        return Tinebase_Model_Filter_FilterGroup::getFilterForModel(SSO_Model_Token::class, [
            ['field' => SSO_Model_Token::FLD_TOKEN, 'operator' => 'equals', 'value' => $token],
            ['field' => SSO_Model_Token::FLD_TYPE,  'operator' => 'equals', 'value' => SSO_Model_Token::TYPE_AUTH]
        ]);
    }

    public function revokeAuthCode($codeId): void
    {
        SSO_Controller_Token::getInstance()->deleteByFilterWithoutRightCheck($this->getFilterForToken($codeId));
    }

    /**
     * the user and the client of the encrypted code payload have to match the ones the code was issued to
     */
    public function isAuthCodeIssuedTo(string $codeId, string $userId, string $clientId): bool
    {
        /** @var ?SSO_Model_Token $token */
        $token = SSO_Controller_Token::getInstance()->searchWithoutRightCheck($this->getFilterForToken($codeId))
            ->getFirstRecord();
        if (null === $token) {
            return false;
        }
        $data = $token->xprops(SSO_Model_Token::FLD_DATA);
        return $userId === ($data['user_id'] ?? null) && $clientId === ($data['client_id'] ?? null);
    }

    public function isAuthCodeRevoked($codeId): bool
    {
        try {
            if (null !== SSO_Controller_Token::getInstance()->searchWithoutRightCheck($this->getFilterForToken($codeId))
                    ->getFirstRecord()) {
                return false;
            }
        } catch (Tinebase_Exception_NotFound $tenf) {}
        return true;
    }
}
