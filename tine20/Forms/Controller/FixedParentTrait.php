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
 * a record of Forms that belongs to another one - a question to its form, an option to its question, a text to its
 * question / option, an answer to its response - never moves to another one
 *
 * Tinebase saves a dependent record with the id of an existing record as update of that record, with the new parent.
 * The dependent records of Forms are written without access check (the owner checks the access to its record), so
 * the id of a question of another form (e.g. read from a public form) would move that question into the form of the
 * client. The update of such a record refuses a new parent.
 *
 * @package     Forms
 * @subpackage  Controller
 */
trait Forms_Controller_FixedParentTrait
{
    /**
     * the property that references the parent record
     */
    abstract protected function _getParentProperty(): string;

    /**
     * @param Tinebase_Record_Interface $_record the update
     * @param Tinebase_Record_Interface $_oldRecord the stored record
     * @throws Tinebase_Exception_AccessDenied
     */
    protected function _inspectBeforeUpdate($_record, $_oldRecord)
    {
        parent::_inspectBeforeUpdate($_record, $_oldRecord);

        $property = $this->_getParentProperty();
        $parentId = $_oldRecord->getIdFromProperty($property);
        $newParentId = $_record->getIdFromProperty($property);
        if (null === $newParentId || '' === $newParentId) {
            $_record->{$property} = $parentId;
        } elseif ($newParentId !== $parentId) {
            throw new Tinebase_Exception_AccessDenied(
                $this->_modelName . ' ' . $_record->getId() . ' belongs to another form, question or response'
            );
        }
    }
}
