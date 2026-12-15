<?php

declare(strict_types=1);

/**
 * Tine 2.0
 *
 * @package     Tinebase
 * @subpackage  Acl
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * explains one permission mechanism (rights, container grants, ...): who has which permission and why
 *
 * Applications add own providers with a method getAclProvenanceProviders() of their application controller.
 *
 * @package     Tinebase
 * @subpackage  Acl
 */
interface Tinebase_Acl_Provenance_ProviderInterface
{
    /**
     * the object types this provider explains, e.g. 'application' or 'container'
     *
     * @return string[]
     */
    public function getObjectTypes(): array;

    /**
     * the checks of the mechanism - the paths name the ones they count for (Path::$appliedBy)
     *
     * @return string[]
     */
    public function getChecks(): array;

    /**
     * the permissions of a user, or the ones a member gets through a group / role
     *
     * @return Tinebase_Acl_Provenance_EffectivePermission[]
     */
    public function forSubject(Tinebase_Acl_Provenance_Subject $subject): array;

    /**
     * who has which permission on the object (the stored recipients: users, groups, roles, anyone)
     *
     * @return Tinebase_Acl_Provenance_EffectivePermission[]
     */
    public function forObject(string $objectType, string $objectId): array;
}
