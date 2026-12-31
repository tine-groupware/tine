<?php declare(strict_types=1);
/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Sales
 * @license     http://www.gnu.org/licenses/agpl.html
 * @copyright   Copyright (c) 2021-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

/**
 * Test class for Sales_Export_Document
 */
class Sales_Document_ExportTest extends Sales_Document_Abstract
{
    protected function createExportData()
    {
        $boilerplate1 = ($boilers = Sales_Controller_Boilerplate::getInstance()->getApplicableBoilerplates(Sales_Model_Document_Offer::class, language: 'de'))->find(Sales_Model_Boilerplate::FLD_NAME, 'Pretext');
        $boilerplate2 = $boilers->find(Sales_Model_Boilerplate::FLD_NAME, 'Posttext');

        $customer = $this->_createCustomer();
        $customer->postal->{Sales_Model_Address::FLD_POSTALCODE} = '99999';
        Sales_Controller_Customer::getInstance()->update($customer);

        $customerData = $customer->toArray();
        $document = new Sales_Model_Document_Offer([
            Sales_Model_Document_Offer::FLD_DOCUMENT_LANGUAGE => 'de',
            Sales_Model_Document_Offer::FLD_CUSTOMER_ID => $customerData,
            Sales_Model_Document_Offer::FLD_RECIPIENT_ID => $customerData['postal'],
            Sales_Model_Document_Offer::FLD_BOILERPLATES => [
                $boilerplate1->toArray(),
                $boilerplate2->toArray(),
            ],
            Sales_Model_Document_Offer::FLD_OFFER_STATUS => Sales_Model_Document_Offer::STATUS_DRAFT,
            Sales_Model_Document_Offer::FLD_INVOICE_DISCOUNT_SUM => 1,
            Sales_Model_Document_Offer::FLD_INVOICE_DISCOUNT_TYPE => Sales_Config::INVOICE_DISCOUNT_SUM,
            Sales_Model_Document_Offer::FLD_POSITIONS => [
                [
                    Sales_Model_DocumentPosition_Offer::FLD_TITLE => 'title',
                    Sales_Model_DocumentPosition_Offer::FLD_DESCRIPTION => 'desc',
                    Sales_Model_DocumentPosition_Offer::FLD_SORTING => 1,
                ], [
                    Sales_Model_DocumentPosition_Offer::FLD_TITLE => 'title 1',
                    Sales_Model_DocumentPosition_Offer::FLD_DESCRIPTION => 'desc 1',
                    Sales_Model_DocumentPosition_Offer::FLD_SORTING => 2,
                    Sales_Model_DocumentPosition_Offer::FLD_POSITION_DISCOUNT_TYPE => Sales_Config::INVOICE_DISCOUNT_SUM,
                    Sales_Model_DocumentPosition_Offer::FLD_POSITION_DISCOUNT_SUM => 1,
                ]
            ],
            Sales_Model_Document_Abstract::FLD_SALES_TAX_BY_RATE => [
                [ 'tax_rate' => 7, 'tax_sum' => 9.88 ], [ 'tax_rate' => 19, 'tax_sum' => 7.6788 ],
            ],
        ]);
        return (new Sales_Frontend_Json())->saveDocument_Offer($document->toArray(true));
    }

    public function testExportSimpleDocumentDocxOverwrite()
    {
        $document = $this->createExportData();
        $document[Sales_Model_Document_Offer::FLD_OFFER_STATUS] = Sales_Model_Document_Offer::STATUS_DISPATCHED;
        (new Sales_Frontend_Json())->saveDocument_Offer($document);

        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_Document_Offer::class, [
            ['field' => 'id', 'operator' => 'equals', 'value' => $document['id']]
        ]);
        $doc = new Sales_Export_Document($filter, null, ['definitionId' => Tinebase_ImportExportDefinition::getInstance()->getByName('document_offer_docx')->getId()]);
        $pathProp = new ReflectionProperty($doc, '_templateFileName');
        $pathProp->setValue($doc, __DIR__ . '/files/overwrite/test.docx');
        $tempfile = tempnam(Tinebase_Core::getTempDir(), __METHOD__ . '_') . '.docx';

