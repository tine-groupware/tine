<?php declare(strict_types=1);
/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Sales
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2021-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

use Sales_Model_Customer as SMC;
use Sales_Model_Debitor as SMDN;
use Sales_Model_Document_Order as SMDOrder;
use Sales_Model_Document_Offer as SMDOffer;

/**
 * Test class for Sales_Frontend_Json
 */
class Sales_Document_JsonTest extends Sales_Document_Abstract
{
    /**
     * @var Sales_Frontend_Json
     */
    protected $_instance = null;

    protected function setUp(): void
    {
        parent::setUp();

        Tinebase_TransactionManager::getInstance()->unitTestForceSkipRollBack(true);

        $this->_instance = new Sales_Frontend_Json();
    }

    public function testGetMatchingSharedOrderDocumentTransition()
    {
        $contractCtrl = Sales_Controller_Contract::getInstance();
        $orderCtrl = Sales_Controller_Document_Order::getInstance();
        $customer = $this->_createCustomer();

        $contract1 = $contractCtrl->create(new Sales_Model_Contract([
            'title' => 'contract1',
        ], true));
        $contract2 = $contractCtrl->create(new Sales_Model_Contract([
            'title' => 'contract1',
        ], true));

        $postal1 = clone $customer->postal;
        $postal1->{Sales_Model_Address::FLD_POSTALCODE} = 'unittest';

        $commonFlds = [
            SMDOrder::FLD_CUSTOMER_ID => $customer,
            SMDOrder::FLD_ORDER_STATUS => SMDOrder::STATUS_ACCEPTED,
            SMDOrder::FLD_SHARED_INVOICE => true,
        ];
        $orders = [
            $orderCtrl->create(new SMDOrder(array_merge($commonFlds, [
                SMDOrder::FLD_RECIPIENT_ID => $customer->postal,
                SMDOrder::FLD_INVOICE_RECIPIENT_ID => $customer->postal,
            ]), true)),
            $orderCtrl->create(new SMDOrder(array_merge($commonFlds, [
                SMDOrder::FLD_RECIPIENT_ID => $customer->postal,
                SMDOrder::FLD_INVOICE_RECIPIENT_ID => $customer->postal,
            ]), true)),
            $orderCtrl->create(new SMDOrder(array_merge($commonFlds, [
                SMDOrder::FLD_RECIPIENT_ID => $postal1,
                SMDOrder::FLD_INVOICE_RECIPIENT_ID => $postal1,
            ]), true)),
            $orderCtrl->create(new SMDOrder(array_merge($commonFlds, [
                SMDOrder::FLD_RECIPIENT_ID => $customer->postal,
                SMDOrder::FLD_INVOICE_RECIPIENT_ID => $customer->postal,
                SMDOrder::FLD_CONTRACT_ID => $contract1->getId(),
            ]), true)),
            $orderCtrl->create(new SMDOrder(array_merge($commonFlds, [
                SMDOrder::FLD_RECIPIENT_ID => $postal1,
                SMDOrder::FLD_INVOICE_RECIPIENT_ID => $postal1,
                SMDOrder::FLD_CONTRACT_ID => $contract1->getId(),
            ]), true)),
            $orderCtrl->create(new SMDOrder(array_merge($commonFlds, [
                SMDOrder::FLD_RECIPIENT_ID => $customer->postal,
                SMDOrder::FLD_INVOICE_RECIPIENT_ID => $customer->postal,
                SMDOrder::FLD_CONTRACT_ID => $contract2->getId(),
            ]), true)),
            $orderCtrl->create(new SMDOrder(array_merge($commonFlds, [
                SMDOrder::FLD_RECIPIENT_ID => $customer->postal,
                SMDOrder::FLD_INVOICE_RECIPIENT_ID => $customer->postal,
                SMDOrder::FLD_CONTRACT_ID => $contract2->getId(),
            ]), true)),
            $orderCtrl->create(new SMDOrder(array_merge($commonFlds, [
                SMDOrder::FLD_RECIPIENT_ID => $postal1,
                SMDOrder::FLD_INVOICE_RECIPIENT_ID => $postal1,
                SMDOrder::FLD_CONTRACT_ID => $contract2->getId(),
            ]), true)),
            $orderCtrl->create(new SMDOrder(array_merge($commonFlds, [
                SMDOrder::FLD_RECIPIENT_ID => $customer->postal,
            ]), true)),
            $orderCtrl->create(new SMDOrder(array_merge($commonFlds, [
                SMDOrder::FLD_RECIPIENT_ID => $customer->postal,
            ]), true)),
        ];

        $expectedResult = [
            ['count' => 2, 'ids' => [$orders[0]->getId(), $orders[1]->getId()]],
            ['count' => 2, 'ids' => [$orders[0]->getId(), $orders[1]->getId()]],
            ['count' => 1, 'ids' => [$orders[2]->getId()]],
            ['count' => 1, 'ids' => [$orders[3]->getId()]],
            ['count' => 1, 'ids' => [$orders[4]->getId()]],
            ['count' => 2, 'ids' => [$orders[5]->getId(), $orders[6]->getId()]],
            ['count' => 2, 'ids' => [$orders[5]->getId(), $orders[6]->getId()]],
            ['count' => 1, 'ids' => [$orders[7]->getId()]],
            ['count' => 2, 'ids' => [$orders[8]->getId(), $orders[9]->getId()]],
            ['count' => 2, 'ids' => [$orders[8]->getId(), $orders[9]->getId()]],
        ];

        foreach ($orders as $idx => $order) {
            $result = $this->_instance->getMatchingSharedOrderDocumentTransition($order->getId(), Sales_Model_Document_Invoice::class);
            $this->assertNotEmpty($result);
            $this->assertCount($expectedResult[$idx]['count'], $result[Sales_Model_Document_Transition::FLD_SOURCE_DOCUMENTS]);
            foreach ($result[Sales_Model_Document_Transition::FLD_SOURCE_DOCUMENTS] as $src) {
                $this->assertContains($src[Sales_Model_Document_TransitionSource::FLD_SOURCE_DOCUMENT]['id'], $expectedResult[$idx]['ids']);
            }
        }
    }

    public function testOfferPaperSlip(): void
    {
        $customer = $this->_createCustomer();
        $customerData = $customer->toArray();

        $document = new SMDOffer([
            SMDOffer::FLD_CUSTOMER_ID => $customerData,
            SMDOffer::FLD_OFFER_STATUS => SMDOffer::STATUS_DRAFT
        ]);
        $document = $this->_instance->saveDocument_Offer($document->toArray(true));

        try {
            if ((!$oldSvc = Tinebase_Config::getInstance()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_PREVIEW_SERVICE_URL})) {
                Tinebase_Config::getInstance()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_PREVIEW_SERVICE_URL} = 'http://here.there/path';
            }
            Sales_Export_DocumentPdf::$previewService = new Tinebase_FileSystem_TestPreviewService();
            $app = Tinebase_Application::getInstance()->getApplicationByName(OnlyOfficeIntegrator_Config::APP_NAME);
            $app->status = Tinebase_Application::DISABLED;
            Tinebase_Application::getInstance()->updateApplication($app);
            $document = $this->_instance->createPaperSlip(SMDOffer::class, $document['id']);
            $this->assertSame($document[Sales_Model_Document_Abstract::FLD_DOCUMENT_SEQ], $document[Sales_Model_Document_Abstract::FLD_ATTACHED_DOCUMENTS][0][Sales_Model_Document_AttachedDocument::FLD_CREATED_FOR_SEQ]);
            $document = $this->_instance->getDocument_Offer($document['id']);
            $this->assertSame($document[Sales_Model_Document_Abstract::FLD_DOCUMENT_SEQ], $document[Sales_Model_Document_Abstract::FLD_ATTACHED_DOCUMENTS][0][Sales_Model_Document_AttachedDocument::FLD_CREATED_FOR_SEQ]);

            $newDocument = $this->_instance->createPaperSlip(SMDOffer::class, $document['id']);
            $this->assertNotSame($newDocument['seq'], $document['seq']);
            $this->assertSame($newDocument[Sales_Model_Document_Abstract::FLD_DOCUMENT_SEQ], $newDocument[Sales_Model_Document_Abstract::FLD_ATTACHED_DOCUMENTS][0][Sales_Model_Document_AttachedDocument::FLD_CREATED_FOR_SEQ]);
            $newDocument = $this->_instance->getDocument_Offer($document['id']);
            $this->assertSame($newDocument[Sales_Model_Document_Abstract::FLD_DOCUMENT_SEQ], $newDocument[Sales_Model_Document_Abstract::FLD_ATTACHED_DOCUMENTS][0][Sales_Model_Document_AttachedDocument::FLD_CREATED_FOR_SEQ]);

            // the paperslip is current until the document changes
            $getPaperslip = function (string $id): ?Sales_Model_Document_AttachedDocument {
                $offer = Sales_Controller_Document_Offer::getInstance()->get($id);
                Tinebase_Record_Expander::expandRecord($offer);
                return $offer->getCurrentAttachedDocument(Sales_Model_Document_AttachedDocument::TYPE_PAPERSLIP);
            };
            $attachedDocData = $newDocument[Sales_Model_Document_Abstract::FLD_ATTACHED_DOCUMENTS][0];
            $paperslipNodeId = $attachedDocData[Sales_Model_Document_AttachedDocument::FLD_NODE_ID];
            $paperslipNodeId = is_array($paperslipNodeId) ? $paperslipNodeId['id'] : $paperslipNodeId;
            $this->assertSame(
                $paperslipNodeId,
                $getPaperslip($document['id'])?->getIdFromProperty(Sales_Model_Document_AttachedDocument::FLD_NODE_ID)
            );

