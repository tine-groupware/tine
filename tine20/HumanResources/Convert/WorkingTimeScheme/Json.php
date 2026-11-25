<?php

/**
 * tine Groupware
 *
 * @package     HumanResources
 * @subpackage  Convert
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

/**
 * convert functions for working time schemes from/to json (array) format
 *
 * @package     HumanResources
 * @subpackage  Convert
 */
class HumanResources_Convert_WorkingTimeScheme_Json extends Tinebase_Convert_Json
{
    protected function _resolveBeforeToArray($records, $modelConfiguration, $multiple = false)
    {
        parent::_resolveBeforeToArray($records, $modelConfiguration, $multiple);

        // queries per contract using the scheme, only for the working time scheme dialog
        if (!$multiple) {
            $wtsCtrl = HumanResources_Controller_WorkingTimeScheme::getInstance();
            /** @var HumanResources_Model_WorkingTimeScheme $wts */
            foreach ($records as $wts) {
                if ($wts->getId()) {
                    $wts->{HumanResources_Model_WorkingTimeScheme::FLDS_CHANGEABLE_FROM} =
                        $wtsCtrl->getEarliestChangeDate($wts->getId());
                }
            }
        }
    }
}
