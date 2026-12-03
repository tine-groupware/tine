<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Frontend
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * json frontend of Forms
 *
 * the models are only delivered to the client (registry, for the editors of the owners). They expose no generic
 * json api (EXPOSE_JSON_API false): forms and responses are read / written through their owner.
 *
 * @package     Forms
 * @subpackage  Frontend
 */
class Forms_Frontend_Json extends Tinebase_Frontend_Json_Abstract
{
    protected $_configuredModels = [
        Forms_Model_Form::MODEL_NAME_PART,
        Forms_Model_FormItem::MODEL_NAME_PART,
        Forms_Model_FormItemLocalization::MODEL_NAME_PART,
        Forms_Model_Choice::MODEL_NAME_PART,
        Forms_Model_ChoiceLocalization::MODEL_NAME_PART,
        Forms_Model_Rule::MODEL_NAME_PART,
        Forms_Model_FormResponse::MODEL_NAME_PART,
        Forms_Model_Answer::MODEL_NAME_PART,
    ];

    /**
     * the constructor
     */
    public function __construct()
    {
        $this->_applicationName = Forms_Config::APP_NAME;
    }

    /**
     * the item types with their answer field and config (the client gets them from the server only)
     */
    public function getRegistryData()
    {
        $registryData = parent::getRegistryData();
        $registryData['itemTypes'] = array_map(
            fn(Forms_ItemType_Abstract $type) => $type->toArray(),
            Forms_ItemType_Abstract::getAll()
        );
        return $registryData;
    }
}
