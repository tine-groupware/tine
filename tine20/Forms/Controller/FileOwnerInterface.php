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
 * the owner of a form / response (e.g. the controller of events) decides where the files of the form are stored and
 * which files are allowed - Forms knows nothing about its owners.
 *
 * The controller of the owner model (owner_model of the form / response) implements it: the new files of a form /
 * response are stored automatically on save (see Forms_Controller::getFileOwner()). The access check for downloads
 * stays with the owner: it checks its own record (e.g. the token of the registration), then asks
 * Forms_Controller_Form::referencesNode() / Forms_Controller_FormResponse::referencesNode() whether the file belongs
 * to it.
 *
 * @package     Forms
 * @subpackage  Controller
 */
interface Forms_Controller_FileOwnerInterface
{
    /**
     * the folder for the files of an item: the file to acknowledge (form) or the uploaded file (response)
     *
     * @return string path of an existing folder in Tinebase_FileSystem (e.g. "/<app id>/folders/shared/..."), the
     *  owner creates it if needed
     */
    public function getFormsFileFolder(
        Forms_Model_Form|Forms_Model_FormResponse $record,
        Forms_Model_FormItem $item
    ): string;

    /**
     * whether an uploaded file may be stored (e.g. file type, size)
     */
    public function isFormsFileAllowed(Tinebase_Model_TempFile $tempFile, Forms_Model_FormItem $item): bool;
}
