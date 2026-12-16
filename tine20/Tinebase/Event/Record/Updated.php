<?php

declare(strict_types=1);

/**
 * Tine 2.0
 *
 * @package     Tinebase
 * @subpackage  Event
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

/**
 * a record was updated (only if something changed) - fired by Tinebase_Controller_Record_Abstract for every record
 * of a model after the commit, to the persistent observers of the model (Tinebase_Record_PersistentObserver), and
 * only if there is one
 *
 * unlike Tinebase_Event_Record_Update / _Delete, which some controllers fire on their own terms (e.g. only for
 * certain changes), these come for every create / update / delete through the record controller (not for
 * controllers that overwrite create(), update() or delete() without calling them, not for direct backend writes)
 *
 * @package     Tinebase
 * @subpackage  Event
 */
class Tinebase_Event_Record_Updated extends Tinebase_Event_Observer_Abstract
{
    /**
     * the record before the update
     */
    public ?Tinebase_Record_Interface $oldRecord = null;
}