        try {
            $doc->generate();
            $doc->save($tempfile);
            $data = file_get_contents('zip://' . $tempfile . '#word/document.xml');
            static::assertStringContainsString('root/Standard/de/test.docx', $data);

            rename(__DIR__ . '/files/overwrite/CATEGORY-Standard--LANG-de--test.docx', __DIR__ . '/files/overwrite/CATEGORY-Standard--LANG-de--test.docx1');
            $pathProp->setValue($doc, __DIR__ . '/files/overwrite/test.docx');
            $doc->generate();
            $doc->save($tempfile);
            $data = file_get_contents('zip://' . $tempfile . '#word/document.xml');
            static::assertStringContainsString('root/Standard/test.docx', $data);

            rename(__DIR__ . '/files/overwrite/CATEGORY-Standard--test.docx', __DIR__ . '/files/overwrite/CATEGORY-Standard--test.docx1');
            $pathProp->setValue($doc, __DIR__ . '/files/overwrite/test.docx');
            $doc->generate();
            $doc->save($tempfile);
            $data = file_get_contents('zip://' . $tempfile . '#word/document.xml');
            static::assertStringContainsString('root/test.docx', $data);

        } finally {
            @unlink($tempfile);
            @rename(__DIR__ . '/files/overwrite/CATEGORY-Standard--LANG-de--test.docx1', __DIR__ . '/files/overwrite/CATEGORY-Standard--LANG-de--test.docx');
            @rename(__DIR__ . '/files/overwrite/CATEGORY-Standard--test.docx1', __DIR__ . '/files/overwrite/CATEGORY-Standard--test.docx');
        }
    }

    public function testExportSimpleDocumentDocx()
    {
        $document = $this->createExportData();

        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_Document_Offer::class, [
            ['field' => 'id', 'operator' => 'equals', 'value' => $document['id']]
        ]);
        $doc = new Sales_Export_Document($filter, null, ['definitionId' => Tinebase_ImportExportDefinition::getInstance()->getByName('document_offer_docx')->getId()]);
        $doc->generate();

        $tempfile = tempnam(Tinebase_Core::getTempDir(), __METHOD__ . '_') . '.docx';
        $doc->save($tempfile);

        $this->assertGreaterThan(0, filesize($tempfile));
        unlink($tempfile);
    }

    /**
     * the record row of a template marked as header row ("repeat as header row", e.g. set together with the header
     * row by mistake) must not make all records header rows: OnlyOffice keeps header rows together, the table of the
     * positions started on a new page instead of breaking across pages
     */
    public function testExportRecordRowIsNoTableHeader()
    {
        $document = $this->createExportData();

        $templateDir = Tinebase_TempFile::getTempPath() . '_template';
        mkdir($templateDir);
        $template = $templateDir . '/sales_document_offer.docx';
        copy(dirname(__DIR__, 4) . '/tine20/Sales/Export/templates/sales_document_offer.docx', $template);
        $zip = new ZipArchive();
        $zip->open($template);
        $xml = $zip->getFromName('word/document.xml');
        // the row after the header row of the positions is the record row
        $headerPos = strpos($xml, '<w:tblHeader/>');
        $this->assertNotFalse($headerPos, 'template has no header row');
        $this->assertSame(1, preg_match('/<w:tr[ >][^>]*>/', $xml, $m, PREG_OFFSET_CAPTURE, $headerPos));
        $rowStart = $m[0][1] + strlen($m[0][0]);
        $xml = str_starts_with(substr($xml, $rowStart), '<w:trPr>')
            ? substr_replace($xml, '<w:trPr><w:tblHeader/>', $rowStart, strlen('<w:trPr>'))
            : substr_replace($xml, '<w:trPr><w:tblHeader/></w:trPr>', $rowStart, 0);
        $zip->addFromString('word/document.xml', $xml);
        $zip->close();

        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_Document_Offer::class, [
            ['field' => 'id', 'operator' => 'equals', 'value' => $document['id']]
        ]);
        $definition = Tinebase_ImportExportDefinition::getInstance()->getByName('document_offer_docx');
        $doc = new Sales_Export_Document($filter, null, ['definitionId' => $definition->getId()]);
        (new ReflectionProperty($doc, '_templateFileName'))->setValue($doc, $template);
        $tempfile = tempnam(Tinebase_Core::getTempDir(), __METHOD__ . '_') . '.docx';

        try {
            $doc->generate();
            $doc->save($tempfile);
            $data = file_get_contents('zip://' . $tempfile . '#word/document.xml');
            static::assertStringContainsString('desc 1', $data);
            // the header row only, not the two positions
            static::assertSame(1, substr_count($data, '<w:tblHeader'));
        } finally {
            @unlink($tempfile);
            @unlink($template);
            @rmdir($templateDir);
        }
    }

    /**
     * product positions print a price of 0 (free product, quantity 0), positions without a price (null) print nothing.
     * Text / heading / page break positions have no quantity and prices at all, '' (api clients) is no number (null).
     */
    public function testExportZeroPrices(): void
    {
        $customerData = $this->_createCustomer()->toArray();
        $position = fn(string $title, int $sorting, array $data = []) => array_merge([
            Sales_Model_DocumentPosition_Offer::FLD_TITLE => $title,
            Sales_Model_DocumentPosition_Offer::FLD_SORTING => $sorting,
            Sales_Model_DocumentPosition_Offer::FLD_TYPE => Sales_Model_DocumentPosition_Offer::POS_TYPE_PRODUCT,
            Sales_Model_DocumentPosition_Offer::FLD_QUANTITY => 1,
            Sales_Model_DocumentPosition_Offer::FLD_UNIT_PRICE_TYPE => Sales_Config::PRICE_TYPE_NET,
            Sales_Model_DocumentPosition_Offer::FLD_SALES_TAX_RATE => 19,
        ], $data);
        $document = (new Sales_Frontend_Json())->saveDocument_Offer([
            Sales_Model_Document_Offer::FLD_DOCUMENT_LANGUAGE => 'de',
            Sales_Model_Document_Offer::FLD_CUSTOMER_ID => $customerData,
            Sales_Model_Document_Offer::FLD_RECIPIENT_ID => $customerData['postal'],
            Sales_Model_Document_Offer::FLD_OFFER_STATUS => Sales_Model_Document_Offer::STATUS_DRAFT,
            Sales_Model_Document_Offer::FLD_POSITIONS => [
                $position('pos free', 1, [Sales_Model_DocumentPosition_Offer::FLD_UNIT_PRICE => 0]),
                $position('pos quantity zero', 2, [
                    Sales_Model_DocumentPosition_Offer::FLD_QUANTITY => 0,
                    Sales_Model_DocumentPosition_Offer::FLD_UNIT_PRICE => 10,
                ]),
                // no unit price: no discount, tax, totals either
                $position('pos no price', 3, [
                    Sales_Model_DocumentPosition_Offer::FLD_UNIT_PRICE => '',
                    Sales_Model_DocumentPosition_Offer::FLD_POSITION_DISCOUNT_TYPE =>
                        Sales_Config::INVOICE_DISCOUNT_SUM,
                    Sales_Model_DocumentPosition_Offer::FLD_POSITION_DISCOUNT_SUM => 1,
                    Sales_Model_DocumentPosition_Offer::FLD_GROSS_PRICE => 5,
                ]),
                $position('pos text', 4, [
                    Sales_Model_DocumentPosition_Offer::FLD_TYPE => Sales_Model_DocumentPosition_Offer::POS_TYPE_TEXT,
                    Sales_Model_DocumentPosition_Offer::FLD_QUANTITY => 2,
                    Sales_Model_DocumentPosition_Offer::FLD_UNIT_PRICE => 5,
                    Sales_Model_DocumentPosition_Offer::FLD_GROSS_PRICE => 11.9,
                ]),
                $position('pos end', 5, [Sales_Model_DocumentPosition_Offer::FLD_UNIT_PRICE => 10]),
            ],
        ]);

        $positions = array_column($document[Sales_Model_Document_Offer::FLD_POSITIONS], null, 'title');
        $this->assertEquals(0, $positions['pos free'][Sales_Model_DocumentPosition_Offer::FLD_UNIT_PRICE]);
        $this->assertNotNull($positions['pos free'][Sales_Model_DocumentPosition_Offer::FLD_GROSS_PRICE]);
        $noPriceFields = [
            Sales_Model_DocumentPosition_Offer::FLD_UNIT_PRICE,
            Sales_Model_DocumentPosition_Offer::FLD_POSITION_PRICE,
            Sales_Model_DocumentPosition_Offer::FLD_POSITION_DISCOUNT_SUM,
            Sales_Model_DocumentPosition_Offer::FLD_NET_PRICE,
            Sales_Model_DocumentPosition_Offer::FLD_SALES_TAX_RATE,
            Sales_Model_DocumentPosition_Offer::FLD_SALES_TAX,
            Sales_Model_DocumentPosition_Offer::FLD_GROSS_PRICE,
        ];
        foreach ($noPriceFields as $field) {
            $this->assertNull($positions['pos no price'][$field], 'position without price: ' . $field);
        }
        $clearedFields = [
            Sales_Model_DocumentPosition_Offer::FLD_QUANTITY,
            Sales_Model_DocumentPosition_Offer::FLD_UNIT_PRICE,
            Sales_Model_DocumentPosition_Offer::FLD_GROSS_PRICE,
            Sales_Model_DocumentPosition_Offer::FLD_SALES_TAX_RATE,
        ];
        foreach ($clearedFields as $field) {
            $this->assertNull($positions['pos text'][$field], 'text position: ' . $field);
        }

        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_Document_Offer::class, [
            ['field' => 'id', 'operator' => 'equals', 'value' => $document['id']]
        ]);
        $definition = Tinebase_ImportExportDefinition::getInstance()->getByName('document_offer_docx');
        $doc = new Sales_Export_Document($filter, null, ['definitionId' => $definition->getId()]);
        // the shipped template (the installed copy in the file system is updated by setup --update)
        (new ReflectionProperty($doc, '_templateFileName'))->setValue(
            $doc,
            dirname(__DIR__, 4) . '/tine20/Sales/Export/templates/sales_document_offer.docx'
        );
        $tempfile = tempnam(Tinebase_Core::getTempDir(), __METHOD__ . '_') . '.docx';
        try {
            $doc->generate();
            $doc->save($tempfile);
            $text = strip_tags(file_get_contents('zip://' . $tempfile . '#word/document.xml'));
        } finally {
            @unlink($tempfile);
        }

        // the text of each position up to the next one: unit price and gross price (each with currency) or nothing
        $titles = ['pos free', 'pos quantity zero', 'pos no price', 'pos text', 'pos end'];
        $prices = ['pos free' => 2, 'pos quantity zero' => 2, 'pos no price' => 0, 'pos text' => 0];
        foreach ($prices as $title => $count) {
            $start = strpos($text, $title);
            $end = strpos($text, $titles[array_search($title, $titles) + 1]);
            $this->assertNotFalse($start, $title);
            $positionText = substr($text, $start, $end - $start);
            $this->assertSame($count, substr_count($positionText, '€'), $title . ': ' . $positionText);
        }
        $this->assertStringContainsString('0,00', substr($text, strpos($text, 'pos free')));
    }

    /**
     * the position descriptions and the boilerplates are markdown: formatted, a blank line starts a new paragraph
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('headerReferencesProvider')]
    public function testExportMarkdown(string $model, string $definitionName, string $template): void
    {
        $customerData = $this->_createCustomer()->toArray();
        $save = 'saveDocument_' . str_replace('Sales_Model_Document_', '', $model);
        $boilerplate = fn(string $name, string $text) => [
            Sales_Model_Boilerplate::FLD_NAME => $name,
            Sales_Model_Boilerplate::FLD_BOILERPLATE => $text,
            Sales_Model_Boilerplate::FLD_MODEL => $model,
            Sales_Model_Boilerplate::FLD_LANGUAGE => 'de',
        ];
        $document = (new Sales_Frontend_Json())->$save([
            Sales_Model_Document_Abstract::FLD_DOCUMENT_LANGUAGE => 'de',
            Sales_Model_Document_Abstract::FLD_CUSTOMER_ID => $customerData,
            Sales_Model_Document_Abstract::FLD_RECIPIENT_ID => $customerData['postal'],
            Sales_Model_Document_Abstract::FLD_BOILERPLATES => [
                $boilerplate('Pretext', "Dear **pre** customer,\n\npre paragraph"),
                $boilerplate('Posttext', '*post* regards'),
            ],
            Sales_Model_Document_Abstract::FLD_POSITIONS => [[
                Sales_Model_DocumentPosition_Abstract::FLD_TITLE => 'md title',
                Sales_Model_DocumentPosition_Abstract::FLD_DESCRIPTION =>
                    "**desc bold** text\n- item a\n- item b\n\ndesc paragraph",
                Sales_Model_DocumentPosition_Abstract::FLD_SORTING => 1,
                Sales_Model_DocumentPosition_Abstract::FLD_TYPE => Sales_Model_DocumentPosition_Abstract::POS_TYPE_TEXT,
            ]],
        ]);
        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel($model, [
            ['field' => 'id', 'operator' => 'equals', 'value' => $document['id']]
        ]);
        $definition = Tinebase_ImportExportDefinition::getInstance()->getByName($definitionName);
        $doc = new Sales_Export_Document($filter, null, ['definitionId' => $definition->getId()]);
        // the shipped template (the installed copy in the file system is updated by setup --update)
        (new ReflectionProperty($doc, '_templateFileName'))->setValue(
            $doc,
            dirname(__DIR__, 4) . '/tine20/Sales/Export/templates/' . $template
        );
        $tempfile = tempnam(Tinebase_Core::getTempDir(), __METHOD__ . '_') . '.docx';
        try {
            $doc->generate();
            $doc->save($tempfile);
            $xml = file_get_contents('zip://' . $tempfile . '#word/document.xml');
        } finally {
            @unlink($tempfile);
        }

        $this->assertDoesNotMatchRegularExpression('/[\x{E8EF}-\x{E8FF}]/u', $xml, 'markers left');
        $dom = new DOMDocument();
        $this->assertTrue($dom->loadXML($xml), 'document.xml is no valid xml');
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $text = $dom->documentElement->textContent;
        foreach (['**', '*post*', '- item'] as $markdown) {
            $this->assertStringNotContainsString($markdown, $text);
        }

        // formatted runs
        $run = fn(string $text, string $property) => $xpath->query(
            '//w:r[w:t = "' . $text . '"][w:rPr/w:' . $property . ']'
        )->length;
        $this->assertSame(1, $run('pre', 'b'), 'pretext');
        $this->assertSame(1, $run('desc bold', 'b'), 'description');
        $this->assertSame(1, $run('post', 'i'), 'posttext');
        $this->assertStringContainsString(Tinebase_Export_Richtext_DocxMarkdown::BULLET . 'item a', $text);

        // the blank lines: own paragraphs, the one before with 4pt spacing after (the templates have none)
        $paragraph = fn(string $text) => $xpath->query('//w:p[contains(., "' . $text . '")]')->item(0);
        foreach ([['Dear', 'pre paragraph'], ['item b', 'desc paragraph']] as [$first, $second]) {
            $this->assertNotNull($paragraph($first), $first);
            $this->assertNotNull($paragraph($second), $second);
            $this->assertNotSame($paragraph($first), $paragraph($second), $first);
            $this->assertSame('80', $xpath->evaluate('string(w:pPr/w:spacing/@w:after)', $paragraph($first)), $first);
        }

        // the list items: own paragraphs with a hanging indent, no spacing to the text before (no blank line)
        $indent = Tinebase_Export_Richtext_DocxMarkdown::LIST_INDENT;
        foreach (['item a', 'item b'] as $item) {
            $this->assertNotSame($paragraph('desc bold'), $paragraph($item), $item);
            $this->assertSame(
                $indent . '/' . $indent,
                $xpath->evaluate('string(w:pPr/w:ind/@w:left)', $paragraph($item)) . '/'
                    . $xpath->evaluate('string(w:pPr/w:ind/@w:hanging)', $paragraph($item)),
                $item
            );
        }
        $this->assertSame('0', $xpath->evaluate('string(w:pPr/w:spacing/@w:after)', $paragraph('desc bold')));
    }

    public static function headerReferencesProvider(): array
    {
        return [
            'offer' => [Sales_Model_Document_Offer::class, 'document_offer_docx', 'sales_document_offer.docx'],
            'delivery' => [
                Sales_Model_Document_Delivery::class,
                'document_delivery_pdf',
                'sales_document_delivery.docx',
            ],
        ];
    }

    /**
     * the references are rows in the header above the document number, each one only if it has a value: without
     * values there are no empty rows. The address is one cell, rows on the right don't move it.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('headerReferencesProvider')]
    public function testExportHeaderReferences(string $model, string $definitionName, string $template): void
    {
        $references = [
            Sales_Model_Document_Abstract::FLD_PURCHASE_ORDER_REFERENCE => ['Bestellnummer:', 'PO-4711'],
            Sales_Model_Document_Abstract::FLD_BUYER_REFERENCE =>
                // the export has its own short label, the field is "Kundenreferenz / Leitweg-ID"
                ['Kundenreferenz:', '04011000-1234512345-06'],
            Sales_Model_Document_Abstract::FLD_PROJECT_REFERENCE => ['Projektkennung:', 'PRJ-0815'],
            Sales_Model_Document_Abstract::FLD_CONTRACT_NUMBER => ['Vertragsnummer:', 'V-2026-1'],
        ];
        // the debitor of the test customer has a buyer reference, the documents would take it over
        $customer = $this->_createCustomer();
        $debitor = $customer->{Sales_Model_Customer::FLD_DEBITORS}->getFirstRecord();
        $debitor->{Sales_Model_Debitor::FLD_BUYER_REFERENCE} = null;
        $customerData = Sales_Controller_Customer::getInstance()->update($customer)->toArray();
        $save = 'saveDocument_' . str_replace('Sales_Model_Document_', '', $model);
        $export = function (array $data) use ($model, $definitionName, $template, $customerData, $save): string {
            $document = (new Sales_Frontend_Json())->$save(array_merge([
                Sales_Model_Document_Abstract::FLD_DOCUMENT_LANGUAGE => 'de',
                Sales_Model_Document_Abstract::FLD_CUSTOMER_ID => $customerData,
                Sales_Model_Document_Abstract::FLD_RECIPIENT_ID => $customerData['postal'],
            ], $data));
            $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel($model, [
                ['field' => 'id', 'operator' => 'equals', 'value' => $document['id']]
            ]);
            $definition = Tinebase_ImportExportDefinition::getInstance()->getByName($definitionName);
            $doc = new Sales_Export_Document($filter, null, ['definitionId' => $definition->getId()]);
            // the shipped template (the installed copy in the file system is updated by setup --update)
            (new ReflectionProperty($doc, '_templateFileName'))->setValue(
                $doc,
                dirname(__DIR__, 4) . '/tine20/Sales/Export/templates/' . $template
            );
            $tempfile = tempnam(Tinebase_Core::getTempDir(), __METHOD__ . '_') . '.docx';
            try {
                $doc->generate();
                $doc->save($tempfile);
                $xml = file_get_contents('zip://' . $tempfile . '#word/document.xml');
            } finally {
                @unlink($tempfile);
            }
            // the header: the first table, with the nested table of the references
            $start = strpos($xml, '<w:tbl>');
            $depth = 0;
            $pos = $start;
            while (preg_match('#<w:tbl>|</w:tbl>#', $xml, $m, PREG_OFFSET_CAPTURE, $pos)) {
                $depth += $m[0][0] === '<w:tbl>' ? 1 : -1;
                $pos = $m[0][1] + strlen($m[0][0]);
                if ($depth === 0) {
                    break;
                }
            }
            return substr($xml, $start, $pos - $start);
        };

        $withAll = $export(array_map(fn($ref) => $ref[1], $references));
        $withNone = $export([]);
        $withProject = $export([Sales_Model_Document_Abstract::FLD_PROJECT_REFERENCE => 'PRJ-0815']);

        $text = strip_tags($withAll);
        $numberPos = strpos($text, 'Nummer:');
        $this->assertNotFalse($numberPos, $text);
        $lastPos = 0;
        foreach ($references as $field => [$label, $value]) {
            $pos = strpos($text, $label . $value);
            $this->assertNotFalse($pos, $field . ' missing: ' . $text);
            $this->assertGreaterThan($lastPos, $pos, $field . ' order: ' . $text);
            $this->assertLessThan($numberPos, $pos, $field . ' not above the document number: ' . $text);
            $lastPos = $pos;
        }

        $rows = fn(string $table) => preg_match_all('/<w:tr[ >]/', $table);
        $text = strip_tags($withNone);
        foreach ($references as $field => [$label]) {
            $this->assertStringNotContainsString($label, $text, $field);
        }
        $this->assertSame($rows($withAll) - 4, $rows($withNone), 'one row per reference, none without values');

        $text = strip_tags($withProject);
        $this->assertStringContainsString('Projektkennung:PRJ-0815', $text);
        $this->assertStringNotContainsString('Bestellnummer:', $text);
        $this->assertSame($rows($withNone) + 1, $rows($withProject));

        // the references are a nested table next to the address: as wide as their content, at most the right column
        $this->assertSame(2, substr_count($withAll, '<w:tbl>'), $withAll);
        $this->assertStringContainsString('<w:tblW w:w="5000" w:type="pct"/>', $withAll);
    }

    public function testExportSimpleDocumentPdf()
    {
        $this->markTestSkipped('needs OOI, also, it doesnt clean up, as it needs to commit for OOI to work...');
        $this->_testNeedsTransaction();

        $document = $this->createExportData();

        $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_Document_Offer::class, [
            ['field' => 'id', 'operator' => 'equals', 'value' => $document['id']]
        ]);
        $doc = new Sales_Export_Document($filter, null, ['definitionId' => Tinebase_ImportExportDefinition::getInstance()->getByName('document_offer_pdf')->getId()]);
        $doc->generate();

        $tempfile = tempnam(Tinebase_Core::getTempDir(), __METHOD__ . '_') . '.pdf';
        $doc->save($tempfile);

        $this->assertGreaterThan(0, filesize($tempfile));
        unlink($tempfile);
    }

    public function testPurchaseInvoiceXls(): void
    {
        $pi = Sales_Controller_Document_PurchaseInvoice::getInstance()->create(new Sales_Model_Document_PurchaseInvoice([
            Sales_Model_Document_PurchaseInvoice::FLD_DOCUMENT_DATE => Tinebase_DateTime::now(),
            Sales_Model_Document_PurchaseInvoice::FLD_APPROVER => Tinebase_Core::getUser(),
        ]));
        $export = new Sales_Export_DebitorXls(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Sales_Model_Document_PurchaseInvoice::class, [
                ['field' => 'id', 'operator' => 'equals', 'value' => $pi->getId()],
            ]), null,
            [
                'definitionId' => Tinebase_ImportExportDefinition::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(Tinebase_Model_ImportExportDefinition::class, [
                    'model' => Sales_Model_Document_PurchaseInvoice::class,
                    'name' => 'document_purchaseinvoice_xls'
                ]))->getFirstRecord()->getId()
            ]);

        $xls = Tinebase_TempFile::getTempPath();
        $export->generate();
        $export->write($xls);

        $reader = PHPExcel_IOFactory::createReader('Excel2007');
        $doc = $reader->load($xls);
        $arrayData = $doc->getActiveSheet()->rangeToArray('A3:M3');

        $this->assertTrue(in_array(Tinebase_Core::getUser()->getTitle(), $arrayData[0]));
    }

    public function testPurchaseInvoiceOds(): void
    {
        $pi = Sales_Controller_Document_PurchaseInvoice::getInstance()->create(new Sales_Model_Document_PurchaseInvoice([
            Sales_Model_Document_PurchaseInvoice::FLD_DOCUMENT_DATE => Tinebase_DateTime::now(),
            Sales_Model_Document_PurchaseInvoice::FLD_APPROVER => Tinebase_Core::getUser(),
        ]));
        $export = new Sales_Export_Ods_DocumentPurchaseInvoice(Tinebase_Model_Filter_FilterGroup::getFilterForModel(
            Sales_Model_Document_PurchaseInvoice::class, [
            ['field' => 'id', 'operator' => 'equals', 'value' => $pi->getId()],
        ]), null,
            [
                'definitionId' => Tinebase_ImportExportDefinition::getInstance()->search(Tinebase_Model_Filter_FilterGroup::getFilterForModel(Tinebase_Model_ImportExportDefinition::class, [
                    'model' => Sales_Model_Document_PurchaseInvoice::class,
                    'name' => 'document_purchaseinvoice_default_ods'
                ]))->getFirstRecord()->getId()
            ]);

        $export->generate();
        $xmlBody = $export->getDocument()->asXML();
        $dom = new DOMDocument();
        $dom->loadXML($xmlBody);
        $xpath = new DOMXPath($dom);
        $allRows = $xpath->query('//table:table-row');
        $tableData = [];
        foreach ($allRows as $row) {
            $rowData = [];
            $cells = $xpath->query('.//table:table-cell', $row);
            foreach ($cells as $cell) {
                $rowData[] = $cell->textContent;
            }
            $tableData[] = $rowData;
        }
        $this->assertEquals(3, $allRows->length, '1 purchase invoice should be exported');
        $this->assertContains(Tinebase_Core::getUser()->getTitle(), $tableData[2]);
    }

    /**
     * feature documentPositionActive: an inactive position is not exported (and not in the sums)
     */
    public function testExportInactivePosition(): void
    {
        $config = Sales_Config::getInstance();
        $this->_setFeatureForTest($config, Sales_Config::FEATURE_DOCUMENT_POSITION_ACTIVE);
        try {
            $customerData = $this->_createCustomer()->toArray();
            $position = fn(string $title, float $price, int $sorting, bool $active) => [
                Sales_Model_DocumentPosition_Offer::FLD_TITLE => $title,
                Sales_Model_DocumentPosition_Offer::FLD_SORTING => $sorting,
                Sales_Model_DocumentPosition_Offer::FLD_TYPE => Sales_Model_DocumentPosition_Offer::POS_TYPE_PRODUCT,
                Sales_Model_DocumentPosition_Offer::FLD_QUANTITY => 1,
                Sales_Model_DocumentPosition_Offer::FLD_UNIT_PRICE => $price,
                Sales_Model_DocumentPosition_Offer::FLD_UNIT_PRICE_TYPE => Sales_Config::PRICE_TYPE_NET,
                Sales_Model_DocumentPosition_Offer::FLD_SALES_TAX_RATE => 19,
                Sales_Model_DocumentPosition_Offer::FLD_ACTIVE => $active,
            ];
            $document = (new Sales_Frontend_Json())->saveDocument_Offer([
                Sales_Model_Document_Offer::FLD_DOCUMENT_LANGUAGE => 'de',
                Sales_Model_Document_Offer::FLD_CUSTOMER_ID => $customerData,
                Sales_Model_Document_Offer::FLD_RECIPIENT_ID => $customerData['postal'],
                Sales_Model_Document_Offer::FLD_OFFER_STATUS => Sales_Model_Document_Offer::STATUS_DRAFT,
                Sales_Model_Document_Offer::FLD_POSITIONS => [
                    $position('pos active one', 10, 10000, true),
                    $position('pos inactive two', 20, 20000, false),
                    $position('pos active three', 30, 30000, true),
                ],
            ]);
            $this->assertEquals(40, $document[Sales_Model_Document_Offer::FLD_NET_SUM]);

            $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_Document_Offer::class, [
                ['field' => 'id', 'operator' => 'equals', 'value' => $document['id']]
            ]);
            $definition = Tinebase_ImportExportDefinition::getInstance()->getByName('document_offer_docx');
            $doc = new Sales_Export_Document($filter, null, ['definitionId' => $definition->getId()]);
            // the shipped template (the installed copy in the file system is updated by setup --update)
            (new ReflectionProperty($doc, '_templateFileName'))->setValue(
                $doc,
                dirname(__DIR__, 4) . '/tine20/Sales/Export/templates/sales_document_offer.docx'
            );
            $tempfile = tempnam(Tinebase_Core::getTempDir(), __METHOD__ . '_') . '.docx';
            try {
                $doc->generate();
                $doc->save($tempfile);
                $text = strip_tags(file_get_contents('zip://' . $tempfile . '#word/document.xml'));
            } finally {
                @unlink($tempfile);
            }

            $this->assertStringContainsString('pos active one', $text);
            $this->assertStringContainsString('pos active three', $text);
            $this->assertStringNotContainsString('pos inactive two', $text);
            $this->assertStringContainsString('40,00', $text);
            $this->assertStringNotContainsString('60,00', $text);
        } finally {
            $this->_setFeatureForTest($config, Sales_Config::FEATURE_DOCUMENT_POSITION_ACTIVE, false);
        }
    }

    /**
     * the export prints the note of the VAT procedure of the document (Sales_Model_EDocument_VATProcedure::
     * FLD_DOCUMENT_NOTE) in the language of the document, with the VAT ID of the customer for reverse charge
     */
    public function testExportVatProcedureNote(): void
    {
        $customerData = $this->_createCustomer()->toArray();
        $export = function (string $vatProcedure, string $lang) use ($customerData): string {
            $document = (new Sales_Frontend_Json())->saveDocument_Offer([
                Sales_Model_Document_Offer::FLD_DOCUMENT_LANGUAGE => $lang,
                Sales_Model_Document_Offer::FLD_CUSTOMER_ID => $customerData,
                Sales_Model_Document_Offer::FLD_RECIPIENT_ID => $customerData['postal'],
                Sales_Model_Document_Offer::FLD_OFFER_STATUS => Sales_Model_Document_Offer::STATUS_DRAFT,
                Sales_Model_Document_Offer::FLD_VAT_PROCEDURE => $vatProcedure,
                Sales_Model_Document_Offer::FLD_POSITIONS => [[
                    Sales_Model_DocumentPosition_Offer::FLD_TITLE => 'pos',
                    Sales_Model_DocumentPosition_Offer::FLD_SORTING => 10000,
                    Sales_Model_DocumentPosition_Offer::FLD_TYPE =>
                        Sales_Model_DocumentPosition_Offer::POS_TYPE_PRODUCT,
                    Sales_Model_DocumentPosition_Offer::FLD_QUANTITY => 1,
                    Sales_Model_DocumentPosition_Offer::FLD_UNIT_PRICE => 10,
                    Sales_Model_DocumentPosition_Offer::FLD_UNIT_PRICE_TYPE => Sales_Config::PRICE_TYPE_NET,
                    Sales_Model_DocumentPosition_Offer::FLD_SALES_TAX_RATE =>
                        Sales_Config::VAT_PROCEDURE_STANDARD === $vatProcedure ? 19 : 0,
                ]],
            ]);
            $this->assertSame($vatProcedure, $document[Sales_Model_Document_Offer::FLD_VAT_PROCEDURE]);

            $filter = Tinebase_Model_Filter_FilterGroup::getFilterForModel(Sales_Model_Document_Offer::class, [
                ['field' => 'id', 'operator' => 'equals', 'value' => $document['id']]
            ]);
            $definition = Tinebase_ImportExportDefinition::getInstance()->getByName('document_offer_docx');
            $doc = new Sales_Export_Document($filter, null, ['definitionId' => $definition->getId()]);
            // the shipped template (the installed copy in the file system is updated by setup --update)
            (new ReflectionProperty($doc, '_templateFileName'))->setValue(
                $doc,
                dirname(__DIR__, 4) . '/tine20/Sales/Export/templates/sales_document_offer.docx'
            );
            $tempfile = tempnam(Tinebase_Core::getTempDir(), __METHOD__ . '_') . '.docx';
            try {
                $doc->generate();
                $doc->save($tempfile);
                return html_entity_decode(
                    strip_tags(file_get_contents('zip://' . $tempfile . '#word/document.xml')),
                    ENT_QUOTES | ENT_XML1
                );
            } finally {
                @unlink($tempfile);
            }
        };

        $this->assertStringContainsString(
            'Gemäß § 3a UStG handelt es sich um eine im Inland nicht steuerbare Leistung.',
            $export(Sales_Config::VAT_PROCEDURE_OUTSIDE_TAX_SCOPE, 'de')
        );
        $this->assertStringContainsString(
            'this service is not taxable in Germany.',
            $export(Sales_Config::VAT_PROCEDURE_OUTSIDE_TAX_SCOPE, 'en')
        );
        $this->assertStringContainsString(
            'Steuerfreie Ausfuhrlieferung gemäß § 4 Nr. 1 Buchst. a i. V. m. § 6 UStG.',
            $export(Sales_Config::VAT_PROCEDURE_FREE_EXPORT_ITEM, 'de')
        );
        $this->assertStringContainsString(
            'Umsatzsteuer 0 % gemäß § 12 Abs. 3 UStG (Nullsteuersatz).',
            $export(Sales_Config::VAT_PROCEDURE_ZERO_RATED_GOODS, 'de')
        );

        $text = $export(Sales_Config::VAT_PROCEDURE_REVERSE_CHARGE, 'de');
        $this->assertStringContainsString('Steuerschuldnerschaft des Leistungsempfängers gemäß § 13b UStG.', $text);
        $this->assertStringContainsString('USt-IdNr. des Leistungsempfängers: ' . $customerData['vatid'], $text);

        // the standard procedure has no note
        $this->assertStringNotContainsString('UStG', $export(Sales_Config::VAT_PROCEDURE_STANDARD, 'de'));
    }
}
