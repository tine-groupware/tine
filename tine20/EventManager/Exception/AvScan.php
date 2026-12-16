<?php

declare(strict_types=1);

/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     EventManager
 * @subpackage  Exception
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Tonia Wulff <t.wulff@metaways.de>
 */

/**
 * a file is refused because of the virus scan (EventManager_Controller_Registration::publicApiGetFile()) - the
 * registration page shows the reason, e.g. to a registrant whose uploaded file was quarantined
 *
 * @package     EventManager
 * @subpackage  Exception
 */
class EventManager_Exception_AvScan extends Tinebase_Exception_AccessDenied
{
    /** the reasons (field "reason" of the answer of the route) */
    public const QUARANTINED = 'quarantined';
    public const PENDING = 'avscan_pending';

    public function __construct(protected string $_reason)
    {
        parent::__construct(self::QUARANTINED === $_reason
            ? 'The file is quarantined.'
            : 'The file is being scanned for viruses, please try again later.');
    }

    public function getReason(): string
    {
        return $this->_reason;
    }
}
