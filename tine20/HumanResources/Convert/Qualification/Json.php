<?php

/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     HumanResources
 * @subpackage  Convert
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

declare(strict_types=1);

/**
 * json converter of the qualifications: resolves the names of the responsible users / groups
 *
 * @package     HumanResources
 * @subpackage  Convert
 */
class HumanResources_Convert_Qualification_Json extends Tinebase_Convert_Json
{
    protected function _resolveBeforeToArray($records, $modelConfiguration, $multiple = false)
    {
        parent::_resolveBeforeToArray($records, $modelConfiguration, $multiple);

        foreach ($records as $qualification) {
            $responsibles = $qualification->{HumanResources_Model_Qualification::FLD_RESPONSIBLES};
            if (!$responsibles instanceof Tinebase_Record_RecordSet) {
                continue;
            }
            /** @var HumanResources_Model_QualificationResponsible $responsible */
            foreach ($responsibles as $responsible) {
                $resolved = Tinebase_Frontend_Json_Container::resolveAccounts([[
                    'account_type' => $responsible->{HumanResources_Model_QualificationResponsible::FLD_ACCOUNT_TYPE},
                    'account_id' => $responsible->{HumanResources_Model_QualificationResponsible::FLD_ACCOUNT_ID},
                ]]);
                $responsible->{HumanResources_Model_QualificationResponsible::FLD_ACCOUNT_NAME} =
                    $resolved[0]['account_name'] ?? null;
            }
        }
    }
}
