<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Setup
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 *
 * this is 2027.11 (ONLY!)
 */
class Forms_Setup_Update_20 extends Setup_Update_Abstract
{
    protected const RELEASE020_UPDATE000 = __CLASS__ . '::update000';
    protected const RELEASE020_UPDATE001 = __CLASS__ . '::update001';

    protected static $_allUpdates = [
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
        $this->addApplicationUpdate(Forms_Config::APP_NAME, '20.0', self::RELEASE020_UPDATE000);
    }

    /**
     * notification mails on new responses: the recipients of a form
     */
    public function update001(): void
    {
        Setup_SchemaTool::updateSchema([
            Forms_Model_Form::class,
        ]);

        $this->addApplicationUpdate(Forms_Config::APP_NAME, '20.1', self::RELEASE020_UPDATE001);
    }
}
