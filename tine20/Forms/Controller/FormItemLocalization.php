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
 * controller for the localized texts of Forms_Model_FormItem
 *
 * @package     Forms
 * @subpackage  Controller
 */
class Forms_Controller_FormItemLocalization extends Tinebase_Controller_Record_PropertyLocalization
{
    use Forms_Controller_FixedParentTrait;

    /**
     * the question of a text never changes (see Forms_Controller_FixedParentTrait)
     */
    protected function _getParentProperty(): string
    {
        return Tinebase_Record_PropertyLocalization::FLD_RECORD_ID;
    }
}
