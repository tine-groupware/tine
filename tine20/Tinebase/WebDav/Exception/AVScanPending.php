<?php
/**
 * Tine 2.0
 *
 * @package     Tinebase
 * @subpackage  WebDav
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Ching En Cheng <c.cheng@metaways.de>
 */

/**
 * the first avscan of the file content is queued, only its uploader can get it
 *
 * 423 Locked: the ownCloud / Nextcloud clients retry the file in the next sync and show the message
 * (503 Sabre\DAV\Exception\ServiceUnavailable would stop the whole sync as maintenance mode)
 *
 * @package     Tinebase
 * @subpackage  WebDav
 */
class Tinebase_WebDav_Exception_AVScanPending extends Sabre\DAV\Exception
{
    public function __construct(string $path)
    {
        parent::__construct('The file is being scanned for viruses, please try again later: ' . $path);
    }

    public function getHTTPCode()
    {
        return 423;
    }
}