            $newDocument[SMDOffer::FLD_DOCUMENT_TITLE] = 'changed title';
            $newDocument = $this->_instance->saveDocument_Offer($newDocument);
            $this->assertGreaterThan(
                $attachedDocData[Sales_Model_Document_AttachedDocument::FLD_CREATED_FOR_SEQ],
                $newDocument[Sales_Model_Document_Abstract::FLD_DOCUMENT_SEQ]
            );
            $this->assertNull($getPaperslip($document['id']), 'paperslip of an older document_seq must not be current');
        } finally {
            Sales_Export_DocumentPdf::$previewService = null;
            Tinebase_Config::getInstance()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_PREVIEW_SERVICE_URL} = $oldSvc;
        }
    }

    public function testSupportingDocumentsFromClient(): void
    {
        $document = $this->_instance->saveDocument_Offer((new SMDOffer([
            SMDOffer::FLD_CUSTOMER_ID => $this->_createCustomer()->toArray(),
            SMDOffer::FLD_OFFER_STATUS => SMDOffer::STATUS_DRAFT
        ]))->toArray(true));

        // two attachments, the first one is a paperslip (created by the server)
        $docCtrl = Sales_Controller_Document_Offer::getInstance();
        $offer = $docCtrl->get($document['id']);
        $offer->attachments = new Tinebase_Record_RecordSet(Tinebase_Model_Tree_Node::class, array_map(function ($name) {
            file_put_contents($path = Tinebase_TempFile::getTempPath(), $name);
            return ['name' => $name, 'tempFile' => Tinebase_TempFile::getInstance()->createTempFile($path)];
        }, ['paperslip.pdf', 'supporting.pdf']), true);
        $offer = $docCtrl->update($offer);
        $paperslipNodeId = $offer->attachments->find('name', 'paperslip.pdf')->getId();
        $supportingNodeId = $offer->attachments->find('name', 'supporting.pdf')->getId();
        $offer->{SMDOffer::FLD_ATTACHED_DOCUMENTS} = new Tinebase_Record_RecordSet(Sales_Model_Document_AttachedDocument::class, [[
            Sales_Model_Document_AttachedDocument::FLD_TYPE => Sales_Model_Document_AttachedDocument::TYPE_PAPERSLIP,
            Sales_Model_Document_AttachedDocument::FLD_NODE_ID => $paperslipNodeId,
            Sales_Model_Document_AttachedDocument::FLD_CREATED_FOR_SEQ => $offer->{SMDOffer::FLD_DOCUMENT_SEQ} + 1,
        ]], true);
        $docCtrl->update($offer);
        $document = $this->_instance->getDocument_Offer($document['id']);
        $paperslip = $document[SMDOffer::FLD_ATTACHED_DOCUMENTS][0];

        $assertAttachedDocs = function (array $document, array $expected, string $msg) use ($paperslip) {
            $actual = [];
            foreach ($document[SMDOffer::FLD_ATTACHED_DOCUMENTS] as $attachedDoc) {
                $actual[$attachedDoc[Sales_Model_Document_AttachedDocument::FLD_NODE_ID]] = $attachedDoc[Sales_Model_Document_AttachedDocument::FLD_TYPE];
                if ($attachedDoc['id'] === $paperslip['id']) {
                    $this->assertSame($paperslip[Sales_Model_Document_AttachedDocument::FLD_CREATED_FOR_SEQ],
                        $attachedDoc[Sales_Model_Document_AttachedDocument::FLD_CREATED_FOR_SEQ], $msg . ': paperslip changed');
                }
            }
            ksort($actual);
            ksort($expected);
            $this->assertSame($expected, $actual, $msg);
        };

        // the client tries to change the paperslip, to add an edocument and a supporting doc of an unknown node
        $document[SMDOffer::FLD_ATTACHED_DOCUMENTS] = [
            array_merge($paperslip, [
                Sales_Model_Document_AttachedDocument::FLD_TYPE => Sales_Model_Document_AttachedDocument::TYPE_SUPPORTING_DOCUMENT,
                Sales_Model_Document_AttachedDocument::FLD_CREATED_FOR_SEQ => 99,
            ]), [
                Sales_Model_Document_AttachedDocument::FLD_TYPE => Sales_Model_Document_AttachedDocument::TYPE_EDOCUMENT,
                Sales_Model_Document_AttachedDocument::FLD_NODE_ID => $supportingNodeId,
                Sales_Model_Document_AttachedDocument::FLD_CREATED_FOR_SEQ => 1,
            ], [
                Sales_Model_Document_AttachedDocument::FLD_TYPE => Sales_Model_Document_AttachedDocument::TYPE_SUPPORTING_DOCUMENT,
                Sales_Model_Document_AttachedDocument::FLD_NODE_ID => Tinebase_Record_Abstract::generateUID(),
                Sales_Model_Document_AttachedDocument::FLD_CREATED_FOR_SEQ => 1,
            ],
        ];
        $document = $this->_instance->saveDocument_Offer($document);
        $assertAttachedDocs($document, [$paperslipNodeId => Sales_Model_Document_AttachedDocument::TYPE_PAPERSLIP],
            'only the paperslip expected');

        // mark as supporting document, the paperslip is not sent
        $document[SMDOffer::FLD_ATTACHED_DOCUMENTS] = [[
            'id' => Tinebase_Record_Abstract::generateUID(),
            Sales_Model_Document_AttachedDocument::FLD_TYPE => Sales_Model_Document_AttachedDocument::TYPE_SUPPORTING_DOCUMENT,
            Sales_Model_Document_AttachedDocument::FLD_NODE_ID => $supportingNodeId,
            Sales_Model_Document_AttachedDocument::FLD_CREATED_FOR_SEQ => 0,
        ]];
        $document = $this->_instance->saveDocument_Offer($document);
        $assertAttachedDocs($document, [
            $paperslipNodeId => Sales_Model_Document_AttachedDocument::TYPE_PAPERSLIP,
            $supportingNodeId => Sales_Model_Document_AttachedDocument::TYPE_SUPPORTING_DOCUMENT,
        ], 'supporting document expected');
        $supportingDocId = array_values(array_filter($document[SMDOffer::FLD_ATTACHED_DOCUMENTS], fn($ad) =>
            $ad[Sales_Model_Document_AttachedDocument::FLD_NODE_ID] === $supportingNodeId))[0]['id'];

        // supporting documents stay current when the document changes
        $document[SMDOffer::FLD_DOCUMENT_TITLE] = 'changed title';
        $document = $this->_instance->saveDocument_Offer($document);
        $this->assertSame($supportingDocId, array_values(array_filter($document[SMDOffer::FLD_ATTACHED_DOCUMENTS], fn($ad) =>
            $ad[Sales_Model_Document_AttachedDocument::FLD_NODE_ID] === $supportingNodeId))[0]['id'], 'supporting doc not kept');
        $offer = $docCtrl->get($document['id']);
        Tinebase_Record_Expander::expandRecord($offer);
        $this->assertSame([$supportingNodeId], array_values($offer->getCurrentAttachedDocuments()
            ->{Sales_Model_Document_AttachedDocument::FLD_NODE_ID}), 'only the supporting doc is current');

        // unmark
        $document[SMDOffer::FLD_ATTACHED_DOCUMENTS] = [];
        $document = $this->_instance->saveDocument_Offer($document);
        $assertAttachedDocs($document, [$paperslipNodeId => Sales_Model_Document_AttachedDocument::TYPE_PAPERSLIP],
            'supporting document not removed');

        // mark and remove the attachment in the same save
        $document[SMDOffer::FLD_ATTACHED_DOCUMENTS] = [[
            Sales_Model_Document_AttachedDocument::FLD_TYPE => Sales_Model_Document_AttachedDocument::TYPE_SUPPORTING_DOCUMENT,
            Sales_Model_Document_AttachedDocument::FLD_NODE_ID => $supportingNodeId,
            Sales_Model_Document_AttachedDocument::FLD_CREATED_FOR_SEQ => 0,
        ]];
        $document['attachments'] = array_values(array_filter($document['attachments'], fn($node) => $node['id'] !== $supportingNodeId));
        $document = $this->_instance->saveDocument_Offer($document);
        $assertAttachedDocs($document, [$paperslipNodeId => Sales_Model_Document_AttachedDocument::TYPE_PAPERSLIP],
            'supporting document of a removed attachment');
    }

    public function testSupportingDocumentsFromClientNewUploads(): void
    {
        $createTempFile = function (string $name): array {
            file_put_contents($path = Tinebase_TempFile::getTempPath(), $name);
            return Tinebase_TempFile::getInstance()->createTempFile($path, $name)->toArray();
        };
        $supportingDoc = fn (string $nodeId) => [
            Sales_Model_Document_AttachedDocument::FLD_TYPE => Sales_Model_Document_AttachedDocument::TYPE_SUPPORTING_DOCUMENT,
            Sales_Model_Document_AttachedDocument::FLD_NODE_ID => $nodeId,
            Sales_Model_Document_AttachedDocument::FLD_CREATED_FOR_SEQ => 0,
        ];
        $supportingNames = function (array $document): array {
            $names = [];
            foreach ($document[SMDOffer::FLD_ATTACHED_DOCUMENTS] as $attachedDoc) {
                $this->assertSame(Sales_Model_Document_AttachedDocument::TYPE_SUPPORTING_DOCUMENT,
                    $attachedDoc[Sales_Model_Document_AttachedDocument::FLD_TYPE]);
                $node = array_values(array_filter($document['attachments'], fn ($node) =>
                    $node['id'] === $attachedDoc[Sales_Model_Document_AttachedDocument::FLD_NODE_ID]));
                $this->assertCount(1, $node, 'attached document of an unknown node');
                $names[] = $node[0]['name'];
            }
            sort($names);
            return $names;
        };

        // new document: upload and mark in the same save, a temp file id that is no upload of this save is ignored
        $marked = $createTempFile('marked.txt');
        $foreign = $createTempFile('foreign.txt');
        $document = $this->_instance->saveDocument_Offer(array_merge((new SMDOffer([
            SMDOffer::FLD_CUSTOMER_ID => $this->_createCustomer()->toArray(),
            SMDOffer::FLD_OFFER_STATUS => SMDOffer::STATUS_DRAFT
        ]))->toArray(true), [
            'attachments' => [
                ['name' => 'marked.txt', 'tempFile' => $marked],
                ['name' => 'unmarked.txt', 'tempFile' => $createTempFile('unmarked.txt')],
            ],
            SMDOffer::FLD_ATTACHED_DOCUMENTS => [$supportingDoc($marked['id']), $supportingDoc($foreign['id'])],
        ]));
        $this->assertCount(2, $document['attachments']);
        $this->assertSame(['marked.txt'], $supportingNames($document), 'new document');

        // existing document: another upload marked, the stored supporting document is kept
        $second = $createTempFile('second.txt');
        $document['attachments'][] = ['name' => 'second.txt', 'tempFile' => $second];
        $document[SMDOffer::FLD_ATTACHED_DOCUMENTS][] = $supportingDoc($second['id']);
        $document = $this->_instance->saveDocument_Offer($document);
        $this->assertCount(3, $document['attachments']);
        $this->assertSame(['marked.txt', 'second.txt'], $supportingNames($document), 'existing document');
        $document = $this->_instance->getDocument_Offer($document['id']);
        $this->assertSame(['marked.txt', 'second.txt'], $supportingNames($document), 'stored');
    }

    /**
     * @param bool $autoInvoice false: an invoice of the contract written by hand (without the billing date of the auto
     *  invoicing)
     */
    protected function _createContractInvoice(
        Sales_Model_Customer $customer,
        string $contractId,
        string $positionTitle,
        bool $withPdf,
        bool $positionsFromPreviousInvoicePdf = false,
        ?string $documentDate = null,
        bool $autoInvoice = true
    ): Sales_Model_Document_Invoice {
        $invoice = new Sales_Model_Document_Invoice([
            Sales_Model_Document_Invoice::FLD_CUSTOMER_ID => $customer,
            Sales_Model_Document_Invoice::FLD_CONTRACT_ID => $contractId,
            Sales_Model_Document_Invoice::FLD_INVOICE_STATUS => Sales_Model_Document_Invoice::STATUS_PROFORMA,
            Sales_Model_Document_Invoice::FLD_RECIPIENT_ID => $customer->postal,
            Sales_Model_Document_Invoice::FLD_DOCUMENT_DATE => new Tinebase_DateTime($documentDate ?? 'now'),
            Sales_Model_Document_Invoice::FLD_AUTO_INVOICE_BILLING_DATE =>
                $autoInvoice ? new Tinebase_DateTime($documentDate ?? 'now') : null,
            Sales_Model_Document_Invoice::FLD_POSITIONS => new Tinebase_Record_RecordSet(Sales_Model_DocumentPosition_Invoice::class, [
                new Sales_Model_DocumentPosition_Invoice([
                    Sales_Model_DocumentPosition_Invoice::FLD_TITLE => $positionTitle,
                    Sales_Model_DocumentPosition_Invoice::FLD_TYPE => Sales_Model_DocumentPosition_Invoice::POS_TYPE_PRODUCT,
                    Sales_Model_DocumentPosition_Invoice::FLD_QUANTITY => 1,
                    Sales_Model_DocumentPosition_Invoice::FLD_UNIT_PRICE => 1,
                    Sales_Model_DocumentPosition_Invoice::FLD_UNIT_PRICE_TYPE => Sales_Config::PRICE_TYPE_NET,
                    Sales_Model_DocumentPosition_Invoice::FLD_SALES_TAX_RATE => 19,
                ], true),
            ]),
        ], true);
        if ($withPdf) {
            file_put_contents($path = Tinebase_TempFile::getTempPath(), '%PDF-1.4 test');
            $invoice->attachments = new Tinebase_Record_RecordSet(Tinebase_Model_Tree_Node::class, [
                ['name' => 'invoice.pdf', 'tempFile' => Tinebase_TempFile::getInstance()->createTempFile($path)],
            ], true);
        }
        if ($positionsFromPreviousInvoicePdf) {
            $invoice->xprops()[Sales_Model_Document_Invoice::XPROP_POSITIONS_FROM_PREVIOUS_INVOICE_PDF] = true;
        }
        return Sales_Controller_Document_Invoice::getInstance()->create($invoice);
    }

    public function testPositionsFromPreviousInvoicePdfXpropNotCopied(): void
    {
        $contract = Sales_Controller_Contract::getInstance()->create(new Sales_Model_Contract(['title' => 'xprop'], true));
        $invoice = $this->_createContractInvoice($this->_createCustomer(), $contract->getId(), 'pos 1', false, true);

        // the client gets the xprop (button in the invoice dialog)
        $json = $this->_instance->getDocument_Invoice($invoice->getId());
        $this->assertTrue(
            $json['xprops'][Sales_Model_Document_Invoice::XPROP_POSITIONS_FROM_PREVIOUS_INVOICE_PDF] ?? false,
            'xprop not in json: ' . print_r($json['xprops'] ?? null, true)
        );

        $copy = Sales_Controller_Document_Invoice::getInstance()->copy($invoice->getId(), persist: true);
        $copy = Sales_Controller_Document_Invoice::getInstance()->get($copy->getId());
        $this->assertArrayNotHasKey(
            Sales_Model_Document_Invoice::XPROP_POSITIONS_FROM_PREVIOUS_INVOICE_PDF,
            $copy->xprops()
        );
        // a copy is written by hand, no auto invoice
        $this->assertNull($copy->{Sales_Model_Document_Invoice::FLD_AUTO_INVOICE_BILLING_DATE});
        $this->assertContains(
            Sales_Model_Document_Invoice::FLD_AUTO_INVOICE_BILLING_DATE,
            Sales_Model_Document_Invoice::getConfiguration()->copyOmitFields,
            'the client copies it'
        );
    }

    /**
     * the auto invoicing takes the positions from the previous invoice: an invoice of the contract written by hand
     * (e.g. between two runs of the auto invoicing) is none, also not when it is the latest one
     */
    public function testFindPreviousInvoiceSkipsInvoicesWrittenByHand(): void
    {
        $customer = $this->_createCustomer();
        $contractId = Sales_Controller_Contract::getInstance()->create(
            new Sales_Model_Contract(['title' => 'by hand'], true)
        )->getId();
        $older = $this->_createContractInvoice($customer, $contractId, 'pos 1', true, false, '2026-03-01');
        $byHand = $this->_createContractInvoice($customer, $contractId, 'pos 1', true, false, '2026-03-15', false);

        // the next run of the auto invoicing (no invoice yet), the invoice dialog of a new invoice
        $this->assertSame($older->getId(), Sales_Model_Document_Invoice::findPreviousInvoice($contractId)?->getId());
        $this->assertSame($older->getId(), $this->_instance->getPreviousInvoice($contractId)['id'] ?? null);

        // the auto invoice after it
        $current = $this->_createContractInvoice($customer, $contractId, 'pos 1', false, true, '2026-04-01');
        $this->assertSame(
            $older->getId(),
            Sales_Model_Document_Invoice::findPreviousInvoice($contractId, $current->getId())?->getId()
        );
        $this->assertSame(
            $older->getId(),
            $this->_instance->getPreviousInvoice($contractId, $current->getId())['id'] ?? null
        );
        $this->assertSame($current->getId(), Sales_Model_Document_Invoice::findPreviousInvoice($contractId)?->getId());

        // the invoice written by hand itself has the auto invoice before it as previous invoice
        $this->assertSame(
            $older->getId(),
            $this->_instance->getPreviousInvoice($contractId, $byHand->getId())['id'] ?? null
        );
    }

    public function testFindPreviousInvoiceSkipsReversed(): void
    {
        $customer = $this->_createCustomer();
        $contractId = Sales_Controller_Contract::getInstance()->create(
            new Sales_Model_Contract(['title' => 'prev'], true)
        )->getId();
        $pdfTitle = Sales_Model_Document_Invoice::POSITIONS_IN_PDF_TITLE;
        $current = $this->_createContractInvoice($customer, $contractId, 'pos 1', false, true, '2026-05-01');
        $older = $this->_createContractInvoice($customer, $contractId, $pdfTitle, true, false, '2026-03-01');

        // the latest invoice is reversed: the one before is the previous invoice
        $reversed = $this->_createContractInvoice($customer, $contractId, $pdfTitle, true, false, '2026-04-01');
        Sales_Controller_Document_Invoice::getInstance()->getBackend()->updateMultiple([$reversed->getId()], [
            Sales_Model_Document_Invoice::FLD_REVERSED_STATUS => Sales_Config::DOCUMENT_REVERSED_STATUS_REVERSED,
        ]);
        $this->assertSame(
            $older->getId(),
            Sales_Model_Document_Invoice::findPreviousInvoice($contractId, $current->getId())?->getId()
        );

        // the new invoice replacing the reversed one is found
        $replacement = $this->_createContractInvoice($customer, $contractId, $pdfTitle, true, false, '2026-04-02');
        $this->assertSame(
            $replacement->getId(),
            Sales_Model_Document_Invoice::findPreviousInvoice($contractId, $current->getId())?->getId()
        );
        // without excluding it, the current invoice is the latest
        $this->assertSame(
            $current->getId(),
            Sales_Model_Document_Invoice::findPreviousInvoice($contractId)?->getId()
        );

        // a newer previous invoice without the positions in its pdf is not skipped: nothing to read again
        $this->_createContractInvoice($customer, $contractId, 'pos 1', false, false, '2026-04-03');
        $this->expectException(Tinebase_Exception_NotFound::class);
        $this->_instance->importFromPreviousInvoicePdf($current->getId());
    }

    public function testGetPreviousInvoice(): void
    {
        $customer = $this->_createCustomer();
        $contractId = Sales_Controller_Contract::getInstance()->create(
            new Sales_Model_Contract(['title' => 'get prev'], true)
        )->getId();
        $this->assertNull($this->_instance->getPreviousInvoice($contractId), 'contract without invoices');

        $older = $this->_createContractInvoice($customer, $contractId, 'pos 1', true, false, '2026-03-01');
        $current = $this->_createContractInvoice($customer, $contractId, 'pos 1', false, true, '2026-04-01');

        // like getDocument_Invoice: with the attachments (the pdf to show)
        $prev = $this->_instance->getPreviousInvoice($contractId, $current->getId());
        $this->assertSame($older->getId(), $prev['id'] ?? null);
        $this->assertSame(['invoice.pdf'], array_column($prev['attachments'] ?? [], 'name'));

        // a new invoice (not saved yet): the latest invoice of the contract
        $this->assertSame($current->getId(), $this->_instance->getPreviousInvoice($contractId)['id'] ?? null);

        // an older invoice: the one before it, not the latest of the contract
        $this->assertNull($this->_instance->getPreviousInvoice($contractId, $older->getId()), 'no invoice before');
        $sameDay = $this->_createContractInvoice($customer, $contractId, 'pos 1', false, false, '2026-04-01');
        // created later the same day (the test creates both within a second)
        Sales_Controller_Document_Invoice::getInstance()->getBackend()->updateMultiple([$sameDay->getId()], [
            'creation_time' => $current->creation_time->getClone()->addMinute(1)->toString(),
        ]);
        $prev = $this->_instance->getPreviousInvoice($contractId, $current->getId());
        $this->assertSame($older->getId(), $prev['id'] ?? null, 'same day, created later: not before');
        $prev = $this->_instance->getPreviousInvoice($contractId, $sameDay->getId());
        $this->assertSame($current->getId(), $prev['id'] ?? null, 'same day: created before');
    }

    public function testPreparePositionsFromPreviousInvoicePdf(): void
    {
        $sdpi = Sales_Model_DocumentPosition_Invoice::class;
        $positions = new Tinebase_Record_RecordSet($sdpi, [
            new $sdpi([
                $sdpi::FLD_TITLE => 'quarterly fee',
                $sdpi::FLD_POSITION_PRICE => 300,
                $sdpi::FLD_SERVICE_PERIOD_START => new Tinebase_DateTime('2026-01-01'),
                $sdpi::FLD_SERVICE_PERIOD_END => new Tinebase_DateTime('2026-03-31'),
            ], true),
            new $sdpi([
                $sdpi::FLD_TITLE => 'yearly fee ' . str_repeat('x', 300),
                $sdpi::FLD_POSITION_PRICE => 1200,
                $sdpi::FLD_SERVICE_PERIOD_START => new Tinebase_DateTime('2025-04-01'),
                $sdpi::FLD_SERVICE_PERIOD_END => new Tinebase_DateTime('2026-03-31'),
            ], true),
            new $sdpi([
                $sdpi::FLD_TITLE => 'Services',
                $sdpi::FLD_SERVICE_PERIOD_START => new Tinebase_DateTime('2026-01-01'),
                $sdpi::FLD_SERVICE_PERIOD_END => new Tinebase_DateTime('2026-03-31'),
            ], true),
            new $sdpi([
                $sdpi::FLD_TITLE => 'note',
                $sdpi::FLD_DESCRIPTION => 'some text',
            ], true),
        ]);
        $prevInvoice = new Sales_Model_Document_Invoice([
            Sales_Model_Document_Invoice::FLD_VAT_PROCEDURE => Sales_Config::VAT_PROCEDURE_STANDARD,
        ], true);
        $checkTag = new Tinebase_Model_Tag(
            ['name' => 'kontrollieren', 'type' => Tinebase_Model_Tag::TYPE_SHARED],
            true
        );

        Sales_Model_Document_Invoice::preparePositionsFromPreviousInvoicePdf(
            $positions,
            $prevInvoice,
            new Tinebase_DateTime('2026-04-01'),
            new Tinebase_DateTime('2026-06-30'),
            $checkTag
        );

        [$quarterly, $yearly, $heading, $text] = $positions->asArray();
        $this->assertSame(Sales_Model_DocumentPosition_Abstract::POS_TYPE_PRODUCT, $quarterly->{$sdpi::FLD_TYPE});
        $this->assertEquals(19, $quarterly->{$sdpi::FLD_SALES_TAX_RATE});
        $this->assertSame('2026-04-01', $quarterly->{$sdpi::FLD_SERVICE_PERIOD_START}->format('Y-m-d'));
        $this->assertSame('2026-06-30', $quarterly->{$sdpi::FLD_SERVICE_PERIOD_END}->format('Y-m-d'));
        $this->assertEmpty($quarterly->tags, 'inside the billing period');

        $this->assertSame('2027-03-31', $yearly->{$sdpi::FLD_SERVICE_PERIOD_END}->format('Y-m-d'));
        $this->assertSame(['kontrollieren'], $yearly->tags->name, 'outside the billing period');
        $this->assertSame(255, mb_strlen($yearly->title));

        $this->assertSame(Sales_Model_DocumentPosition_Abstract::POS_TYPE_HEADING, $heading->{$sdpi::FLD_TYPE});
        $this->assertNull($heading->{$sdpi::FLD_SERVICE_PERIOD_START});
        $this->assertSame(Sales_Model_DocumentPosition_Abstract::POS_TYPE_TEXT, $text->{$sdpi::FLD_TYPE});

        // without billing period (reading the positions again from the invoice dialog): no check tag
        $positions = new Tinebase_Record_RecordSet($sdpi, [new $sdpi([
            $sdpi::FLD_TITLE => 'yearly fee',
            $sdpi::FLD_POSITION_PRICE => 1200,
            $sdpi::FLD_SERVICE_PERIOD_START => new Tinebase_DateTime('2025-04-01'),
            $sdpi::FLD_SERVICE_PERIOD_END => new Tinebase_DateTime('2026-03-31'),
        ], true)]);
        $prevInvoice->{Sales_Model_Document_Invoice::FLD_VAT_PROCEDURE} = Sales_Config::VAT_PROCEDURE_REVERSE_CHARGE;
        Sales_Model_Document_Invoice::preparePositionsFromPreviousInvoicePdf($positions, $prevInvoice);
        $this->assertEmpty($positions->getFirstRecord()->tags);
        $this->assertEquals(0, $positions->getFirstRecord()->{$sdpi::FLD_SALES_TAX_RATE});
    }

    /**
     * positions of an invoice read from a pdf ("Rechnung aus PDF erstellen"): the pdf names no sales tax rate - the
     * products get the configured one (standard vat procedure), the service periods stay as read
     */
    public function testPreparePositionsFromFile(): void
    {
        $sdpi = Sales_Model_DocumentPosition_Invoice::class;
        $createPositions = fn() => new Tinebase_Record_RecordSet($sdpi, [
            new $sdpi([
                $sdpi::FLD_TITLE => 'consulting',
                $sdpi::FLD_QUANTITY => 2,
                $sdpi::FLD_UNIT_PRICE => 100,
                $sdpi::FLD_POSITION_PRICE => 200,
                $sdpi::FLD_SERVICE_PERIOD_START => new Tinebase_DateTime('2026-01-01'),
                $sdpi::FLD_SERVICE_PERIOD_END => new Tinebase_DateTime('2026-01-31'),
            ], true),
            new $sdpi([
                $sdpi::FLD_TITLE => 'note',
                $sdpi::FLD_DESCRIPTION => 'some text',
            ], true),
            // a flat price: no quantity, no unit price
            new $sdpi([
                $sdpi::FLD_TITLE => 'flat fee',
                $sdpi::FLD_POSITION_PRICE => 500,
            ], true),
        ]);
        $salesTax = Tinebase_Config::getInstance()->{Tinebase_Config::SALES_TAX};
        $this->assertGreaterThan(0, $salesTax);

        $positions = $createPositions();
        Sales_Model_Document_Invoice::preparePositionsFromFile($positions);
        [$product, $text, $flat] = $positions->asArray();
        $this->assertSame(Sales_Model_DocumentPosition_Abstract::POS_TYPE_PRODUCT, $product->{$sdpi::FLD_TYPE});
        $this->assertEquals($salesTax, $product->{$sdpi::FLD_SALES_TAX_RATE});
        $this->assertSame('2026-01-01', $product->{$sdpi::FLD_SERVICE_PERIOD_START}->format('Y-m-d'));
        $this->assertSame('2026-01-31', $product->{$sdpi::FLD_SERVICE_PERIOD_END}->format('Y-m-d'));
        // computed prices: the client shows the sums right away
        $this->assertEquals(200, $product->{$sdpi::FLD_NET_PRICE});
        $this->assertEquals(round(200 * $salesTax / 100, 2), $product->{$sdpi::FLD_SALES_TAX});
        $this->assertEquals(round(200 + 200 * $salesTax / 100, 2), $product->{$sdpi::FLD_GROSS_PRICE});
        $this->assertSame(Sales_Model_DocumentPosition_Abstract::POS_TYPE_TEXT, $text->{$sdpi::FLD_TYPE});
        $this->assertNull($text->{$sdpi::FLD_SALES_TAX_RATE});

        $this->assertSame(Sales_Model_DocumentPosition_Abstract::POS_TYPE_PRODUCT, $flat->{$sdpi::FLD_TYPE});
        $this->assertEquals(1, $flat->{$sdpi::FLD_QUANTITY});
        $this->assertEquals(500, $flat->{$sdpi::FLD_UNIT_PRICE});
        $this->assertEquals(500, $flat->{$sdpi::FLD_POSITION_PRICE});
        $this->assertEquals(500, $flat->{$sdpi::FLD_NET_PRICE});

        $positions = $createPositions();
        Sales_Model_Document_Invoice::preparePositionsFromFile($positions, Sales_Config::VAT_PROCEDURE_REVERSE_CHARGE);
        $this->assertEquals(0, $positions->getFirstRecord()->{$sdpi::FLD_SALES_TAX_RATE});
        $this->assertEquals(200, $positions->getFirstRecord()->{$sdpi::FLD_GROSS_PRICE});
    }

    public function testImportFromPreviousInvoicePdfNeedsXprop(): void
    {
        $customer = $this->_createCustomer();
        $contractId = Sales_Controller_Contract::getInstance()->create(new Sales_Model_Contract(['title' => 'import'], true))->getId();

        $invoice = $this->_createContractInvoice($customer, $contractId, 'pos 1', false);
        try {
            $this->_instance->importFromPreviousInvoicePdf($invoice->getId());
            $this->fail('import without xprop');
        } catch (Tinebase_Exception_SystemGeneric $e) {
            $this->assertStringContainsString('not created from the pdf', $e->getMessage());
        }

        $invoice = $this->_createContractInvoice($customer, $contractId, 'pos 1', false, true);
        $this->expectException(Tinebase_Exception_NotFound::class);
        $this->_instance->importFromPreviousInvoicePdf($invoice->getId());
    }

    protected function _createCostCenterItem(string $number): Tinebase_Model_EvaluationDimensionItem
    {
        $cc = Tinebase_Controller_EvaluationDimension::getInstance()->getAll()
            ->find(Tinebase_Model_EvaluationDimension::FLD_NAME, Tinebase_Model_EvaluationDimension::COST_CENTER);
        return Tinebase_Controller_EvaluationDimensionItem::getInstance()->create(
            new Tinebase_Model_EvaluationDimensionItem([
                Tinebase_Model_EvaluationDimensionItem::FLD_NUMBER => $number,
                Tinebase_Model_EvaluationDimensionItem::FLD_NAME => 'cost center ' . $number,
                Tinebase_Model_EvaluationDimensionItem::FLD_EVALUATION_DIMENSION_ID => $cc->getId(),
            ], true)
        );
    }

    /**
     * the edit dialog takes over the fields of contract, customer and debitor like the auto invoicing - the more
     * concrete source wins, never the description
     */
    public function testGetDocumentTakeOverFields(): void
    {
        $customer = $this->_createCustomer();
        $customer->credit_term = 14;
        $customer->discount = 5;
        $customer->description = 'customer description';
        $customer = Sales_Controller_Customer::getInstance()->update($customer);
        $debitor = $customer->{Sales_Model_Customer::FLD_DEBITORS}->getFirstRecord();
        // first without Leitweg-ID at the debitor
        $debitor->{Sales_Model_Debitor::FLD_BUYER_REFERENCE} = null;
        $debitor = Sales_Controller_Debitor::getInstance()->update($debitor);
        $costCenter = $this->_createCostCenterItem('4711');
        $contract = Sales_Controller_Contract::getInstance()->create(new Sales_Model_Contract([
            'title' => 'take over',
            'description' => 'contract description',
            Sales_Model_Contract::FLD_BUYER_CONTRACT_NUMBER => 'BC-1',
            Sales_Model_Contract::FLD_BUYER_REFERENCE => 'leitweg contract',
            Sales_Model_Contract::FLD_PURCHASE_ORDER_REFERENCE => 'PO-1',
            Sales_Model_Contract::FLD_PROJECT_REFERENCE => 'PR-1',
            Sales_Model_Document_Abstract::FLD_EVAL_DIM_COST_CENTER => $costCenter->getId(),
            // external contact person of the contract
            'relations' => [[
                'own_model' => Sales_Model_Contract::class,
                'own_backend' => Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
                'related_degree' => Tinebase_Model_Relation::DEGREE_SIBLING,
                'related_model' => Addressbook_Model_Contact::class,
                'related_backend' => Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
                'related_id' => $this->_personas['pwulf']->contact_id,
                'type' => Sales_Model_Contract::RELATION_TYPE_CUSTOMER,
            ]],
        ], true));
        $sources = [
            'contract_id' => $contract->getId(),
            'customer_id' => $customer->getId(),
            'debitor_id' => $debitor->getId(),
        ];

        $fields = $this->_instance->getDocumentTakeOverFields(Sales_Model_Document_Invoice::class, $sources);
        $this->assertSame('BC-1', $fields[Sales_Model_Document_Abstract::FLD_CONTRACT_NUMBER]);
        $this->assertSame('leitweg contract', $fields[Sales_Model_Document_Abstract::FLD_BUYER_REFERENCE]);
        $this->assertSame('PO-1', $fields[Sales_Model_Document_Abstract::FLD_PURCHASE_ORDER_REFERENCE]);
        $this->assertSame('PR-1', $fields[Sales_Model_Document_Abstract::FLD_PROJECT_REFERENCE]);
        $this->assertEquals(14, $fields[Sales_Model_Document_Abstract::FLD_PAYMENT_TERMS]);
        $discountType = $fields[Sales_Model_Document_Abstract::FLD_INVOICE_DISCOUNT_TYPE];
        $this->assertSame(Sales_Config::INVOICE_DISCOUNT_PERCENTAGE, $discountType);
        $this->assertEquals(5, $fields[Sales_Model_Document_Abstract::FLD_INVOICE_DISCOUNT_PERCENTAGE]);
        // evaluation dimensions as records for the dialog
        $this->assertSame($costCenter->getId(), $fields[Sales_Model_Document_Abstract::FLD_EVAL_DIM_COST_CENTER]['id']);
        $this->assertArrayNotHasKey('description', $fields);
        // reference person: the external contact person of the customer is more concrete than the one of the contract
        $contactId = $fields[Sales_Model_Document_Abstract::FLD_CONTACT_ID]['id'];
        $this->assertSame($this->_personas['sclever']->contact_id, $contactId);

        // the debitor is more concrete than the contract
        $debitor->{Sales_Model_Debitor::FLD_BUYER_REFERENCE} = 'leitweg debitor';
        Sales_Controller_Debitor::getInstance()->update($debitor);
        $fields = $this->_instance->getDocumentTakeOverFields(Sales_Model_Document_Invoice::class, $sources);
        $this->assertSame('leitweg debitor', $fields[Sales_Model_Document_Abstract::FLD_BUYER_REFERENCE]);

        // evaluation dimensions: the customer over the contract, the debitor over the customer
        $costCenterField = Sales_Model_Document_Abstract::FLD_EVAL_DIM_COST_CENTER;
        $customer = Sales_Controller_Customer::getInstance()->get($customer->getId());
        $customer->{$costCenterField} = $this->_createCostCenterItem('4720')->getId();
        Sales_Controller_Customer::getInstance()->update($customer);
        $fields = $this->_instance->getDocumentTakeOverFields(Sales_Model_Document_Invoice::class, $sources);
        $this->assertSame($customer->{$costCenterField}, $fields[$costCenterField]['id']);
        $debitor = Sales_Controller_Debitor::getInstance()->get($debitor->getId());
        $debitor->{$costCenterField} = $this->_createCostCenterItem('4721')->getId();
        Sales_Controller_Debitor::getInstance()->update($debitor);
        $fields = $this->_instance->getDocumentTakeOverFields(Sales_Model_Document_Invoice::class, $sources);
        $this->assertSame($debitor->{$costCenterField}, $fields[$costCenterField]['id']);

        // the evaluation dimensions of the category have the highest priority
        $category = $this->_setDefaultCategoryCostCenter('4712');
        $sources['document_category'] = $category->getId();
        $fields = $this->_instance->getDocumentTakeOverFields(Sales_Model_Document_Invoice::class, $sources);
        $categoryCostCenterId = $category->getIdFromProperty(Sales_Model_Document_Abstract::FLD_EVAL_DIM_COST_CENTER);
        $takenOverCostCenter = $fields[Sales_Model_Document_Abstract::FLD_EVAL_DIM_COST_CENTER];
        $this->assertSame($categoryCostCenterId, $takenOverCostCenter['id']);
        $this->assertSame('leitweg debitor', $fields[Sales_Model_Document_Abstract::FLD_BUYER_REFERENCE]);

        // only the customer (e.g. an offer without contract)
        $sources = ['customer_id' => $customer->getId()];
        $fields = $this->_instance->getDocumentTakeOverFields(Sales_Model_Document_Offer::class, $sources);
        $this->assertArrayNotHasKey(Sales_Model_Document_Abstract::FLD_CONTRACT_NUMBER, $fields);
        $this->assertEquals(14, $fields[Sales_Model_Document_Abstract::FLD_PAYMENT_TERMS]);

        // only the contract: its external contact person
        $sources = ['contract_id' => $contract->getId()];
        $fields = $this->_instance->getDocumentTakeOverFields(Sales_Model_Document_Offer::class, $sources);
        $contactId = $fields[Sales_Model_Document_Abstract::FLD_CONTACT_ID]['id'];
        $this->assertSame($this->_personas['pwulf']->contact_id, $contactId);
    }

    protected function _setDefaultCategoryCostCenter(string $number): Sales_Model_Document_Category
    {
        $categoryController = Sales_Controller_Document_Category::getInstance();
        $category = $categoryController->get(Sales_Config::getInstance()->{Sales_Config::DOCUMENT_CATEGORY_DEFAULT});
        $category->{Sales_Model_Document_Abstract::FLD_EVAL_DIM_COST_CENTER} =
            $this->_createCostCenterItem($number)->getId();
        return $categoryController->update($category);
    }

    /**
     * a changed contract updates its unbooked invoices with the same fields - the debitor and the category of the
     * invoice win
     */
    public function testUpdateUnbookedInvoicesOfContract(): void
    {
        $customer = $this->_createCustomer();
        $category = $this->_setDefaultCategoryCostCenter('4713');
        $contractController = Sales_Controller_Contract::getInstance();
        $contract = $contractController->create(new Sales_Model_Contract([
            'title' => 'unbooked invoices',
            Sales_Model_Contract::FLD_BUYER_REFERENCE => 'leitweg contract',
            Sales_Model_Contract::FLD_PURCHASE_ORDER_REFERENCE => 'PO-1',
            Sales_Model_Document_Abstract::FLD_EVAL_DIM_COST_CENTER => $this->_createCostCenterItem('4714')->getId(),
            'relations' => [[
                'own_model' => Sales_Model_Contract::class,
                'own_backend' => Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
                'related_degree' => Tinebase_Model_Relation::DEGREE_SIBLING,
                'related_model' => Sales_Model_Customer::class,
                'related_backend' => Tinebase_Model_Relation::DEFAULT_RECORD_BACKEND,
                'related_id' => $customer->getId(),
                'type' => 'CUSTOMER',
            ]],
        ], true));
        $invoice = $this->_createContractInvoice($customer, $contract->getId(), 'pos 1', false);

        $contract = $contractController->get($contract->getId());
        $contract->{Sales_Model_Contract::FLD_PURCHASE_ORDER_REFERENCE} = 'PO-2';
        $contractController->update($contract);

        $invoice = Sales_Controller_Document_Invoice::getInstance()->get($invoice->getId());
        $this->assertSame('PO-2', $invoice->{Sales_Model_Document_Abstract::FLD_PURCHASE_ORDER_REFERENCE});
        // the Leitweg-ID of the debitor of the invoice, not the one of the contract
        $this->assertSame('buy ref', $invoice->{Sales_Model_Document_Abstract::FLD_BUYER_REFERENCE});
        // the cost center of the category, not the one of the contract
        $this->assertSame(
            $category->getIdFromProperty(Sales_Model_Document_Abstract::FLD_EVAL_DIM_COST_CENTER),
            $invoice->getIdFromProperty(Sales_Model_Document_Abstract::FLD_EVAL_DIM_COST_CENTER)
        );
    }

    /**
     * purchase invoices take over the fields of their supplier the same way - no description, tags, notes ...
     */
    public function testGetDocumentTakeOverFieldsSupplier(): void
    {
        $costCenter = $this->_createCostCenterItem('0815');
        $paymentMeans = Sales_Config::getInstance()->{Sales_Config::PAYMENT_METHODS}->records->getFirstRecord()
            ->getId();
        $supplier = Sales_Controller_Supplier::getInstance()->create(new Sales_Model_Supplier([
            'name' => 'take over supplier',
            'description' => 'supplier description',
            'credit_term' => 30,
            'currency' => 'EUR',
            Sales_Model_Supplier::FLD_PAYMENT_MEANS_DEFAULT => $paymentMeans,
            Sales_Model_Document_Abstract::FLD_EVAL_DIM_COST_CENTER => $costCenter->getId(),
            'cpextern_id' => $this->_personas['sclever']->contact_id,
        ]));

        $sources = ['supplier_id' => $supplier->getId()];
        $fields = $this->_instance->getDocumentTakeOverFields(Sales_Model_Document_PurchaseInvoice::class, $sources);
        $this->assertEquals(30, $fields[Sales_Model_Document_Abstract::FLD_PAYMENT_TERMS]);
        $this->assertSame('EUR', $fields[Sales_Model_Document_PurchaseInvoice::FLD_DOCUMENT_CURRENCY]);
        $this->assertSame($paymentMeans, $fields[Sales_Model_Document_PurchaseInvoice::FLD_PAYMENT_MEANS_USED]);
        $this->assertSame($costCenter->getId(), $fields[Sales_Model_Document_Abstract::FLD_EVAL_DIM_COST_CENTER]['id']);
        $contactId = $fields[Sales_Model_Document_Abstract::FLD_CONTACT_ID]['id'];
        $this->assertSame($this->_personas['sclever']->contact_id, $contactId);
        foreach (['description', 'tags', 'notes', 'attachments', 'relations', 'customfields'] as $notTakenOver) {
            $this->assertArrayNotHasKey($notTakenOver, $fields);
        }

        $this->expectException(Tinebase_Exception_InvalidArgument::class);
        $this->_instance->getDocumentTakeOverFields(Sales_Model_Customer::class, ['customer_id' => 'x']);
    }

    public function testCanParseUnstructuredDocumentsRegistry(): void
    {
        $configs = [
            [Tinebase_Config::getInstance(), Tinebase_Config::DOCLING_SERVE_URL],
            [Tinebase_Config::getInstance(), Tinebase_Config::LLM_API_URL],
            [Sales_Config::getInstance(), Sales_Config::UNSTRUCTURED_DOCUMENT_PARSER_LLM],
        ];
        $old = array_map(fn ($c) => $c[0]->{$c[1]}, $configs);
        $restore = $this->_addCleanup(function () use ($configs, $old) {
            foreach ($configs as $i => [$config, $name]) {
                $config->setInMemory($name, $old[$i]);
            }
        });

        // the first call may have side effects (e.g. create the shared contracts container and save its config)
        // which must not interfere with the in memory configs below
        $this->_instance->getRegistryData();

        // values as seen by Sales_Model_Document_Invoice::canParseUnstructuredDocuments() - for the failure message
        $current = fn () => json_encode([
            Tinebase_Config::DOCLING_SERVE_URL =>
                Tinebase_Config::getInstance()->{Tinebase_Config::DOCLING_SERVE_URL},
            Tinebase_Config::LLM_API_URL => Tinebase_Config::getInstance()->{Tinebase_Config::LLM_API_URL},
            Sales_Config::UNSTRUCTURED_DOCUMENT_PARSER_LLM =>
                Sales_Config::getInstance()->{Sales_Config::UNSTRUCTURED_DOCUMENT_PARSER_LLM},
        ]);

        foreach ($configs as [$config, $name]) {
            $config->setInMemory($name, 'https://configured.test');
        }
        $this->assertTrue($this->_instance->getRegistryData()['canParseUnstructuredDocuments'],
            'all configured: ' . $current());

        foreach ($configs as $i => [$config, $name]) {
            $config->setInMemory($name, '');
            $this->assertFalse($this->_instance->getRegistryData()['canParseUnstructuredDocuments'],
                $name . ' empty: ' . $current());
            $config->setInMemory($name, 'https://configured.test');
        }
        $restore();
    }

    public function testOfferBoilerplates()
    {
        $customer = $this->_createCustomer();
        $customerData = $customer->toArray();
        $boilerplate = Sales_Controller_Boilerplate::getInstance()->create(
            Sales_BoilerplateControllerTest::getBoilerplate());

        $document = new SMDOffer([
            SMDOffer::FLD_CUSTOMER_ID => $customerData,
            SMDOffer::FLD_BOILERPLATES => [
                $boilerplate->toArray()
            ],
            SMDOffer::FLD_OFFER_STATUS => SMDOffer::STATUS_DRAFT
        ]);
        $document = $this->_instance->saveDocument_Offer($document->toArray(true));

        $this->assertIsArray($document[Sales_Model_Document_Abstract::FLD_BOILERPLATES]);
        $this->assertCount(1, $document[Sales_Model_Document_Abstract::FLD_BOILERPLATES]);
        $this->assertNotSame($boilerplate->getId(), $document[Sales_Model_Document_Abstract::FLD_BOILERPLATES][0]['id']);
        $this->assertEquals('0', $document[Sales_Model_Document_Abstract::FLD_BOILERPLATES][0][Sales_Model_Document_Abstract::FLD_LOCALLY_CHANGED]);
        $this->assertSame($boilerplate->{Sales_Model_Boilerplate::FLD_BOILERPLATE},
            $document[Sales_Model_Document_Abstract::FLD_BOILERPLATES][0][Sales_Model_Boilerplate::FLD_BOILERPLATE]);

        $boilerplate->{Sales_Model_Boilerplate::FLD_BOILERPLATE} = 'cascading changes?';
        $boilerplate = Sales_Controller_Boilerplate::getInstance()->update($boilerplate);
        $document = $this->_instance->getDocument_Offer($document['id']);

        $this->assertNotSame($boilerplate->getId(), $document[Sales_Model_Document_Abstract::FLD_BOILERPLATES][0]['id']);
        $this->assertEquals('0', $document[Sales_Model_Document_Abstract::FLD_BOILERPLATES][0][Sales_Model_Document_Abstract::FLD_LOCALLY_CHANGED]);
        $this->assertSame($boilerplate->{Sales_Model_Boilerplate::FLD_BOILERPLATE},
            $document[Sales_Model_Document_Abstract::FLD_BOILERPLATES][0][Sales_Model_Boilerplate::FLD_BOILERPLATE]);

        $document[Sales_Model_Document_Abstract::FLD_BOILERPLATES][0][Sales_Model_Boilerplate::FLD_BOILERPLATE] =
            'local stuff';
        $document = $this->_instance->saveDocument_Offer($document);
        $this->assertEquals('1', $document[Sales_Model_Document_Abstract::FLD_BOILERPLATES][0][Sales_Model_Document_Abstract::FLD_LOCALLY_CHANGED]);

        $boilerplate->{Sales_Model_Boilerplate::FLD_BOILERPLATE} = 'not cascading';
        $boilerplate = Sales_Controller_Boilerplate::getInstance()->update($boilerplate);
        $document = $this->_instance->getDocument_Offer($document['id']);
        $this->assertEquals('1', $document[Sales_Model_Document_Abstract::FLD_BOILERPLATES][0][Sales_Model_Document_Abstract::FLD_LOCALLY_CHANGED]);
        $this->assertNotSame($boilerplate->{Sales_Model_Boilerplate::FLD_BOILERPLATE},
            $document[Sales_Model_Document_Abstract::FLD_BOILERPLATES][0][Sales_Model_Boilerplate::FLD_BOILERPLATE]);
        $this->assertSame('local stuff', $document[Sales_Model_Document_Abstract::FLD_BOILERPLATES][0][Sales_Model_Boilerplate::FLD_BOILERPLATE]);

        $document[Sales_Model_Document_Abstract::FLD_BOILERPLATES][0] =
            $boilerplate = Sales_BoilerplateControllerTest::getBoilerplate()->toArray(false);
        $document = $this->_instance->saveDocument_Offer($document);
        $this->assertEquals('1', $document[Sales_Model_Document_Abstract::FLD_BOILERPLATES][0][Sales_Model_Document_Abstract::FLD_LOCALLY_CHANGED]);
        $this->assertSame($boilerplate[Sales_Model_Boilerplate::FLD_BOILERPLATE],
            $document[Sales_Model_Document_Abstract::FLD_BOILERPLATES][0][Sales_Model_Boilerplate::FLD_BOILERPLATE]);
    }

    public function testInvoicePaperSlipNameWithContractNumber(): void
    {
        $customer = $this->_createCustomer();
        $contract = Sales_Controller_Contract::getInstance()->create(new Sales_Model_Contract([
            'title' => 'paperslip name contract',
        ], true));
        $invoice = Sales_Controller_Document_Invoice::getInstance()->create(new Sales_Model_Document_Invoice([
            Sales_Model_Document_Invoice::FLD_CUSTOMER_ID => $customer,
            Sales_Model_Document_Invoice::FLD_INVOICE_STATUS => Sales_Model_Document_Invoice::STATUS_PROFORMA,
            Sales_Model_Document_Invoice::FLD_RECIPIENT_ID => $customer->postal,
            Sales_Model_Document_Invoice::FLD_CONTRACT_ID => $contract->getId(),
        ]));

        $oldTmpl = Sales_Config::getInstance()->{Sales_Config::INVOICE_PAPERSLIP_NAME_TMPL};
        $oldSvc = Tinebase_Config::getInstance()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_PREVIEW_SERVICE_URL};
        try {
            // the name template may use the contract of the document
            Sales_Config::getInstance()->{Sales_Config::INVOICE_PAPERSLIP_NAME_TMPL} =
                '{{ sanitizeFileName("Proforma-" ~ document.document_proforma_number ~ "-" ~ document.contract_id.number) }}.pdf';
            if (!$oldSvc) {
                Tinebase_Config::getInstance()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_PREVIEW_SERVICE_URL} = 'http://here.there/path';
            }
            Sales_Export_DocumentPdf::$previewService = new Tinebase_FileSystem_TestPreviewService();
            $app = Tinebase_Application::getInstance()->getApplicationByName(OnlyOfficeIntegrator_Config::APP_NAME);
            $app->status = Tinebase_Application::DISABLED;
            Tinebase_Application::getInstance()->updateApplication($app);

            $this->_instance->createPaperSlip(Sales_Model_Document_Invoice::class, $invoice->getId());
        } finally {
            Sales_Export_DocumentPdf::$previewService = null;
            Tinebase_Config::getInstance()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_PREVIEW_SERVICE_URL} = $oldSvc;
            Sales_Config::getInstance()->{Sales_Config::INVOICE_PAPERSLIP_NAME_TMPL} = $oldTmpl;
        }

        $invoice = Sales_Controller_Document_Invoice::getInstance()->get($invoice->getId());
        $this->assertSame(1, $invoice->attachments->count());
        $this->assertSame('Proforma-' . $invoice->{Sales_Model_Document_Invoice::FLD_DOCUMENT_PROFORMA_NUMBER} . '-'
            . $contract->number . '.pdf', $invoice->attachments->getFirstRecord()->name);
        $this->assertSame($contract->getId(), $invoice->getIdFromProperty(Sales_Model_Document_Invoice::FLD_CONTRACT_ID));
    }

    public function testOfferDocumentModLog()
    {
        $customer = $this->_createCustomer();
        $customerData = $customer->toArray();
        $product = $this->_createProduct();

        $document = new SMDOffer([
            SMDOffer::FLD_CUSTOMER_ID => $customerData,
            SMDOffer::FLD_RECIPIENT_ID => $customerData[SMC::FLD_DEBITORS][0][Sales_Model_Debitor::FLD_DELIVERY][0],
            SMDOffer::FLD_OFFER_STATUS => SMDOffer::STATUS_DRAFT,
            SMDOffer::FLD_POSITIONS => [
                [
                    Sales_Model_DocumentPosition_Offer::FLD_TITLE => 'ipsum',
                    Sales_Model_DocumentPosition_Offer::FLD_PRODUCT_ID => $product->toArray(),
                    Sales_Model_DocumentPosition_Invoice::FLD_SALES_TAX_RATE => 19,
                ]
            ],
        ]);
        $document = $this->_instance->saveDocument_Offer($document->toArray(true));

        $updatedDocument = $this->_instance->saveDocument_Offer($document);
        $modLogs = Tinebase_Timemachine_ModificationLog::getInstance()->getModificationsBySeq(
            Tinebase_Application::getInstance()->getApplicationByName(Sales_Config::APP_NAME)->getId(),
            new SMDOffer($document), $updatedDocument['seq']);
        $this->assertSame(0, $modLogs->count(), print_r($modLogs->toArray(), true));
    }

    public function testOfferDocumentAccessDeniedOnCreate(): void
    {
        $customer = $this->_createCustomer();
        $customerData = $customer->toArray();

        // by default everybody has the admin grant on the default division, restrict it to the current test user
        $division = Sales_Controller_Division::getInstance()->get(Sales_Config::getInstance()->{Sales_Config::DEFAULT_DIVISION});
        $this->_originalGrants[$division->container_id] = Tinebase_Container::getInstance()->getGrantsOfContainer($division->container_id, true);
        Tinebase_Container::getInstance()->setGrants($division->container_id, new Tinebase_Record_RecordSet(Sales_Model_DivisionGrants::class, [
            new Sales_Model_DivisionGrants([
                'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
                'account_id' => Tinebase_Core::getUser()->getId(),
                Sales_Model_DivisionGrants::GRANT_ADMIN => true,
            ]),
        ]));
        Tinebase_Container::getInstance()->resetClassCache();

        // switch to sclever
        $sclever = $this->_personas['sclever'];
        Tinebase_Core::setUser($sclever);

        // sclever must not have the offer document admin grant on the default division
        $this->assertFalse($sclever->hasGrant($division->container_id, Sales_Model_DivisionGrants::GRANT_ADMIN_DOCUMENT_OFFER),
            'sclever must not have the ' . Sales_Model_DivisionGrants::GRANT_ADMIN_DOCUMENT_OFFER . ' grant on the default division');

        $document = new SMDOffer([
            SMDOffer::FLD_CUSTOMER_ID => $customerData,
            SMDOffer::FLD_OFFER_STATUS => SMDOffer::STATUS_DRAFT,
        ]);
        $this->expectException(Tinebase_Exception_AccessDenied::class);
        $this->_instance->saveDocument_Offer($document->toArray());
    }

    public function testOfferDocumentAccessDeniedWithoutDivisionGrant(): void
    {
        $customer = $this->_createCustomer();
        $customerData = $customer->toArray();

        $document = new SMDOffer([
            SMDOffer::FLD_CUSTOMER_ID => $customerData,
            SMDOffer::FLD_OFFER_STATUS => SMDOffer::STATUS_DRAFT,
        ]);
        $document = $this->_instance->saveDocument_Offer($document->toArray());

        // by default everybody has the admin grant on the default division, restrict it to the current test user
        $division = Sales_Controller_Division::getInstance()->get(Sales_Config::getInstance()->{Sales_Config::DEFAULT_DIVISION});
        $this->_originalGrants[$division->container_id] = Tinebase_Container::getInstance()->getGrantsOfContainer($division->container_id, true);
        Tinebase_Container::getInstance()->setGrants($division->container_id, new Tinebase_Record_RecordSet(Sales_Model_DivisionGrants::class, [
            new Sales_Model_DivisionGrants([
                'account_type' => Tinebase_Acl_Rights::ACCOUNT_TYPE_USER,
                'account_id' => Tinebase_Core::getUser()->getId(),
                Sales_Model_DivisionGrants::GRANT_ADMIN => true,
            ]),
        ]));
        Tinebase_Container::getInstance()->resetClassCache();

        // switch to sclever
        $sclever = $this->_personas['sclever'];
        Tinebase_Core::setUser($sclever);

        // sclever must not have the offer document read grant (nor the admin grant) on the default division
        $this->assertFalse($sclever->hasGrant($division->container_id, Sales_Model_DivisionGrants::GRANT_READ_DOCUMENT_OFFER),
            'sclever must not have the ' . Sales_Model_DivisionGrants::GRANT_READ_DOCUMENT_OFFER . ' grant on the default division');

        // reading the offer document needs to be denied
        $this->expectException(Tinebase_Exception_AccessDenied::class);
        $this->_instance->getDocument_Offer($document['id']);
    }

    public function testOfferDocumentWithoutRecipient()
    {
        $customer = $this->_createCustomer();
        $customerData = $customer->toArray();
        $document = new SMDOffer([
            SMDOffer::FLD_CUSTOMER_ID => $customerData,
            SMDOffer::FLD_RECIPIENT_ID => '',
            SMDOffer::FLD_OFFER_STATUS => SMDOffer::STATUS_DRAFT,
        ]);
        $document = $this->_instance->saveDocument_Offer($document->toArray(true));

        $this->assertFalse(isset($document[SMDOffer::FLD_RECIPIENT_ID]));
    }

    public function testDeleteDocument()
    {
        $boilerplate = Sales_Controller_Boilerplate::getInstance()->create(
            Sales_BoilerplateControllerTest::getBoilerplate());
        $customer = $this->_createCustomer();
        $customerData = $customer->toArray();
        $document = new SMDOffer([
            SMDOffer::FLD_CUSTOMER_ID => $customerData,
            SMDOffer::FLD_RECIPIENT_ID => '',
            SMDOffer::FLD_BOILERPLATES => [
                $boilerplate->toArray()
            ],
            SMDOffer::FLD_OFFER_STATUS => SMDOffer::STATUS_DRAFT,
        ]);
        $document = $this->_instance->saveDocument_Offer($document->toArray(true));
        $this->_instance->deleteDocument_Offers($document['id']);
    }

    public function testOfferCustomerChange()
    {
        $document = $this->testOfferDocumentCustomerCopy(true);
        $document[SMDOffer::FLD_CUSTOMER_ID]['url'] = 'http://there.tld/home';
        $document = $this->_instance->saveDocument_Offer($document);

        $customer = $this->_createCustomer();
        $document[SMDOffer::FLD_CUSTOMER_ID] = $customer->toArray();
        $document[SMDOffer::FLD_DEBITOR_ID] = null;
        $document = $this->_instance->saveDocument_Offer($document);

        $this->assertSame($customer->getId(), $document[SMDOffer::FLD_CUSTOMER_ID]['original_id']);
    }

    public function testOfferDocumentCustomerCopy($noAsserts = false)
    {
        $customer = $this->_createCustomer();
        $customerData = $customer->toArray();
        $document = new SMDOffer([
            SMDOffer::FLD_CUSTOMER_ID => $customerData,
            SMDOffer::FLD_RECIPIENT_ID => $customerData[SMC::FLD_DEBITORS][0][SMDN::FLD_DELIVERY][0],
            SMDOffer::FLD_OFFER_STATUS => SMDOffer::STATUS_DRAFT,
        ]);

        $document = $this->_instance->saveDocument_Offer($document->toArray(true));
        if ($noAsserts) {
            return $document;
        }

        $this->assertSame($customerData['number'] . ' - ' . $customerData['name'], $customerData['fulltext']);

        $this->assertIsArray($document[Sales_Model_Document_Abstract::FLD_CUSTOMER_ID], 'customer_id is not an array');
//        $this->assertIsArray($document[Sales_Model_Document_Abstract::FLD_CUSTOMER_ID][SMC::FLD_DEBITORS][0]['billing'], 'customer_id.billing is not an array');
//        $this->assertIsArray($document[Sales_Model_Document_Abstract::FLD_CUSTOMER_ID][SMC::FLD_DEBITORS][0]['delivery'], 'customer_id.delivery is not an array');
//        $this->assertIsArray($document[Sales_Model_Document_Abstract::FLD_CUSTOMER_ID]['postal'], 'customer_id.postal is not an array');
//        $this->assertIsString($document[Sales_Model_Document_Abstract::FLD_CUSTOMER_ID][SMC::FLD_DEBITORS][0]['delivery'][0]['id'], 'customer_id.delivery.0.id is not set');
//        $this->assertIsString($document[Sales_Model_Document_Abstract::FLD_CUSTOMER_ID]['postal']['id'], 'customer_id.postal.id is not set');
//        $this->assertStringStartsWith('teststreet for ', $document[Sales_Model_Document_Abstract::FLD_CUSTOMER_ID]['postal']['street']);
        $this->assertSame($customerData['number'] . ' - ' . $customerData['name'],
            $document[Sales_Model_Document_Abstract::FLD_CUSTOMER_ID]['fulltext']);
        $this->assertArrayHasKey('fulltext', $document[SMDOffer::FLD_RECIPIENT_ID]);
        $this->assertStringContainsString('delivery', $document[SMDOffer::FLD_RECIPIENT_ID]['fulltext']);

        $this->assertSame(1, Sales_Controller_Document_Offer::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(SMDOffer::class, [
                ['field' => 'customer_id', 'operator' => 'definedBy', 'value' => [
                    ['field' => 'name', 'operator' => 'equals', 'value' => $customer->name],
                ]],
            ]))->count());

        $customerCopy = Sales_Controller_Document_Customer::getInstance()->get($document[Sales_Model_Document_Abstract::FLD_CUSTOMER_ID]);
        $expander = new Tinebase_Record_Expander(Sales_Model_Document_Customer::class, [
            Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
 /*               SMC::FLD_DEBITORS => [
                    Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                        SMDN::FLD_DELIVERY => [],
                        SMDN::FLD_BILLING => [],
                    ],
                ],
                'postal'   => [],*/
            ]
        ]);
        $expander->expand(new Tinebase_Record_RecordSet(Sales_Model_Document_Customer::class, [$customerCopy]));

        $this->assertNotSame($customer->getId(), $customerCopy->getId());
        $this->assertSame($customer->name, $customerCopy->name);
