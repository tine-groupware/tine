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
 * controller for the items of a form
 *
 * the records are read / written through their owner (e.g. an event or a registration), which checks its access
 * rights - any other access gets nothing (see Forms_Controller_OwnedRecordTrait). The models expose no generic json
 * api.
 *
 * @package     Forms
 * @subpackage  Controller
 */
class Forms_Controller_FormItem extends Tinebase_Controller_Record_Abstract
{
    /** @use Tinebase_Controller_SingletonTrait<Forms_Controller_FormItem> */
    use Tinebase_Controller_SingletonTrait;
    use Forms_Controller_OwnedRecordTrait;

    /**
     * the constructor
     *
     * don't use the constructor. use the singleton
     */
    protected function __construct()
    {
        $this->_applicationName = Forms_Config::APP_NAME;
        $this->_modelName = Forms_Model_FormItem::class;
        $this->_backend = new Tinebase_Backend_Sql([
            Tinebase_Backend_Sql::MODEL_NAME    => Forms_Model_FormItem::class,
            Tinebase_Backend_Sql::TABLE_NAME    => Forms_Model_FormItem::TABLE_NAME,
            Tinebase_Backend_Sql::MODLOG_ACTIVE => true,
        ]);
        $this->_purgeRecords = false;
    }

    /**
     * the type of a saved question never changes, like in the editor: its answers belong to the type (e.g. the chosen
     * options of a choice question) - also an update of the form (dependent records) comes here. A copy of a form has
     * new questions.
     *
     * @param Forms_Model_FormItem $_record
     * @param Forms_Model_FormItem $_oldRecord
     * @throws Tinebase_Exception_Record_Validation
     */
    protected function _inspectBeforeUpdate($_record, $_oldRecord)
    {
        parent::_inspectBeforeUpdate($_record, $_oldRecord);
        $type = (string)$_record->{Forms_Model_FormItem::FLD_TYPE};
        if ($type !== (string)$_oldRecord->{Forms_Model_FormItem::FLD_TYPE}) {
            throw new Tinebase_Exception_Record_Validation('The type of a question can\'t be changed');
        }
    }
}
