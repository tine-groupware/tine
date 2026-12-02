<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Controller
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * controller for the responses to a form
 *
 * no container acl: the records are read / written through their owner (e.g. an event or a registration), which
 * checks its access rights. The models expose no generic json api.
 *
 * @package     Forms
 * @subpackage  Controller
 */
class Forms_Controller_FormResponse extends Tinebase_Controller_Record_Abstract
{
    /** @use Tinebase_Controller_SingletonTrait<Forms_Controller_FormResponse> */
    use Tinebase_Controller_SingletonTrait;

    /**
     * the constructor
     *
     * don't use the constructor. use the singleton
     */
    protected function __construct()
    {
        $this->_applicationName = Forms_Config::APP_NAME;
        $this->_modelName = Forms_Model_FormResponse::class;
        $this->_backend = new Tinebase_Backend_Sql([
            Tinebase_Backend_Sql::MODEL_NAME    => Forms_Model_FormResponse::class,
            Tinebase_Backend_Sql::TABLE_NAME    => Forms_Model_FormResponse::TABLE_NAME,
            Tinebase_Backend_Sql::MODLOG_ACTIVE => true,
        ]);
        $this->_purgeRecords = false;
        $this->_doContainerACLChecks = false;
    }
}
