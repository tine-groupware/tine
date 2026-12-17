<?php declare(strict_types=1);
/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     SSO
 * @subpackage  Facade
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

/**
 * the session of the user at the authorization request (the request that creates the auth code)
 */
class SSO_Facade_OpenIdConnect_Session implements \Idaas\OpenID\SessionInterface
{
    /**
     * the time of the login of the user (OpenID Connect Core 1.0 §2 auth_time) - Idaas\OpenID\Session returns the
     * time of the request, so with an existing session every authorization looked like a fresh login
     *
     * @return \DateTimeInterface
     */
    public function getAuthTime()
    {
        // sessions without login context (e.g. from before the update): the time of the request as before
        return new \DateTime('@' . (Tinebase_Controller::getLoginContext()['auth_time'] ?? time()));
    }
}
