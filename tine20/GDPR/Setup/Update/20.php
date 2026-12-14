<?php

/**
 * tine Groupware
 *
 * @package     GDPR
 * @subpackage  Setup
 * @license     https://www.gnu.org/licenses/agpl.html AGPL3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 *
 * this is 2027.11 (ONLY!)
 */
class GDPR_Setup_Update_20 extends Setup_Update_Abstract
{
    protected const RELEASE020_UPDATE000 = __CLASS__ . '::update000';
    protected const RELEASE020_UPDATE001 = __CLASS__ . '::update001';

    static protected $_allUpdates = [
        self::PRIO_NORMAL_APP_UPDATE        => [
            self::RELEASE020_UPDATE000          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update000',
            ],
            self::RELEASE020_UPDATE001          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update001',
            ],
        ],
    ];

    public function update000(): void
    {
        $this->addApplicationUpdate(GDPR_Config::APP_NAME, '20.0', self::RELEASE020_UPDATE000);
    }

    /**
     * the public GDPR routes run with the ACL of a route role instead of switching the ACL off: create the role and
     * give it the grants of the registration flow on the subscription container (instead of the anonymous user)
     */
    public function update001(): void
    {
        // role and grants are replicated
        if (Tinebase_Core::isReplica()) {
            $this->addApplicationUpdate(GDPR_Config::APP_NAME, '20.1', self::RELEASE020_UPDATE001);
            return;
        }

        $controller = GDPR_Controller::getInstance();
        $controller->getPublicRole();
        if ($containerId = GDPR_Config::getInstance()->get(GDPR_Config::SUBSCRIPTION_CONTAINER_ID)) {
            try {
                $controller->setPublicRoleGrants(
                    Tinebase_Container::getInstance()->getContainerById($containerId)->getId()
                );
            } catch (Tinebase_Exception_NotFound) {
                // deleted: the next registration creates a new one with the grants of the role
            }
        }

        $this->addApplicationUpdate(GDPR_Config::APP_NAME, '20.1', self::RELEASE020_UPDATE001);
    }
}
