<?php declare(strict_types=1);
/**
 * Tine 2.0
 *
 * @package     Sales
 * @subpackage  Model
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

/**
 * Einvoice ZUGFeRD config
 *
 * the UBL of the invoice is converted to CII and embedded into the paperslip pdf of the invoice
 *
 * @package     Sales
 * @subpackage  Model
 */
class Sales_Model_Einvoice_ZUGFeRD extends Tinebase_Record_NewAbstract
{
    public const MODEL_NAME_PART = 'Einvoice_ZUGFeRD';

    protected static $_modelConfiguration = [
        self::APP_NAME                  => Sales_Config::APP_NAME,
        self::MODEL_NAME                => self::MODEL_NAME_PART,
        self::RECORD_NAME               => 'ZUGFeRD', // ngettext('ZUGFeRD', 'ZUGFeRD', n)
        self::RECORDS_NAME              => 'ZUGFeRD', // gettext('GENDER_ZUGFeRD')

        // no fields, but the record expander requires a json expander definition
        self::JSON_EXPANDER             => [],
        self::FIELDS                    => [],
    ];

    /**
     * holds the configuration object (must be declared in the concrete class)
     *
     * @var Tinebase_ModelConfiguration
     */
    protected static $_configurationObject = null;
}
