<?php

/**
 * tine Groupware
 *
 * @package     SSO
 * @subpackage  Setup
 * @license     https://www.gnu.org/licenses/agpl.html AGPL3
 * @copyright   Copyright (c) 2025 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 *
 * this is 2026.11 (ONLY!)
 */
class SSO_Setup_Update_19 extends Setup_Update_Abstract
{
    protected const RELEASE019_UPDATE000 = __CLASS__ . '::update000';
    protected const RELEASE019_UPDATE001 = __CLASS__ . '::update001';

    static protected $_allUpdates = [
        self::PRIO_NORMAL_APP_STRUCTURE     => [
            self::RELEASE019_UPDATE001          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update001',
            ],
        ],
        self::PRIO_NORMAL_APP_UPDATE        => [
            self::RELEASE019_UPDATE000          => [
                self::CLASS_CONST                   => self::class,
                self::FUNCTION_CONST                => 'update000',
            ],
        ],
    ];

    public function update000(): void
    {
        $this->addApplicationUpdate(SSO_Config::APP_NAME, '19.0', self::RELEASE019_UPDATE000);
    }

    /**
     * OAuth device codes: login context of the approving user (auth_time / amr of the ID token)
     */
    public function update001(): void
    {
        Setup_SchemaTool::updateSchema([
            SSO_Model_OAuthDeviceCode::class,
        ]);
        $this->addApplicationUpdate(SSO_Config::APP_NAME, '19.1', self::RELEASE019_UPDATE001);
    }
}