//        $this->assertSame(1, $customerCopy->{SMC::FLD_DEBITORS}->count());
//        $this->assertNotNull(($debitor = $customerCopy->{SMC::FLD_DEBITORS}->getFirstRecord()));
//        $this->assertSame(1, $debitor->{SMDN::FLD_BILLING}->count());
 //       $this->assertSame(1, $debitor->{SMDN::FLD_DELIVERY}->count());
/*
        $oldDebitor = $customer->{SMC::FLD_DEBITORS}->getFirstRecord();
        $this->assertNotSame($oldDebitor->getId(), $debitor->getId());
        $this->assertSame($oldDebitor->{SMDN::FLD_NUMBER}, $debitor->{SMDN::FLD_NUMBER});
        $this->assertNotSame($oldDebitor->delivery->getId(), $debitor->delivery->getId());
        $this->assertSame($oldDebitor->delivery->name, $debitor->delivery->name);
        $this->assertNotSame($oldDebitor->billing->getId(), $debitor->billing->getId());
        $this->assertSame($oldDebitor->billing->name, $debitor->billing->name);
        $this->assertNotSame($customer->postal->getId(), $customerCopy->postal->getId());
        $this->assertSame($customer->postal->name, $customerCopy->postal->name);

        $this->assertNotSame($document[SMDOffer::FLD_RECIPIENT_ID]['id'], $debitor->delivery->getFirstRecord()->getId());
        $this->assertNotSame($document[SMDOffer::FLD_RECIPIENT_ID]['id'], $oldDebitor->delivery->getFirstRecord()->getId());*/

        return $document;
    }

    public function testOfferDocumentUpdate()
    {
        $document = $this->testOfferDocumentCustomerCopy(true);

        $customer = $this->_createCustomer();
        $customerData = $customer->toArray();
        $document[SMDOffer::FLD_CUSTOMER_ID] = $customerData;
        $document[SMDOffer::FLD_DEBITOR_ID] = null;
        $document[SMDOffer::FLD_RECIPIENT_ID] = '';

        $updatedDocument = $this->_instance->saveDocument_Offer($document);

        $this->assertNotSame($updatedDocument[SMDOffer::FLD_CUSTOMER_ID]['id'],
            $document[SMDOffer::FLD_CUSTOMER_ID]['id']);
/*        $this->assertNotSame($updatedDocument[SMDOffer::FLD_CUSTOMER_ID][SMC::FLD_DEBITORS][0]['id'],
            $document[SMDOffer::FLD_CUSTOMER_ID][SMC::FLD_DEBITORS][0]['id']);
        $this->assertNotSame($updatedDocument[SMDOffer::FLD_CUSTOMER_ID][SMC::FLD_DEBITORS][0]['delivery'][0]['id'],
            $document[SMDOffer::FLD_CUSTOMER_ID][SMC::FLD_DEBITORS][0]['delivery'][0]['id']);
        $this->assertNotSame($updatedDocument[SMDOffer::FLD_CUSTOMER_ID][SMC::FLD_DEBITORS][0]['billing'][0]['id'],
            $document[SMDOffer::FLD_CUSTOMER_ID][SMC::FLD_DEBITORS][0]['billing'][0]['id']);*/
        $this->assertEmpty($updatedDocument[SMDOffer::FLD_RECIPIENT_ID]);

        $updated2Document = $updatedDocument;
        $updated2Document[SMDOffer::FLD_RECIPIENT_ID] = $customerData[SMC::FLD_DEBITORS][0]['billing'][0];
        //$updated2Document[SMDOffer::FLD_CUSTOMER_ID][SMC::FLD_DEBITORS][0]['billing'] = null;
        $updated2Document = $this->_instance->saveDocument_Offer($updated2Document);
       /* $this->assertSame($updatedDocument[SMDOffer::FLD_CUSTOMER_ID][SMC::FLD_DEBITORS][0]['billing'][0]['id'],
            $updated2Document[SMDOffer::FLD_CUSTOMER_ID][SMC::FLD_DEBITORS][0]['billing'][0]['id']);
        $this->assertNotSame($updatedDocument[SMDOffer::FLD_CUSTOMER_ID][SMC::FLD_DEBITORS][0]['billing'][0]['id'],
            $updated2Document[SMDOffer::FLD_RECIPIENT_ID]['id']);*/
        $this->assertSame($customerData[SMC::FLD_DEBITORS][0]['billing'][0]['id'],
            $updated2Document[SMDOffer::FLD_RECIPIENT_ID]['original_id']);
        $this->assertNull($updated2Document[SMDOffer::FLD_RECIPIENT_ID]['customer_id']);

        /*$updated2Document[SMDOffer::FLD_CUSTOMER_ID][SMC::FLD_DEBITORS][0]['billing'] = [];
        $updated2Document = $this->_instance->saveDocument_Offer($updated2Document);
        $this->assertEmpty($updated2Document[SMDOffer::FLD_CUSTOMER_ID][SMC::FLD_DEBITORS][0]['billing']);*/

        $document = Sales_Controller_Document_Offer::getInstance()->get($document['id']);
        $docExpander = new Tinebase_Record_Expander(SMDOffer::class, [
            Tinebase_Record_Expander::EXPANDER_PROPERTIES => [
                SMDOffer::FLD_CUSTOMER_ID => []
            ]
        ]);
        $docExpander->expand(new Tinebase_Record_RecordSet(SMDOffer::class, [$document]));

        $deliveryAddress = $customer->{SMC::FLD_DEBITORS}->getFirstRecord()->delivery->getFirstRecord();
        $oldDeliveryAddress = clone $deliveryAddress;
        $deliveryAddress->name = 'other name';

        $documentUpdated = $this->_instance->saveDocument_Offer($document->toArray(true));

        $customer = $document->{SMDOffer::FLD_CUSTOMER_ID};
        $customerUpdated = Sales_Controller_Document_Customer::getInstance()->get($documentUpdated[Sales_Model_Document_Abstract::FLD_CUSTOMER_ID]);

        $this->assertSame($customer->getId(), $customerUpdated->getId());
        /*$this->assertSame($customer->{SMC::FLD_DEBITORS}->getFirstRecord()->delivery->getId(), $customerUpdated->{SMC::FLD_DEBITORS}->getFirstRecord()->delivery->getId());
        $this->assertSame($oldDeliveryAddress->getId(), $customerUpdated->{SMC::FLD_DEBITORS}->getFirstRecord()->delivery->getFirstRecord()->getId());
        $this->assertNotSame($oldDeliveryAddress->name, $customerUpdated->{SMC::FLD_DEBITORS}->getFirstRecord()->delivery->getFirstRecord()->name);
        $this->assertSame('other name', $customer->{SMC::FLD_DEBITORS}->getFirstRecord()->delivery->getFirstRecord()->name);
        $this->assertSame($customer->postal->getId(), $customerUpdated->postal->getId());*/

        $secondCustomer = $this->_createCustomer();
        $document = Sales_Controller_Document_Offer::getInstance()->get($documentUpdated['id']);
        $docExpander->expand(new Tinebase_Record_RecordSet(SMDOffer::class, [$document]));

/*        $document->{SMDOffer::FLD_CUSTOMER_ID}->{SMC::FLD_DEBITORS}->getFirstRecord()->delivery->getFirstRecord()->name = 'shoo';
        $document->{SMDOffer::FLD_CUSTOMER_ID}->{SMC::FLD_DEBITORS}->getFirstRecord()->delivery->addRecord(new Sales_Model_Document_Address($secondCustomer->{SMC::FLD_DEBITORS}->getFirstRecord()->delivery->getFirstRecord()->toArray()));*/
        /*$document->{SMDOffer::FLD_CUSTOMER_ID}->postal = [
            'name' => 'new postal adr',
            'seq' => $document->{SMDOffer::FLD_CUSTOMER_ID}->postal->seq,
        ];

        $documentUpdated = $this->_instance->saveDocument_Offer($document->toArray(true));
        $customerUpdated = Sales_Controller_Document_Customer::getInstance()->get($documentUpdated[Sales_Model_Document_Abstract::FLD_CUSTOMER_ID]);
        $expander->expand(new Tinebase_Record_RecordSet(Sales_Model_Document_Customer::class, [$customerUpdated]));

        $this->assertSame(2, $customerUpdated->{SMC::FLD_DEBITORS}->getFirstRecord()->delivery->count());
        foreach ($customerUpdated->{SMC::FLD_DEBITORS}->getFirstRecord()->delivery as $address) {
            if ('shoo' === $address->name) {
                $this->assertSame($oldDeliveryAddress->getId(), $address->getId());
            } else {
                $this->assertNotSame($oldDeliveryAddress->getId(), $address->getId());
                $this->assertNotSame($secondCustomer->{SMC::FLD_DEBITORS}->getFirstRecord()->delivery->getFirstRecord()->getId(), $address->getId());
                $this->assertSame($secondCustomer->{SMC::FLD_DEBITORS}->getFirstRecord()->delivery->getFirstRecord()->name, $address->name);
            }
        }
        $this->assertNotSame($customer->postal->getId(), $customerUpdated->postal->getId());
        $this->assertSame('new postal adr', $customerUpdated->postal->name);*/
    }

    public function testOfferDocumentPosition()
    {
        $customer = $this->_createCustomer();
        $subProduct = $this->_createProduct();
        $product = $this->_createProduct([
            Sales_Model_Product::FLD_SUBPRODUCTS => [(new Sales_Model_SubProductMapping([
                Sales_Model_SubProductMapping::FLD_PRODUCT_ID => $subProduct,
                Sales_Model_SubProductMapping::FLD_SHORTCUT => 'lorem',
                Sales_Model_SubProductMapping::FLD_QUANTITY => 1,
            ], true))->toArray()]
        ]);

        $document = new SMDOffer([
            SMDOffer::FLD_CUSTOMER_ID => $customer->toArray(),
            SMDOffer::FLD_POSITIONS => [
                [
                    Sales_Model_DocumentPosition_Offer::FLD_TITLE => 'ipsum',
                    Sales_Model_DocumentPosition_Offer::FLD_PRODUCT_ID => $product->toArray(),
                    Sales_Model_DocumentPosition_Invoice::FLD_SALES_TAX_RATE => 19,
                ]
            ],
            SMDOffer::FLD_OFFER_STATUS => SMDOffer::STATUS_DRAFT,
        ]);

        $document = $this->_instance->saveDocument_Offer($document->toArray(true));

        // the product column of the positions grid shows the name of the product, not its id
        $document = $this->_instance->getDocument_Offer($document['id']);
        $positionProduct = $document[SMDOffer::FLD_POSITIONS][0][Sales_Model_DocumentPosition_Offer::FLD_PRODUCT_ID];
        $this->assertIsArray($positionProduct);
        $this->assertSame($product->getId(), $positionProduct['id']);
        $this->assertNotEmpty($positionProduct[Sales_Model_Product::FLD_NAME]);
        $this->assertIsArray($positionProduct[Sales_Model_Product::FLD_NAME][0]);
    }

    public function testOfferDocumentPositionTags(): void
    {
        $customer = $this->_createCustomer();
        $customerData = $customer->toArray();
        $product = $this->_createProduct();
        $tagA = $this->_createSharedTag(['name' => 'positionTagA']);
        $tagB = $this->_createSharedTag(['name' => 'positionTagB']);

        $document = $this->_instance->saveDocument_Offer((new SMDOffer([
            SMDOffer::FLD_CUSTOMER_ID => $customerData,
            SMDOffer::FLD_RECIPIENT_ID => $customerData[SMC::FLD_DEBITORS][0][SMDN::FLD_DELIVERY][0],
            SMDOffer::FLD_OFFER_STATUS => SMDOffer::STATUS_DRAFT,
            SMDOffer::FLD_POSITIONS => [
                [
                    Sales_Model_DocumentPosition_Offer::FLD_TITLE => 'ipsum',
                    Sales_Model_DocumentPosition_Offer::FLD_PRODUCT_ID => $product->toArray(),
                    Sales_Model_DocumentPosition_Offer::FLD_SALES_TAX_RATE => 19,
                    'tags' => [$tagA->toArray()],
                ]
            ],
        ]))->toArray(true));

        // unbooked: tags of positions are saved with the document
        $this->assertSame(['positionTagA'], array_column($document[SMDOffer::FLD_POSITIONS][0]['tags'], 'name'));

        $document[SMDOffer::FLD_POSITIONS][0]['tags'][] = $tagB->toArray();
        $document = $this->_instance->saveDocument_Offer($document);
        $this->assertEqualsCanonicalizing(['positionTagA', 'positionTagB'],
            array_column($document[SMDOffer::FLD_POSITIONS][0]['tags'], 'name'));

        // book document
        $document[SMDOffer::FLD_OFFER_STATUS] = SMDOffer::STATUS_MANUAL_DISPATCH;
        $document = $this->_instance->saveDocument_Offer($document);
        $this->assertSame(SMDOffer::STATUS_MANUAL_DISPATCH, $document[SMDOffer::FLD_OFFER_STATUS]);

        // booked: tags of positions are still changeable, other position fields are not
        $document[SMDOffer::FLD_POSITIONS][0]['tags'] = [$tagB->toArray()];
        $document[SMDOffer::FLD_POSITIONS][0][Sales_Model_DocumentPosition_Offer::FLD_TITLE] = 'changed';
        $document = $this->_instance->saveDocument_Offer($document);
        $this->assertSame('ipsum', $document[SMDOffer::FLD_POSITIONS][0][Sales_Model_DocumentPosition_Offer::FLD_TITLE]);
        $this->assertSame(['positionTagB'], array_column($document[SMDOffer::FLD_POSITIONS][0]['tags'], 'name'));

        $document = $this->_instance->getDocument_Offer($document['id']);
        $this->assertSame(['positionTagB'], array_column($document[SMDOffer::FLD_POSITIONS][0]['tags'], 'name'));

        // booked: tags of the document itself are changeable, too
        $document['tags'] = [$tagA->toArray()];
        $document = $this->_instance->saveDocument_Offer($document);
        $this->assertSame(['positionTagA'], array_column($document['tags'], 'name'));
    }

    public function testOfferDocumentPositionTagsAddToUntagged(): void
    {
        $customer = $this->_createCustomer();
        $customerData = $customer->toArray();
        $tag = $this->_createSharedTag(['name' => 'positionTagNew']);

        $document = $this->_instance->saveDocument_Offer((new SMDOffer([
            SMDOffer::FLD_CUSTOMER_ID => $customerData,
            SMDOffer::FLD_RECIPIENT_ID => $customerData[SMC::FLD_DEBITORS][0][SMDN::FLD_DELIVERY][0],
            SMDOffer::FLD_OFFER_STATUS => SMDOffer::STATUS_DRAFT,
            SMDOffer::FLD_POSITIONS => [
                [
                    Sales_Model_DocumentPosition_Offer::FLD_TITLE => 'text position',
                    Sales_Model_DocumentPosition_Offer::FLD_TYPE => Sales_Model_DocumentPosition_Offer::POS_TYPE_TEXT,
                ]
            ],
        ]))->toArray(true));
        $this->assertEmpty($document[SMDOffer::FLD_POSITIONS][0]['tags']);

        // only tags of the position change
        $document[SMDOffer::FLD_POSITIONS][0]['tags'] = [$tag->toArray()];
        $document = $this->_instance->saveDocument_Offer($document);
        $this->assertSame(['positionTagNew'], array_column($document[SMDOffer::FLD_POSITIONS][0]['tags'], 'name'));

        $document[SMDOffer::FLD_POSITIONS][0]['tags'] = [];
        $document = $this->_instance->saveDocument_Offer($document);
        $this->assertEmpty($document[SMDOffer::FLD_POSITIONS][0]['tags']);
    }

    /**
     * an offer with one position "deduction"
     */
    protected function _getOfferWithDeduction(float $quantity, float $unitPrice): array
    {
        $customer = $this->_createCustomer();
        return (new SMDOffer([
            SMDOffer::FLD_CUSTOMER_ID => $customer->toArray(),
            SMDOffer::FLD_RECIPIENT_ID => $customer->postal->toArray(),
            SMDOffer::FLD_OFFER_STATUS => SMDOffer::STATUS_DRAFT,
            SMDOffer::FLD_POSITIONS => [[
                Sales_Model_DocumentPosition_Offer::FLD_TITLE => 'deduction',
                Sales_Model_DocumentPosition_Offer::FLD_TYPE => Sales_Model_DocumentPosition_Offer::POS_TYPE_PRODUCT,
                Sales_Model_DocumentPosition_Offer::FLD_QUANTITY => $quantity,
                Sales_Model_DocumentPosition_Offer::FLD_UNIT_PRICE => $unitPrice,
                Sales_Model_DocumentPosition_Offer::FLD_UNIT_PRICE_TYPE => Sales_Config::PRICE_TYPE_NET,
                Sales_Model_DocumentPosition_Offer::FLD_SALES_TAX_RATE => 19,
            ]],
        ]))->toArray(true);
    }

    /**
     * the unit price of a position is not negative (EN 16931, BR-27)
     */
    public function testNegativeUnitPrice(): void
    {
        $this->expectException(Tinebase_Exception_SystemGeneric::class);
        $this->expectExceptionMessageMatches('/deduction/');
        $this->_instance->saveDocument_Offer($this->_getOfferWithDeduction(1, -10));
    }

    /**
     * a deduction has a negative quantity - its price can't become negative either
     */
    public function testNegativeQuantity(): void
    {
        $saved = $this->_instance->saveDocument_Offer($this->_getOfferWithDeduction(-1, 10));
        $this->assertEquals(-10, $saved[SMDOffer::FLD_POSITIONS][0][Sales_Model_DocumentPosition_Offer::FLD_NET_PRICE]);

        $saved[SMDOffer::FLD_POSITIONS][0][Sales_Model_DocumentPosition_Offer::FLD_UNIT_PRICE] = -10;
        $this->expectException(Tinebase_Exception_SystemGeneric::class);
        $this->_instance->saveDocument_Offer($saved);
    }

    public function testOfferToOrderToInvoiceTransition()
    {
        $customer = $this->_createCustomer();
        $subProduct = $this->_createProduct();
        $product = $this->_createProduct([
            Sales_Model_Product::FLD_SUBPRODUCTS => [(new Sales_Model_SubProductMapping([
                Sales_Model_SubProductMapping::FLD_PRODUCT_ID => $subProduct,
                Sales_Model_SubProductMapping::FLD_SHORTCUT => 'lorem',
                Sales_Model_SubProductMapping::FLD_QUANTITY => 1,
            ], true))->toArray()]
        ]);

        $document = new SMDOffer([
            SMDOffer::FLD_POSITIONS => [
                [
                    Sales_Model_DocumentPosition_Offer::FLD_TITLE => 'ipsum',
                    Sales_Model_DocumentPosition_Offer::FLD_PRODUCT_ID => $product->toArray(),
                    Sales_Model_DocumentPosition_Offer::FLD_TYPE => Sales_Model_DocumentPosition_Offer::POS_TYPE_PRODUCT,
                    Sales_Model_DocumentPosition_Offer::FLD_UNIT_PRICE => 100,
                    Sales_Model_DocumentPosition_Offer::FLD_QUANTITY => 1,
                    Sales_Model_DocumentPosition_Invoice::FLD_SALES_TAX_RATE => 19,
                ]
            ],
            SMDOffer::FLD_OFFER_STATUS => SMDOffer::STATUS_DRAFT,
            SMDOffer::FLD_CUSTOMER_ID => $customer->toArray(),
            SMDOffer::FLD_RECIPIENT_ID => $customer->postal->toArray(),
        ]);

        $savedDocument = $this->_instance->saveDocument_Offer($document->toArray(true));
        $this->assertSame(Sales_Config::DOCUMENT_FOLLOWUP_STATUS_NONE, $savedDocument[SMDOffer::FLD_FOLLOWUP_ORDER_CREATED_STATUS]);
        $this->assertSame(Sales_Config::DOCUMENT_FOLLOWUP_STATUS_NONE, $savedDocument[SMDOffer::FLD_FOLLOWUP_ORDER_BOOKED_STATUS]);
        $this->assertSame((int)$savedDocument[SMDOffer::FLD_POSITIONS][0][Sales_Model_DocumentPosition_Offer::FLD_NET_PRICE], (int)$document->{SMDOffer::FLD_POSITIONS}[0][Sales_Model_DocumentPosition_Offer::FLD_UNIT_PRICE]);
        $this->assertIsNumeric($savedDocument[SMDOffer::FLD_POSITIONS][0][Sales_Model_DocumentPosition_Offer::FLD_GROSS_PRICE]);
        $savedDocument[SMDOffer::FLD_POSITIONS][] = [
            Sales_Model_DocumentPosition_Offer::FLD_TITLE => 'ipsum sub',
            Sales_Model_DocumentPosition_Offer::FLD_PARENT_ID => $savedDocument[SMDOffer::FLD_POSITIONS][0]['id'],
            Sales_Model_DocumentPosition_Offer::FLD_PRODUCT_ID => $subProduct->toArray(),
            Sales_Model_DocumentPosition_Offer::FLD_TYPE => Sales_Model_DocumentPosition_Offer::POS_TYPE_PRODUCT,
            Sales_Model_DocumentPosition_Offer::FLD_UNIT_PRICE => 100,
            Sales_Model_DocumentPosition_Offer::FLD_QUANTITY => 1,
            Sales_Model_DocumentPosition_Offer::FLD_SALES_TAX_RATE => Tinebase_Config::getInstance()->{Tinebase_Config::SALES_TAX},
        ];
        $savedDocument[SMDOffer::FLD_OFFER_STATUS] = SMDOffer::STATUS_DISPATCHED;
        $savedDocument = $this->_instance->saveDocument_Offer($savedDocument);
        $this->assertNotSame($customer->getId(), $savedDocument[SMDOffer::FLD_CUSTOMER_ID]['id']);
        $this->assertSame($customer->getId(), $savedDocument[SMDOffer::FLD_CUSTOMER_ID]['original_id']);
        $this->assertCount(2, $savedDocument[SMDOffer::FLD_POSITIONS]);

        Tinebase_Record_Expander_DataRequest::clearCache();

        $result = $this->_instance->createFollowupDocument((new Sales_Model_Document_Transition([
            Sales_Model_Document_Transition::FLD_SOURCE_DOCUMENTS => [
                new Sales_Model_Document_TransitionSource([
                    Sales_Model_Document_TransitionSource::FLD_SOURCE_DOCUMENT_MODEL => SMDOffer::class,
                    Sales_Model_Document_TransitionSource::FLD_SOURCE_DOCUMENT => $savedDocument,
                ]),
            ],
            Sales_Model_Document_Transition::FLD_TARGET_DOCUMENT_TYPE =>
                SMDOrder::class,
        ]))->toArray());

        $this->assertNotSame($customer->getId(), $result[SMDOffer::FLD_CUSTOMER_ID]['id']);
        $this->assertNotSame($savedDocument[SMDOffer::FLD_CUSTOMER_ID]['id'],
            $result[SMDOffer::FLD_CUSTOMER_ID]['id']);
        $this->assertSame($customer->getId(), $result[SMDOffer::FLD_CUSTOMER_ID]['original_id']);
        $this->assertSame(SMDOrder::STATUS_RECEIVED, $result[SMDOrder::FLD_ORDER_STATUS]);

        $updatedOffer = $this->_instance->getDocument_Offer($savedDocument['id']);
        $this->assertSame(Sales_Config::DOCUMENT_FOLLOWUP_STATUS_COMPLETED, $updatedOffer[SMDOffer::FLD_FOLLOWUP_ORDER_CREATED_STATUS]);
        $this->assertSame(Sales_Config::DOCUMENT_FOLLOWUP_STATUS_NONE, $updatedOffer[SMDOffer::FLD_FOLLOWUP_ORDER_BOOKED_STATUS]);

        $result[SMDOrder::FLD_ORDER_STATUS] = SMDOrder::STATUS_ACCEPTED;
        $order = $this->_instance->saveDocument_Order($result);
        $updatedOffer = $this->_instance->getDocument_Offer($savedDocument['id']);
        $this->assertSame(Sales_Config::DOCUMENT_FOLLOWUP_STATUS_COMPLETED, $updatedOffer[SMDOffer::FLD_FOLLOWUP_ORDER_CREATED_STATUS]);
        $this->assertSame(Sales_Config::DOCUMENT_FOLLOWUP_STATUS_COMPLETED, $updatedOffer[SMDOffer::FLD_FOLLOWUP_ORDER_BOOKED_STATUS]);

        $this->assertSame(Sales_Config::DOCUMENT_FOLLOWUP_STATUS_NONE, $order[SMDOrder::FLD_FOLLOWUP_INVOICE_CREATED_STATUS]);
        $this->assertSame(Sales_Config::DOCUMENT_FOLLOWUP_STATUS_NONE, $order[SMDOrder::FLD_FOLLOWUP_INVOICE_BOOKED_STATUS]);
        $this->assertSame(Sales_Config::DOCUMENT_FOLLOWUP_STATUS_NONE, $order[SMDOrder::FLD_FOLLOWUP_DELIVERY_CREATED_STATUS]);
        $this->assertSame(Sales_Config::DOCUMENT_FOLLOWUP_STATUS_NONE, $order[SMDOrder::FLD_FOLLOWUP_DELIVERY_CREATED_STATUS]);
        Tinebase_Record_Expander_DataRequest::clearCache();
        $result = $this->_instance->createFollowupDocument((new Sales_Model_Document_Transition([
            Sales_Model_Document_Transition::FLD_SOURCE_DOCUMENTS => [
                new Sales_Model_Document_TransitionSource([
                    Sales_Model_Document_TransitionSource::FLD_SOURCE_DOCUMENT_MODEL => SMDOrder::class,
                    Sales_Model_Document_TransitionSource::FLD_SOURCE_DOCUMENT => $order,
                ]),
            ],
            Sales_Model_Document_Transition::FLD_TARGET_DOCUMENT_TYPE =>
                Sales_Model_Document_Invoice::class,
        ]))->toArray());

        $updatedOrder = $this->_instance->getDocument_Order($order['id']);
        $this->assertSame(Sales_Config::DOCUMENT_FOLLOWUP_STATUS_COMPLETED, $updatedOrder[SMDOrder::FLD_FOLLOWUP_INVOICE_CREATED_STATUS]);
        $this->assertSame(Sales_Config::DOCUMENT_FOLLOWUP_STATUS_NONE, $updatedOrder[SMDOrder::FLD_FOLLOWUP_INVOICE_BOOKED_STATUS]);
        $this->assertSame(Sales_Config::DOCUMENT_FOLLOWUP_STATUS_NONE, $updatedOrder[SMDOrder::FLD_FOLLOWUP_DELIVERY_CREATED_STATUS]);
        $this->assertSame(Sales_Config::DOCUMENT_FOLLOWUP_STATUS_NONE, $updatedOrder[SMDOrder::FLD_FOLLOWUP_DELIVERY_CREATED_STATUS]);

        // important to test the resolving in the next saveDocument_Invoice call!
        Tinebase_Record_Expander_DataRequest::clearCache();

        $result[Sales_Model_Document_Invoice::FLD_RECIPIENT_ID] = $customer->postal->toArray();
        $result[Sales_Model_Document_Invoice::FLD_INVOICE_STATUS] = Sales_Model_Document_Invoice::STATUS_BOOKED;
        $this->_instance->saveDocument_Invoice($result);

        $updatedOrder = $this->_instance->getDocument_Order($order['id']);
        $this->assertSame(Sales_Config::DOCUMENT_FOLLOWUP_STATUS_COMPLETED, $updatedOrder[SMDOrder::FLD_FOLLOWUP_INVOICE_CREATED_STATUS]);
        $this->assertSame(Sales_Config::DOCUMENT_FOLLOWUP_STATUS_COMPLETED, $updatedOrder[SMDOrder::FLD_FOLLOWUP_INVOICE_BOOKED_STATUS]);
        $this->assertSame(Sales_Config::DOCUMENT_FOLLOWUP_STATUS_NONE, $updatedOrder[SMDOrder::FLD_FOLLOWUP_DELIVERY_CREATED_STATUS]);
        $this->assertSame(Sales_Config::DOCUMENT_FOLLOWUP_STATUS_NONE, $updatedOrder[SMDOrder::FLD_FOLLOWUP_DELIVERY_CREATED_STATUS]);
    }

    public function testOrderDocument()
    {
        $offer = $this->testOfferDocumentCustomerCopy(true);

        $order = new SMDOrder([
            SMDOrder::FLD_CUSTOMER_ID => $offer[SMDOffer::FLD_CUSTOMER_ID],
            SMDOrder::FLD_ORDER_STATUS => SMDOrder::STATUS_RECEIVED,
            SMDOrder::FLD_PRECURSOR_DOCUMENTS => [
                $offer
            ]
        ]);
        $order = $this->_instance->saveDocument_Order($order->toArray());

        $this->assertEmpty($order[SMDOrder::FLD_PRECURSOR_DOCUMENTS]);
    }

    protected function getTrackingTestData()
    {
        $testData = [];
        $customer = $this->_createCustomer();

        $offer1 = Sales_Controller_Document_Offer::getInstance()->create(new SMDOffer([
            Sales_Model_Document_Abstract::FLD_CUSTOMER_ID => $customer->toArray(),
            SMDOffer::FLD_OFFER_STATUS => SMDOffer::STATUS_DRAFT,
        ]));
        $testData[$offer1->getId()] = $offer1;

        $offer2 = Sales_Controller_Document_Offer::getInstance()->create(new SMDOffer([
            Sales_Model_Document_Abstract::FLD_CUSTOMER_ID => $customer->toArray(),
            SMDOffer::FLD_OFFER_STATUS => SMDOffer::STATUS_DRAFT,
        ]));
        $testData[$offer2->getId()] = $offer2;

        $order = Sales_Controller_Document_Order::getInstance()->create(new SMDOrder([
            Sales_Model_Document_Abstract::FLD_PRECURSOR_DOCUMENTS => new Tinebase_Record_RecordSet(
                Tinebase_Model_DynamicRecordWrapper::class, [
                    new Tinebase_Model_DynamicRecordWrapper([
                        Tinebase_Model_DynamicRecordWrapper::FLD_MODEL_NAME => SMDOffer::class,
                        Tinebase_Model_DynamicRecordWrapper::FLD_RECORD => $offer1->getId(),
                    ]),
                    new Tinebase_Model_DynamicRecordWrapper([
                        Tinebase_Model_DynamicRecordWrapper::FLD_MODEL_NAME => SMDOffer::class,
                        Tinebase_Model_DynamicRecordWrapper::FLD_RECORD => $offer2->getId(),
                    ])
                ]
            ),
            Sales_Model_Document_Abstract::FLD_CUSTOMER_ID => $customer->toArray(),
            SMDOrder::FLD_ORDER_STATUS => SMDOrder::STATUS_RECEIVED,
        ]));
        $testData[$order->getId()] = $order;

        $delivery1 = Sales_Controller_Document_Delivery::getInstance()->create(new Sales_Model_Document_Delivery([
            Sales_Model_Document_Abstract::FLD_PRECURSOR_DOCUMENTS => new Tinebase_Record_RecordSet(
                Tinebase_Model_DynamicRecordWrapper::class, [
                    new Tinebase_Model_DynamicRecordWrapper([
                        Tinebase_Model_DynamicRecordWrapper::FLD_MODEL_NAME => SMDOrder::class,
                        Tinebase_Model_DynamicRecordWrapper::FLD_RECORD => $order->getId(),
                    ])
                ]
            ),
            Sales_Model_Document_Abstract::FLD_CUSTOMER_ID => $customer->toArray(),
            Sales_Model_Document_Delivery::FLD_DELIVERY_STATUS => Sales_Model_Document_Delivery::STATUS_CREATED,
        ]));
        $testData[$delivery1->getId()] = $delivery1;

        $delivery2 = Sales_Controller_Document_Delivery::getInstance()->create(new Sales_Model_Document_Delivery([
            Sales_Model_Document_Abstract::FLD_PRECURSOR_DOCUMENTS => new Tinebase_Record_RecordSet(
                Tinebase_Model_DynamicRecordWrapper::class, [
                    new Tinebase_Model_DynamicRecordWrapper([
                        Tinebase_Model_DynamicRecordWrapper::FLD_MODEL_NAME => SMDOrder::class,
                        Tinebase_Model_DynamicRecordWrapper::FLD_RECORD => $order->getId(),
                    ])
                ]
            ),
            Sales_Model_Document_Abstract::FLD_CUSTOMER_ID => $customer->toArray(),
            Sales_Model_Document_Delivery::FLD_DELIVERY_STATUS => Sales_Model_Document_Delivery::STATUS_CREATED,
        ]));
        $testData[$delivery2->getId()] = $delivery2;

        $invoice = Sales_Controller_Document_Invoice::getInstance()->create(new Sales_Model_Document_Invoice([
            Sales_Model_Document_Abstract::FLD_PRECURSOR_DOCUMENTS => new Tinebase_Record_RecordSet(
                Tinebase_Model_DynamicRecordWrapper::class, [
                    new Tinebase_Model_DynamicRecordWrapper([
                        Tinebase_Model_DynamicRecordWrapper::FLD_MODEL_NAME => SMDOrder::class,
                        Tinebase_Model_DynamicRecordWrapper::FLD_RECORD => $order->getId(),
                    ])
                ]
            ),
            Sales_Model_Document_Abstract::FLD_CUSTOMER_ID => $customer->toArray(),
            Sales_Model_Document_Invoice::FLD_INVOICE_STATUS => Sales_Model_Document_Invoice::STATUS_PROFORMA,
        ]));
        $testData[$invoice->getId()] = $invoice;

        return $testData;
    }

    public function testTrackDocument()
    {
        $testData = $this->getTrackingTestData();
        $order = null;
        $offer = null;
        foreach ($testData as $document) {
            if ($document instanceof SMDOrder) {
                $order = $document;
            } elseif ($document instanceof SMDOffer) {
                $offer = $document;
            }
        }
        $documents = $this->_instance->trackDocument(SMDOrder::class, $order->getId());
        $this->assertSame(count($testData), count($documents));

        $data = $testData;
        foreach ($documents as $wrapper) {
            $id = $wrapper[Tinebase_Model_DynamicRecordWrapper::FLD_RECORD]['id'];
            $this->assertArrayHasKey($id, $data);
            $this->assertSame(get_class($data[$id]), $wrapper[Tinebase_Model_DynamicRecordWrapper::FLD_MODEL_NAME]);
            unset($data[$id]);
        }
        $this->assertEmpty($data);

        $documents = $this->_instance->trackDocument(SMDOffer::class, $offer->getId());
        $this->assertSame(count($testData), count($documents));

        $data = $testData;
        foreach ($documents as $wrapper) {
            $id = $wrapper[Tinebase_Model_DynamicRecordWrapper::FLD_RECORD]['id'];
            $this->assertArrayHasKey($id, $data);
            $this->assertSame(get_class($data[$id]), $wrapper[Tinebase_Model_DynamicRecordWrapper::FLD_MODEL_NAME]);
            unset($data[$id]);
        }
        $this->assertEmpty($data);
    }

    public function testDocumentPrecursorReadonly()
    {
        $testData = $this->getTrackingTestData();

        /**
         * @var string $id
         * @var Sales_Model_Document_Abstract $document
         */
        foreach ($testData as $id => $document) {
            if (!$document->{Sales_Model_Document_Abstract::FLD_PRECURSOR_DOCUMENTS} ||
                    $document->{Sales_Model_Document_Abstract::FLD_PRECURSOR_DOCUMENTS}->count() < 1) {
                continue;
            }
            (new Tinebase_Record_Expander(get_class($document), $document::getConfiguration()->jsonExpander))
                ->expand(new Tinebase_Record_RecordSet(get_class($document), [$document]));
            $oldId = $document->{Sales_Model_Document_Abstract::FLD_PRECURSOR_DOCUMENTS}->getFirstRecord()
                ->{Tinebase_Model_DynamicRecordWrapper::FLD_RECORD};
            $document->{Sales_Model_Document_Abstract::FLD_PRECURSOR_DOCUMENTS}->getFirstRecord()
                ->{Tinebase_Model_DynamicRecordWrapper::FLD_RECORD} = Tinebase_Record_Abstract::generateUID();
            $data = $document->toArray();
            $data = $this->_instance->{'save' . $document::getConfiguration()->getModelName()}($data);
            $this->assertSame($oldId, $data[Sales_Model_Document_Abstract::FLD_PRECURSOR_DOCUMENTS][0]
                [Tinebase_Model_DynamicRecordWrapper::FLD_RECORD]);
        }
    }


    public function testExportInvoicesToDatev()
    {
        Sales_Config::getInstance()->set(Sales_Config::DATEV_RECIPIENT_EMAILS_INVOICE, [Tinebase_Core::getUser()->accountEmailAddress]);
        $testData = $this->getTrackingTestData();
        //insert attachment to invoice
        $invoices = [];
        $invoice = null;
        foreach ($testData as $document) {
            if ($document instanceof Sales_Model_Document_Invoice) {
                $invoice = $document;
            }
        }
        $path1 = Tinebase_TempFile::getTempPath();
        file_put_contents($path1, 'testAtt1');
        $path2 = Tinebase_TempFile::getTempPath();
        file_put_contents($path2, 'testAtt2');
        $attachments = new Tinebase_Record_RecordSet('Tinebase_Model_Tree_Node', [
            ['name' => 'testAtt1.txt', 'tempFile' => Tinebase_TempFile::getInstance()->createTempFile($path1)],
            ['name' => 'testAtt2.txt', 'tempFile' => Tinebase_TempFile::getInstance()->createTempFile($path2)],
        ], true);

        //feed test invoice data
        $invoice = Sales_Controller_Document_Invoice::getInstance()->get($invoice['id']);
        $invoice->attachments = $attachments;
        $invoice1 = Sales_Controller_Document_Invoice::getInstance()->update($invoice);
        $invoices[] = $invoice1;
        Tinebase_FileSystem_RecordAttachments::getInstance()->getRecordAttachments($invoice1);
        $attachments1 = $invoice1->attachments;
        $invoiceData[$invoice1['id']] = $attachments1->id;

        $invoice->id = null;
        $invoice->document_number = null;
        $invoice->document_proforma_number = null;
        $invoice2 = Sales_Controller_Document_Invoice::getInstance()->create($invoice);
        $invoice2->attachments = $attachments;
        $invoice2 = Sales_Controller_Document_Invoice::getInstance()->update($invoice2);
        $invoices[] = $invoice2;
        Tinebase_FileSystem_RecordAttachments::getInstance()->getRecordAttachments($invoice2);
        $attachments2 = $invoice2->attachments;
        $invoiceData[$invoice2['id']] = $attachments2->id;

        $this->_instance->exportInvoicesToDatevEmail('Document_Invoice', $invoiceData);
        //assert acitionLog and decode data
        $actionLogs = Tinebase_ControllerTest::assertActionLogEntry(Tinebase_Model_ActionLog::TYPE_DATEV_EMAIL, 2);
        foreach($actionLogs as $idx => $actionLog) {
            $data = json_decode($actionLog->data, true);
            $invoice = Sales_Controller_Document_Invoice::getInstance()->get($invoices[$idx]);
            $this->assertEquals($invoice['last_datev_send_date'], $actionLog->datetime, 'invoice datev sent date should be the same as action log datetime');
            $this->assertStringContainsString('testAtt1.txt', $data['attachments'][0], 'attachement1 is invalid');
            $this->assertStringContainsString('testAtt2.txt', $data['attachments'][1], 'attachement1 is invalid');
        }
    }

    public function testPurchaseInvoiceSalesTaxByRate()
    {
        $division = Sales_Controller_Division::getInstance()->getAll()->getFirstRecord();

        $purchaseInvoiceData = [
            Sales_Model_Document_PurchaseInvoice::FLD_DIVISION_ID => $division,
            Sales_Model_Document_PurchaseInvoice::FLD_SALES_TAX_BY_RATE => [
                [
                    'document_id' => [],
                    'document_type' => '',
                    'gross_amount' => 586.23,
                    'net_amount' => 492.63,
                    'tax_amount' => 93.6,
                    'tax_rate' => 19,
                    'id' => '556fb7fd87941556873af9584b8bdfeb59afcb17',
                ],
            ],
        ];

        $savedInvoice = $this->_instance->saveDocument_PurchaseInvoice($purchaseInvoiceData);

        $this->assertIsArray($savedInvoice[Sales_Model_Document_PurchaseInvoice::FLD_SALES_TAX_BY_RATE]);
        $this->assertCount(1, $savedInvoice[Sales_Model_Document_PurchaseInvoice::FLD_SALES_TAX_BY_RATE]);
        $this->assertEquals(93.6, $savedInvoice[Sales_Model_Document_PurchaseInvoice::FLD_SALES_TAX_BY_RATE][0]['tax_amount']);
        $this->assertEquals(19, $savedInvoice[Sales_Model_Document_PurchaseInvoice::FLD_SALES_TAX_BY_RATE][0]['tax_rate']);
        $this->assertEquals(586.23, $savedInvoice[Sales_Model_Document_PurchaseInvoice::FLD_SALES_TAX_BY_RATE][0]['gross_amount']);
        $this->assertEquals(492.63, $savedInvoice[Sales_Model_Document_PurchaseInvoice::FLD_SALES_TAX_BY_RATE][0]['net_amount']);

        $retrievedInvoice = $this->_instance->getDocument_PurchaseInvoice($savedInvoice['id']);
        $this->assertIsArray($retrievedInvoice[Sales_Model_Document_PurchaseInvoice::FLD_SALES_TAX_BY_RATE]);
        $this->assertCount(1, $retrievedInvoice[Sales_Model_Document_PurchaseInvoice::FLD_SALES_TAX_BY_RATE]);
        $this->assertEquals(93.6, $retrievedInvoice[Sales_Model_Document_PurchaseInvoice::FLD_SALES_TAX_BY_RATE][0]['tax_amount']);
        $this->assertEquals(19, $retrievedInvoice[Sales_Model_Document_PurchaseInvoice::FLD_SALES_TAX_BY_RATE][0]['tax_rate']);

        // update existing tax rate and add another one with different tax rate
        $retrievedInvoice[Sales_Model_Document_PurchaseInvoice::FLD_SALES_TAX_BY_RATE][0]['tax_amount'] = 68.97;
        $retrievedInvoice[Sales_Model_Document_PurchaseInvoice::FLD_SALES_TAX_BY_RATE][0]['net_amount'] = 985.26;
        $retrievedInvoice[Sales_Model_Document_PurchaseInvoice::FLD_SALES_TAX_BY_RATE][0]['gross_amount'] = 1054.23;
        $retrievedInvoice[Sales_Model_Document_PurchaseInvoice::FLD_SALES_TAX_BY_RATE][0]['tax_rate'] = 7;
        $retrievedInvoice[Sales_Model_Document_PurchaseInvoice::FLD_SALES_TAX_BY_RATE][1] = [
            'document_id' => [],
            'document_type' => '',
            'gross_amount' => 657.63,
            'net_amount' => 626.32,
            'tax_amount' => 31.31,
            'tax_rate' => 5,
            'id' => Tinebase_Record_Abstract::generateUID(),
        ];

        $updatedInvoice = $this->_instance->saveDocument_PurchaseInvoice($retrievedInvoice);

        $this->assertIsArray($updatedInvoice[Sales_Model_Document_PurchaseInvoice::FLD_SALES_TAX_BY_RATE]);
        $this->assertCount(2, $updatedInvoice[Sales_Model_Document_PurchaseInvoice::FLD_SALES_TAX_BY_RATE]);

        $taxRate7 = null;
        $taxRate5 = null;
        foreach ($updatedInvoice[Sales_Model_Document_PurchaseInvoice::FLD_SALES_TAX_BY_RATE] as $tax) {
            if ($tax['tax_rate'] == 7) {
                $taxRate7 = $tax;
            } elseif ($tax['tax_rate'] == 5) {
                $taxRate5 = $tax;
            }
        }

        $this->assertNotNull($taxRate7, 'tax rate 7 not found');
        $this->assertNotNull($taxRate5, 'tax rate 5 not found');
        $this->assertEquals(68.97, $taxRate7['tax_amount']);
        $this->assertEquals(7, $taxRate7['tax_rate']);
        $this->assertEquals(985.26, $taxRate7['net_amount']);
        $this->assertEquals(1054.23, $taxRate7['gross_amount']);

        $this->assertEquals(31.31, $taxRate5['tax_amount']);
        $this->assertEquals(5, $taxRate5['tax_rate']);
        $this->assertEquals(626.32, $taxRate5['net_amount']);
        $this->assertEquals(657.63, $taxRate5['gross_amount']);
    }

    /**
     * the search doesn't return the relations of the invoices (they can be lots: memory), get does
     */
    public function testSearchInvoicesWithoutRelations(): void
    {
        $invoice = $this->_createInvoice();
        Tinebase_Relations::getInstance()->setRelations(Sales_Model_Document_Invoice::class, 'Sql', $invoice->getId(),
            [[
                'related_degree' => Tinebase_Model_Relation::DEGREE_SIBLING,
                'related_model' => Addressbook_Model_Contact::class,
                'related_backend' => 'Sql',
                'related_id' => Tinebase_Core::getUser()->contact_id,
                'type' => 'CONTACT',
            ]]
        );

        $result = $this->_instance->searchDocument_Invoices([
            ['field' => 'id', 'operator' => 'equals', 'value' => $invoice->getId()],
        ], []);
        $this->assertSame(1, (int) $result['totalcount']);
        // null, not []: the client sends it back on save, and [] would remove all relations
        $this->assertNull($result['results'][0]['relations'] ?? null, 'search must not return the relations');

        $this->assertCount(1, $this->_instance->getDocument_Invoice($invoice->getId())['relations'],
            'get must return the relations');

        // saving the record of the search (e.g. a grid action) keeps the relations
        $this->_instance->saveDocument_Invoice($result['results'][0]);
        $this->assertCount(1, $this->_instance->getDocument_Invoice($invoice->getId())['relations'],
            'save without relations must keep them');
    }

    /**
     * feature documentPositionActive: inactive positions keep their prices, but are not in the sums of the document,
     * they are copied as inactive into a follow-up document - without the feature they stay inactive: documents don't
     * change when they are recalculated
     */
    public function testInactivePositions(): void
    {
        $config = Sales_Config::getInstance();
        $this->_setFeatureForTest($config, Sales_Config::FEATURE_DOCUMENT_POSITION_ACTIVE);
        try {
            $customerData = $this->_createCustomer()->toArray();
            $position = fn(string $title, float $price, int $sorting, array $data = []) => array_merge([
                Sales_Model_DocumentPosition_Offer::FLD_TITLE => $title,
                Sales_Model_DocumentPosition_Offer::FLD_SORTING => $sorting,
                Sales_Model_DocumentPosition_Offer::FLD_TYPE => Sales_Model_DocumentPosition_Offer::POS_TYPE_PRODUCT,
                Sales_Model_DocumentPosition_Offer::FLD_QUANTITY => 1,
                Sales_Model_DocumentPosition_Offer::FLD_UNIT_PRICE => $price,
                Sales_Model_DocumentPosition_Offer::FLD_UNIT_PRICE_TYPE => Sales_Config::PRICE_TYPE_NET,
                Sales_Model_DocumentPosition_Offer::FLD_SALES_TAX_RATE => 19,
            ], $data);
            $offer = $this->_instance->saveDocument_Offer([
                SMDOffer::FLD_DOCUMENT_LANGUAGE => 'de',
                SMDOffer::FLD_CUSTOMER_ID => $customerData,
                SMDOffer::FLD_RECIPIENT_ID => $customerData['postal'],
                SMDOffer::FLD_OFFER_STATUS => SMDOffer::STATUS_DRAFT,
                SMDOffer::FLD_POSITIONS => [
                    $position('pos active', 10, 10000),
                    $position('pos inactive', 20, 20000, [Sales_Model_DocumentPosition_Offer::FLD_ACTIVE => false]),
                ],
            ]);
            $positions = array_column($offer[SMDOffer::FLD_POSITIONS], null, 'title');
            // default: active
            $this->assertTrue((bool)$positions['pos active'][Sales_Model_DocumentPosition_Offer::FLD_ACTIVE]);
            $this->assertFalse((bool)$positions['pos inactive'][Sales_Model_DocumentPosition_Offer::FLD_ACTIVE]);
            // the inactive position keeps its own prices
            $this->assertEquals(20, $positions['pos inactive'][Sales_Model_DocumentPosition_Offer::FLD_NET_PRICE]);
            $this->assertEquals(10, $offer[SMDOffer::FLD_POSITIONS_NET_SUM]);
            $this->assertEquals(10, $offer[SMDOffer::FLD_NET_SUM]);
            $this->assertEquals(1.9, $offer[SMDOffer::FLD_SALES_TAX]);
            $this->assertEquals(11.9, $offer[SMDOffer::FLD_GROSS_SUM]);

            // copied as inactive into the follow-up document
            $offer[SMDOffer::FLD_OFFER_STATUS] = SMDOffer::STATUS_DISPATCHED;
            $offer = $this->_instance->saveDocument_Offer($offer);
            Tinebase_Record_Expander_DataRequest::clearCache();
            $order = $this->_instance->createFollowupDocument((new Sales_Model_Document_Transition([
                Sales_Model_Document_Transition::FLD_SOURCE_DOCUMENTS => [
                    new Sales_Model_Document_TransitionSource([
                        Sales_Model_Document_TransitionSource::FLD_SOURCE_DOCUMENT_MODEL => SMDOffer::class,
                        Sales_Model_Document_TransitionSource::FLD_SOURCE_DOCUMENT => $offer,
                    ]),
                ],
                Sales_Model_Document_Transition::FLD_TARGET_DOCUMENT_TYPE => SMDOrder::class,
            ]))->toArray());
            $orderPositions = array_column($order[SMDOrder::FLD_POSITIONS], null, 'title');
            $this->assertCount(2, $orderPositions);
            $this->assertFalse((bool)$orderPositions['pos inactive'][Sales_Model_DocumentPosition_Order::FLD_ACTIVE]);
            $this->assertEquals(10, $order[SMDOrder::FLD_NET_SUM]);

            // without the feature (no ui to change it) the position stays inactive: the recalculated document
            // stays the same
            $this->_setFeatureForTest($config, Sales_Config::FEATURE_DOCUMENT_POSITION_ACTIVE, false);
            $order = $this->_instance->saveDocument_Order($order);
            $orderPositions = array_column($order[SMDOrder::FLD_POSITIONS], null, 'title');
            $this->assertFalse((bool)$orderPositions['pos inactive'][Sales_Model_DocumentPosition_Order::FLD_ACTIVE]);
            $this->assertEquals(10, $order[SMDOrder::FLD_NET_SUM]);
            $this->assertEquals(11.9, $order[SMDOrder::FLD_GROSS_SUM]);
        } finally {
            $this->_setFeatureForTest($config, Sales_Config::FEATURE_DOCUMENT_POSITION_ACTIVE, false);
        }
    }

    /**
     * a search finds an invoice whose debitor is gone when it converts the invoice to JSON: another request deleted the
     * invoice meanwhile (the search read the invoice before that delete was committed). The search doesn't fail, the
     * invoice gets no grants
     */
    public function testSearchInvoiceWhoseDebitorIsGone(): void
    {
        $invoice = $this->_createInvoice();
        $invoices = Sales_Controller_Document_Invoice::getInstance()->search(
            Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_Document_Invoice::class, [
                ['field' => 'id', 'operator' => 'equals', 'value' => $invoice->getId()],
            ])
        );
        $this->assertCount(1, $invoices);
        Sales_Controller_Document_Debitor::getInstance()->getBackend()->delete(
            $invoice->getIdFromProperty(Sales_Model_Document_Invoice::FLD_DEBITOR_ID)
        );
        Tinebase_Record_Expander_DataRequest::clearCache();

        $result = Tinebase_Convert_Factory::factory($invoices->getFirstRecord())->fromTine20RecordSet($invoices);
        $this->assertCount(1, $result);
        $this->assertEmpty($result[0][Sales_Model_Document_Invoice::FLD_DEBITOR_ID]);
        $this->assertEmpty($result[0][Tinebase_ModelConfiguration::FLD_ACCOUNT_GRANTS] ?? null);
    }
}
