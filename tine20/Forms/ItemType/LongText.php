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
 * a long text answer (paragraph)
 *
 * @package     Forms
 * @subpackage  ItemType
 */
class Forms_ItemType_LongText extends Forms_ItemType_ShortText
{
    protected int $_defaultMaxLength = (16 * 1024) - 1;
}
