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
 * access check of the record controllers of Forms: every record gets the grants of its form, the delegated acl of
 * Tinebase (DELEGATED_ACL_FIELD of the models)
 *
 * - forms of the app: the grants of their container (container fallback)
 * - forms of an owner (e.g. an event): the grants of the owner record (dynamic delegate, see Forms_Model_Form)
 * - questions, options, their texts, responses and answers: DELEGATED_ACL_FIELD of their model, up to the form
 *
 * So every generic access (search, Tinebase.autoComplete, updateMultipleRecords, get, getMultiple, exports) checks the
 * grants of the form. Trusted code without the grants of a user (the page to fill in a form, migrations, the uninstall
 * of an owner) uses Forms_Controller::setAclChecks(false), the filter option ignoreAcl or the field config IGNORE_ACL.
 *
 * The records never move to another parent: the refId guard of Tinebase refuses a change of the isParent fields (the
 * form of a question, the question of an option, the question or option of a text, the response of an answer),
 * Forms_Controller_FormResponse::_updateACLCheck() another form of a response, Forms_Controller_Form::_updateACLCheck()
 * keeps the owner of a form.
 *
 * @package     Forms
 * @subpackage  Controller
 */
trait Forms_Controller_AclTrait
{
    /**
     * the acl filter of Tinebase (the delegated acl of the model, or the acl filter of the client, e.g. the container
     * of the forms of the app) - the filter option ignoreAcl: all records (trusted code)
     *
     * @param Tinebase_Model_Filter_FilterGroup $_filter
     * @param string $_action get|update|export|sync
     */
    public function checkFilterACL(Tinebase_Model_Filter_FilterGroup $_filter, $_action = self::ACTION_GET)
    {
        if ($_filter->doIgnoreAcl()) {
            return;
        }
        parent::checkFilterACL($_filter, $_action);
    }
}
