<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     EventManager
 * @subpackage  Controller
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * public usage of the event and registration controller (the public pages, anonymous) and their trusted code without
 * the grants of a user (scheduler jobs, e-mails, the register contacts): all record controllers of EventManager and
 * Forms run without access checks - the public api checks itself what a visitor may do (published events, tokens)
 *
 * @package     EventManager
 * @subpackage  Controller
 */
trait EventManager_Controller_PublicUsageTrait
{
    /**
     * @return Closure restores the user, the rights and the access checks
     */
    public function assertPublicUsage()
    {
        $restore = parent::assertPublicUsage();
        $restoreAcl = EventManager_Controller::setAclChecks(false);
        return function () use ($restore, $restoreAcl) {
            $restoreAcl();
            $restore();
        };
    }
}
