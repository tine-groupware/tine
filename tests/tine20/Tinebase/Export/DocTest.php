<?php
/**
 * Tine 2.0 - http://www.tine20.org
 *
 * @package     Tinebase
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2017-2017 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

/**
 * Test class for Tinebase_Export_Doc
 *
 * @package     Tinebase
 */
class Tinebase_Export_DocTest extends TestCase
{
    public function testDocTwigTemplateDS()
    {
        /** @var Addressbook_Export_Doc $export */
        $export = Tinebase_Export::factory(new Addressbook_Model_ContactFilter(),
            [
                'format'             => 'doc',
                'definitionFilename' => dirname(__DIR__, 4) . '/tine20/Addressbook/Export/definitions/adb_doc.xml',
                'template'           => dirname(__DIR__) . '/files/export/addressbook_contact_twigTemplateDS.docx',
                'recordData'         => [
                    'n_given'       => 'testName',
                    'n_family'      => 'moreTest',
                    'bday'          => '2000-01-02'
                ]
            ], Addressbook_Controller_Contact::getInstance());

        $rs1 = new Tinebase_Record_RecordSet(Addressbook_Model_Contact::class, [[
            'n_given'       => 'testName',
            'n_family'      => 'moreTest',
            'bday'          => '2000-01-02'
        ]]);
        $rs2 = new Tinebase_Record_RecordSet(Addressbook_Model_Contact::class, [$rs1->getFirstRecord()]);
        $refProp = new ReflectionProperty(Addressbook_Export_Doc::class, '_records');
        $refProp->setValue($export, ['A' => $rs1, 'B' => $rs2]);

        $export->generate();
        $tmpFile = Tinebase_TempFile::getTempPath();

        try {
            $export->save($tmpFile);

            $data = file_get_contents('zip://' . $tmpFile . '#word/document.xml');
            static::assertStringContainsString('twig template: 1', $data);
            static::assertStringContainsString('twig templateB: 1', $data);
        } finally {
            unlink($tmpFile);
        }
    }

    public function testDocTwigTemplate()
    {
        /** @var Addressbook_Export_Doc $export */
        $export = Tinebase_Export::factory(new Addressbook_Model_ContactFilter(),
            [
                'format'             => 'doc',
                'definitionFilename' => dirname(__DIR__, 4) . '/tine20/Addressbook/Export/definitions/adb_doc.xml',
                'template'           => dirname(__DIR__) . '/files/export/addressbook_contact_twigTemplate.docx',
                'recordData'         => [
                    'n_given'       => 'testName',
                    'n_family'      => 'moreTest',
                    'bday'          => '2000-01-02'
                ]
            ], Addressbook_Controller_Contact::getInstance());

        $export->generate();
        $tmpFile = Tinebase_TempFile::getTempPath();

        try {
            $export->save($tmpFile);

            static::assertStringContainsString('twig template: 1', file_get_contents('zip://' . $tmpFile . '#word/document.xml'));
        } finally {
            unlink($tmpFile);
        }
    }

    public function testDocTwigFunctions()
    {
        /** @var Addressbook_Export_Doc $export */
        $export = Tinebase_Export::factory(new Addressbook_Model_ContactFilter(),
            [
                'format'             => 'doc',
                'definitionFilename' => dirname(__DIR__, 4) . '/tine20/Addressbook/Export/definitions/adb_doc.xml',
                'template'           => dirname(__DIR__) . '/files/export/addressbook_contact_twigFunctions.docx',
                'recordData'         => [
                    'n_given'       => 'testName',
                    'n_family'      => 'moreTest',
                    'bday'          => '2000-01-02'
                ]
            ], Addressbook_Controller_Contact::getInstance());

        $export->generate();
        $tmpFile = Tinebase_TempFile::getTempPath();
        $export->save($tmpFile);

        try {
            $docXml = file_get_contents('zip://' . $tmpFile . '#word/document.xml');
            static::assertStringContainsString('testName', $docXml);
            static::assertStringContainsString('moreTest', $docXml);
            static::assertStringContainsString('Jan 2, 2000', $docXml);
        } finally {
            unlink($tmpFile);
        }
    }

