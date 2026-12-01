<?php

/**
 * tine Groupware - https://www.tine-groupware.de/
 *
 * @package     HumanResources
 * @subpackage  Controller
 * @license     https://www.gnu.org/licenses/agpl-3.0.html
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

declare(strict_types=1);

/**
 * controller of the qualification catalog
 *
 * @package     HumanResources
 * @subpackage  Controller
 *
 * @extends Tinebase_Controller_Record_Abstract<HumanResources_Model_Qualification>
 */
class HumanResources_Controller_Qualification extends Tinebase_Controller_Record_Abstract
{
    /** @use Tinebase_Controller_SingletonTrait<HumanResources_Controller_Qualification> */
    use Tinebase_Controller_SingletonTrait;

    protected function __construct()
    {
        $this->_applicationName = HumanResources_Config::APP_NAME;
        $this->_modelName = HumanResources_Model_Qualification::class;
        $this->_backend = new Tinebase_Backend_Sql([
            Tinebase_Backend_Sql::MODEL_NAME    => $this->_modelName,
            Tinebase_Backend_Sql::TABLE_NAME    => HumanResources_Model_Qualification::TABLE_NAME,
            Tinebase_Backend_Sql::MODLOG_ACTIVE => true,
        ]);
        $this->_purgeRecords = false;
        $this->_doContainerACLChecks = true;
    }

    /**
     * qualifications of persons must not lose their qualification
     *
     * @param array $_ids
     * @return array
     * @throws Tinebase_Exception_SystemGeneric
     */
    protected function _inspectDelete(array $_ids)
    {
        $_ids = parent::_inspectDelete($_ids);

        $assignmentCtrl = HumanResources_Controller_QualificationAssignment::getInstance();
        $oldAcl = $assignmentCtrl->doContainerACLChecks(false);
        try {
            $count = $assignmentCtrl->searchCount(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
                HumanResources_Model_QualificationAssignment::class,
                [[
                    'field' => HumanResources_Model_QualificationAssignment::FLD_QUALIFICATION_ID,
                    'operator' => 'in',
                    'value' => $_ids,
                ]]
            ));
        } finally {
            $assignmentCtrl->doContainerACLChecks($oldAcl);
        }
        if ($count > 0) {
            $translation = Tinebase_Translation::getTranslation(HumanResources_Config::APP_NAME);
            throw new Tinebase_Exception_SystemGeneric(
                $translation->_('The qualification is assigned to persons and can not be deleted.')
            );
        }

        return $_ids;
    }
}
