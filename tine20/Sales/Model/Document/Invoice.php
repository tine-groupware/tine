<?php declare(strict_types=1);
/**
 * Tine 2.0
 *
 * @package     Sales
 * @subpackage  Model
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2021-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

use GoetasWebservices\Xsd\XsdToPhpRuntime\Jms\Handler\BaseTypesHandler;
use GoetasWebservices\Xsd\XsdToPhpRuntime\Jms\Handler\XmlSchemaDateHandler;
use JMS\Serializer\Handler\HandlerRegistryInterface;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\TraceableHttpClient;
use Tinebase_Model_Filter_Abstract as TMFA;

use Symfony\AI\Platform\Bridge\Generic\CompletionsModel;
use Symfony\AI\Platform\Bridge\Generic\Factory;
use Symfony\AI\Platform\Bridge\Generic\ModelCatalog;
use Symfony\AI\Platform\Capability;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\PlatformOptions;

/**
 * Invoice Document Model
 *
 * @package     Sales
 * @subpackage  Model
 */
class Sales_Model_Document_Invoice extends Sales_Model_Document_Abstract
{
    public const MODEL_NAME_PART = 'Document_Invoice';
    public const TABLE_NAME = 'sales_document_invoice';

    public const FLD_INVOICE_STATUS = 'invoice_status';
    public const FLD_DOCUMENT_PROFORMA_NUMBER = 'document_proforma_number';

    public const FLD_IS_SHARED = 'is_shared';

    public const FLD_LAST_DATEV_SEND_DATE = 'last_datev_send_date';

    public const FLD_PAYMENT_REMINDERS = 'payment_reminders';
    public const FLD_AUTO_INVOICE_BILLING_DATE = 'auto_invoice_billing_date';
    public const FLD_REMITTANCE_INFORMATION = 'remittance_information';

    /**
     * invoice status
     */
    public const STATUS_PROFORMA = 'PROFORMA';
    public const STATUS_BOOKED = 'BOOKED';
    public const STATUS_PAID = 'PAID';

    /**
     * xprop: the positions were read from the pdf of the previous invoice of the contract (auto invoices), they can
     * be read again (Sales_Frontend_Json::importFromPreviousInvoicePdf). Not taken into copies / follow-up documents.
     */
    public const XPROP_POSITIONS_FROM_PREVIOUS_INVOICE_PDF = 'positionsFromPreviousInvoicePdf';

    /**
     * title of the only position of an invoice whose positions are in its pdf attachment
     */
    public const POSITIONS_IN_PDF_TITLE = 'Gesamtbetrag gem. Anlage';


    /**
     * @param array $_definition
     */
    public static function inheritModelConfigHook(array &$_definition)
    {
        parent::inheritModelConfigHook($_definition);

        $_definition[self::CREATE_MODULE] = true;
        $_definition[self::RECORD_NAME] = 'Invoice'; // gettext('GENDER_Invoice')
        $_definition[self::RECORDS_NAME] = 'Invoices'; // ngettext('Invoice', 'Invoices', n)

        $_definition[self::VERSION] = 7;
        $_definition[self::MODEL_NAME] = self::MODEL_NAME_PART;
        $_definition[self::TABLE][self::NAME] = self::TABLE_NAME;

        // invoice recipient type
        $_definition[self::FIELDS][self::FLD_RECIPIENT_ID][self::CONFIG][self::TYPE] = Sales_Model_Document_Address::TYPE_BILLING;
        $_definition[self::FIELDS][self::FLD_RECIPIENT_ID][self::UI_CONFIG][self::TYPE] = Sales_Model_Document_Address::TYPE_BILLING;

        // invoice positions
        $_definition[self::FIELDS][self::FLD_POSITIONS][self::CONFIG][self::MODEL_NAME] =
            Sales_Model_DocumentPosition_Invoice::MODEL_NAME_PART;

        // invoice status
        Tinebase_Helper::arrayInsertAfterKey($_definition[self::FIELDS], self::FLD_DOCUMENT_NUMBER, [
            self::FLD_INVOICE_STATUS => [
                self::LABEL => 'Status', // _('Status')
                self::TYPE => self::TYPE_KEY_FIELD,
                self::NAME => Sales_Config::DOCUMENT_INVOICE_STATUS,
                self::LENGTH => 255,
                self::NULLABLE => true,
                self::CONFIG                        => [
                    self::NO_AUTO_TRANSITION            => true,
                ],
            ],
        ]);

        $_definition[self::FIELDS][self::FLD_DOCUMENT_NUMBER][self::NULLABLE] = true;

        $translate = Tinebase_Translation::getDefaultTranslation(Sales_Config::APP_NAME);

        Tinebase_Helper::arrayInsertAfterKey($_definition[self::FIELDS], self::FLD_DOCUMENT_NUMBER, [
            self::FLD_DOCUMENT_PROFORMA_NUMBER => [
                self::TYPE                      => self::TYPE_NUMBERABLE_STRING,
                self::LABEL                     => 'Proforma Number', //_('Proforma Number')
                self::QUERY_FILTER              => true,
                self::SHY                       => true,
                self::CONFIG                    => [
                    self::NO_AUTO_TRANSITION        => true,
                    Tinebase_Numberable::STEPSIZE          => 1,
                    Tinebase_Numberable_String::PREFIX     => $translate->_('PI-'),
                    Tinebase_Numberable_String::ZEROFILL   => 7,
                    Tinebase_Model_NumberableConfig::NO_AUTOCREATE => true,
                    Tinebase_Numberable::CONFIG_OVERRIDE   =>
                        Sales_Controller_Document_Invoice::class . '::documentProformaNumberConfigOverride',
                ],
            ],
        ]);

        $_definition[self::FIELDS][self::FLD_IS_SHARED] = [
            self::TYPE                  => self::TYPE_BOOLEAN,
            self::LABEL                 => 'Shared Document', //_('Shared Document')
            self::DEFAULT_VAL           => false,
            self::SHY                   => true,
        ];

        $_definition[self::FIELDS][self::FLD_PAYMENT_REMINDERS] = [
            self::LABEL             => 'Payment Reminders', // _('Payment Reminders')
            self::TYPE              => self::TYPE_RECORDS,
            self::CONFIG            => [
                self::NO_AUTO_TRANSITION        => true,
                self::APP_NAME          => Sales_Config::APP_NAME,
                self::MODEL_NAME        => Sales_Model_Document_PaymentReminder::MODEL_NAME_PART,
                self::DEPENDENT_RECORDS => true,
                self::REF_ID_FIELD      => Sales_Model_Document_PaymentReminder::FLD_DOCUMENT_ID,
                self::FORCE_VALUES      => [
                    Sales_Model_Document_PaymentReminder::FLD_DOCUMENT_TYPE => static::class,
                ],
                self::ADD_FILTERS       => [
                    [TMFA::FIELD => Sales_Model_Document_SalesTax::FLD_DOCUMENT_TYPE, TMFA::OPERATOR => TMFA::OP_EQUALS, TMFA::VALUE => static::class],
                ],
            ],
            self::UI_CONFIG         => [
                'xtype'                 => 'wdgt.pickergrid-layercombo',
            ],
        ];

        $_definition[self::FIELDS][self::FLD_LAST_DATEV_SEND_DATE] = [
            self::LABEL                 => 'Last Datev send date', // _('Last Datev send date')
            self::TYPE                  => self::TYPE_DATETIME,
            self::NULLABLE              => true,
            self::SHY                   => true,
        ];

        $_definition[self::FIELDS][self::FLD_AUTO_INVOICE_BILLING_DATE] = [
            self::TYPE                  => self::TYPE_DATE,
            self::NULLABLE              => true,
            self::SHY                   => true,
            // a copy is written by hand, no auto invoice (see findPreviousInvoice())
            self::COPY_OMIT             => true,
            self::CONFIG                => [
                self::NO_AUTO_TRANSITION    => true,
            ],
        ];

        $_definition[self::FIELDS][self::FLD_REMITTANCE_INFORMATION] = [
            self::LABEL                 => 'Remittance information', // _('Remittance information')
            self::DESCRIPTION           => 'A text value used to link the payment to the invoice issued by the seller (BT-83 [EN 16931]). Placeholders will be replaced when booking.', // _('A text value used to link the payment to the invoice issued by the seller (BT-83 [EN 16931]). Placeholders will be replaced when booking.')
            self::TYPE                  => self::TYPE_STRING,
            self::NULLABLE              => true,
            self::CONFIG                => [
                self::NO_AUTO_TRANSITION    => true,
                self::DEFAULT_FROM_CONFIG   => [
                    self::APP_NAME                  => Sales_Config::APP_NAME,
                    self::CONFIG                    => Sales_Config::PAYMENT_MEANS_ID_TMPL,
                ],
            ],
        ];

        $_definition[self::UI_CONFIG] = [
            self::UI_CONFIG_LAYOUT_SMALL => [
                self::FLD_DOCUMENT_NUMBER,
                self::FLD_CUSTOMER_ID,
                self::FLD_NET_SUM,
                self::FLD_INVOICE_STATUS,
            ],
            self::UI_CONFIG_LAYOUT_MEDIUM => [
                self::FLD_ATTACHMENTS,
                self::FLD_TAGS,
                self::FLD_DOCUMENT_NUMBER,
                self::FLD_DOCUMENT_DATE,
                self::FLD_INVOICE_STATUS,
                self::FLD_REVERSAL,
                self::FLD_CUSTOMER_ID,
                self::FLD_CONTRACT_ID,
                self::FLD_DOCUMENT_TITLE,
                self::FLD_NET_SUM,
                self::FLD_EVAL_DIM_COST_CENTER,
            ],
            self::UI_CONFIG_LAYOUT_BIG => [
                self::FLD_ATTACHMENTS,
                self::FLD_TAGS,
                self::FLD_DESCRIPTION,
                self::FLD_DOCUMENT_NUMBER,
                self::FLD_DOCUMENT_DATE,
                self::FLD_INVOICE_STATUS,
                self::FLD_REVERSAL,
                self::FLD_CUSTOMER_ID,
                self::FLD_DEBITOR_ID,
                self::FLD_CONTRACT_ID,
                self::FLD_DOCUMENT_TITLE,
                self::FLD_NET_SUM,
                self::FLD_GROSS_SUM,
                self::FLD_EVAL_DIM_COST_CENTER,
                self::FLD_SERVICE_PERIOD_START,
                self::FLD_SERVICE_PERIOD_END,
                self::FLD_PURCHASE_ORDER_REFERENCE,
                self::FLD_VAT_PROCEDURE,
                self::FLD_LAST_DATEV_SEND_DATE,
                self::FLD_BUYER_REFERENCE,
                self::FLD_PROJECT_REFERENCE,
                self::FLD_DOCUMENT_LANGUAGE,
            ],
        ];
    }