    public function testDoc2TwigMap()
    {
        $export = new Tinebase_Export_Doc2(new Addressbook_Model_ContactFilter(), null, [
            'definitionFilename'=> dirname(__DIR__, 4) . '/tine20/Addressbook/Export/definitions/adb_doc.xml',
            'template'          => dirname(__DIR__) . '/files/export/addressbook_contact_twigMap.docx',
        ]);
        $refProp = new ReflectionProperty(Tinebase_Export_Doc2::class, '_records');
        $refProp->setValue($export, new Tinebase_Record_RecordSet(Addressbook_Model_Contact::class, [
            new Addressbook_Model_Contact([
                'room'              => [['name' => 'test'], ['name' => 'Name']],
                'n_family'          => 'moreTest',
                'bday'              => '2000-01-02'
            ], true)
        ]));
        $export->generate();
        $tmpFile = Tinebase_TempFile::getTempPath();
        try {
            $export->save($tmpFile);
        } finally {
            @unlink($tmpFile);
        }

        $refProp = new ReflectionProperty(Tinebase_Export_Richtext_TemplateProcessor::class, 'tempDocumentMainPart');
        static::assertStringContainsString('test, Name', $refProp->getValue($export->getDocument()));
    }

    public function testDocV2TwigMap()
    {
        $export = new Tinebase_Export_DocV2(new Addressbook_Model_ContactFilter(), null, [
            'definitionFilename'=> dirname(__DIR__, 4) . '/tine20/Addressbook/Export/definitions/adb_doc.xml',
            'template'          => dirname(__DIR__) . '/files/export/addressbook_contact_twigMap.docx',
        ]);
        $refProp = new ReflectionProperty(Tinebase_Export_DocV2::class, '_records');
        $refProp->setValue($export, new Tinebase_Record_RecordSet(Addressbook_Model_Contact::class, [
            new Addressbook_Model_Contact([
                'room'              => [['name' => 'test'], ['name' => 'Name']],
                'n_family'          => 'moreTest',
                'bday'              => '2000-01-02'
            ], true)
        ]));
        $export->generate();
        $tmpFile = Tinebase_TempFile::getTempPath();
        try {
            $export->save($tmpFile);
        } finally {
            @unlink($tmpFile);
        }

        $refProp = new ReflectionProperty(Tinebase_Export_Richtext_TemplateProcessor::class, 'tempDocumentMainPart');
        static::assertStringContainsString('test, Name', $refProp->getValue($export->getDocument()));
    }

    /**
     * @group nogitlabci
     * gitlabci: Failed asserting that 9547 matches expected 9483.
     * the size is not consistent: ci ubuntu 81 = 9547, dev ubuntu 81 = 9499, dev alpine 9499
     * todo: do not use the files size - take a look at testDocTwigFunctions
     */
    public function testDocTwigFunctions2()
    {
        $export = new Tinebase_Export_Doc2(new Addressbook_Model_ContactFilter(), null, [
            'definitionFilename'=> dirname(__DIR__, 4) . '/tine20/Addressbook/Export/definitions/adb_doc.xml',
            'template'          => dirname(__DIR__) . '/files/export/addressbook_contact_twigFunctions2.docx',
            'recordData'        => [
                'n_given'           => 'testName',
                'n_family'          => 'moreTest',
                'bday'              => '2000-01-02'
            ]]);
        $export->generate();
        $tmpFile = Tinebase_TempFile::getTempPath();
        $export->save($tmpFile);

        try {
            static::assertEquals(9483, filesize($tmpFile));
        } finally {
            unlink($tmpFile);
        }
    }

    /**
     * @param array $additionalOptions
     * @param string|null $definitionLocale
     * @return Tinebase_Export_Abstract
     */
    protected function _getExportForLocaleTest(array $additionalOptions = [], ?string $definitionLocale = null)
    {
        $definitionFile = dirname(__DIR__, 4) . '/tine20/Addressbook/Export/definitions/adb_doc.xml';
        $tmpDefinitionFile = null;
        if (null !== $definitionLocale) {
            $tmpDefinitionFile = Tinebase_TempFile::getTempPath() . '.xml';
            file_put_contents($tmpDefinitionFile, str_replace('</config>',
                '<locale>' . $definitionLocale . '</locale></config>', file_get_contents($definitionFile)));
            $definitionFile = $tmpDefinitionFile;
        }

        try {
            return Tinebase_Export::factory(new Addressbook_Model_ContactFilter(), array_merge([
                'format'             => 'doc',
                'definitionFilename' => $definitionFile,
                'template'           => dirname(__DIR__) . '/files/export/addressbook_contact_twigTemplate.docx',
            ], $additionalOptions), Addressbook_Controller_Contact::getInstance());
        } finally {
            if ($tmpDefinitionFile) {
                @unlink($tmpDefinitionFile);
            }
        }
    }

