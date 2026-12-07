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
 * the UBL of the invoice is converted to CII and embedded into the paperslip pdf of the invoice (with the supporting
 * documents in PDF format appended, see FLD_APPEND_SUPPORTING_PDFS)
 *
 * @package     Sales
 * @subpackage  Model
 */
class Sales_Model_Einvoice_ZUGFeRD extends Tinebase_Record_NewAbstract
{
    public const MODEL_NAME_PART = 'Einvoice_ZUGFeRD';

    public const FLD_APPEND_SUPPORTING_PDFS = 'append_supporting_pdfs';

    protected static $_modelConfiguration = [
        self::APP_NAME                  => Sales_Config::APP_NAME,
        self::MODEL_NAME                => self::MODEL_NAME_PART,
        self::RECORD_NAME               => 'ZUGFeRD', // ngettext('ZUGFeRD', 'ZUGFeRD', n)
        self::RECORDS_NAME              => 'ZUGFeRD', // gettext('GENDER_ZUGFeRD')

        // no record fields, but the record expander requires a json expander definition
        self::JSON_EXPANDER             => [],
        self::FIELDS                    => [
            self::FLD_APPEND_SUPPORTING_PDFS => [
                self::TYPE                      => self::TYPE_BOOLEAN,
                self::LABEL                     => 'Append Supporting PDF Documents', // _('Append Supporting PDF Documents')
                self::DESCRIPTION               => 'The supporting documents in PDF format are appended to the PDF of the invoice before the e-invoice is embedded.', // _('The supporting documents in PDF format are appended to the PDF of the invoice before the e-invoice is embedded.')
                self::DEFAULT_VAL               => true,
                self::VALIDATORS                => [
                    Zend_Filter_Input::ALLOW_EMPTY      => true,
                    Zend_Filter_Input::DEFAULT_VALUE    => true,
                ],
            ],
        ],
    ];

    /**
     * holds the configuration object (must be declared in the concrete class)
     *
     * @var Tinebase_ModelConfiguration
     */
    protected static $_configurationObject = null;

    /**
     * the supporting documents in PDF format are appended to the PDF of the invoice - default yes, also for configs
     * stored before the field existed (the default value is not applied to the stored json)
     */
    public function appendsSupportingPdfs(): bool
    {
        return null === $this->{self::FLD_APPEND_SUPPORTING_PDFS} || (bool)$this->{self::FLD_APPEND_SUPPORTING_PDFS};
    }
}
