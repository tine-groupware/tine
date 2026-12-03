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
 * access check of the controllers of Forms: the records belong to an owner (e.g. an event or a registration of
 * EventManager), which checks the access to its record and reads / writes them
 * - as its dependent records: field config IGNORE_ACL and FILTER_OPTIONS [ignoreAcl => true]
 * - with the services of Forms (they don't check the access, the owner did) or searches with the filter option
 *   ignoreAcl
 *
 * Any other access - e.g. the generic Tinebase.autoComplete or updateMultipleRecords - gets nothing as long as the
 * access check of the controller is on (doContainerACLChecks()).
 *
 * @package     Forms
 * @subpackage  Controller
 */
trait Forms_Controller_OwnedRecordTrait
{
    /**
     * no records without the owner
     *
     * @param Tinebase_Model_Filter_FilterGroup $_filter
     * @param string $_action get|update
     */
    public function checkFilterACL(Tinebase_Model_Filter_FilterGroup $_filter, $_action = self::ACTION_GET)
    {
        if (! $this->_doContainerACLChecks || $_filter->doIgnoreAcl()) {
            return;
        }

        if ($_filter->getCondition() !== Tinebase_Model_Filter_FilterGroup::CONDITION_AND) {
            $_filter->andWrapItself();
        }
        $noRecords = new Tinebase_Model_Filter_Id('id', 'in', []);
        $noRecords->isImplicit(true);
        $_filter->addFilter($noRecords);
    }

    /**
     * no record without the owner
     *
     * @param Tinebase_Record_Interface $_record
     * @param string $_action
     * @param boolean $_throw
     * @param string $_errorMessage
     * @param Tinebase_Record_Interface $_oldRecord
     * @return boolean
     * @throws Tinebase_Exception_AccessDenied
     */
    protected function _checkGrant(
        $_record,
        $_action,
        $_throw = true,
        $_errorMessage = 'No Permission.',
        $_oldRecord = null
    ) {
        if (! $this->_doContainerACLChecks) {
            return true;
        }
        if ($_throw) {
            throw new Tinebase_Exception_AccessDenied($_errorMessage);
        }
        return false;
    }

    /**
     * no records without the owner, unless $_ignoreACL
     *
     * @param array $_ids
     * @param bool $_ignoreACL
     * @param Tinebase_Record_Expander|null $_expander
     * @param bool $_getDeleted
     * @return Tinebase_Record_RecordSet
     */
    public function getMultiple(
        $_ids,
        $_ignoreACL = false,
        ?Tinebase_Record_Expander $_expander = null,
        $_getDeleted = false
    ) {
        if ($this->_doContainerACLChecks && true !== $_ignoreACL) {
            return new Tinebase_Record_RecordSet($this->_modelName);
        }
        return parent::getMultiple($_ids, true, $_expander, $_getDeleted);
    }

    /**
     * runs $fn without the access check of this controller: for the services of Forms, the owner checked the access
     */
    protected function _asOwner(callable $fn): mixed
    {
        $oldAcl = $this->doContainerACLChecks(false);
        try {
            return $fn();
        } finally {
            $this->doContainerACLChecks($oldAcl);
        }
    }
}
