<?php

declare(strict_types=1);

/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Tinebase
 * @subpackage  Record
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

/**
 * a persistent observer that records the events it gets (Tinebase_Record_PersistentObserver resolves the class
 * name of the observer as its controller)
 */
class Tinebase_Record_PersistentObserverTestObserver
{
    /**
     * @var Tinebase_Event_Abstract[]
     */
    public array $events = [];

    private static ?Tinebase_Record_PersistentObserverTestObserver $_instance = null;

    public static function getInstance(): Tinebase_Record_PersistentObserverTestObserver
    {
        return self::$_instance ??= new self();
    }

    public function handleEvent(Tinebase_Event_Abstract $_event): void
    {
        $this->events[] = $_event;
    }
}
