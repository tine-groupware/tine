<?php declare(strict_types=1);

/**
 * Abstract DocumentPosition controller for Sales application
 *
 * @package     Sales
 * @subpackage  Controller
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 * @copyright   Copyright (c) 2021 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

/**
 * Abstract DocumentPosition controller class for Sales application
 *
 * @package     Sales
 * @subpackage  Controller
 */
abstract class Sales_Controller_DocumentPosition_Abstract extends Tinebase_Controller_Record_Abstract
{

    /**
     * @return array<string>
     */
    public static function getDocumentModels(): array
    {
        return [
            Sales_Model_DocumentPosition_Delivery::class,
            Sales_Model_DocumentPosition_Invoice::class,
            Sales_Model_DocumentPosition_Offer::class,
            Sales_Model_DocumentPosition_Order::class,
        ];
    }

    /**
     * product positions need a tax rate - unless they have no price (the position of a set, the parts of a bundle),
     * then they have no tax rate either
     *
     * @throws Tinebase_Exception_SystemGeneric
     */
    protected function _checkTaxRate(Tinebase_Record_Interface $_record): void
    {
        $missing = $_record->{Sales_Model_DocumentPosition_Abstract::FLD_PRODUCT_ID}
            && $_record->has(Sales_Model_DocumentPosition_Abstract::FLD_SALES_TAX_RATE)
            && null === $_record->{Sales_Model_DocumentPosition_Abstract::FLD_SALES_TAX_RATE}
            && null !== $_record->{Sales_Model_DocumentPosition_Abstract::FLD_UNIT_PRICE};
        if ($missing) {
            $message = Tinebase_Translation::getTranslation(Sales_Config::APP_NAME)->_(
                'The position "%1$s" has a price but no sales tax rate: please enter the sales tax rate.'
            );
            throw new Tinebase_Exception_SystemGeneric(
                sprintf($message, $_record->{Sales_Model_DocumentPosition_Abstract::FLD_TITLE})
            );
        }
    }

    /**
     * the unit price of a position is not negative: an e-invoice must not have a negative item net price (EN 16931,
     * BR-27) - a deduction has a negative quantity instead. Only the positions of a reversal negate the unit price.
     *
     * @throws Tinebase_Exception_SystemGeneric
     */
    protected function _checkUnitPrice(Tinebase_Record_Interface $_record): void
    {
        $unitPrice = $_record->has(Sales_Model_DocumentPosition_Abstract::FLD_UNIT_PRICE)
            ? $_record->{Sales_Model_DocumentPosition_Abstract::FLD_UNIT_PRICE} : null;
        $isReversal = (bool) $_record->{Sales_Model_DocumentPosition_Abstract::FLD_REVERSAL};
        if (null === $unitPrice || (float) $unitPrice >= 0 || $isReversal) {
            return;
        }
        $message = Tinebase_Translation::getTranslation(Sales_Config::APP_NAME)->_(
            'The unit price of "%1$s" is negative, e-invoices forbid that (BR-27): please enter a negative quantity.'
        );
        throw new Tinebase_Exception_SystemGeneric(
            sprintf($message, $_record->{Sales_Model_DocumentPosition_Abstract::FLD_TITLE})
        );
    }

    /**
     * inspect creation of one record (before create)
     *
     * @param   Sales_Model_SubProductMapping $_record
     * @return  void
     */
    protected function _inspectBeforeCreate(Tinebase_Record_Interface $_record)
    {
        if (0 === strlen((string) $_record->{Sales_Model_DocumentPosition_Abstract::FLD_TITLE}) &&
                0 === strlen((string) $_record->{Sales_Model_DocumentPosition_Abstract::FLD_DESCRIPTION})) {
            throw new Tinebase_Exception_Record_Validation(Sales_Model_DocumentPosition_Abstract::FLD_TITLE . ' and ' .
                Sales_Model_DocumentPosition_Abstract::FLD_DESCRIPTION . ' can not be both empty at the same time');
        }
        $this->_checkTaxRate($_record);
        $this->_checkUnitPrice($_record);
        parent::_inspectBeforeCreate($_record);
    }

    /**
     * @param Sales_Model_SubProductMapping $_record
     * @param Sales_Model_SubProductMapping $_oldRecord
     */
    protected function _inspectBeforeUpdate($_record, $_oldRecord)
    {
        if (0 === strlen((string) $_record->{Sales_Model_DocumentPosition_Abstract::FLD_TITLE}) &&
                0 === strlen((string) $_record->{Sales_Model_DocumentPosition_Abstract::FLD_DESCRIPTION})) {
            throw new Tinebase_Exception_Record_Validation(Sales_Model_DocumentPosition_Abstract::FLD_TITLE . ' and ' .
                Sales_Model_DocumentPosition_Abstract::FLD_DESCRIPTION . ' can not be both empty at the same time');
        }
        $this->_checkTaxRate($_record);
        $this->_checkUnitPrice($_record);
        parent::_inspectBeforeUpdate($_record, $_oldRecord);
    }
}
