<?php

declare(strict_types=1);

/**
 * right check for the records of the SSO server
 *
 * @package     SSO
 * @subpackage  Controller
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

/**
 * every action on the records - also via the generic apis (json api, Tinebase.autoComplete,
 * Tinebase.updateMultipleRecords, ...) - needs the right manage_sso
 *
 * the SSO server itself works on behalf of anonymous clients and of any user: it uses the *WithoutRightCheck()
 * methods - for internal usage only, never to return records to a client. Client input only to find the client
 * itself (client_id, SAML issuer) or where it is its credential (e.g. the device_code at the token endpoint), never
 * as a free filter of a client.
 *
 * @package     SSO
 * @subpackage  Controller
 */
trait SSO_Controller_ManageSsoRightTrait
{
    /**
     * @param string $_action {get|create|update|delete}
     * @throws Tinebase_Exception_AccessDenied
     */
    protected function _checkRight($_action)
    {
        if (! $this->_doRightChecks) {
            return;
        }

        if (
            ! is_object(Tinebase_Core::getUser())
            || ! Tinebase_Core::getUser()->hasRight(Admin_Config::APP_NAME, Admin_Acl_Rights::MANAGE_SSO)
        ) {
            throw new Tinebase_Exception_AccessDenied('You do not have the right manage sso');
        }

        parent::_checkRight($_action);
    }

    public function getWithoutRightCheck(string $id): Tinebase_Record_Interface
    {
        return $this->_withoutRightCheck(fn() => $this->get($id));
    }

    public function searchWithoutRightCheck(Tinebase_Model_Filter_FilterGroup $filter): Tinebase_Record_RecordSet
    {
        return $this->_withoutRightCheck(fn() => $this->search($filter));
    }

    public function createWithoutRightCheck(Tinebase_Record_Interface $record): Tinebase_Record_Interface
    {
        return $this->_withoutRightCheck(fn() => $this->create($record));
    }

    public function updateWithoutRightCheck(Tinebase_Record_Interface $record): Tinebase_Record_Interface
    {
        return $this->_withoutRightCheck(fn() => $this->update($record));
    }

    public function deleteByFilterWithoutRightCheck(Tinebase_Model_Filter_FilterGroup $filter): void
    {
        $this->_withoutRightCheck(fn() => $this->deleteByFilter($filter));
    }

    protected function _withoutRightCheck(callable $fn): mixed
    {
        $oldValue = $this->doRightChecks(false);
        try {
            return $fn();
        } finally {
            $this->doRightChecks($oldValue);
        }
    }
}
