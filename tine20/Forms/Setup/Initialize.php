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
 */

/**
 * initialization of Forms
 *
 * @package     Forms
 * @subpackage  Setup
 */
class Forms_Setup_Initialize extends Setup_Initialize
{
    public const SHARED_CONTAINER_NAME = 'Shared Forms';

    /**
     * the shared folder of the forms of the app (forms of owners like EventManager have no folder)
     */
    protected function _initializeDefaultContainer(): void
    {
        self::createSharedContainer();
    }

    public static function createSharedContainer(): Tinebase_Model_Container
    {
        return Tinebase_Container::getInstance()->createSystemContainer(
            Forms_Config::APP_NAME,
            Forms_Model_Form::class,
            self::SHARED_CONTAINER_NAME
        );
    }
}
