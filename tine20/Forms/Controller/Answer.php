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
 * controller for the answers of a form response
 *
 * the records are read / written through their owner (e.g. an event or a registration), which checks its access
 * rights - any other access gets nothing (see Forms_Controller_OwnedRecordTrait). The models expose no generic json
 * api.
 *
 * @package     Forms
 * @subpackage  Controller
 */
class Forms_Controller_Answer extends Tinebase_Controller_Record_Abstract
{
    /** @use Tinebase_Controller_SingletonTrait<Forms_Controller_Answer> */
    use Tinebase_Controller_SingletonTrait;
    use Forms_Controller_OwnedRecordTrait;
    use Forms_Controller_FixedParentTrait;

    /**
     * the constructor
     *
     * don't use the constructor. use the singleton
     */
    protected function __construct()
    {
        $this->_applicationName = Forms_Config::APP_NAME;
        $this->_modelName = Forms_Model_Answer::class;
        $this->_backend = new Tinebase_Backend_Sql([
            Tinebase_Backend_Sql::MODEL_NAME    => Forms_Model_Answer::class,
            Tinebase_Backend_Sql::TABLE_NAME    => Forms_Model_Answer::TABLE_NAME,
            Tinebase_Backend_Sql::MODLOG_ACTIVE => false,
        ]);
        $this->_purgeRecords = true;
    }

    /**
     * the response of an answer never changes (see Forms_Controller_FixedParentTrait)
     */
    protected function _getParentProperty(): string
    {
        return Forms_Model_Answer::FLD_RESPONSE_ID;
    }
}
