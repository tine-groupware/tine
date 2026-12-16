<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Model
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */
/**
 * localized texts of Forms_Model_FormItem
 *
 * @package     Forms
 * @subpackage  Model
 */
class Forms_Model_FormItemLocalization extends Tinebase_Record_PropertyLocalization
{
    public const MODEL_NAME_PART = 'FormItemLocalization';

    /**
     * holds the configuration object (must be declared in the concrete class)
     *
     * @var Tinebase_ModelConfiguration
     */
    protected static $_configurationObject = null;

    /**
     * the texts get the grants of their question, that is of its form (see Forms_Controller_AclTrait)
     *
     * @param array $_definition
     */
    public static function inheritModelConfigHook(array &$_definition)
    {
        parent::inheritModelConfigHook($_definition);
        $_definition[self::DELEGATED_ACL_FIELD] = self::FLD_RECORD_ID;
        // no account grants of the record: the client uses the grants of the form
        $_definition[self::JSON_EXPANDER] = null;
    }
}
