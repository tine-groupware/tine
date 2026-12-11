<?php
/**
 * Tine 2.0
 *
 * @package     Filemanager
 * @subpackage  Exception
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Ching En Cheng <c.cheng@metaways.de>
 */

/**
 * the first avscan of the file content is queued, only its uploader can get it
 *
 * @package     Filemanager
 * @subpackage  Exception
 */
class Filemanager_Exception_AVScanPending extends Tinebase_Exception_ProgramFlow
{
    /**
     * @var string
     */
    protected $_title = 'Virus scan pending'; // _('Virus scan pending')

    public function __construct($_message = 'The file is being scanned for viruses, please try again later.', $_code = 905) // _('The file is being scanned for viruses, please try again later.')
    {
        parent::__construct($_message, $_code);
    }
}
