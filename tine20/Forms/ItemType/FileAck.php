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
 * a file of the form (config node_id) that has to be acknowledged
 *
 * @package     Forms
 * @subpackage  ItemType
 */
class Forms_ItemType_FileAck extends Forms_ItemType_Consent
{
    public const CONFIG_NODE_ID = 'node_id';

    /**
     * the name of the file, set by the server when it stores the file (and by the client after an upload)
     */
    public const CONFIG_FILE_NAME = 'file_name';

    public function getConfigDefinition(): array
    {
        return [
            self::CONFIG_NODE_ID    => ['type' => 'file', 'default' => null],
        ];
    }
}