    protected function _getExportLocale(Tinebase_Export_Abstract $export): string
    {
        $refProp = new ReflectionProperty(Tinebase_Export_Abstract::class, '_locale');
        return (string)$refProp->getValue($export);
    }

    public function testLocaleFallbackToCoreLocale()
    {
        $export = $this->_getExportForLocaleTest();
        static::assertSame((string)Tinebase_Core::getLocale(), $this->_getExportLocale($export));
    }

    public function testLocaleFromDefinition()
    {
        $export = $this->_getExportForLocaleTest([], 'fr');
        static::assertSame('fr', $this->_getExportLocale($export));

        $refProp = new ReflectionProperty(Tinebase_Export_Abstract::class, '_translate');
        static::assertSame('fr', (string)$refProp->getValue($export)->getLocale());
    }

    public function testLocaleFromOptionsOverridesDefinition()
    {
        $export = $this->_getExportForLocaleTest(['locale' => 'es'], 'fr');
        static::assertSame('es', $this->_getExportLocale($export));

        $export = $this->_getExportForLocaleTest(['locale' => new Zend_Locale('it')], 'fr');
        static::assertSame('it', $this->_getExportLocale($export));
    }

    public function testInvalidOptionsLocaleFallsBackToDefinition()
    {
        $export = $this->_getExportForLocaleTest(['locale' => 'invalid-locale-xyz'], 'fr');
        static::assertSame('fr', $this->_getExportLocale($export));
    }

    public function testDocConvertToPdf()
    {
        if (Tinebase_Config::getInstance()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_CREATE_PREVIEWS} != true
            || Tinebase_Config::getInstance()->{Tinebase_Config::FILESYSTEM}->{Tinebase_Config::FILESYSTEM_PREVIEW_SERVICE_VERSION}  < 2
        ) {
            $this->markTestSkipped('no docservice configured');
        }

        $export = Tinebase_Export::factory(new Addressbook_Model_ContactFilter(),
            [
                'format'             => 'doc',
                'definitionFilename' => dirname(__DIR__, 4) . '/tine20/Addressbook/Export/definitions/adb_doc.xml',
                'template'           => dirname(__DIR__) . '/files/export/addressbook_contact_twigFunctions.docx',
                'recordData'         => [
                    'n_given'       => 'testName',
                    'n_family'      => 'moreTest',
                    'bday'          => '2000-01-02'
                ]
            ], Addressbook_Controller_Contact::getInstance());

        $export->generate();

