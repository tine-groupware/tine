<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Exception
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * a file of a form or of an answer can't be downloaded: it doesn't exist (any more), or the virus scan hides it (a new
 * file, only its uploader sees it) - the routes of the files answer with their own message, not "Form not found"
 * (Forms_Controller_PublicApi::_handle())
 *
 * @package     Forms
 * @subpackage  Exception
 */
class Forms_Exception_FileNotFound extends Tinebase_Exception_NotFound
{
}
