<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Controller
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * Forms main controller
 *
 * @package     Forms
 * @subpackage  Controller
 */
class Forms_Controller extends Tinebase_Controller_Event
{
    /** @use Tinebase_Controller_SingletonTrait<Forms_Controller> */
    use Tinebase_Controller_SingletonTrait;

    protected static $_defaultModel = Forms_Model_Form::class;

    protected function __construct()
    {
        $this->_applicationName = Forms_Config::APP_NAME;
    }
}