    /**
     * holds the configuration object (must be declared in the concrete class)
     *
     * @var Tinebase_ModelConfiguration
     */
    protected static $_configurationObject = NULL;

    protected static string $_statusField = self::FLD_INVOICE_STATUS;
    protected static string $_statusConfigKey = Sales_Config::DOCUMENT_INVOICE_STATUS;
    protected static string $_documentNumberPrefix = 'IN-'; // _('IN-')

    /**
     * a copy is written by hand, no auto invoice (see findPreviousInvoice())
     */
    public function prepareForCopy(): void
    {
        parent::prepareForCopy();
        $this->{self::FLD_AUTO_INVOICE_BILLING_DATE} = null;
    }

    public function transitionFrom(Sales_Model_Document_Transition $transition)
    {
        parent::transitionFrom($transition);

        $sourceDoc = $transition->{Sales_Model_Document_Transition::FLD_SOURCE_DOCUMENTS}->getFirstRecord();
        switch ($sourceDoc->{Sales_Model_Document_TransitionSource::FLD_SOURCE_DOCUMENT_MODEL}) {
            case Sales_Model_Document_Order::class:
                $this->{self::FLD_RECIPIENT_ID} = $sourceDoc->{Sales_Model_Document_TransitionSource::FLD_SOURCE_DOCUMENT}
                    ->{Sales_Model_Document_Order::FLD_INVOICE_RECIPIENT_ID};
            case Sales_Model_Document_Invoice::class:
                break;
            default:
                throw new Tinebase_Exception_SystemGeneric('transition from ' . $sourceDoc->{Sales_Model_Document_TransitionSource::FLD_SOURCE_DOCUMENT_MODEL} . ' to ' . static::class . ' not allowed');
        }

        if (!$sourceDoc->{Sales_Model_Document_TransitionSource::FLD_SOURCE_DOCUMENT}->{Sales_Model_Document_Abstract::FLD_PAYMENT_MEANS} instanceof Tinebase_Record_RecordSet ||
                ($this->{self::FLD_PAYMENT_MEANS} = clone $sourceDoc->{Sales_Model_Document_TransitionSource::FLD_SOURCE_DOCUMENT}->{Sales_Model_Document_Abstract::FLD_PAYMENT_MEANS}
                    ->filter(Sales_Model_PaymentMeans::FLD_DEFAULT, true))->count() !== 1) {
            $this->{self::FLD_PAYMENT_MEANS} = clone
                Sales_Controller_Debitor::getInstance()->get($sourceDoc->{Sales_Model_Document_TransitionSource::FLD_SOURCE_DOCUMENT}->{Sales_Model_Document_Abstract::FLD_DEBITOR_ID}->{self::FLD_ORIGINAL_ID})
                ->{Sales_Model_Debitor::FLD_PAYMENT_MEANS}->filter(Sales_Model_PaymentMeans::FLD_DEFAULT, true);
        }

        if (Sales_Config::INVOICE_DISCOUNT_SUM === $this->{self::FLD_INVOICE_DISCOUNT_TYPE}) {
            $this->_checkProductPrecursorPositionsComplete();
        }

        $this->{self::FLD_IS_SHARED} = $transition->{Sales_Model_Document_Transition::FLD_SOURCE_DOCUMENTS}->count() > 1;
    }

