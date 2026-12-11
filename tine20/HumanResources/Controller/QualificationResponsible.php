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
 * controller of the responsibles of a qualification (dependent records, protected by the qualification)
 *
 * @package     HumanResources
 * @subpackage  Controller
 *
 * @extends Tinebase_Controller_Record_Abstract<HumanResources_Model_QualificationResponsible>
 */
class HumanResources_Controller_QualificationResponsible extends Tinebase_Controller_Record_Abstract
{
    /** @use Tinebase_Controller_SingletonTrait<HumanResources_Controller_QualificationResponsible> */
    use Tinebase_Controller_SingletonTrait;

    protected function __construct()
    {
        $this->_applicationName = HumanResources_Config::APP_NAME;
        $this->_modelName = HumanResources_Model_QualificationResponsible::class;
        $this->_backend = new Tinebase_Backend_Sql([
            Tinebase_Backend_Sql::MODEL_NAME    => $this->_modelName,
            Tinebase_Backend_Sql::TABLE_NAME    => HumanResources_Model_QualificationResponsible::TABLE_NAME,
            Tinebase_Backend_Sql::MODLOG_ACTIVE => true,
        ]);
        $this->_purgeRecords = false;
        $this->_doContainerACLChecks = false;
    }
}
