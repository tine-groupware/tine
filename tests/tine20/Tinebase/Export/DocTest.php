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
     * gitlabci: Failed asserting that 9547 matches expected 9483.
     * the size is not consistent: ci ubuntu 81 = 9547, dev ubuntu 81 = 9499, dev alpine 9499
     * todo: do not use the files size - take a look at testDocTwigFunctions
     */
    #[\PHPUnit\Framework\Attributes\Group('nogitlabci')]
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
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('renderMarkdownInlineProvider')]
    public function testRenderMarkdownInline(string $markdown, string $expected): void
    {
        $this->assertSame($expected, $this->_readableMarkers(
            Tinebase_Export_Richtext_DocxMarkdown::toMarkedText($markdown)
        ));
    }

    /**
     * the markers as tags, the tab marker as \t
     */
    protected function _readableMarkers(string $markedText): string
    {
        return strtr($markedText, [
            Tinebase_Export_Richtext_DocxMarkdown::BOLD_ON          => '<b>',
            Tinebase_Export_Richtext_DocxMarkdown::BOLD_OFF         => '</b>',
            Tinebase_Export_Richtext_DocxMarkdown::ITALIC_ON        => '<i>',
            Tinebase_Export_Richtext_DocxMarkdown::ITALIC_OFF       => '</i>',
            Tinebase_Export_Richtext_DocxMarkdown::UNDERLINE_ON     => '<u>',
            Tinebase_Export_Richtext_DocxMarkdown::UNDERLINE_OFF    => '</u>',
            Tinebase_Export_Richtext_DocxMarkdown::STRIKE_ON        => '<s>',
            Tinebase_Export_Richtext_DocxMarkdown::STRIKE_OFF       => '</s>',
            Tinebase_Export_Richtext_DocxMarkdown::HEADING1_ON      => '<h1>',
            Tinebase_Export_Richtext_DocxMarkdown::HEADING1_OFF     => '</h1>',
            Tinebase_Export_Richtext_DocxMarkdown::HEADING2_ON      => '<h2>',
            Tinebase_Export_Richtext_DocxMarkdown::HEADING2_OFF     => '</h2>',
            Tinebase_Export_Richtext_DocxMarkdown::TAB              => "\t",
            Tinebase_Export_Richtext_DocxMarkdown::PARAGRAPH        => "\n\n",
            Tinebase_Export_Richtext_DocxMarkdown::PARAGRAPH_TIGHT  => "¶",
            Tinebase_Export_Richtext_DocxMarkdown::LIST_ITEM        => "<li>",
            Tinebase_Export_Richtext_DocxMarkdown::LIST_LEVEL       => "+",
        ]);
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
     * the blocks: headings, bullet / numbered lists, block quotes
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('renderMarkdownBlocksProvider')]
    public function testRenderMarkdownBlocks(string $markdown, string $expected): void
    {
        $this->assertSame($expected, $this->_readableMarkers(
            Tinebase_Export_Richtext_DocxMarkdown::toMarkedText($markdown)
        ));
    }

    public static function renderMarkdownBlocksProvider(): array
    {
        return [
            'headings' => ["Title\n=====\nSub\n---\ntext", "<h1>Title</h1>\n<h2>Sub</h2>\ntext"],
            'heading of two lines' => ["a\nb\n==", "<h1>a\nb</h1>"],
            'heading formatted' => ["**Bold** title\n===", "<h1><b>Bold</b> title</h1>"],
            'no heading after a blank line' => ["text\n\n---", "text\n\n---"],
            'bullet list' => ["- a\n- b\n  - sub\n\nafter", "<li>•\ta¶<li>•\tb¶<li>+•\tsub\n\nafter"],
            'numbered list' => ["1. a\n2. b\n3. c", "<li>1.\ta¶<li>2.\tb¶<li>3.\tc"],
            'numbered from the first number' => ["1. a\n1. b\n1. c", "<li>1.\ta¶<li>2.\tb¶<li>3.\tc"],
            'numbered with start and )' => ["3) a\n7) b", "<li>3.\ta¶<li>4.\tb"],
            'nested lists' => [
                "1. a\n   - x\n   - y\n2. b\n   1. z",
                "<li>1.\ta¶<li>+•\tx¶<li>+•\ty¶<li>2.\tb¶<li>+1.\tz",
            ],
            'numbered over a blank line' => ["1. a\n\n2. b", "<li>1.\ta\n\n<li>2.\tb"],
            'numbered again after a paragraph' => ["1. a\n\ntext\n\n1. b", "<li>1.\ta\n\ntext\n\n<li>1.\tb"],
            'only 1 interrupts a paragraph' => [
                "in the year\n2026. it was\n1. first",
                "in the year\n2026. it was¶<li>1.\tfirst",
            ],
            'bullet and numbered lists alternate' => ["- a\n1. b\n- c", "<li>•\ta¶<li>1.\tb¶<li>•\tc"],
            'line break in an item' => ["1. a\nb", "<li>1.\ta\nb"],
            // hard line breaks of commonmark: line breaks too, the backslash isn't printed
            'hard line breaks' => ["a\\\nb  \nc\n- d\\\ne", "a\nb\nc¶<li>•\td\ne"],
            'escaped backslash, backslash at the end' => ["a\\\\\nb\\\\\\\nc\\", "a\\\nb\\\nc\\"],
            'list after a heading' => ["Title\n===\n- a", "<h1>Title</h1>¶<li>•\ta"],
            'quote' => ["> quoted\n> text\nlazy\n\nafter", "\tquoted\n\ttext\n\tlazy\n\nafter"],
            'nested quotes' => ["> a\n>> b\n> > c", "\ta\n\t\tb\n\t\tc"],
            'blocks in a quote' => ["> Title\n> ---\n> - x\n> 1. y", "\t<h2>Title</h2>\n\t•\tx\n\t1.\ty"],
            'paragraphs in a quote' => ["> a\n>\n> b", "\ta\n\n\tb"],
            'formatted quote, list after' => ["> **bold** quote\n- after", "\t<b>bold</b> quote¶<li>•\tafter"],
            'quote interrupts a paragraph' => ["text\n> quote", "text\n\tquote"],
            'stays text' => ["a > b\n# no heading\n[no link](x)", "a > b\n# no heading\n[no link](x)"],
        ];
    }

    /**
     * headings, numbered lists and block quotes in a docx export
     */
    public function testRenderMarkdownDocBlocks(): void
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
                    'note'      => "Title\n=====\nSub *title*\n---\n1. one\n1. two\n\n> quoted **bold**",
                ],
            ], Addressbook_Controller_Contact::getInstance());
            $docXml = $this->_generateDocumentXml($export);
        } finally {
            unlink($template);
        }

        $this->assertDoesNotMatchRegularExpression('/[\x{E8EF}-\x{E8FF}]/u', $docXml, 'markers left');
        $dom = new DOMDocument();
        $this->assertTrue($dom->loadXML($docXml), 'document.xml is no valid xml');
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        // the headings, a paragraph per list item, the quote (after a blank line)
        $paragraphs = $this->_markdownParagraphs($xpath);
        $this->assertCount(4, $paragraphs, $docXml);
        $rPr = fn(string $text) => array_merge(...array_map(fn(DOMElement $paragraph) => array_map(
            fn(DOMElement $n) => $n->nodeName . $n->getAttribute('w:val'),
            iterator_to_array($xpath->query('w:r[w:t = "' . $text . '"]/w:rPr/*', $paragraph))
        ), $paragraphs));

        // headings: bold, the font size of the template (9pt) * 1.5 resp. * 1.25
        $this->assertSame(['w:b', 'w:sz27', 'w:szCs27'], $rPr('Title'));
        $this->assertSame(['w:b', 'w:sz23', 'w:szCs23'], $rPr('Sub '));
        $this->assertSame(['w:b', 'w:i', 'w:sz23', 'w:szCs23'], $rPr('title'));
        // the text after the headings keeps the size of the template
        $this->assertSame(['w:sz18'], $rPr('quoted '));
        $this->assertSame(['w:b', 'w:sz18'], $rPr('bold'));

        $this->assertSame('1.one', $paragraphs[1]->textContent);
        $this->assertSame('2.two', $paragraphs[2]->textContent);
        $this->assertStringStartsWith('quoted bold', $paragraphs[3]->textContent);
        // a tab after each number, one before the quote
        $this->assertSame([0, 1, 1, 1], array_map(
            fn(DOMElement $paragraph) => $xpath->query('w:r/w:tab', $paragraph)->length,
            $paragraphs
        ));
    }

    /**
     * a blank line splits the paragraph of the template: the same properties, a spacing after if it has none
     */
    public function testRenderMarkdownParagraphs(): void
    {
        $marked = Tinebase_Export_Richtext_DocxMarkdown::toMarkedText("a **b**\n\nc\n\nd");
        $run = '<w:r w:rsidR="1"><w:rPr><w:sz w:val="20"/></w:rPr><w:t xml:space="preserve">x ' . $marked
            . ' y</w:t></w:r>';
        $paragraph = fn(string $pPr) => '<w:p w14:paraId="0A1B2C3D" w:rsidR="1">' . $pPr . $run . '</w:p>';
        $split = fn(string $pPr) => Tinebase_Export_Richtext_DocxMarkdown::applyMarkers(
            '<w:body>' . $paragraph($pPr) . '</w:body>'
        );

        // no spacing after (0, like the sales templates): 4pt for the paragraphs before the last one; the character
        // spacing (w:rPr) and the section properties stay where they are
        $pPr = '<w:pPr><w:pStyle w:val="1370"/><w:spacing w:after="0" w:before="57"/><w:ind/>'
            . '<w:rPr><w:spacing w:val="10"/></w:rPr><w:sectPr><w:pgSz/></w:sectPr></w:pPr>';
        $splitPPr = '<w:pPr><w:pStyle w:val="1370"/><w:spacing w:after="80" w:before="57"/><w:ind/>'
            . '<w:rPr><w:spacing w:val="10"/></w:rPr></w:pPr>';
        $this->assertSame('<w:body>'
            . '<w:p w14:paraId="0A1B2C3D" w:rsidR="1">' . $splitPPr
            . '<w:r w:rsidR="1"><w:rPr><w:sz w:val="20"/></w:rPr><w:t xml:space="preserve">x a </w:t></w:r>'
            . '<w:r w:rsidR="1"><w:rPr><w:b/><w:sz w:val="20"/></w:rPr><w:t xml:space="preserve">b</w:t></w:r></w:p>'
            . '<w:p w:rsidR="1">' . $splitPPr
            . '<w:r w:rsidR="1"><w:rPr><w:sz w:val="20"/></w:rPr><w:t xml:space="preserve">c</w:t></w:r></w:p>'
            . '<w:p w:rsidR="1">' . $pPr
            . '<w:r w:rsidR="1"><w:rPr><w:sz w:val="20"/></w:rPr><w:t xml:space="preserve">d y</w:t></w:r></w:p>'
            . '</w:body>', $split($pPr));

        // the spacing after of the template paragraph is kept
        $this->assertSame(3, substr_count($split('<w:pPr><w:spacing w:after="120"/></w:pPr>'), 'w:after="120"'));
        // a new w:spacing before w:ind / w:jc ... (schema order), w:pPr if there is none
        $this->assertStringContainsString(
            '<w:pPr><w:pStyle w:val="1"/><w:spacing w:after="80"/><w:jc w:val="left"/></w:pPr>',
            $split('<w:pPr><w:pStyle w:val="1"/><w:jc w:val="left"/></w:pPr>')
        );
        $this->assertSame(2, substr_count($split(''), '<w:pPr><w:spacing w:after="80"/></w:pPr>'));
    }

    /**
     * list items: a paragraph each, with a hanging indent per level in addition to the indent of the template
     * paragraph, a tab stop at the text and no spacing between them and the paragraphs around them (no blank line)
     */
    public function testRenderMarkdownListParagraphs(): void
    {
        $marked = Tinebase_Export_Richtext_DocxMarkdown::toMarkedText("intro\n- a **b**\n  - c\n\nafter");
        $pPr = '<w:pPr><w:pStyle w:val="1370"/><w:spacing w:before="57"/><w:ind w:left="200" w:right="100"/>'
            . '<w:jc w:val="both"/><w:rPr><w:sz w:val="20"/></w:rPr></w:pPr>';
        $itemPPr = fn(int $left, string $spacing) => '<w:pPr><w:pStyle w:val="1370"/><w:tabs>'
            . '<w:tab w:val="left" w:pos="' . $left . '"/></w:tabs>' . $spacing
            . '<w:ind w:left="' . $left . '" w:right="100" w:hanging="360"/>'
            . '<w:jc w:val="both"/><w:rPr><w:sz w:val="20"/></w:rPr></w:pPr>';
        $run = fn(string $content, string $rPr = '') => '<w:r w:rsidR="1"><w:rPr>' . $rPr
            . '<w:sz w:val="20"/></w:rPr>' . $content . '</w:r>';
        $text = fn(string $text) => '<w:t xml:space="preserve">' . $text . '</w:t>';

        // no spacing after the intro: the list follows without a blank line
        $introPPr = str_replace('<w:spacing w:before="57"/>', '<w:spacing w:after="0" w:before="57"/>', $pPr);
        $expected = '<w:body>'
            . '<w:p w14:paraId="0A1B2C3D">' . $introPPr . $run($text('x intro')) . '</w:p>'
            . '<w:p>' . $itemPPr(560, '<w:spacing w:before="0" w:after="0"/>')
            . $run($text('•') . '<w:tab/>' . $text('a ')) . $run($text('b'), '<w:b/>') . '</w:p>'
            // the sub item one level more, the blank line after it: 4pt
            . '<w:p>' . $itemPPr(920, '<w:spacing w:before="0" w:after="80"/>')
            . $run($text('•') . '<w:tab/>' . $text('c')) . '</w:p>'
            . '<w:p>' . $pPr . $run($text('after y')) . '</w:p>'
            . '</w:body>';
        $template = '<w:body><w:p w14:paraId="0A1B2C3D">' . $pPr . $run($text('x ' . $marked . ' y'))
            . '</w:p></w:body>';
        $this->assertSame($expected, Tinebase_Export_Richtext_DocxMarkdown::applyMarkers($template));

        // the tab stops of the template paragraph stay; an item alone is a paragraph with the indent, too
        $expected = '<w:p><w:pPr><w:tabs><w:tab w:val="left" w:pos="360"/><w:tab w:val="right" w:pos="9000"/>'
            . '</w:tabs><w:ind w:left="360" w:hanging="360"/></w:pPr><w:r>' . $text('1.') . '<w:tab/>' . $text('x')
            . '</w:r></w:p>';
        $template = '<w:p><w:pPr><w:tabs><w:tab w:val="right" w:pos="9000"/></w:tabs></w:pPr><w:r><w:t>'
            . Tinebase_Export_Richtext_DocxMarkdown::toMarkedText('1. x') . '</w:t></w:r></w:p>';
        $this->assertSame($expected, Tinebase_Export_Richtext_DocxMarkdown::applyMarkers($template));
    }

    /**
     * the same markdown as html
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('renderMarkdownHtmlProvider')]
    public function testRenderMarkdownHtml(string $markdown, string $expected): void
    {
        $this->assertSame($expected, Tinebase_Export_Richtext_DocxMarkdown::toHtml($markdown));
    }

    public static function renderMarkdownHtmlProvider(): array
    {
        return [
            'paragraphs and line breaks' => ["a\nb\n\nc", "<p>a<br>\nb</p><p>c</p>"],
            'hard line breaks' => ["a\\\nb  \nc\\", "<p>a<br>\nb<br>\nc\\</p>"],
            'inline' => [
                '**b** *i* <u>u</u> ~~s~~ ***bi***',
                '<p><strong>b</strong> <em>i</em> <u>u</u> <s>s</s> <em><strong>bi</strong></em></p>',
            ],
            'escaped' => [
                '<b>no html</b> & "quotes" <u>open',
                '<p>&lt;b&gt;no html&lt;/b&gt; &amp; &quot;quotes&quot; &lt;u&gt;open</p>',
            ],
            'headings' => ["Title\n===\nSub\n---", "<h1>Title</h1><h2>Sub</h2>"],
            'nested lists' => [
                "- a\n  1. x\n  2. y\n- b",
                '<ul><li>a<ol><li>x</li><li>y</li></ol></li><li>b</li></ul>',
            ],
            'numbered with start' => ["3. a\n4. b\n\ntext", '<ol start="3"><li>a</li><li>b</li></ol><p>text</p>'],
            'bullet and numbered lists alternate' => ["- a\n1. b", '<ul><li>a</li></ul><ol><li>b</li></ol>'],
            'quote' => ["> a **b**\n>\n> - c\n\nd", '<blockquote><p>a <strong>b</strong></p><ul><li>c</li></ul></blockquote><p>d</p>'],
            'markers of the docx export are removed' => ["a\u{E8F0}b", '<p>ab</p>'],
        ];
    }

    /**
     * the lines as plain text (e.g. spreadsheet cells): the line breaks like the other renderers
     */
    public function testRenderMarkdownPlainLines(): void
    {
        $this->assertSame(
            // escaped backslashes stay (plain text), at the end of a paragraph the backslash is text
            ['Title', 'a', 'b', 'c', '**d**\\\\', '', 'e\\\\', 'f\\'],
            Tinebase_Export_Richtext_DocxMarkdown::toPlainLines("## Title\r\na\\\nb  \nc\n**d**\\\\\n\ne\\\\\\\nf\\")
        );
    }

    /**
     * without breaks (commonmark): a single line break is a space, only the hard line breaks are line breaks
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('renderMarkdownWithoutBreaksProvider')]
    public function testRenderMarkdownWithoutBreaks(string $markdown, string $expected): void
    {
        $this->assertSame($expected, $this->_readableMarkers(
            Tinebase_Export_Richtext_DocxMarkdown::toMarkedText($markdown, false)
        ));
    }

    public static function renderMarkdownWithoutBreaksProvider(): array
    {
        return [
            'soft line break' => ["a\nb", 'a b'],
            'hard line breaks' => ["a\\\nb  \nc\nd", "a\nb\nc d"],
            'paragraphs' => ["a\nb\n\nc", "a b\n\nc"],
            'list items' => ["- a\n  b\n- c  \n  d", "<li>•\ta b¶<li>•\tc\nd"],
            'a list interrupts a paragraph' => ["a\n- b", "a¶<li>•\tb"],
            'heading of two lines' => ["a\nb\n==", '<h1>a b</h1>'],
            'quote' => ["> a\n> b  \n> c", "\ta b\n\tc"],
            'escaped backslash: no hard line break' => ["a\\\\\nb", 'a\\ b'],
        ];
    }

    public function testRenderMarkdownHtmlWithoutBreaks(): void
    {
        $this->assertSame(
            "<p>a b<br>\nc</p><p>d</p>",
            Tinebase_Export_Richtext_DocxMarkdown::toHtml("a\nb  \nc\n\nd", false)
        );
    }

    public function testRenderMarkdownPlainLinesWithoutBreaks(): void
    {
        $this->assertSame(
            ['a b', 'c', 'd', '- e f', '', 'g'],
            Tinebase_Export_Richtext_DocxMarkdown::toPlainLines("a\nb  \nc\\\nd\n- e\nf\n\ng", false)
        );
    }

    /**
     * the line breaks of a markdown field: installation overrides (field, model, app), the model config (field, model),
     * the installation setting, true
     */
    public function testMarkdownHasBreaks(): void
    {
        $config = Tinebase_Config::getInstance();
        $original = $config->get(Tinebase_Config::MARKDOWN)->toArray();
        $modelConfig = Sales_Model_Boilerplate::getConfiguration();
        $fields = $modelConfig->getFields();
        $modelBreaks = new ReflectionProperty($modelConfig, '_markdownBreaks');
        $field = Sales_Model_Boilerplate::FLD_BOILERPLATE;
        $setConfig = function (bool $breaks, array $overrides) use ($config) {
            $config->set(Tinebase_Config::MARKDOWN, [
                Tinebase_Config::MARKDOWN_BREAKS => $breaks,
                Tinebase_Config::MARKDOWN_BREAKS_OVERRIDES => $overrides,
            ]);
        };
        try {
            $this->assertTrue(Tinebase_Markdown::hasBreaks(), 'default');
            $this->assertTrue(Tinebase_Markdown::hasBreaks(Sales_Model_Boilerplate::class, $field), 'default');

            $setConfig(false, []);
            $this->assertFalse(Tinebase_Markdown::hasBreaks(), 'installation');
            $this->assertFalse(Tinebase_Markdown::hasBreaks(Sales_Model_Boilerplate::class, $field), 'installation');

            // the model config (developer) wins over the installation setting
            $modelBreaks->setValue($modelConfig, true);
            $this->assertTrue(Tinebase_Markdown::hasBreaks(Sales_Model_Boilerplate::class, $field), 'model config');
            $fieldsWithBreaks = $fields;
            $fieldsWithBreaks[$field][Tinebase_ModelConfiguration_Const::MARKDOWN_BREAKS] = false;
            $modelConfig->setFields($fieldsWithBreaks);
            $this->assertFalse(Tinebase_Markdown::hasBreaks(Sales_Model_Boilerplate::class, $field), 'field config');
            $this->assertTrue(Tinebase_Markdown::hasBreaks(Sales_Model_Boilerplate::class, 'name'), 'model config');

            // the installation overrides win over the model config, the most specific one wins
            $setConfig(false, ['Sales' => true]);
            $this->assertTrue(Tinebase_Markdown::hasBreaks(Sales_Model_Boilerplate::class, $field), 'app');
            $this->assertTrue(Tinebase_Markdown::hasBreaks(Sales_Model_Product::class, 'description'), 'app');
            $this->assertFalse(Tinebase_Markdown::hasBreaks(Addressbook_Model_Contact::class, 'note'), 'other app');
            $setConfig(false, ['Sales' => true, Sales_Model_Boilerplate::class => false]);
            $this->assertFalse(Tinebase_Markdown::hasBreaks(Sales_Model_Boilerplate::class, $field), 'model');
            $this->assertTrue(Tinebase_Markdown::hasBreaks(Sales_Model_Product::class, 'description'), 'app');
            $setConfig(false, [Sales_Model_Boilerplate::class => false, Sales_Model_Boilerplate::class . '.' . $field => true]);
            $this->assertTrue(Tinebase_Markdown::hasBreaks(Sales_Model_Boilerplate::class, $field), 'field');
            $this->assertFalse(Tinebase_Markdown::hasBreaks(Sales_Model_Boilerplate::class, 'name'), 'model');
        } finally {
            $modelBreaks->setValue($modelConfig, null);
            $modelConfig->setFields($fields);
            $config->set(Tinebase_Config::MARKDOWN, $original);
        }
    }

    /**
     * renderMarkdownField(): the line breaks of the field - renderMarkdown(): the installation setting or the given one
     */
    public function testRenderMarkdownFieldBreaks(): void
    {
        $config = Tinebase_Config::getInstance();
        $original = $config->get(Tinebase_Config::MARKDOWN)->toArray();
        try {
            $config->set(Tinebase_Config::MARKDOWN, [
                Tinebase_Config::MARKDOWN_BREAKS => true,
                Tinebase_Config::MARKDOWN_BREAKS_OVERRIDES => [
                    Sales_Model_Boilerplate::class . '.' . Sales_Model_Boilerplate::FLD_BOILERPLATE => false,
                ],
            ]);
            $twig = new Tinebase_Twig(Tinebase_Core::getLocale(), Tinebase_Translation::getTranslation('Tinebase'), [
                Tinebase_Twig::TWIG_AUTOESCAPE  => false,
                Tinebase_Twig::TWIG_CACHE       => false,
                Tinebase_Twig::TWIG_TEMPLATE_CONTEXT => Tinebase_Twig::TEMPLATE_CONTEXT_DOCX,
                Tinebase_Twig::TWIG_LOADER      => new Twig\Loader\ArrayLoader([
                    'markdown' => '{{ renderMarkdownField(boilerplate, "boilerplate") }}|'
                        . '{{ renderMarkdownField(data, "boilerplate", "Sales_Model_Boilerplate") }}|'
                        . '{{ renderMarkdown(boilerplate.boilerplate) }}|'
                        . '{{ renderMarkdown(boilerplate.boilerplate, false) }}',
                ]),
            ]);
            $boilerplate = new Sales_Model_Boilerplate([Sales_Model_Boilerplate::FLD_BOILERPLATE => "a\nb"], true);
            $this->assertSame("a b|a b|a\nb|a b", $twig->load('markdown')->render([
                'boilerplate' => $boilerplate,
                'data' => $boilerplate->toArray(),
            ]));
        } finally {
            $config->set(Tinebase_Config::MARKDOWN, $original);
        }
    }

    /**
     * the paragraphs of the template paragraph "Note: <placeholder> :end" after the export
     *
     * @return DOMElement[]
     */
    protected function _markdownParagraphs(DOMXPath $xpath): array
    {
        $paragraphs = [];
        foreach ($xpath->query('//w:p') as $paragraph) {
            if ($paragraphs || str_contains($paragraph->textContent, 'Note:')) {
                $paragraphs[] = $paragraph;
                if (str_contains($paragraph->textContent, ':end')) {
                    break;
                }
            }
        }
        return $paragraphs;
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
        $this->assertDoesNotMatchRegularExpression('/[\x{E8EF}-\x{E8FF}]/u', $docXml, 'markers left');

        $dom = new DOMDocument();
        $this->assertTrue($dom->loadXML($docXml), 'document.xml is no valid xml');
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        // a paragraph before the list, one per item, one after it: 4pt spacing after at the blank lines (the template
        // paragraph has none), none between the items
        $paragraphs = $this->_markdownParagraphs($xpath);
        $this->assertCount(5, $paragraphs, $docXml);
        $this->assertSame(['80', '0', '0', '80', ''], array_map(
            fn(DOMElement $paragraph) => (string)$xpath->evaluate('string(w:pPr/w:spacing/@w:after)', $paragraph),
            $paragraphs
        ));
        $query = fn(string $expression) => array_merge(...array_map(
            fn(DOMElement $paragraph) => iterator_to_array($xpath->query($expression, $paragraph)),
            $paragraphs
        ));
        $runTexts = fn(string $condition) => array_map(
            fn(DOMNode $run) => $run->textContent,
            $query('w:r[' . $condition . ']')
        );

        // the formatting
        $this->assertSame(['bold', 'one'], $runTexts('w:rPr/w:b and not(w:rPr/w:i)'));
        $this->assertSame(['italic'], $runTexts('w:rPr/w:i and not(w:rPr/w:b)'));
        $this->assertSame(['both'], $runTexts('w:rPr/w:b and w:rPr/w:i'));
        $this->assertSame(['underlined'], $runTexts('w:rPr/w:u[@w:val="single"]'));
        $this->assertSame(['struck'], $runTexts('w:rPr/w:strike'));

        // all runs keep the run properties of the template (font size), in schema order
        $this->assertCount(0, $query('w:r[not(w:rPr/w:sz[@w:val="18"])]'));
        $boldRun = $query('w:r[w:rPr/w:b and not(w:rPr/w:i)]')[0];
        $this->assertSame(['w:b', 'w:sz'], array_map(
            fn(DOMNode $n) => $n->nodeName,
            iterator_to_array($xpath->query('w:rPr/*', $boldRun))
        ));

        // text around the placeholder, everything else stays text
        $text = implode('|', array_map(fn(DOMElement $paragraph) => $paragraph->textContent, $paragraphs));
        $this->assertStringStartsWith('Note: Intro bold and italic, underlined and struck, both', $text);
        $this->assertStringContainsString('snake_case_name, 2 * 3 * 4, *not italic* & <b>no html</b>|', $text);
        $this->assertStringEndsWith('|after the list :end', $text);
        foreach (['**', '~~', '<u>', '\\'] as $markdown) {
            $this->assertStringNotContainsString($markdown, $text);
        }

        // bullet list: a paragraph per item, bullet + tab, a hanging indent (0.635cm per level, the sub item one more)
        // with a tab stop at the text; line breaks: only the one in the first paragraph
        $this->assertSame(
            [Tinebase_Export_Richtext_DocxMarkdown::BULLET . 'item one', Tinebase_Export_Richtext_DocxMarkdown::BULLET
                . 'item two', Tinebase_Export_Richtext_DocxMarkdown::BULLET . 'sub item'],
            array_map(fn(DOMElement $paragraph) => $paragraph->textContent, array_slice($paragraphs, 1, 3))
        );
        $this->assertSame(['', '360/360/360', '360/360/360', '720/360/720', ''], array_map(
            fn(DOMElement $paragraph) => $xpath->query('w:pPr/w:ind', $paragraph)->length ? implode('/', [
                $xpath->evaluate('string(w:pPr/w:ind/@w:left)', $paragraph),
                $xpath->evaluate('string(w:pPr/w:ind/@w:hanging)', $paragraph),
                $xpath->evaluate('string(w:pPr/w:tabs/w:tab/@w:pos)', $paragraph),
            ]) : '',
            $paragraphs
        ));
        $this->assertCount(3, $query('w:r/w:tab'));
        $this->assertSame([1, 0, 0, 0, 0], array_map(
            fn(DOMElement $paragraph) => $xpath->query('w:r/w:br', $paragraph)->length,
            $paragraphs
        ));
    }
}
