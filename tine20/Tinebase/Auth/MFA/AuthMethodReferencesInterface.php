<?php declare(strict_types=1);
/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     Tinebase
 * @subpackage  Auth
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

/**
 * optional interface of MFA adapters: how the second factor authenticates - e.g. for the amr claim of OpenID Connect
 * ID tokens (see Tinebase_Controller::getLoginContext()). Not part of Tinebase_Auth_MFA_AdapterInterface, so that
 * adapters of other packages keep working without it
 */
interface Tinebase_Auth_MFA_AuthMethodReferencesInterface
{
    /**
     * @return string[] authentication method reference values (RFC 8176) of the second factor, e.g. ['otp']
     */
    public function getAuthMethodReferences(): array;
}
