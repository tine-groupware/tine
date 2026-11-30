<?php
/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     Calendar
 * @subpackage  Exception
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Philipp Schüle <p.schuele@metaways.de>
 */

/**
 * the ical file to import is an iMIP message (e.g. an invitation) - it should be handled by the iMIP flow
 *
 * the client may repeat the import with the import option ignoreImipMethod
 *
 * @package     Calendar
 * @subpackage  Exception
 */
class Calendar_Exception_ImportImipMethod extends Tinebase_Exception_ProgramFlow
{
    protected string $_method;

    /**
     * @param string $_method iMIP METHOD of the ical file (e.g. REQUEST)
     * @param integer $_code
     */
    public function __construct(string $_method, $_code = 921)
    {
        $this->_method = $_method;
        parent::__construct('ical file is an iMIP message (METHOD:' . $_method . ')', $_code);
    }

    public function getMethod(): string
    {
        return $this->_method;
    }

    public function toArray(): array
    {
        return [
            'method' => $this->_method,
        ];
    }
}
