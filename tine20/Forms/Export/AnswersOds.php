<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Export
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * the answers of the responses of a form of the app as ods: one row per response, one column per question - and the
 * evaluation of the answers on a second sheet
 *
 * @package     Forms
 * @subpackage  Export
 */
class Forms_Export_AnswersOds extends Tinebase_Export_Ods
{
    use Forms_Export_AnswersTrait;
    use Forms_Export_SpreadsheetTrait;

    /**
     * for the http export (Tinebase_Frontend_Http_Abstract::_export()): "ods" is the format of the old ods export,
     * which returns the name of a file instead of writing the spreadsheet
     */
    public function getFormat()
    {
        return 'newOds';
    }
}