        $file = null;
        try {
            $file = $export->convert(Tinebase_Export_Convertible::PDF);
            $this->assertEquals('application/pdf', mime_content_type($file));

        } finally {
            if ($file) {
                unlink($file);
            }
        }
    }

    protected const MARKDOWN_NOTE = "Intro **bold** and *italic*, <u>underlined</u> and ~~struck~~, ***both***\n"
        . "snake_case_name, 2 * 3 * 4, \\*not italic\\* & <b>no html</b>\n"
        . "\n"
        . "- item **one**\n"
        . "- item two\n"
        . "  - sub item\n"
        . "\n"
        . "after the list";

    /**
     * twig function renderMarkdown() in a docx export (Tinebase_Export_Doc, placeholders ${twig:...})
     */
    public function testRenderMarkdownDoc(): void
    {
        $template = $this->_createMarkdownDocxTemplate('${twig:renderMarkdown(record.note)}');
        try {
            $export = Tinebase_Export::factory(new Addressbook_Model_ContactFilter(), [
                'format'             => 'doc',
                'definitionFilename' => dirname(__DIR__, 4) . '/tine20/Addressbook/Export/definitions/adb_doc.xml',
                'template'           => $template,
                'recordData'         => [
                    'n_given'   => 'markdown',
                    'n_family'  => 'test',
                    'note'      => self::MARKDOWN_NOTE,
                ],
            ], Addressbook_Controller_Contact::getInstance());
            $this->assertInstanceOf(Tinebase_Export_Doc::class, $export);

            $this->_assertMarkdownDocx($this->_generateDocumentXml($export));
        } finally {
            unlink($template);
        }
    }

    /**
     * twig function renderMarkdown() in a docx export (Tinebase_Export_DocV2, twig in the document xml)
     */
    public function testRenderMarkdownDocV2(): void
    {
        $template = $this->_createMarkdownDocxTemplate('{{ renderMarkdown(record.note) }}');
        try {
            $export = new Tinebase_Export_DocV2(new Addressbook_Model_ContactFilter(), null, [
                'definitionFilename' => dirname(__DIR__, 4) . '/tine20/Addressbook/Export/definitions/adb_doc.xml',
                'template'           => $template,
            ]);
            $refProp = new ReflectionProperty(Tinebase_Export_DocV2::class, '_records');
            $refProp->setValue($export, new Tinebase_Record_RecordSet(Addressbook_Model_Contact::class, [
                new Addressbook_Model_Contact([
                    'n_given'   => 'markdown',
                    'n_family'  => 'test',
                    'note'      => self::MARKDOWN_NOTE,
                ], true),
            ]));

            $this->_assertMarkdownDocx($this->_generateDocumentXml($export));
        } finally {
            unlink($template);
        }
    }

    /**
     * without a known template context the input is returned unaltered
     */
    public function testRenderMarkdownWithoutTemplateContext(): void
    {
        $twig = new Tinebase_Twig(Tinebase_Core::getLocale(), Tinebase_Translation::getTranslation('Tinebase'), [
            Tinebase_Twig::TWIG_AUTOESCAPE  => false,
            Tinebase_Twig::TWIG_CACHE       => false,
            Tinebase_Twig::TWIG_LOADER      => new Twig\Loader\ArrayLoader([
                'markdown' => '{{ renderMarkdown(text) }}|{{ renderMarkdown(null) is null ? "null" : "not null" }}',
            ]),
        ]);
        $this->assertNull($twig->getTemplateContext());
        $this->assertSame(
            self::MARKDOWN_NOTE . '|null',
            $twig->load('markdown')->render(['text' => self::MARKDOWN_NOTE])
        );
    }

    /**
     * the inline formatting pairs its delimiters like commonmark
     *
     * @dataProvider renderMarkdownInlineProvider
     */
    public function testRenderMarkdownInline(string $markdown, string $expected): void
    {
        $this->assertSame($expected, strtr(Tinebase_Export_Richtext_DocxMarkdown::toMarkedText($markdown), [
            Tinebase_Export_Richtext_DocxMarkdown::BOLD_ON          => '<b>',
            Tinebase_Export_Richtext_DocxMarkdown::BOLD_OFF         => '</b>',
            Tinebase_Export_Richtext_DocxMarkdown::ITALIC_ON        => '<i>',
            Tinebase_Export_Richtext_DocxMarkdown::ITALIC_OFF       => '</i>',
            Tinebase_Export_Richtext_DocxMarkdown::UNDERLINE_ON     => '<u>',
            Tinebase_Export_Richtext_DocxMarkdown::UNDERLINE_OFF    => '</u>',
            Tinebase_Export_Richtext_DocxMarkdown::STRIKE_ON        => '<s>',
            Tinebase_Export_Richtext_DocxMarkdown::STRIKE_OFF       => '</s>',
        ]));
    }

    public static function renderMarkdownInlineProvider(): array
    {
        return [
            'bold italic before punctuation' => ["and ***x***.\nnext *y*", "and <i><b>x</b></i>.\nnext <i>y</i>"],
            'bold italic' => ['a ***b*** c', 'a <i><b>b</b></i> c'],
            'italic in bold' => ['**bold with *italic* inside**, x', '<b>bold with <i>italic</i> inside</b>, x'],
            'bold in italic' => ['*foo**bar**baz*', '<i>foo<b>bar</b>baz</i>'],
            'shared closer' => ['**foo*bar***', '<b>foo<i>bar</i></b>'],
            'bold in underline' => ['<u>**bold underlined**</u>', '<u><b>bold underlined</b></u>'],
            'italic in strike' => ['~~*struck italic*~~.', '<s><i>struck italic</i></s>.'],
            'underscores' => ['__bold__ snake_case_name _italic_', '<b>bold</b> snake_case_name <i>italic</i>'],
            'intraword asterisk' => ['foo*bar*', 'foo<i>bar</i>'],
            'quoted' => ['"**quoted**"', '"<b>quoted</b>"'],
            'line break in bold' => ["**a\nb**", "<b>a\nb</b>"],
            'spaces around' => ['2 * 3 * 4, *a* *', '2 * 3 * 4, <i>a</i> *'],
            'escaped' => ['\\*not italic\\*', '*not italic*'],
            'unclosed' => ['**unclosed and *italic*', '**unclosed and <i>italic</i>'],
            'tilde not 2' => ['~single~ ~~~three~~~', '~single~ ~~~three~~~'],
            'html stays text' => ['<b>no html</b> <U>up</U> <u>open only', '<b>no html</b> <u>up</u> <u>open only'],
        ];
    }

    /**
     * a docx template: a record block with a paragraph "Note: <placeholder> :end" in a run with font size 9
     */
    protected function _createMarkdownDocxTemplate(string $placeholder): string
    {
        $template = Tinebase_TempFile::getTempPath() . '.docx';
        copy(dirname(__DIR__) . '/files/export/addressbook_contact_twigMap.docx', $template);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($template));
        $body = '<w:p><w:r><w:t>${RECORD_BLOCK}</w:t></w:r></w:p>'
            . '<w:p><w:r><w:rPr><w:sz w:val="18"/></w:rPr><w:t xml:space="preserve">Note: ' . $placeholder
            . ' :end</w:t></w:r></w:p>'
            . '<w:p><w:r><w:t>${/RECORD_BLOCK}</w:t></w:r></w:p>';
        $xml = preg_replace_callback(
            '/(<w:body>).*?(<w:sectPr)/s',
            fn($m) => $m[1] . $body . $m[2],
            $zip->getFromName('word/document.xml')
        );
        $zip->addFromString('word/document.xml', $xml);
        $zip->close();
        return $template;
    }

    protected function _generateDocumentXml(Tinebase_Export_Doc $export): string
    {
        $export->generate();
        $tmpFile = Tinebase_TempFile::getTempPath();
        try {
            $export->save($tmpFile);
            return file_get_contents('zip://' . $tmpFile . '#word/document.xml');
        } finally {
            unlink($tmpFile);
        }
    }

    protected function _assertMarkdownDocx(string $docXml): void
    {
        $this->assertDoesNotMatchRegularExpression('/[\x{E8F0}-\x{E8F8}]/u', $docXml, 'markers left');

        $dom = new DOMDocument();
        $this->assertTrue($dom->loadXML($docXml), 'document.xml is no valid xml');
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        $paragraphs = $xpath->query('//w:p[contains(., "Note:")]');
        $this->assertSame(1, $paragraphs->length, $docXml);
        $paragraph = $paragraphs->item(0);
        $runTexts = fn(string $condition) => array_map(
            fn(DOMNode $run) => $run->textContent,
            iterator_to_array($xpath->query('w:r[' . $condition . ']', $paragraph))
        );

        // the formatting
        $this->assertSame(['bold', 'one'], $runTexts('w:rPr/w:b and not(w:rPr/w:i)'));
        $this->assertSame(['italic'], $runTexts('w:rPr/w:i and not(w:rPr/w:b)'));
        $this->assertSame(['both'], $runTexts('w:rPr/w:b and w:rPr/w:i'));
        $this->assertSame(['underlined'], $runTexts('w:rPr/w:u[@w:val="single"]'));
        $this->assertSame(['struck'], $runTexts('w:rPr/w:strike'));

        // all runs keep the run properties of the template (font size), in schema order
        $this->assertSame(0, $xpath->query('w:r[not(w:rPr/w:sz[@w:val="18"])]', $paragraph)->length);
        $boldRun = $xpath->query('w:r[w:rPr/w:b and not(w:rPr/w:i)]', $paragraph)->item(0);
        $this->assertSame(['w:b', 'w:sz'], array_map(
            fn(DOMNode $n) => $n->nodeName,
            iterator_to_array($xpath->query('w:rPr/*', $boldRun))
        ));

        // text around the placeholder, everything else stays text
        $text = $paragraph->textContent;
        $this->assertStringStartsWith('Note: Intro bold and italic, underlined and struck, both', $text);
        $this->assertStringContainsString('snake_case_name, 2 * 3 * 4, *not italic* & <b>no html</b>', $text);
        $this->assertStringEndsWith('after the list :end', $text);
        foreach (['**', '~~', '<u>', '\\'] as $markdown) {
            $this->assertStringNotContainsString($markdown, $text);
        }

        // bullet list: bullet + tab per item, one more tab for the sub item; line breaks: 1 in the first paragraph,
        // 2 for the blank line before and after the list, 1 between the items
        $this->assertSame(3, substr_count($text, Tinebase_Export_Richtext_DocxMarkdown::BULLET));
        $this->assertStringContainsString(Tinebase_Export_Richtext_DocxMarkdown::BULLET . 'item one', $text);
        $this->assertSame(4, $xpath->query('w:r/w:tab', $paragraph)->length);
        $this->assertSame(7, $xpath->query('w:r/w:br', $paragraph)->length);
    }
}
