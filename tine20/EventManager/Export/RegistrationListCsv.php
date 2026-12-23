<?php

/**
 * tine Groupware
 *
 * @package     EventManager
 * @subpackage  Export
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

declare(strict_types=1);

/**
 * participant list of one event with one column per question of its form as csv
 *
 * @package     EventManager
 * @subpackage  Export
 */
class EventManager_Export_RegistrationListCsv extends Tinebase_Export_CsvNew
{
    use EventManager_Export_RegistrationListTrait;
}