    public function toUbl(): string
    {
        if (!($debitor = $this->{self::FLD_DEBITOR_ID}) instanceof Sales_Model_Debitor) {
            throw new Tinebase_Exception_UnexpectedValue(self::FLD_DEBITOR_ID . ' not set or resolved');
        }
        if (!($customer = $this->{self::FLD_CUSTOMER_ID}) instanceof Sales_Model_Customer) {
            throw new Tinebase_Exception_UnexpectedValue(self::FLD_CUSTOMER_ID . ' not set or resolved');
        }
        if (null !== $debitor->{Sales_Model_Debitor::FLD_EAS_ID} && !$debitor->{Sales_Model_Debitor::FLD_EAS_ID} instanceof Sales_Model_EDocument_EAS) {
            throw new Tinebase_Exception_UnexpectedValue('debitors eas not resolved');
        }
        if (!$this->{self::FLD_PAYMENT_MEANS} instanceof Tinebase_Record_RecordSet || !$this->{self::FLD_PAYMENT_MEANS}->getFirstRecord()->{Sales_Model_PaymentMeans::FLD_PAYMENT_MEANS_CODE} instanceof Sales_Model_EDocument_PaymentMeansCode) {
            throw new Tinebase_Exception_UnexpectedValue('payment means not resolved');
        }
        if (! $this->{self::FLD_DOCUMENT_CATEGORY} instanceof Sales_Model_Document_Category) {
            throw new Tinebase_Exception_UnexpectedValue(self::FLD_DOCUMENT_CATEGORY . ' not set or resolved');
        }
        if (!($division = $this->{self::FLD_DOCUMENT_CATEGORY}->{Sales_Model_Document_Category::FLD_DIVISION_ID}) instanceof Sales_Model_Division) {
            throw new Tinebase_Exception_UnexpectedValue(Sales_Model_Debitor::FLD_DIVISION_ID . ' on category not set or resolved');
        }
        Tinebase_Record_Expander::expandRecord($division);
        if (!$division->{Sales_Model_Division::FLD_BANK_ACCOUNTS} instanceof Tinebase_Record_RecordSet || 0 === $division->{Sales_Model_Division::FLD_BANK_ACCOUNTS}->count() || !$division->{Sales_Model_Division::FLD_BANK_ACCOUNTS}->getFirstRecord()->{Sales_Model_DivisionBankAccount::FLD_BANK_ACCOUNT} instanceof Tinebase_Model_BankAccount) {
            throw new Tinebase_Exception_UnexpectedValue(Sales_Model_Division::FLD_BANK_ACCOUNTS . ' not set or resolved');
        }
        if (!($billingAddress = $this->{self::FLD_RECIPIENT_ID}) instanceof Sales_Model_Document_Address) {
            throw new Tinebase_Exception_UnexpectedValue(self::FLD_RECIPIENT_ID . ' not set or resolved');
        }
        if (($buyerContact = $this->{self::FLD_CONTACT_ID}) && !$buyerContact instanceof Addressbook_Model_Contact) {
            throw new Tinebase_Exception_UnexpectedValue(self::FLD_CONTACT_ID . ' set but not resolved');
        }
        if (($pm = $this->{self::FLD_PAYMENT_MEANS}->filter(Sales_Model_PaymentMeans::FLD_DEFAULT, true))->count() !== 1) {
            throw new Tinebase_Exception_UnexpectedValue('only one payment means allowed');
        }
        if ($this->{self::FLD_VATEX_ID} && ! $this->{self::FLD_VATEX_ID} instanceof Sales_Model_EDocument_VATEX) {
            throw new Tinebase_Exception_UnexpectedValue(self::FLD_VATEX_ID . ' not resolved');
        }
        if (!$this->{self::FLD_SALES_TAX_BY_RATE} instanceof Tinebase_Record_RecordSet) {
            throw new Tinebase_Exception_UnexpectedValue(self::FLD_SALES_TAX_BY_RATE . ' not resolved');
        }
        if (null === $debitor->{Sales_Model_Debitor::FLD_EAS_ID} || 0 === strlen(trim((string)$debitor->{Sales_Model_Debitor::FLD_ELECTRONIC_ADDRESS}))) {
            $orgDebitor = Sales_Controller_Debitor::getInstance()->get($debitor->getIdFromProperty(Sales_Model_Debitor::FLD_ORIGINAL_ID));
            $debitor->{Sales_Model_Debitor::FLD_EAS_ID} = $orgDebitor->{Sales_Model_Debitor::FLD_EAS_ID};
            $debitor->{Sales_Model_Debitor::FLD_ELECTRONIC_ADDRESS} = $orgDebitor->{Sales_Model_Debitor::FLD_ELECTRONIC_ADDRESS};
        }
        $pm = $pm->getFirstRecord();
        /** @var Sales_Model_PaymentMeans $pm */

        if (null === ($vatProcedure = Sales_Config::getInstance()->{Sales_Config::VAT_PROCEDURES}->records->getById($this->{self::FLD_VAT_PROCEDURE}))) {
            throw new Tinebase_Exception_UnexpectedValue(self::FLD_VAT_PROCEDURE . ' ' . $this->{self::FLD_VAT_PROCEDURE} . ' not supported');
        }
        $taxId = $vatProcedure->{Sales_Model_EDocument_VATProcedure::FLD_UNTDID_5305};

        $t = Tinebase_Translation::getTranslation(Sales_Config::APP_NAME, new Zend_Locale($this->{self::FLD_DOCUMENT_LANGUAGE}));
        if ($billingAddress->{Sales_Model_Address::FLD_LANGUAGE} !== $this->{self::FLD_DOCUMENT_LANGUAGE}) {
            $billAdrT = Tinebase_Translation::getTranslation(Sales_Config::APP_NAME, new Zend_Locale($billingAddress->{Sales_Model_Address::FLD_LANGUAGE}));
        } else {
            $billAdrT = $t;
        }

        $this->calculatePricesIncludingPositions();

        $cacheDir = rtrim(Tinebase_Core::getTempDir(), '/') . '/jms/ubl';
        if (!is_dir($cacheDir)) {
            mkdir($cacheDir, recursive: true);
        }

        $serializer =
            JMS\Serializer\SerializerBuilder::create()
                ->setCacheDir($cacheDir)
                ->addMetadataDir(__DIR__ . '/../../../vendor/tine-groupware/ubl-common/src/jms', 'UBL21\Common')
                ->addMetadataDir(__DIR__ . '/../../../vendor/tine-groupware/ubl-invoice/src/jms', 'UBL21\Invoice')
                ->configureHandlers(function (HandlerRegistryInterface $h) {
                    $h->registerSubscribingHandler(new XmlSchemaDateHandler());
                    $h->registerSubscribingHandler(new BaseTypesHandler());
                })
                ->build();

        // see \Sales_Model_Document_Abstract::calculatePrices $documentPriceType
        $netPosition = $this->getActivePositions()
            ->find(Sales_Model_DocumentPosition_Abstract::FLD_UNIT_PRICE_TYPE, Sales_Config::PRICE_TYPE_NET);
        if (null !== $netPosition) {
            $documentPriceType = Sales_Config::PRICE_TYPE_NET;
        } else {
            $documentPriceType = Sales_Config::PRICE_TYPE_GROSS;
        }

        (new Tinebase_Record_Expander(self::class, [
            Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                Sales_Model_Document_Abstract::FLD_PRECURSOR_DOCUMENTS => [
                    Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                        Tinebase_Model_DynamicRecordWrapper::FLD_RECORD => [],
                    ],
                ],
            ],
        ]))->expand(new Tinebase_Record_RecordSet(self::class, [$this]));

        if (null !== $this->{self::FLD_POSITIONS}->find(Sales_Model_DocumentPosition_Abstract::FLD_REVERSAL, 1)) {
            $isStorno = true;
            if (!$this->{self::FLD_PRECURSOR_DOCUMENTS} instanceof Tinebase_Record_RecordSet || $this->{self::FLD_PRECURSOR_DOCUMENTS}->count() === 0) {
                throw new Tinebase_Exception_UnexpectedValue('precursor documents on storno/reversal not resolved or present');
            }
        } else {
            $isStorno = false;
        }

        $precursorOrder = null;
        if ($this->{self::FLD_PRECURSOR_DOCUMENTS} instanceof Tinebase_Record_RecordSet && $this->{self::FLD_PRECURSOR_DOCUMENTS}->getFirstRecord()?->{Tinebase_Model_DynamicRecordWrapper::FLD_MODEL_NAME} === Sales_Model_Document_Order::class) {
            $precursorOrder = $this->{self::FLD_PRECURSOR_DOCUMENTS}->getFirstRecord()->{Tinebase_Model_DynamicRecordWrapper::FLD_RECORD};
        }

        $ublInvoice = (new UBL21\Invoice\Invoice())
            // BT-24: Specification identifier
            ->setCustomizationID(new \UBL21\Common\CommonBasicComponents\CustomizationID('urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0'))
            // BT-23: Business process type
            ->setProfileID(new \UBL21\Common\CommonBasicComponents\ProfileID('urn:fdc:peppol.eu:2017:poacc:billing:01:1.0'))
            // BT-1: Invoice number
            ->setID(new \UBL21\Common\CommonBasicComponents\ID($this->{self::FLD_DOCUMENT_NUMBER}))
            // BT-2: Issue date
            ->setIssueDate($this->{self::FLD_DOCUMENT_DATE})
            // BG-14: Invoice period cac:InvoicePeriod' 'cbc:StartDate' 'cbc:EndDate',
            ->setInvoicePeriod($this->{self::FLD_SERVICE_PERIOD_START} && $this->{self::FLD_SERVICE_PERIOD_END} ?
                [(new \UBL21\Common\CommonAggregateComponents\InvoicePeriod())
                    ->setStartDate($this->{self::FLD_SERVICE_PERIOD_START})
                    ->setEndDate($this->{self::FLD_SERVICE_PERIOD_END}),
                ] : []
            )

            // BT-3: Invoice type code
                /*
• 326 (Partial invoice)
• 380 (Commercial invoice)
• 384 (Corrected invoice)
• 389 (Self-billed invoice)
• 381 (Credit note)
• 875 (Partial construction invoice)
• 876 (Partial final construction invoice)
• 877 (Final construction invoice)
                 */
            ->setInvoiceTypeCode(new \UBL21\Common\CommonBasicComponents\InvoiceTypeCode($isStorno ? '384' : '380'))
            // BT-5: Invoice currency code
            ->setDocumentCurrencyCode(new \UBL21\Common\CommonBasicComponents\DocumentCurrencyCode('EUR'))
            ->setAccountingSupplierParty((new \UBL21\Common\CommonAggregateComponents\AccountingSupplierParty())
                ->setParty(($supplierParty = new \UBL21\Common\CommonAggregateComponents\Party())
                    ->setPartyIdentification(array_merge(
                        trim((string)$debitor->{Sales_Model_Debitor::FLD_SELLER_IDENTIFIER}) ? [(new \UBL21\Common\CommonAggregateComponents\PartyIdentification())->setID(
                            new UBL21\Common\CommonBasicComponents\ID(trim((string)$debitor->{Sales_Model_Debitor::FLD_SELLER_IDENTIFIER}))
                        )] : [],
                        trim((string)$division->{Sales_Model_Division::FLD_SEPA_CREDITOR_ID}) ? [(new \UBL21\Common\CommonAggregateComponents\PartyIdentification())->setID(
                            (new UBL21\Common\CommonBasicComponents\ID(trim((string)$division->{Sales_Model_Division::FLD_SEPA_CREDITOR_ID})))->setSchemeID('SEPA')
                        )] : [],
                        trim((string)$division->{Sales_Model_Division::FLD_TAX_REGISTRATION_ID}) ? [(new \UBL21\Common\CommonAggregateComponents\PartyIdentification())->setID(
                            (new UBL21\Common\CommonBasicComponents\ID(trim((string)$division->{Sales_Model_Division::FLD_TAX_REGISTRATION_ID})))
                        )] : []
                    ))
                    ->setEndpointID(trim((string)$division->{Sales_Model_Division::FLD_ELECTRONIC_ADDRESS}) && $division->{Sales_Model_Division::FLD_EAS_ID} ?
                        (new \UBL21\Common\CommonBasicComponents\EndpointID(trim((string)$division->{Sales_Model_Division::FLD_ELECTRONIC_ADDRESS})))->setSchemeID($division->{Sales_Model_Division::FLD_EAS_ID}->{Sales_Model_EDocument_EAS::FLD_CODE})
                        : null
                    )
                    ->setPartyLegalEntity([(new \UBL21\Common\CommonAggregateComponents\PartyLegalEntity())
                        ->setRegistrationName(new \UBL21\Common\CommonBasicComponents\RegistrationName($division->{Sales_Model_Division::FLD_NAME})),
                    ])
                    ->setPostalAddress((new \UBL21\Common\CommonAggregateComponents\PostalAddress())
                        ->setStreetName(new \UBL21\Common\CommonBasicComponents\StreetName($division->{Sales_Model_Division::FLD_ADDR_PREFIX1}))
                        ->setAdditionalStreetName(strlen(trim((string)$division->{Sales_Model_Division::FLD_ADDR_PREFIX2})) > 0 ? new \UBL21\Common\CommonBasicComponents\AdditionalStreetName($division->{Sales_Model_Division::FLD_ADDR_PREFIX2}) : null)
                        ->setAddressLine(array_merge([],
                            strlen(trim((string)$division->{Sales_Model_Division::FLD_ADDR_PREFIX3})) > 0 ? [(new \UBL21\Common\CommonAggregateComponents\AddressLine())
                                ->setLine(new \UBL21\Common\CommonBasicComponents\Line(trim((string)$division->{Sales_Model_Division::FLD_ADDR_PREFIX3})))] : []
                        ))
                        ->setPostalZone(new \UBL21\Common\CommonBasicComponents\PostalZone($division->{Sales_Model_Division::FLD_ADDR_POSTAL}))
                        ->setCityName(new \UBL21\Common\CommonBasicComponents\CityName($division->{Sales_Model_Division::FLD_ADDR_LOCALITY}))
                        ->setCountry((new \UBL21\Common\CommonAggregateComponents\Country())
                            ->setIdentificationCode(new \UBL21\Common\CommonBasicComponents\IdentificationCode(strtoupper($division->{Sales_Model_Division::FLD_ADDR_COUNTRY})))
                        )
                    )
                    ->setContact((new \UBL21\Common\CommonAggregateComponents\Contact())
                        ->setName(new \UBL21\Common\CommonBasicComponents\Name($division->{Sales_Model_Division::FLD_CONTACT_NAME}))
                        ->setTelephone(new \UBL21\Common\CommonBasicComponents\Telephone($division->{Sales_Model_Division::FLD_CONTACT_PHONE}))
                        ->setElectronicMail(new \UBL21\Common\CommonBasicComponents\ElectronicMail($division->{Sales_Model_Division::FLD_CONTACT_EMAIL}))
                    )
                )
            )
            ->setAccountingCustomerParty(($customerParty = new \UBL21\Common\CommonAggregateComponents\AccountingCustomerParty())
                ->setParty((new \UBL21\Common\CommonAggregateComponents\Party())
                    ->setEndpointID(trim((string)$debitor->{Sales_Model_Debitor::FLD_ELECTRONIC_ADDRESS}) && $debitor->{Sales_Model_Debitor::FLD_EAS_ID} ?
                        (new \UBL21\Common\CommonBasicComponents\EndpointID(trim((string)$debitor->{Sales_Model_Debitor::FLD_ELECTRONIC_ADDRESS})))->setSchemeID($debitor->{Sales_Model_Debitor::FLD_EAS_ID}->{Sales_Model_EDocument_EAS::FLD_CODE})
                        : null
                    )
                    ->setPartyName(trim((string)$billingAddress->{Sales_Model_Address::FLD_PREFIX1}) ? [(new \UBL21\Common\CommonAggregateComponents\PartyName)->setName(new \UBL21\Common\CommonBasicComponents\Name(trim((string)$billingAddress->{Sales_Model_Address::FLD_PREFIX1})))] : [])
                    ->setPartyLegalEntity([(new \UBL21\Common\CommonAggregateComponents\PartyLegalEntity())
                        ->setRegistrationName(new \UBL21\Common\CommonBasicComponents\RegistrationName(trim((string)$billingAddress->{Sales_Model_Address::FLD_NAME}) ?: $this->{self::FLD_CUSTOMER_ID}->name)),
                    ])
                    ->setPostalAddress((new \UBL21\Common\CommonAggregateComponents\PostalAddress())
                        ->setStreetName(
                            trim((string)$billingAddress->{Sales_Model_Address::FLD_POBOX}) || trim((string)$billingAddress->{Sales_Model_Address::FLD_STREET}) ?
                                new \UBL21\Common\CommonBasicComponents\StreetName(
                                    trim((string)$billingAddress->{Sales_Model_Address::FLD_POBOX}) ?
                                        ($billAdrT->_('Postbox') . ' ' . trim((string)$billingAddress->{Sales_Model_Address::FLD_POBOX}))
                                        : trim((string)$billingAddress->{Sales_Model_Address::FLD_STREET})
                                ) : null
                             )
                        ->setAdditionalStreetName(trim((string)$billingAddress->{Sales_Model_Address::FLD_POBOX}) && trim((string)$billingAddress->{Sales_Model_Address::FLD_STREET}) ?
                            new \UBL21\Common\CommonBasicComponents\AdditionalStreetName(trim((string)$billingAddress->{Sales_Model_Address::FLD_STREET})) : null)
                        ->setPostalZone(trim((string)$billingAddress->{Sales_Model_Address::FLD_POSTALCODE}) ? new \UBL21\Common\CommonBasicComponents\PostalZone(trim((string)$billingAddress->{Sales_Model_Address::FLD_POSTALCODE})) : null)
                        ->setCityName(trim((string)$billingAddress->{Sales_Model_Address::FLD_LOCALITY}) ? new \UBL21\Common\CommonBasicComponents\CityName(trim((string)$billingAddress->{Sales_Model_Address::FLD_LOCALITY})) : null)
                        ->setCountrySubentity(trim((string)$billingAddress->{Sales_Model_Address::FLD_REGION}) ? new \UBL21\Common\CommonBasicComponents\CountrySubentity(trim((string)$billingAddress->{Sales_Model_Address::FLD_REGION})) : null)
                        ->setCountry(trim((string)$billingAddress->{Sales_Model_Address::FLD_COUNTRYNAME}) ? (new \UBL21\Common\CommonAggregateComponents\Country())
                            ->setIdentificationCode(new \UBL21\Common\CommonBasicComponents\IdentificationCode(strtoupper(trim((string)$billingAddress->{Sales_Model_Address::FLD_COUNTRYNAME}))))
                            : null
                        )
                    )
                    ->setContact((trim((string)$billingAddress->{Sales_Model_Address::FLD_PREFIX3}) || trim((string)$billingAddress->{Sales_Model_Address::FLD_PREFIX2}) || trim((string)$billingAddress->{Sales_Model_Address::FLD_EMAIL})) ?
                        (new \UBL21\Common\CommonAggregateComponents\Contact())
                            ->setName(trim((string)$billingAddress->{Sales_Model_Address::FLD_PREFIX3}) || trim((string)$billingAddress->{Sales_Model_Address::FLD_PREFIX2}) ? new \UBL21\Common\CommonBasicComponents\Name(trim((string)$billingAddress->{Sales_Model_Address::FLD_PREFIX3}) . (trim((string)$billingAddress->{Sales_Model_Address::FLD_PREFIX3}) && trim((string)$billingAddress->{Sales_Model_Address::FLD_PREFIX2}) ? PHP_EOL : '') . trim((string)$billingAddress->{Sales_Model_Address::FLD_PREFIX2})): null)
                            ->setElectronicMail(trim((string)$billingAddress->{Sales_Model_Address::FLD_EMAIL}) ? new \UBL21\Common\CommonBasicComponents\ElectronicMail(trim((string)$billingAddress->{Sales_Model_Address::FLD_EMAIL})) : null)
                        : null)
                )
            )
            ->setLegalMonetaryTotal(($legalMonetaryTotal = new \UBL21\Common\CommonAggregateComponents\LegalMonetaryTotal)
                ->setLineExtensionAmount((new \UBL21\Common\CommonBasicComponents\LineExtensionAmount($this->{self::FLD_POSITIONS_NET_SUM}))
                    ->setCurrencyID('EUR')
                )
                ->setTaxExclusiveAmount((new \UBL21\Common\CommonBasicComponents\TaxExclusiveAmount($this->{self::FLD_NET_SUM}))
                    ->setCurrencyID('EUR')
                )
                ->setTaxInclusiveAmount((new \UBL21\Common\CommonBasicComponents\TaxInclusiveAmount($this->{self::FLD_GROSS_SUM}))
                    ->setCurrencyID('EUR')
                )
                ->setPayableAmount((new \UBL21\Common\CommonBasicComponents\PayableAmount($this->{self::FLD_GROSS_SUM}))
                    ->setCurrencyID('EUR')
                )
            )
            ->addToTaxTotal(($taxTotal = new \UBL21\Common\CommonAggregateComponents\TaxTotal)
                ->setTaxAmount((new \UBL21\Common\CommonBasicComponents\TaxAmount($this->{self::FLD_SALES_TAX}))
                    ->setCurrencyID(('EUR'))
                )
            )
        ;
        /*
         * // BT-6: VAT accounting currency code 'cbc:TaxCurrencyCode'
         * // BT-7: Tax point date 'cbc:TaxPointDate'
         *
           // BT-17: Tender or lot reference 'cac:OriginatorDocumentReference' 'cbc:ID'
         * // BT-19: Buyer accounting reference 'cbc:AccountingCost's
         * // BT-22: Notes 'cbc:Note'
         *
         * 'cac:Delivery'
         * see \Einvoicing\Writers\UblWriter::addDeliveryNode
         * // BT-71: Delivery location identifier
         * // BT-72: Actual delivery date
         *
         * // BG-24: Attachments node \Einvoicing\Writers\UblWriter::addAttachmentNode
         *
         * // ??? 'cac:PayeeParty'
         */

        if (is_numeric($this->{self::FLD_PAYMENT_TERMS})) {
            // BT-9: Due date (for invoice profile)
            $paymentTermDays = (int)$this->{self::FLD_PAYMENT_TERMS};
            if (0 === $paymentTermDays) {
                $paymentTerms = $t->_('Payable immediately without deduction.');
            } else {
                $paymentTerms = str_replace('{days}', (string)$paymentTermDays, $t->_('Payable within {days} days without deduction.'));
            }
            $ublInvoice->setDueDate($this->{self::FLD_DOCUMENT_DATE}->getClone()->addDay($paymentTermDays))
                ->addToPaymentTerms((new \UBL21\Common\CommonAggregateComponents\PaymentTerms)
                    ->addToNote(new \UBL21\Common\CommonBasicComponents\Note($paymentTerms))
                );
        }

        // BT-10: Buyer reference
        if (trim((string)$this->{self::FLD_BUYER_REFERENCE})) {
            $ublInvoice->setBuyerReference(new \UBL21\Common\CommonBasicComponents\BuyerReference(trim((string)$this->{self::FLD_BUYER_REFERENCE})));
        } else {
            $ublInvoice->setBuyerReference(new \UBL21\Common\CommonBasicComponents\BuyerReference($t->_('Not provided by buyer')));
        }
        // BT-11: Project reference 'cac:ProjectReference' 'cbc:ID'
        if (trim((string)$this->{self::FLD_PROJECT_REFERENCE})) {
            $ublInvoice->setProjectReference([
                (new \UBL21\Common\CommonAggregateComponents\ProjectReference())
                    ->setID(new \UBL21\Common\CommonBasicComponents\ID(trim((string)$this->{self::FLD_PROJECT_REFERENCE}))),
            ]);
        }
        // BT-12: Contract reference
        if ($this->{self::FLD_CONTRACT_ID} instanceof Sales_Model_Contract) {
            $ublInvoice->setContractDocumentReference([
                (new \UBL21\Common\CommonAggregateComponents\ContractDocumentReference)
                    ->setID(new \UBL21\Common\CommonBasicComponents\ID($this->{self::FLD_CONTRACT_ID}->number)),
            ]);
        } elseif ($this->{self::FLD_CONTRACT_NUMBER}) {
            $ublInvoice->setContractDocumentReference([
                (new \UBL21\Common\CommonAggregateComponents\ContractDocumentReference)
                    ->setID(new \UBL21\Common\CommonBasicComponents\ID($this->{self::FLD_CONTRACT_NUMBER})),
            ]);
        }
        // BT-13: Purchase order reference
        if ($this->{self::FLD_PURCHASE_ORDER_REFERENCE} || $precursorOrder) {
            $ublInvoice->setOrderReference((new \UBL21\Common\CommonAggregateComponents\OrderReference)
                ->setID(new \UBL21\Common\CommonBasicComponents\ID(trim((string)$this->{self::FLD_PURCHASE_ORDER_REFERENCE}) ?: 'NA'))
                // BT-14: Sales order reference
                ->setSalesOrderID($precursorOrder ? new \UBL21\Common\CommonBasicComponents\SalesOrderID($precursorOrder->{Sales_Model_Document_Order::FLD_DOCUMENT_NUMBER}) : null)
            );
        }

        if ($buyerContact) {
            $customerParty->getParty()->setContact(($bContact = new \UBL21\Common\CommonAggregateComponents\Contact())
                ->setName(new \UBL21\Common\CommonBasicComponents\Name($buyerContact->n_fileas)));
            if (trim((string)$buyerContact->tel_work)) {
                $bContact->setTelephone(new \UBL21\Common\CommonBasicComponents\Telephone(trim((string)$buyerContact->tel_work)));
            }
            if (trim((string)$buyerContact->email)) {
                $bContact->setElectronicMail(new \UBL21\Common\CommonBasicComponents\ElectronicMail(trim((string)$buyerContact->email)));
            }
        }

        if ('O' !== $taxId && ($vatId = $debitor->{Sales_Model_Debitor::FLD_VAT_IDENTIFIER} ?: $customer->vatid)) {
            $customerParty->getParty()->addToPartyTaxScheme((new \UBL21\Common\CommonAggregateComponents\PartyTaxScheme())
                ->setCompanyID(new \UBL21\Common\CommonBasicComponents\CompanyID($vatId))
                ->setTaxScheme((new \UBL21\Common\CommonAggregateComponents\TaxScheme())
                    ->setID(new \UBL21\Common\CommonBasicComponents\ID('VAT'))
                )
            );
        }

        if ('O' !== $taxId && trim((string)$division->{Sales_Model_Division::FLD_VAT_NUMBER})) {
            $supplierParty
                ->addToPartyTaxScheme((new \UBL21\Common\CommonAggregateComponents\PartyTaxScheme())
                    ->setCompanyID(new \UBL21\Common\CommonBasicComponents\CompanyID(trim((string)$division->{Sales_Model_Division::FLD_VAT_NUMBER})))
                    ->setTaxScheme((new \UBL21\Common\CommonAggregateComponents\TaxScheme())
                        ->setID(new \UBL21\Common\CommonBasicComponents\ID('VAT'))
                    )
                );
        }
        // BT-32 // 'FC' aus validen xrechnungen rausgesucht, ist nicht in codeliste, unklar wo das herkommt
        if (trim((string)$division->{Sales_Model_Division::FLD_TAX_REGISTRATION_ID})) {
            $supplierParty
                ->addToPartyTaxScheme((new \UBL21\Common\CommonAggregateComponents\PartyTaxScheme())
                    ->setCompanyID(new \UBL21\Common\CommonBasicComponents\CompanyID(trim((string)$division->{Sales_Model_Division::FLD_TAX_REGISTRATION_ID})))
                    ->setTaxScheme((new \UBL21\Common\CommonAggregateComponents\TaxScheme())
                        ->setID(new \UBL21\Common\CommonBasicComponents\ID('FC'))
                    )
                );
        }

        if ($isStorno) {
            if (is_string($refDoc = $this->{self::FLD_PRECURSOR_DOCUMENTS}->getFirstRecord()->{Tinebase_Model_DynamicRecordWrapper::FLD_RECORD})) {
                $refDoc = Sales_Controller_Document_Invoice::getInstance()->get($refDoc);
            }
            // BG-3: Preceding invoice reference
            $ublInvoice->addToBillingReference((new \UBL21\Common\CommonAggregateComponents\BillingReference)
                ->setInvoiceDocumentReference((new \UBL21\Common\CommonAggregateComponents\InvoiceDocumentReference)
                    ->setID(new \UBL21\Common\CommonBasicComponents\ID($refDoc->{self::FLD_DOCUMENT_NUMBER}))
                    ->setIssueDate($refDoc->{self::FLD_DOCUMENT_DATE})
                )
            );
        }

        $lineCounter = 0;
        $linePrefix = Tinebase_Translation::getTranslation(Sales_Config::APP_NAME)->_('Row') . ' ';
        /** @var Sales_Model_DocumentPosition_Invoice $position */
        foreach ($this->getActivePositions() as $position) {
            ++$lineCounter;
            if (Sales_Model_DocumentPosition_Invoice::POS_TYPE_PRODUCT !== $position->{Sales_Model_DocumentPosition_Invoice::FLD_TYPE}) {
                continue;
            }
            // positions without price (e.g. bundle parts) are no invoice lines
            if (null === $position->{Sales_Model_DocumentPosition_Invoice::FLD_UNIT_PRICE}) {
                continue;
            }
            $ublInvoice->addToInvoiceLine((new \UBL21\Common\CommonAggregateComponents\InvoiceLine)
                ->setID(new \UBL21\Common\CommonBasicComponents\ID($position->{Sales_Model_DocumentPosition_Invoice::FLD_POS_NUMBER} ?: $linePrefix . $lineCounter))
                //->setUUID($position->getId() ? new \UBL21\Common\CommonBasicComponents\UUID($position->getId()) : null)
                ->setInvoicedQuantity((new \UBL21\Common\CommonBasicComponents\InvoicedQuantity($position->{Sales_Model_DocumentPosition_Invoice::FLD_QUANTITY}))
                    ->setUnitCode('C62')
                )
                ->setLineExtensionAmount((new \UBL21\Common\CommonBasicComponents\LineExtensionAmount($position->{Sales_Model_DocumentPosition_Invoice::FLD_NET_PRICE}))
                    ->setCurrencyID('EUR')
                )
                ->setAllowanceCharge(
                    $position->{Sales_Model_DocumentPosition_Invoice::FLD_POSITION_DISCOUNT_TYPE} && $position->{Sales_Model_DocumentPosition_Invoice::FLD_POSITION_DISCOUNT_SUM} ? [
                        (new UBL21\Common\CommonAggregateComponents\AllowanceCharge)
                            ->setChargeIndicator(false)
                            ->setAllowanceChargeReasonCode(new \UBL21\Common\CommonBasicComponents\AllowanceChargeReasonCode(95)) // https://docs.peppol.eu/poacc/billing/3.0/codelist/UNCL5189/
                            ->setAmount((new \UBL21\Common\CommonBasicComponents\Amount($allowance = (
                            Sales_Config::PRICE_TYPE_GROSS === $position->{Sales_Model_DocumentPosition_Invoice::FLD_UNIT_PRICE_TYPE} ?
                                round(($position->{Sales_Model_DocumentPosition_Invoice::FLD_POSITION_PRICE} * 100) / (100 + (float)$position->{Sales_Model_DocumentPosition_Invoice::FLD_SALES_TAX_RATE}) - $position->{Sales_Model_DocumentPosition_Invoice::FLD_NET_PRICE}, 2)
                                : $position->{Sales_Model_DocumentPosition_Invoice::FLD_POSITION_DISCOUNT_SUM})))
                                ->setCurrencyID('EUR')
                            ),
                    ] : null
                )
                ->setInvoicePeriod(
                    $position->{Sales_Model_DocumentPosition_Invoice::FLD_SERVICE_PERIOD_START} instanceof DateTime
                        && $position->{Sales_Model_DocumentPosition_Invoice::FLD_SERVICE_PERIOD_END} instanceof DateTime ?
                    [
                    (new \UBL21\Common\CommonAggregateComponents\InvoicePeriod())
                        ->setStartDate($position->{Sales_Model_DocumentPosition_Invoice::FLD_SERVICE_PERIOD_START})
                        ->setEndDate($position->{Sales_Model_DocumentPosition_Invoice::FLD_SERVICE_PERIOD_END})
                    ] : null
                )
                ->setItem((new \UBL21\Common\CommonAggregateComponents\Item)
                    ->setName($position->{Sales_Model_DocumentPosition_Invoice::FLD_TITLE} ?
                        new \UBL21\Common\CommonBasicComponents\Name($position->{Sales_Model_DocumentPosition_Invoice::FLD_TITLE})
                        : null
                    )
                    ->setDescription(trim((string)$position->{Sales_Model_DocumentPosition_Invoice::FLD_DESCRIPTION}) ?
                        [new \UBL21\Common\CommonBasicComponents\Description(trim((string)$position->{Sales_Model_DocumentPosition_Invoice::FLD_DESCRIPTION}))]
                        : null
                    )
                    ->addToClassifiedTaxCategory((new \UBL21\Common\CommonAggregateComponents\ClassifiedTaxCategory)
                        ->setID(new \UBL21\Common\CommonBasicComponents\ID($taxId))
                        ->setPercent('O' === $taxId ? null : new \UBL21\Common\CommonBasicComponents\Percent($position->{Sales_Model_DocumentPosition_Invoice::FLD_SALES_TAX_RATE}))
                        ->setTaxScheme((new \UBL21\Common\CommonAggregateComponents\TaxScheme)
                            ->setID(new \UBL21\Common\CommonBasicComponents\ID('VAT'))
                        )
                    )
                )
                ->setPrice((new \UBL21\Common\CommonAggregateComponents\Price)
                    ->setPriceAmount((new \UBL21\Common\CommonBasicComponents\PriceAmount(abs(
                        Sales_Config::PRICE_TYPE_NET === $position->{Sales_Model_DocumentPosition_Invoice::FLD_UNIT_PRICE_TYPE} ?
                            $position->{Sales_Model_DocumentPosition_Invoice::FLD_UNIT_PRICE}
                            : $position->{Sales_Model_DocumentPosition_Invoice::FLD_UNIT_PRICE} * 100 / (100 + $position->{Sales_Model_DocumentPosition_Invoice::FLD_SALES_TAX_RATE}))))
                        ->setCurrencyID('EUR')
                    )
                )
            );
        }

        $pm->toUblInvoice($ublInvoice, $this);

        // fix 0 Eur line issue -> no tax rates set
        if (0 === $this->{self::FLD_SALES_TAX_BY_RATE}->count()) {
            $this->{self::FLD_SALES_TAX_BY_RATE}->addRecord(new Sales_Model_Document_SalesTax([
                Sales_Model_Document_SalesTax::FLD_TAX_RATE => $taxId !== 'S' ? 0 : Tinebase_Config::getInstance()->{Tinebase_Config::SALES_TAX},
                Sales_Model_Document_SalesTax::FLD_TAX_AMOUNT => 0,
                Sales_Model_Document_SalesTax::FLD_NET_AMOUNT => $taxId !== 'S' ? $this->{self::FLD_NET_SUM} : 0,
                Sales_Model_Document_SalesTax::FLD_GROSS_AMOUNT => $taxId !== 'S' ? $this->{self::FLD_NET_SUM} : 0,
            ], true));
        }
        $allowances = 0.0;
        foreach ($this->{self::FLD_SALES_TAX_BY_RATE} as $taxRate) {
            $taxTotal->addToTaxSubtotal((new \UBL21\Common\CommonAggregateComponents\TaxSubtotal)
                ->setTaxableAmount((new \UBL21\Common\CommonBasicComponents\TaxableAmount($taxRate->{Sales_Model_Document_SalesTax::FLD_NET_AMOUNT}))
                    ->setCurrencyID('EUR')
                )
                ->setTaxAmount((new \UBL21\Common\CommonBasicComponents\TaxAmount($taxRate->{Sales_Model_Document_SalesTax::FLD_TAX_AMOUNT}))
                    ->setCurrencyID('EUR')
                )
                ->setTaxCategory((new \UBL21\Common\CommonAggregateComponents\TaxCategory)
                    ->setID(new \UBL21\Common\CommonBasicComponents\ID($taxId))
                    ->setTaxExemptionReasonCode($this->{self::FLD_VATEX_ID} ? new \UBL21\Common\CommonBasicComponents\TaxExemptionReasonCode($this->{self::FLD_VATEX_ID}->{Sales_Model_EDocument_VATEX::FLD_CODE}) : null)
                    ->setPercent(new \UBL21\Common\CommonBasicComponents\Percent($taxRate->{Sales_Model_Document_SalesTax::FLD_TAX_RATE}))
                    ->setTaxScheme((new \UBL21\Common\CommonAggregateComponents\TaxScheme)
                        ->setID(new \UBL21\Common\CommonBasicComponents\ID('VAT'))
                    )
                )
            );
            if ($this->{Sales_Model_Document_Invoice::FLD_INVOICE_DISCOUNT_TYPE} && $this->{Sales_Model_Document_Invoice::FLD_INVOICE_DISCOUNT_SUM}) {
                $modifier = $taxRate->{Sales_Model_Document_SalesTax::FLD_NET_AMOUNT} / $this->{Sales_Model_Document_Invoice::FLD_NET_SUM};
                $ublInvoice->addToAllowanceCharge((new UBL21\Common\CommonAggregateComponents\AllowanceCharge)
                    ->setChargeIndicator(false)
                    ->setAllowanceChargeReasonCode(new \UBL21\Common\CommonBasicComponents\AllowanceChargeReasonCode(95)) // https://docs.peppol.eu/poacc/billing/3.0/codelist/UNCL5189/
                    ->setAmount((new \UBL21\Common\CommonBasicComponents\Amount($allowance = round((
                            Sales_Config::PRICE_TYPE_GROSS === $documentPriceType ?
                                $this->{Sales_Model_Document_Invoice::FLD_POSITIONS_NET_SUM}  - $this->{Sales_Model_Document_Invoice::FLD_NET_SUM}
                                : $this->{Sales_Model_Document_Invoice::FLD_INVOICE_DISCOUNT_SUM}
                            ) * $modifier, 2)))
                        ->setCurrencyID('EUR')
                    )
                    ->addToTaxCategory((new \UBL21\Common\CommonAggregateComponents\TaxCategory)
                        ->setID(new \UBL21\Common\CommonBasicComponents\ID($taxId))
                        ->setPercent('O' === $taxId ? null : new \UBL21\Common\CommonBasicComponents\Percent($taxRate->{Sales_Model_Document_SalesTax::FLD_TAX_RATE}))
                        ->setTaxScheme((new \UBL21\Common\CommonAggregateComponents\TaxScheme)
                            ->setID(new \UBL21\Common\CommonBasicComponents\ID('VAT'))
                        )
                    ));
                $allowances += $allowance;
            }
        }

        if ($allowances !== 0.0) {
            $legalMonetaryTotal->setAllowanceTotalAmount((new \UBL21\Common\CommonBasicComponents\AllowanceTotalAmount(round($allowances, 2)))
                ->setCurrencyID('EUR')
            );
        }

        if ($debitor->{Sales_Model_Debitor::FLD_EINVOICE_CONFIG} instanceof Sales_Model_Einvoice_XRechnung) {
            if ($debitor->{Sales_Model_Debitor::FLD_EINVOICE_CONFIG}->{Sales_Model_Einvoice_XRechnung::FLD_OVERWRITES} instanceof Tinebase_Record_RecordSet) {
                /** @var Sales_Model_Einvoice_XRechnungOverwrite $overwrite */
                foreach ($debitor->{Sales_Model_Debitor::FLD_EINVOICE_CONFIG}->{Sales_Model_Einvoice_XRechnung::FLD_OVERWRITES} as $overwrite) {
                    if (!$overwrite->{Sales_Model_Einvoice_XRechnungOverwrite::FLD_XRECHNUNG_ELEMENT} instanceof Sales_Model_EDocument_XRechnungElement) {
                        $overwrite->{Sales_Model_Einvoice_XRechnungOverwrite::FLD_XRECHNUNG_ELEMENT} = Sales_Controller_EDocument_XRechnungElement::getInstance()->get($overwrite->getIdFromProperty(Sales_Model_Einvoice_XRechnungOverwrite::FLD_XRECHNUNG_ELEMENT));
                    }
                    if (!$overwrite->{Sales_Model_Einvoice_XRechnungOverwrite::FLD_XRECHNUNG_ELEMENT}->{Sales_Model_EDocument_XRechnungElement::FLD_IS_OVERRIDEABLE}) {
                        continue;
                    }
                    $overwrite->executeOverwrite($this, $ublInvoice);
                }
            }
        }

        $fs = Tinebase_FileSystem::getInstance();
        /** @var Sales_Model_Document_AttachedDocument $attachedDoc */
        foreach ($this->{self::FLD_ATTACHED_DOCUMENTS} ?? [] as $attachedDoc) {
            $attachedDocType = $attachedDoc->{Sales_Model_Document_AttachedDocument::FLD_TYPE};
            if (Sales_Model_Document_AttachedDocument::TYPE_SUPPORTING_DOCUMENT !== $attachedDocType) {
                continue;
            }
            $node = $fs->get($attachedDoc->{Sales_Model_Document_AttachedDocument::FLD_NODE_ID});
            // BG-24: Additional supporting documents
            $ublInvoice->addToAdditionalDocumentReference((new \UBL21\Common\CommonAggregateComponents\AdditionalDocumentReference())
                // BT-122: Supporting document reference
                ->setID(new \UBL21\Common\CommonBasicComponents\ID($node->name))
                // BT-125: Attached document
                ->setAttachment((new \UBL21\Common\CommonAggregateComponents\Attachment())
                    ->setEmbeddedDocumentBinaryObject((new \UBL21\Common\CommonBasicComponents\EmbeddedDocumentBinaryObject($fs->getNodeContents($node->getId())))
                        // BT-125-1: Attached document Mime code
                        ->setMimeCode($node->contenttype)
                        // BT-125-2: Attached document Filename
                        ->setFilename($node->name)
                    )
                )
            );
        }

        $xml = $serializer->serialize($ublInvoice, 'xml');
        return $xml;
    }

    /**
     * latest auto invoice of the contract that is not reversed (a reversed invoice is replaced by a new one) - the auto
     * invoicing takes the positions of the next invoice from it
     *
     * NOTE: an invoice of the contract written by hand (e.g. between two runs of the auto invoicing) is no previous
     *  invoice, neither is a reversal
     *
     * @param string|null $excludeId e.g. the invoice the previous one is searched for
     * @param self|null $before only invoices before this one (document date, then creation time) - e.g. for an older
     *  invoice, not the latest of the contract
     */
    public static function findPreviousInvoice(
        string $contractId,
        ?string $excludeId = null,
        ?self $before = null
    ): ?self {
        if ($before && $before->{self::FLD_DOCUMENT_DATE} instanceof Tinebase_DateTime) {
            $date = $before->{self::FLD_DOCUMENT_DATE}->format('Y-m-d');
            $candidates = static::_searchPreviousInvoices($contractId, $excludeId ?: $before->getId(), [
                ['field' => self::FLD_DOCUMENT_DATE, 'operator' => 'before_or_equals', 'value' => $date],
            ], 50);
            foreach ($candidates as $candidate) {
                $candidateDate = $candidate->{self::FLD_DOCUMENT_DATE}?->format('Y-m-d');
                $createdBefore = !$before->creation_time || !$candidate->creation_time
                    || $candidate->creation_time < $before->creation_time;
                if ($candidateDate < $date || $createdBefore) {
                    return $candidate;
                }
            }
            return null;
        }
        return static::_searchPreviousInvoices($contractId, $excludeId, [], 1)->getFirstRecord();
    }

    /**
     * the auto invoices of the contract that are not reversed, latest first
     */
    protected static function _searchPreviousInvoices(
        string $contractId,
        ?string $excludeId,
        array $additionalFilter,
        int $limit
    ): Tinebase_Record_RecordSet {
        $filter = [
            ['field' => self::FLD_CONTRACT_ID, 'operator' => 'equals', 'value' => $contractId],
            // only the auto invoicing sets the billing date (it isn't taken over by follow-up documents / reversals)
            ['field' => self::FLD_AUTO_INVOICE_BILLING_DATE, 'operator' => 'notnull', 'value' => null],
            // NOTE: not includes NULL
            [
                'field' => self::FLD_REVERSED_STATUS,
                'operator' => 'not',
                'value' => Sales_Config::DOCUMENT_REVERSED_STATUS_REVERSED,
            ],
        ];
        if ($excludeId) {
            $filter[] = ['field' => 'id', 'operator' => 'not', 'value' => $excludeId];
        }
        return Sales_Controller_Document_Invoice::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(self::class, array_merge($filter, $additionalFilter)),
            new Tinebase_Model_Pagination([
                Tinebase_Model_Pagination::FLD_SORT => [self::FLD_DOCUMENT_DATE, 'creation_time'],
                Tinebase_Model_Pagination::FLD_DIR => ['DESC', 'DESC'],
                Tinebase_Model_Pagination::FLD_LIMIT => $limit,
            ])
        );
    }

    /**
     * the positions of the invoice are in its pdf attachment: only one position "Gesamtbetrag gem. Anlage"
     */
    public static function isPositionsInPdf(self $invoice): bool
    {
        if (!$invoice->{self::FLD_POSITIONS} instanceof Tinebase_Record_RecordSet) {
            (new Tinebase_Record_Expander(self::class, [
                Tinebase_Record_Expander::EXPANDER_PROPERTIES => [self::FLD_POSITIONS => []],
            ]))->expand(new Tinebase_Record_RecordSet(self::class, [$invoice]));
        }
        return $invoice->{self::FLD_POSITIONS}->count() === 1 && self::POSITIONS_IN_PDF_TITLE ===
            $invoice->{self::FLD_POSITIONS}->getFirstRecord()->{Sales_Model_DocumentPosition_Invoice::FLD_TITLE};
    }

    public static function getPdfAttachment(self $invoice): ?Tinebase_Model_Tree_Node
    {
        Tinebase_FileSystem_RecordAttachments::getInstance()->getRecordAttachments($invoice);
        foreach ($invoice->attachments ?? [] as $attachment) {
            if (str_ends_with($attachment->name, '.pdf')) {
                return $attachment;
            }
        }
        return null;
    }

    /**
     * prepares positions read from a pdf (createPositionsFromFileLocation): positions with a price are products with
     * the sales tax rate of the vat procedure (standard: the configured sales tax - the pdf may not name one) and
     * computed prices (a flat price without quantity / unit price: quantity 1), the others are headings (no
     * description) or texts without service period. Titles are cut to 255 characters.
     *
     * @param Tinebase_Record_RecordSet $positions Sales_Model_DocumentPosition_Invoice
     * @param string|null $vatProcedure vat procedure of the invoice, null: standard
     */
    public static function preparePositionsFromFile(
        Tinebase_Record_RecordSet $positions,
        ?string $vatProcedure = null
    ): void {
        $salesTaxRate = null === $vatProcedure || Sales_Config::VAT_PROCEDURE_STANDARD === $vatProcedure
            ? (float)Tinebase_Config::getInstance()->{Tinebase_Config::SALES_TAX} : 0;

        /** @var Sales_Model_DocumentPosition_Invoice $position */
        foreach ($positions as $position) {
            if (null !== $position->{Sales_Model_DocumentPosition_Invoice::FLD_POSITION_PRICE}) {
                $position->{Sales_Model_DocumentPosition_Invoice::FLD_TYPE} =
                    Sales_Model_DocumentPosition_Abstract::POS_TYPE_PRODUCT;
                $position->{Sales_Model_DocumentPosition_Invoice::FLD_SALES_TAX_RATE} = $salesTaxRate;
                // the position price is computed from quantity and unit price (computePrice, also when saving)
                if (null === $position->{Sales_Model_DocumentPosition_Invoice::FLD_QUANTITY}) {
                    $position->{Sales_Model_DocumentPosition_Invoice::FLD_QUANTITY} = 1;
                }
                if (
                    null === $position->{Sales_Model_DocumentPosition_Invoice::FLD_UNIT_PRICE}
                    && (float)$position->{Sales_Model_DocumentPosition_Invoice::FLD_QUANTITY} !== 0.0
                ) {
                    $position->{Sales_Model_DocumentPosition_Invoice::FLD_UNIT_PRICE} =
                        $position->{Sales_Model_DocumentPosition_Invoice::FLD_POSITION_PRICE}
                        / $position->{Sales_Model_DocumentPosition_Invoice::FLD_QUANTITY};
                }
                $position->computePrice();
            } else {
                $position->{Sales_Model_DocumentPosition_Invoice::FLD_TYPE} =
                    empty($position->{Sales_Model_DocumentPosition_Invoice::FLD_DESCRIPTION}) ?
                        Sales_Model_DocumentPosition_Abstract::POS_TYPE_HEADING :
                        Sales_Model_DocumentPosition_Abstract::POS_TYPE_TEXT;
                $position->{Sales_Model_DocumentPosition_Invoice::FLD_SERVICE_PERIOD_START} = null;
                $position->{Sales_Model_DocumentPosition_Invoice::FLD_SERVICE_PERIOD_END} = null;
            }

            if (mb_strlen((string)$position->title) > 255) {
                $position->title = mb_substr($position->title, 0, 252) . '...';
            }
        }
    }

    /**
     * prepares the positions read from the pdf of the previous invoice for the next invoice: like
     * preparePositionsFromFile (sales tax rate of the vat procedure of the previous invoice), the service period of
     * products is moved on by its length
     *
     * @param Tinebase_Record_RecordSet $positions Sales_Model_DocumentPosition_Invoice
     * @param self $prevInvoice
     * @param Tinebase_DateTime|null $periodStart service period of the new invoice: positions whose moved service
     * @param Tinebase_DateTime|null $periodEnd   period is outside of it get $checkTag
     * @param Tinebase_Model_Tag|null $checkTag
     */
    public static function preparePositionsFromPreviousInvoicePdf(
        Tinebase_Record_RecordSet $positions,
        self $prevInvoice,
        ?Tinebase_DateTime $periodStart = null,
        ?Tinebase_DateTime $periodEnd = null,
        ?Tinebase_Model_Tag $checkTag = null
    ): void {
        self::preparePositionsFromFile($positions, $prevInvoice->{self::FLD_VAT_PROCEDURE});
        self::movePositionsAPeriodAhead($positions, $periodStart, $periodEnd, $checkTag);
    }

    public static function movePositionsAPeriodAhead(
        Tinebase_Record_RecordSet $positions,
        ?Tinebase_DateTime $periodStart = null,
        ?Tinebase_DateTime $periodEnd = null,
        ?Tinebase_Model_Tag $checkTag = null
    ): void {
        /** @var Sales_Model_DocumentPosition_Invoice $position */
        foreach ($positions as $position) {
            if (
                Sales_Model_DocumentPosition_Abstract::POS_TYPE_PRODUCT !==
                $position->{Sales_Model_DocumentPosition_Invoice::FLD_TYPE}
            ) {
                continue;
            }
            $start = $position->{Sales_Model_DocumentPosition_Invoice::FLD_SERVICE_PERIOD_START};
            $end = $position->{Sales_Model_DocumentPosition_Invoice::FLD_SERVICE_PERIOD_END};
            if ($start && $end) {
                $months = round(($end->getTimestamp() - $start->getTimestamp()) / (30 * 24 * 60 * 60));
                $start->addMonth($months);
                $end = $start->getClone()->addMonth($months)->subDay(1);
                $position->{Sales_Model_DocumentPosition_Invoice::FLD_SERVICE_PERIOD_END} = $end;
                if (
                    $checkTag && $periodStart && $periodEnd
                    && ($start->isEarlier($periodStart) || $end->isLater($periodEnd))
                ) {
                    $position->tags = new Tinebase_Record_RecordSet(Tinebase_Model_Tag::class, [clone $checkTag]);
                }
            }
        }
    }

    /**
     * the configs createPositionsFromFileLocation needs (docling-serve and llm), the api keys are optional
     */
    public static function canParseUnstructuredDocuments(): bool
    {
        return !empty(Tinebase_Config::getInstance()->{Tinebase_Config::DOCLING_SERVE_URL})
            && !empty(Tinebase_Config::getInstance()->{Tinebase_Config::LLM_API_URL})
            && !empty(Sales_Config::getInstance()->{Sales_Config::UNSTRUCTURED_DOCUMENT_PARSER_LLM});
    }

    /**
     * reads an invoice from a pdf attachment of an invoice, e.g. the previous invoice of a contract
     * (createPositionsFromFileLocation)
     */
    public static function createPositionsFromPdfAttachment(self $invoice, Tinebase_Model_Tree_Node $attachment): self
    {
        return self::createPositionsFromFileLocation(new Tinebase_Model_FileLocation([
            Tinebase_Model_FileLocation::FLD_LOCATION => new Tinebase_Model_FileLocation_RecordAttachment([
                Tinebase_Model_FileLocation_RecordAttachment::FLD_RECORD_ID => $invoice->getId(),
                Tinebase_Model_FileLocation_RecordAttachment::FLD_MODEL => self::class,
                Tinebase_Model_FileLocation_RecordAttachment::FLD_NAME => $attachment->name,
            ]),
            Tinebase_Model_FileLocation::FLD_MODEL_NAME => Tinebase_Model_FileLocation_RecordAttachment::class,
        ]));
    }

    public static function createPositionsFromFileLocation(Tinebase_Model_FileLocation $fileLocation): self
    {
        $mdContent = null;
        if ($doclingUrl = Tinebase_Config::getInstance()->{Tinebase_Config::DOCLING_SERVE_URL}) {
            $doclingClient = Tinebase_Core::getHttpClient($doclingUrl . '/v1/convert/file', [
                'timeout' => 120,
            ]);
            if ($apiKey = Tinebase_Config::getInstance()->{Tinebase_Config::DOCLING_SERVE_API_KEY}) {
                $doclingClient->setHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                ]);
            }
            $doclingClient->setMethod(Zend_Http_Client::POST);
            $doclingClient->setFileUpload($fileLocation->getName(), 'files', $fileLocation->getContent(), 'application/pdf');
            $doclingClient->setParameterPost([
                'force_ocr' => false,
                'image_export_mode' => 'placeholder',
                'do_pdf_heading_hierarchy' => 'true',
//                'pipeline' => 'vlm',
//                // Enum: "smoldocling" "smoldocling_vllm" "granite_vision" "granite_vision_vllm" "granite_vision_ollama" "got_ocr_2" "granite_docling" "granite_docling_vllm" "deepseekocr_ollama"
//                'vlm_pipeline_model' => 'granite_docling',
//                'ocr_engine' => 'tesseract',
//                'orc_lang' => 'deu,eng'
            ]);

            try {
                $doclingResponse = $doclingClient->request();
                Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' ' . $doclingResponse->getStatus() . ' ' .
                    $doclingResponse->getMessage() . PHP_EOL . $doclingResponse->getBody());
                if ($doclingResponse->getStatus() === 200) {
                    $mdContent = json_decode($doclingResponse->getBody(), true)['document']['md_content'];
                } else {
                    throw new Exception('failed docling request: ' . $doclingResponse->getRawBody());
                }

            } catch (Exception $e) {
                Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__ . ' unsuccessful dockling request: ' . $e->getMessage());
            }
        }

        if ($mdContent && $llmUrl = Tinebase_Config::getInstance()->{Tinebase_Config::LLM_API_URL}) {

            $modelCatalog = new ModelCatalog([
                Sales_Config::getInstance()->{Sales_Config::UNSTRUCTURED_DOCUMENT_PARSER_LLM} => [
                    'class' => CompletionsModel::class,
                    'capabilities' => [
                        Capability::INPUT_MESSAGES,
                        Capability::OUTPUT_TEXT,
                        Capability::OUTPUT_STREAMING,
                        Capability::OUTPUT_STRUCTURED,
                        Capability::INPUT_IMAGE,
                        Capability::TOOL_CALLING,
                    ],
                ],
            ]);

            $httpClient = new TraceableHttpClient(HttpClient::create(['max_duration' => 600, 'timeout' => 600]));
            $platform = Factory::createPlatform(
                $llmUrl,
                Tinebase_Config::getInstance()->{Tinebase_Config::LLM_API_KEY},
                $httpClient,
                $modelCatalog
                //completionsPath: '/v1/chat/completions',
            );

            $messages = new MessageBag(
                Message::forSystem(<<<EOT
You are a professional accounting data extraction system.

The document may be German or English.

Your task:
Extract invoice title and positions strictly from the provided text.

CRITICAL RULES:
- Return ONLY valid JSON.
- Do NOT include markdown.
- Do NOT include explanations.
- Do NOT calculate missing values.
- Do NOT infer values that are not explicitly written.
- Do NOT use None as value, use null instead.
- If a value is not explicitly present, return null.
- Numbers must be JSON numbers (not strings).
- Use dot as decimal separator.
- Dates must be ISO format YYYY-MM-DD.
- Currency must be a 3-letter ISO 4217 code (e.g. EUR, USD).
- Do NOT wrap the JSON in markdown.
- Do NOT use ```json code blocks.
- Fields with enumerated values must match exactly one of the allowed values.
- Only include data explicitly present in the document.
- Title must not be longer than 255 characters. Longer text belongs into description.
- The provided text may contain date formats like MM/YYYY which means from first to last day of that month.
- The provided text may contain date formats like MM/YYYY - MM/YYYY which means from first day of the first month to last day of last month.
- Do not ignore text positions.
- The invoice title follows the word "Rechnung" or "Invoice", it may not be present, leave it null in that case.
- Units should be one of 'null', 'piece', 'hour', 'week', 'month', 'year', 'gigabyte'. Null is always null, if a value is present and in doubt fallback is 'piece'. If the unit contains more than one unit, for example 'piece / month': always use the unit other than 'piece' - in this case: 'month'


Return ONLY valid JSON in this exact structure:

{
  "title": string | null,
  "positions": [
    {
      "pos_number": string | null,
      "title": string | null,
      "description": string | null,
      "quantity": number | null,
      "unit": string | null,
      "unit_price": number | null,
      "position_price": number | null,
      "service_period_start": "YYYY-MM-DD" | null
      "service_period_end": "YYYY-MM-DD" | null
    }
  ],
}
EOT
                ),
                Message::ofUser($mdContent),
            );
            try {
                $result = $platform->invoke(
                    Sales_Config::getInstance()->{Sales_Config::UNSTRUCTURED_DOCUMENT_PARSER_LLM},
                    $messages,
                    [
                        PlatformOptions::MAX_OUTPUT_TOKENS => 32768 * 2,
                        'temperature' => 1,
                        'top_p' => 0.95,
                        'reasoning_effort' => 'medium',
                    ]
                );
            } finally {
                if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) {
                    foreach ($httpClient->getTracedRequests() as $request) {
                        Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__ . ' LLM request: '
                            . $request['method'] . ' ' . $request['url'] . "\n" . ($request['options']['body'] ?? ''));
                    }
                }
            }

            $resultText = $result->asText();

            if (Tinebase_Core::isLogLevel(Zend_Log::INFO)) Tinebase_Core::getLogger()->info(__METHOD__ . '::' . __LINE__
                . ' ' . (empty($resultText) ? print_r($result->getRawResult()->getData(), true) : $resultText));

            if (!($result = json_decode($resultText, true)) || !is_array($result[Sales_Model_Document_Invoice::FLD_POSITIONS] ?? null)) {
                throw new Tinebase_Exception('bad llm response');
            }

            $units = Sales_Controller_EDocument_UnitOfMeasure::getInstance()->getAll();
            Tinebase_Record_Expander::expandRecords($units);
            $piece = $units->find(Sales_Model_EDocument_UnitOfMeasure::FLD_CODE, 'H87');
            foreach ($result[Sales_Model_Document_Invoice::FLD_POSITIONS] as $offset => &$position) {
                $position[Sales_Model_DocumentPosition_Invoice::FLD_SORTING] = ($offset + 1) * 10000;
                // the unit record (not only its id): the dialog shows the positions before they are saved
                if ($unit = ($position[Sales_Model_DocumentPosition_Invoice::FLD_UNIT] ?? false)) {
                    if ('piece' === $unit) {
                        $position[Sales_Model_DocumentPosition_Invoice::FLD_UNIT] = $piece->toArray();
                    } else {
                        $position[Sales_Model_DocumentPosition_Invoice::FLD_UNIT] = ($units->find(
                            fn($unit) => $unit->{Sales_Model_EDocument_UnitOfMeasure::FLD_NAME}->find(
                                Sales_Model_EDocument_UnitOfMeasureLocalization::FLD_TEXT,
                                $position[Sales_Model_DocumentPosition_Invoice::FLD_UNIT]
                            ),
                            null
                        ) ?? $piece)->toArray();
                    }
                }
            }

            return new self($result, true);
        }

        throw new Tinebase_Exception('config not properly configured');
    }
}
