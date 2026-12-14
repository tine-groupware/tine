<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  ItemType
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * a heading (with optional description), no answer
 *
 * @package     Forms
 * @subpackage  ItemType
 */
class Forms_ItemType_Section extends Forms_ItemType_Abstract
{
    public function getValueField(): ?string
    {
        return null;
    }

    public function isEmpty(Forms_Model_Answer $answer, ?Forms_Model_FormItem $item = null): bool
    {
        return true;
    }
}
