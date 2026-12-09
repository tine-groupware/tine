<?php declare(strict_types=1);
/**
 * Tine 2.0
 *
 * @package     Tinebase
 * @subpackage  Export
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

/**
 * markdown in docx exports (twig function renderMarkdown())
 *
 * Supported - and only these:
 * - headings: a paragraph underlined with === (level 1) or --- (level 2), bold and bigger than the template text
 * - bullet lists ("- ", "* ", "+ ") and numbered lists ("1. ", "1) "): a paragraph per item with a hanging indent
 *   (bullet / number, then the text; its lines aligned), indented per level for sub items, no spacing between the items
 * - block quotes (lines starting with >): indented by a tab (per level), their content can be formatted - lists in a
 *   quote are lines of it (bullet / number and tab, indented by tabs)
 * - bold (**text**, __text__), italic (*text*, _text_), underlined (<u>text</u>, like the web client renders it) and
 *   strikethrough (~~text~~)
 * - a blank line starts a new paragraph
 * - a line break is a line break (like the web client: gfm with breaks), also the hard line breaks of commonmark
 *   (a backslash or two spaces at the end of the line - the backslash isn't printed). Without breaks ($breaks false,
 *   see Tinebase_Markdown::hasBreaks()) like commonmark: a single line break is a space, only the hard line breaks are
 *   line breaks
 * Everything else stays text as it is.
 *
 * Two steps, because the twig output of the docx exports gets escaped (json / html, htmlspecialchars) and a
 * placeholder sits inside a run of the template, whose formatting (font, size ...) has to be kept:
 * 1. toMarkedText(): the twig function returns the text with markers (characters of the unicode private use area,
 *    they survive the escaping) for the formatting, bullets / numbers as "•" / "1." + tab, quotes indented by tabs,
 *    line breaks as "\n" (the exports turn them into <w:br/>), blank lines as a paragraph marker, list items as a
 *    list item marker (+ level markers) and paragraph markers without spacing around them
 * 2. applyMarkers(): after the export, the runs that contain markers are split into runs with the formatting added
 *    to the run properties of the template run, and the paragraphs with a paragraph marker into paragraphs with the
 *    properties of the template paragraph (list items: plus the hanging indent)
 *
 * toHtml() renders the same as html, e.g. for html mails.
 *
 * @package     Tinebase
 * @subpackage  Export
 */
class Tinebase_Export_Richtext_DocxMarkdown
{
    public const BOLD_ON = "\u{E8F0}";
    public const BOLD_OFF = "\u{E8F1}";
    public const ITALIC_ON = "\u{E8F2}";
    public const ITALIC_OFF = "\u{E8F3}";
    public const UNDERLINE_ON = "\u{E8F4}";
    public const UNDERLINE_OFF = "\u{E8F5}";
    public const STRIKE_ON = "\u{E8F6}";
    public const STRIKE_OFF = "\u{E8F7}";
    public const TAB = "\u{E8F8}";
    public const HEADING1_ON = "\u{E8F9}";
    public const HEADING1_OFF = "\u{E8FA}";
    public const HEADING2_ON = "\u{E8FB}";
    public const HEADING2_OFF = "\u{E8FC}";
    public const PARAGRAPH = "\u{E8FD}";
    // a new paragraph without spacing to the one before (before and after a list item)
    public const PARAGRAPH_TIGHT = "\u{E8FE}";
    // the paragraph is a list item, followed by one LIST_LEVEL per level of a sub item
    public const LIST_ITEM = "\u{E8FF}";
    public const LIST_LEVEL = "\u{E8EF}";

    public const BULLET = "\u{2022}";

    protected const MARKER_CLASS = '[\x{E8EF}-\x{E8FF}]';
    protected const MARKER_REGEX = '/' . self::MARKER_CLASS . '/u';

    /**
     * the markers between the runs of a paragraph, see _splitRun() / _splitParagraph()
     */
    protected const PARAGRAPH_MARKERS = [self::PARAGRAPH, self::PARAGRAPH_TIGHT, self::LIST_ITEM, self::LIST_LEVEL];

    /**
     * spacing after (twentieths of a point) of the paragraphs split at a blank line, if the template paragraph has
     * none: 4pt
     */
    public const PARAGRAPH_SPACING_AFTER = 80;

    /**
     * hanging indent (twentieths of a point) of a list item, per level: the bullet / number, then the text - 0.635 cm,
     * like the bullets of word
     */
    public const LIST_INDENT = 360;

    /**
     * the paragraph properties (CT_PPrBase) after w:ind, w:ind is inserted before them
     */
    protected const PPR_AFTER_IND = ['w:contextualSpacing', 'w:mirrorIndents', 'w:suppressOverlap', 'w:jc',
        'w:textDirection', 'w:textAlignment', 'w:textboxTightWrap', 'w:outlineLvl', 'w:divId', 'w:cnfStyle', 'w:rPr',
        'w:sectPr', 'w:pPrChange'];

    /**
     * the paragraph properties (CT_PPrBase) after w:spacing, w:spacing is inserted before them
     */
    protected const PPR_AFTER_SPACING = ['w:ind', ...self::PPR_AFTER_IND];

    /**
     * the paragraph properties (CT_PPrBase) after w:tabs, w:tabs is inserted before them
     */
    protected const PPR_AFTER_TABS = ['w:suppressAutoHyphens', 'w:kinsoku', 'w:wordWrap', 'w:overflowPunct',
        'w:topLinePunct', 'w:autoSpaceDE', 'w:autoSpaceDN', 'w:bidi', 'w:adjustRightInd', 'w:snapToGrid', 'w:spacing',
        ...self::PPR_AFTER_SPACING];

    /**
     * the inline markers as html
     */
    protected const HTML_TAGS = [
        self::BOLD_ON => '<strong>', self::BOLD_OFF => '</strong>',
        self::ITALIC_ON => '<em>', self::ITALIC_OFF => '</em>',
        self::UNDERLINE_ON => '<u>', self::UNDERLINE_OFF => '</u>',
        self::STRIKE_ON => '<s>', self::STRIKE_OFF => '</s>',
    ];

    /**
     * headings are bold and bigger than the template run: factor for its font size, size (half points) if the run
     * has none
     */
    protected const HEADING_SIZES = ['h1' => [1.5, 32], 'h2' => [1.25, 28]];

    /**
     * order of the run properties (EG_RPrBase), w:rPrChange comes last
     */
    protected const RPR_ORDER = ['w:rStyle', 'w:rFonts', 'w:b', 'w:bCs', 'w:i', 'w:iCs', 'w:caps', 'w:smallCaps',
        'w:strike', 'w:dstrike', 'w:outline', 'w:shadow', 'w:emboss', 'w:imprint', 'w:noProof', 'w:snapToGrid',
        'w:vanish', 'w:webHidden', 'w:color', 'w:spacing', 'w:w', 'w:kern', 'w:position', 'w:sz', 'w:szCs',
        'w:highlight', 'w:u', 'w:effect', 'w:bdr', 'w:shd', 'w:fitText', 'w:vertAlign', 'w:rtl', 'w:cs', 'w:em',
        'w:lang', 'w:eastAsianLayout', 'w:specVanish', 'w:oMath'];

    /**
     * markdown -> text with markers (step 1)
     */
    public static function toMarkedText(string $markdown, bool $breaks = true): string
    {
        $markdown = preg_replace(self::MARKER_REGEX, '', str_replace(["\r\n", "\r"], "\n", $markdown));
        return self::_blocks(explode("\n", $markdown), false, $breaks);
    }

    /**
     * markdown -> html: the same as toMarkedText(), as html elements (p, h1, h2, ul, ol, li, blockquote, strong, em, u,
     * s, br) - all text is escaped
     */
    public static function toHtml(string $markdown, bool $breaks = true): string
    {
        $markdown = preg_replace(self::MARKER_REGEX, '', str_replace(["\r\n", "\r"], "\n", $markdown));
        return self::_htmlBlocks(explode("\n", $markdown), $breaks);
    }

    /**
     * the blocks: paragraphs, headings (setext), list items and block quotes (their content recursively)
     *
     * A list item is a paragraph of its own with a hanging indent per level (LIST_ITEM): the bullet / number, a tab,
     * the text - its lines and sub items are aligned. Without a blank line there is no spacing between it and the
     * paragraphs around it (PARAGRAPH_TIGHT). In a block quote ($inQuote) the items are lines of the quote paragraph
     * instead: indented by tabs, like the quote.
     *
     * @param string[] $lines
     */
    protected static function _blocks(array $lines, bool $inQuote = false, bool $breaks = true): string
    {
        $blocks = self::_parseBlocks($lines, $breaks);

        $result = '';
        $indents = []; // the indents of the open list levels
        $numbers = []; // per list level: the next number of a numbered list, null for a bullet list
        foreach ($blocks as $i => $block) {
            if ($i > 0) {
                if ($block['gap']) {
                    $result .= self::PARAGRAPH;
                } elseif (!$inQuote && ('item' === $block['type'] || 'item' === $blocks[$i - 1]['type'])) {
                    $result .= self::PARAGRAPH_TIGHT;
                } else {
                    $result .= "\n";
                }
            }
            if ('item' !== $block['type']) {
                $indents = $numbers = [];
            }
            switch ($block['type']) {
                case 'item':
                    while ($indents && end($indents) > $block['indent']) {
                        array_pop($indents);
                    }
                    if (!$indents || end($indents) < $block['indent']) {
                        $indents[] = $block['indent'];
                    }
                    $level = count($indents) - 1;
                    $numbers = array_slice($numbers, 0, $level + 1);
                    $numbered = null !== $block['number'];
                    if (!array_key_exists($level, $numbers) || (null !== $numbers[$level]) !== $numbered) {
                        // a new list: numbered from the number of its first item on (like markdown renderers do)
                        $numbers[$level] = $block['number'];
                    }
                    $marker = $numbered ? $numbers[$level]++ . '.' : self::BULLET;
                    if (!$inQuote) {
                        $result .= self::LIST_ITEM . str_repeat(self::LIST_LEVEL, $level) . $marker . self::TAB
                            . self::_inline($block['text']);
                        break;
                    }
                    $indent = str_repeat(self::TAB, $level);
                    $result .= $indent . $marker . self::TAB
                        . str_replace("\n", "\n" . $indent . self::TAB, self::_inline($block['text']));
                    break;
                case 'heading':
                    [$on, $off] = 1 === $block['level'] ? [self::HEADING1_ON, self::HEADING1_OFF]
                        : [self::HEADING2_ON, self::HEADING2_OFF];
                    $result .= $on . self::_inline($block['text']) . $off;
                    break;
                case 'quote':
                    // indented by a tab, every line (also of the paragraphs of the quote)
                    $result .= preg_replace(
                        '/(^|\n|' . self::PARAGRAPH . ')(?=[^\n' . self::PARAGRAPH . '])/u',
                        '$1' . self::TAB,
                        self::_blocks($block['lines'], true, $breaks)
                    );
                    break;
                default:
                    $result .= self::_inline($block['text']);
            }
        }
        return $result;
    }

    /**
     * the blocks as html, see _blocks()
     *
     * @param string[] $lines
     */
    protected static function _htmlBlocks(array $lines, bool $breaks = true): string
    {
        $html = '';
        $lists = []; // the open lists: [indent, tag]
        $closeList = function () use (&$lists, &$html) {
            [, $tag] = array_pop($lists);
            $html .= '</li></' . $tag . '>';
        };
        foreach (self::_parseBlocks($lines, $breaks) as $block) {
            if ('item' !== $block['type']) {
                while ($lists) {
                    $closeList();
                }
            }
            switch ($block['type']) {
                case 'item':
                    $tag = null === $block['number'] ? 'ul' : 'ol';
                    while ($lists && end($lists)[0] > $block['indent']) {
                        $closeList();
                    }
                    if ($lists && end($lists)[0] === $block['indent'] && end($lists)[1] !== $tag) {
                        // bullet and numbered lists alternate: a new list
                        $closeList();
                    }
                    if (!$lists || end($lists)[0] < $block['indent']) {
                        $lists[] = [$block['indent'], $tag];
                        $html .= 'ol' === $tag && 1 !== $block['number']
                            ? '<ol start="' . $block['number'] . '">' : '<' . $tag . '>';
                    } else {
                        $html .= '</li>';
                    }
                    $html .= '<li>' . self::_inlineHtml($block['text']);
                    break;
                case 'heading':
                    $tag = 1 === $block['level'] ? 'h1' : 'h2';
                    $html .= '<' . $tag . '>' . self::_inlineHtml($block['text']) . '</' . $tag . '>';
                    break;
                case 'quote':
                    $html .= '<blockquote>' . self::_htmlBlocks($block['lines'], $breaks) . '</blockquote>';
                    break;
                default:
                    $html .= '<p>' . self::_inlineHtml($block['text']) . '</p>';
            }
        }
        while ($lists) {
            $closeList();
        }
        return $html;
    }

    /**
     * inline formatting as html, line breaks as <br>
     */
    protected static function _inlineHtml(string $text): string
    {
        $html = htmlspecialchars(self::_inline($text), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return str_replace("\n", "<br>\n", strtr($html, self::HTML_TAGS));
    }

    /**
     * parses the lines into blocks: paragraphs, headings (setext), list items and block quotes (with their lines)
     *
     * @param string[] $lines
     * @return array[]
     */
    protected static function _parseBlocks(array $lines, bool $breaks = true): array
    {
        $blocks = [];
        $gap = false;
        foreach ($lines as $raw) {
            $line = rtrim($raw);
            if ('' === $line) {
                $gap = !empty($blocks);
                continue;
            }
            $last = array_key_last($blocks);
            // the type of the block this line can continue
            $previous = $gap || null === $last ? null : $blocks[$last]['type'];
            // NOTE: the lines of a quote keep their spaces at the end (hard line breaks, see the recursion)
            if (preg_match('/^ {0,3}> ?(.*)$/', $raw, $m)) {
                if ('quote' === $previous) {
                    $blocks[$last]['lines'][] = $m[1];
                } else {
                    $blocks[] = ['type' => 'quote', 'lines' => [$m[1]], 'gap' => $gap];
                }
            } elseif ('paragraph' === $previous && preg_match('/^ {0,3}(=+|-+)$/', $line, $m)) {
                $blocks[$last]['type'] = 'heading';
                $blocks[$last]['level'] = '=' === $m[1][0] ? 1 : 2;
            } elseif (null !== ($item = self::_listItem($line, $previous))) {
                $blocks[] = $item + ['gap' => $gap];
            } elseif ('quote' === $previous) {
                // lazy continuation of the quote
                $blocks[$last]['lines'][] = $raw;
            } elseif ('paragraph' === $previous || 'item' === $previous) {
                // line break within a paragraph / list item: with breaks (like the web client: gfm with breaks) a line
                // break - else (commonmark) only the hard line breaks are: two spaces at the end of the line (rtrim)
                // and a backslash (removed). A soft line break is a space then.
                $text = $blocks[$last]['text'];
                $next = 'item' === $previous ? ltrim($line) : $line;
                $blocks[$last]['text'] = $breaks || $blocks[$last]['hardBreak'] || self::_hasHardBreakBackslash($text)
                    ? self::_withoutHardBreakBackslash($text) . "\n" . $next
                    : $text . ' ' . ltrim($next);
            } else {
                $blocks[] = ['type' => 'paragraph', 'text' => $line, 'gap' => $gap];
            }
            // the last line of the block ends with a hard line break of two spaces (removed by rtrim)
            $blocks[array_key_last($blocks)]['hardBreak'] = (bool) preg_match('/ {2,}$/', $raw);
            $gap = false;
        }
        return $blocks;
    }

    /**
     * markdown -> its lines as plain text, e.g. the paragraphs of a spreadsheet cell: headings (#) without their
     * markers, the hard line breaks (a backslash / two spaces at the end of the line) without the backslash / spaces,
     * like the other renderers - the rest of the markdown stays text
     *
     * @return string[]
     */
    public static function toPlainLines(string $markdown, bool $breaks = true): array
    {
        $markdown = preg_replace('/^#{1,6}\s+/m', '', str_replace(["\r\n", "\r"], "\n", $markdown));
        $raws = explode("\n", $markdown);
        $lines = [];
        foreach ($raws as $i => $raw) {
            $line = rtrim($raw);
            $previous = $i > 0 ? $raws[$i - 1] : '';
            if (
                !$breaks && '' !== $line && '' !== trim($previous) && !preg_match('/ {2,}$/', $previous)
                && !self::_hasHardBreakBackslash(rtrim($previous)) && !self::_startsBlock($line)
            ) {
                // without breaks (commonmark): a soft line break is a space
                $lines[array_key_last($lines)] .= ' ' . ltrim($line);
                continue;
            }
            $lines[] = $line;
        }
        foreach ($lines as $i => $line) {
            // the backslash only before a following line of the paragraph
            if ('' !== ($lines[$i + 1] ?? '')) {
                $lines[$i] = self::_withoutHardBreakBackslash($line);
            }
        }
        return $lines;
    }

    /**
     * the text of a line without the backslash at its end that makes it a hard line break (commonmark) - not one
     * escaped by a backslash. Only before a following line: at the end of a paragraph the backslash is text.
     */
    protected static function _withoutHardBreakBackslash(string $text): string
    {
        return self::_hasHardBreakBackslash($text) ? substr($text, 0, -1) : $text;
    }

    /**
     * the text ends with a backslash that makes it a hard line break (commonmark) - not one escaped by a backslash
     */
    protected static function _hasHardBreakBackslash(string $text): bool
    {
        return (bool) preg_match('/(?<!\\\\)(?:\\\\\\\\)*\\\\$/', $text);
    }

    /**
     * the line starts a block of its own, also right after a line of a paragraph: a list item, a quote, the underline
     * of a heading
     */
    protected static function _startsBlock(string $line): bool
    {
        return (bool) preg_match('/^ {0,3}([-*+] |\d{1,9}[.)] |>|(=+|-+)$)/', $line);
    }

    /**
     * a bullet ("- ", "* ", "+ ") or numbered ("1. ", "1) ") list item - a numbered list interrupts a paragraph only
     * if it starts with 1 (like commonmark)
     */
    protected static function _listItem(string $line, ?string $previous): ?array
    {
        if (preg_match('/^( *)[-*+][ \t]+(.*)$/', $line, $m)) {
            return ['type' => 'item', 'indent' => strlen($m[1]), 'number' => null, 'text' => $m[2]];
        }
        $interrupts = 'paragraph' === $previous || 'quote' === $previous;
        if (preg_match('/^( *)(\d{1,9})[.)][ \t]+(.*)$/', $line, $m) && (!$interrupts || 1 === (int)$m[2])) {
            return ['type' => 'item', 'indent' => strlen($m[1]), 'number' => (int)$m[2], 'text' => $m[3]];
        }
        return null;
    }

    /**
     * inline formatting of one paragraph / list item: delimiter runs and their pairing like commonmark (left / right
     * flanking runs, "process emphasis"), openers left between a pair stay text
     */
    protected static function _inline(string $text): string
    {
        $tokens = [];
        $buffer = '';
        $flush = function () use (&$tokens, &$buffer) {
            if ('' !== $buffer) {
                $tokens[] = ['value' => $buffer];
                $buffer = '';
            }
        };

        $length = strlen($text);
        for ($i = 0; $i < $length;) {
            $char = $text[$i];
            if ('\\' === $char && $i + 1 < $length && ctype_punct($text[$i + 1])) {
                $buffer .= $text[$i + 1];
                $i += 2;
                continue;
            }
            if ('<' === $char && preg_match('/\G<(\/?)u>/i', $text, $m, 0, $i)) {
                $flush();
                $tokens[] = self::_delimiter('u', $m[0], !$m[1], (bool)$m[1]);
                $i += strlen($m[0]);
                continue;
            }
            if ('*' === $char || '_' === $char || '~' === $char) {
                $run = strspn($text, $char, $i);
                [$canOpen, $canClose] = self::_flanking(
                    $char,
                    $i > 0 ? $text[$i - 1] : ' ',
                    $i + $run < $length ? $text[$i + $run] : ' '
                );
                if (('~' === $char && 2 !== $run) || (!$canOpen && !$canClose)) {
                    $buffer .= substr($text, $i, $run);
                } else {
                    $flush();
                    $tokens[] = self::_delimiter($char, substr($text, $i, $run), $canOpen, $canClose);
                }
                $i += $run;
                continue;
            }
            $buffer .= $char;
            ++$i;
        }
        $flush();

        $stack = [];
        foreach (array_keys($tokens) as $idx) {
            if (!isset($tokens[$idx]['char'])) {
                continue;
            }
            while ($tokens[$idx]['close'] && $tokens[$idx]['count'] > 0) {
                $closer = $tokens[$idx];
                $found = null;
                for ($s = count($stack) - 1; $s >= 0; --$s) {
                    $opener = $tokens[$stack[$s]];
                    if ($opener['char'] === $closer['char'] && !self::_isMultipleOfThree($opener, $closer)) {
                        $found = $s;
                        break;
                    }
                }
                if (null === $found) {
                    break;
                }
                $openerIdx = $stack[$found];
                $use = match ($closer['char']) {
                    'u' => 1,
                    '~' => 2,
                    default => $tokens[$openerIdx]['count'] >= 2 && $closer['count'] >= 2 ? 2 : 1,
                };
                [$on, $off] = match (true) {
                    'u' === $closer['char'] => [self::UNDERLINE_ON, self::UNDERLINE_OFF],
                    '~' === $closer['char'] => [self::STRIKE_ON, self::STRIKE_OFF],
                    2 === $use => [self::BOLD_ON, self::BOLD_OFF],
                    default => [self::ITALIC_ON, self::ITALIC_OFF],
                };
                // the inner delimiters are used first: <em><strong>text</strong></em> for ***text***
                $tokens[$openerIdx]['count'] -= $use;
                $tokens[$openerIdx]['markers'] = $on . $tokens[$openerIdx]['markers'];
                $tokens[$idx]['count'] -= $use;
                $tokens[$idx]['closeMarkers'] .= $off;

                array_splice($stack, $found + 1);
                if (0 === $tokens[$openerIdx]['count']) {
                    array_pop($stack);
                }
            }
            if ($tokens[$idx]['open'] && $tokens[$idx]['count'] > 0) {
                $stack[] = $idx;
            }
        }

        $result = '';
        foreach ($tokens as $token) {
            if (!isset($token['char'])) {
                $result .= $token['value'];
                continue;
            }
            $literal = 'u' === $token['char'] ? ($token['count'] ? $token['value'] : '')
                : str_repeat($token['char'], $token['count']);
            $result .= $token['closeMarkers'] . $literal . $token['markers'];
        }
        return $result;
    }

    protected static function _delimiter(string $char, string $value, bool $canOpen, bool $canClose): array
    {
        return [
            'char'          => $char,
            'value'         => $value,
            'length'        => 'u' === $char ? 1 : strlen($value),
            'count'         => 'u' === $char ? 1 : strlen($value),
            'open'          => $canOpen,
            'close'         => $canClose,
            'markers'       => '',
            'closeMarkers'  => '',
        ];
    }

    /**
     * can a delimiter run open / close: left / right flanking like commonmark, no emphasis with _ within words
     *
     * @return bool[] [canOpen, canClose]
     */
    protected static function _flanking(string $char, string $prev, string $next): array
    {
        $prevSpace = ctype_space($prev);
        $nextSpace = ctype_space($next);
        $prevPunct = ctype_punct($prev);
        $nextPunct = ctype_punct($next);
        $left = !$nextSpace && (!$nextPunct || $prevSpace || $prevPunct);
        $right = !$prevSpace && (!$prevPunct || $nextSpace || $nextPunct);
        if ('_' === $char) {
            return [$left && (!$right || $prevPunct), $right && (!$left || $nextPunct)];
        }
        return [$left, $right];
    }

    /**
     * commonmark: a run that can open and close doesn't pair with a run if the sum of their lengths is a multiple of 3
     * (unless both are)
     */
    protected static function _isMultipleOfThree(array $opener, array $closer): bool
    {
        $emphasis = '*' === $closer['char'] || '_' === $closer['char'];
        $bothSides = ($opener['open'] && $opener['close']) || ($closer['open'] && $closer['close']);
        if (!$emphasis || !$bothSides) {
            return false;
        }
        return 0 === ($opener['length'] + $closer['length']) % 3
            && !(0 === $opener['length'] % 3 && 0 === $closer['length'] % 3);
    }

    /**
     * splits the runs with markers into formatted runs (step 2), for one xml part of the document
     */
    public static function applyMarkers(string $xml): string
    {
        if (!preg_match(self::MARKER_REGEX, $xml)) {
            return $xml;
        }

        // innermost runs only (text boxes contain runs in runs)
        $xml = preg_replace_callback(
            '/<w:r(\s[^>]*)?>((?:(?!<w:r[\s>]).)*?)<\/w:r>/su',
            fn(array $m) => preg_match(self::MARKER_REGEX, $m[2]) ? self::_splitRun($m[1], $m[2]) : $m[0],
            $xml
        );

        // the paragraph markers are between the runs now: innermost paragraphs only, like the runs
        $paragraphMarkers = '/[' . self::PARAGRAPH . self::PARAGRAPH_TIGHT . self::LIST_ITEM . ']/u';
        if (preg_match($paragraphMarkers, $xml)) {
            $xml = preg_replace_callback(
                '/<w:p(\s[^>]*)?>((?:(?!<w:p[\s>]).)*?)<\/w:p>/su',
                fn(array $m) => preg_match($paragraphMarkers, $m[2]) ? self::_splitParagraph($m[1], $m[2]) : $m[0],
                $xml
            );
        }

        // markers that were not inside a run of text
        return preg_replace(self::MARKER_REGEX, '', $xml);
    }

    /**
     * a paragraph per paragraph marker, all with the properties of the template paragraph:
     * - PARAGRAPH (blank line): the paragraph before it gets a spacing after if the template paragraph has none, so
     *   that the blank line shows
     * - PARAGRAPH_TIGHT: no spacing between the paragraphs before and after it
     * - LIST_ITEM (+ LIST_LEVEL per level) in a paragraph: a hanging indent for the bullet / number
     */
    protected static function _splitParagraph(string $attributes, string $content): string
    {
        $properties = '';
        if (preg_match('/^\s*(?:<w:pPr>.*?<\/w:pPr>|<w:pPr\/>)/s', $content, $m)) {
            $properties = $m[0];
            $content = substr($content, strlen($m[0]));
        }
        // the section properties belong to the last paragraph, the ids of a paragraph are unique
        $splitProperties = preg_replace('/<w:sectPr\b.*?<\/w:sectPr>/s', '', $properties);
        $otherAttributes = preg_replace('/\s(?:w14:paraId|w14:textId)="[^"]*"/', '', $attributes);

        // the parts and the markers between them: part, marker, part, ...
        $parts = preg_split(
            '/([' . self::PARAGRAPH . self::PARAGRAPH_TIGHT . '])/u',
            $content,
            -1,
            PREG_SPLIT_DELIM_CAPTURE
        );
        $result = '';
        for ($i = 0; $i < count($parts); $i += 2) {
            $part = $parts[$i];
            $before = $parts[$i - 1] ?? null;
            $after = $parts[$i + 1] ?? null;

            $partProperties = null === $after ? $properties : $splitProperties;
            if (self::PARAGRAPH === $after) {
                $partProperties = self::_withSpacing($partProperties, 'after', self::PARAGRAPH_SPACING_AFTER, true);
            } elseif (self::PARAGRAPH_TIGHT === $after) {
                $partProperties = self::_withSpacing($partProperties, 'after', 0);
            }
            if (self::PARAGRAPH_TIGHT === $before) {
                $partProperties = self::_withSpacing($partProperties, 'before', 0);
            }
            if (preg_match('/' . self::LIST_ITEM . '(' . self::LIST_LEVEL . '*)/u', $part, $m)) {
                $partProperties = self::_withListIndent($partProperties, mb_strlen($m[1]));
                $part = str_replace([self::LIST_ITEM, self::LIST_LEVEL], '', $part);
            }

            $result .= '<w:p' . (0 === $i ? $attributes : $otherAttributes) . '>' . $partProperties . $part . '</w:p>';
        }
        return $result;
    }

    /**
     * the paragraph properties with a spacing before / after ($side) - with $keep, a spacing > 0 they have stays
     */
    protected static function _withSpacing(string $properties, string $side, int $value, bool $keep = false): string
    {
        $spacing = ' w:' . $side . '="' . $value . '"';
        // NOTE: w:spacing in the run properties (w:rPr) is the character spacing
        if (preg_match('/<w:spacing\b[^>]*?\/?>/', self::_paragraphPart($properties), $m, PREG_OFFSET_CAPTURE)) {
            if ($keep && preg_match('/\sw:' . $side . '="([1-9]\d*)"/', $m[0][0])) {
                return $properties;
            }
            // auto spacing and the spacing in lines would win over the value
            $element = preg_replace('/\sw:' . $side . '(?:Autospacing|Lines)?="[^"]*"/', '', $m[0][0]);
            $element = preg_replace('/^<w:spacing/', '<w:spacing' . $spacing, $element);
            return substr_replace($properties, $element, $m[0][1], strlen($m[0][0]));
        }
        return self::_insertProperty($properties, '<w:spacing' . $spacing . '/>', self::PPR_AFTER_SPACING);
    }

    /**
     * the paragraph properties of a list item: a hanging indent per level (in addition to the indent of the template
     * paragraph) and a tab stop at the text, for renderers that don't stop at the hanging indent
     */
    protected static function _withListIndent(string $properties, int $level): string
    {
        $left = 0;
        $right = '';
        if (preg_match('/<w:ind\b[^>]*?\/?>/', self::_paragraphPart($properties), $m, PREG_OFFSET_CAPTURE)) {
            if (preg_match('/\sw:(?:left|start)="(-?\d+)"/', $m[0][0], $leftMatch)) {
                $left = (int)$leftMatch[1];
            }
            if (preg_match('/\sw:(right|end)="(-?\d+)"/', $m[0][0], $rightMatch)) {
                $right = ' w:' . $rightMatch[1] . '="' . $rightMatch[2] . '"';
            }
            $properties = substr_replace($properties, '', $m[0][1], strlen($m[0][0]));
        }
        $text = $left + ($level + 1) * self::LIST_INDENT;

        $tab = '<w:tab w:val="left" w:pos="' . $text . '"/>';
        if (preg_match('/<w:tabs\s*\/>|<w:tabs>/', self::_paragraphPart($properties), $m, PREG_OFFSET_CAPTURE)) {
            // the tab stops of the template paragraph stay, an empty <w:tabs/> gets its end tag
            $tabs = '<w:tabs>' . $tab . (str_ends_with($m[0][0], '/>') ? '</w:tabs>' : '');
            $properties = substr_replace($properties, $tabs, $m[0][1], strlen($m[0][0]));
        } else {
            $properties = self::_insertProperty($properties, '<w:tabs>' . $tab . '</w:tabs>', self::PPR_AFTER_TABS);
        }
        return self::_insertProperty(
            $properties,
            '<w:ind w:left="' . $text . '"' . $right . ' w:hanging="' . self::LIST_INDENT . '"/>',
            self::PPR_AFTER_IND
        );
    }

    /**
     * the paragraph properties without the run properties (w:rPr) of the paragraph mark
     */
    protected static function _paragraphPart(string $properties): string
    {
        $rPrPos = strpos($properties, '<w:rPr');
        return false === $rPrPos ? $properties : substr($properties, 0, $rPrPos);
    }

    /**
     * a new element in the paragraph properties, in schema order: before the first of the elements that follow it
     * ($followers), w:pPr if there is none
     */
    protected static function _insertProperty(string $properties, string $element, array $followers): string
    {
        if ('' === $properties || preg_match('/^\s*<w:pPr\/>$/', $properties)) {
            return '<w:pPr>' . $element . '</w:pPr>';
        }
        $names = implode('|', array_map(fn(string $name) => preg_quote($name, '/'), $followers));
        if (preg_match('/<(?:' . $names . ')[\s\/>]/', $properties, $m, PREG_OFFSET_CAPTURE)) {
            return substr_replace($properties, $element, $m[0][1], 0);
        }
        return preg_replace('/<\/w:pPr>$/', $element . '</w:pPr>', $properties);
    }

    protected static function _splitRun(string $attributes, string $content): string
    {
        $runProperties = '';
        if (preg_match('/^\s*(?:<w:rPr>(.*?)<\/w:rPr>|<w:rPr\/>)/s', $content, $m)) {
            $runProperties = $m[1] ?? '';
            $content = substr($content, strlen($m[0]));
        }

        $pieces = [];
        $state = ['b' => 0, 'i' => 0, 'u' => 0, 's' => 0, 'h1' => 0, 'h2' => 0];
        $current = '';
        $flush = function () use (&$pieces, &$current, &$state) {
            if ('' !== $current) {
                $pieces[] = [$state, $current];
                $current = '';
            }
        };
        $toggles = [
            self::BOLD_ON => ['b', 1], self::BOLD_OFF => ['b', -1],
            self::ITALIC_ON => ['i', 1], self::ITALIC_OFF => ['i', -1],
            self::UNDERLINE_ON => ['u', 1], self::UNDERLINE_OFF => ['u', -1],
            self::STRIKE_ON => ['s', 1], self::STRIKE_OFF => ['s', -1],
            self::HEADING1_ON => ['h1', 1], self::HEADING1_OFF => ['h1', -1],
            self::HEADING2_ON => ['h2', 1], self::HEADING2_OFF => ['h2', -1],
        ];

        $parts = preg_split(
            '/(<w:t(?:\s[^>]*)?>.*?<\/w:t>|<w:t(?:\s[^>]*)?\/>)/s',
            $content,
            -1,
            PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY
        );
        foreach ($parts as $part) {
            if (!str_starts_with($part, '<w:t') || preg_match('/^<w:tab\b/', $part)) {
                // w:br, w:tab and everything else stay where they are
                $current .= $part;
                continue;
            }
            if (!preg_match('/^<w:t(?:\s[^>]*)?>(.*)<\/w:t>$/s', $part, $m)) {
                continue; // empty <w:t/>
            }
            $segments = preg_split(
                '/(' . self::MARKER_CLASS . ')/u',
                $m[1],
                -1,
                PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY
            );
            foreach ($segments as $segment) {
                if (isset($toggles[$segment])) {
                    $flush();
                    [$key, $delta] = $toggles[$segment];
                    $state[$key] = max(0, $state[$key] + $delta);
                } elseif (in_array($segment, self::PARAGRAPH_MARKERS, true)) {
                    // between the runs, the paragraph is split / indented there (applyMarkers())
                    $flush();
                    $pieces[] = [null, $segment];
                } elseif (self::TAB === $segment) {
                    $current .= '<w:tab/>';
                } else {
                    $current .= '<w:t xml:space="preserve">' . $segment . '</w:t>';
                }
            }
        }
        $flush();

        $result = '';
        foreach ($pieces as [$pieceState, $pieceXml]) {
            $result .= null === $pieceState ? $pieceXml : '<w:r' . $attributes . '>'
                . self::_runProperties($runProperties, $pieceState) . $pieceXml . '</w:r>';
        }
        return $result;
    }

    /**
     * the run properties of the template run plus the formatting, in schema order
     */
    protected static function _runProperties(string $base, array $state): string
    {
        $add = [];
        foreach (self::HEADING_SIZES as $heading => [$factor, $defaultSize]) {
            if ($state[$heading] > 0) {
                $size = preg_match('/<w:sz w:val="(\d+)"/', $base, $m)
                    ? (int)round((int)$m[1] * $factor) : $defaultSize;
                $add['w:b'] = '<w:b/>';
                $add['w:sz'] = '<w:sz w:val="' . $size . '"/>';
                $add['w:szCs'] = '<w:szCs w:val="' . $size . '"/>';
                break;
            }
        }
        if ($state['b'] > 0) {
            $add['w:b'] = '<w:b/>';
        }
        if ($state['i'] > 0) {
            $add['w:i'] = '<w:i/>';
        }
        if ($state['s'] > 0) {
            $add['w:strike'] = '<w:strike/>';
        }
        if ($state['u'] > 0) {
            $add['w:u'] = '<w:u w:val="single"/>';
        }
        if (empty($add)) {
            return '' === $base ? '' : '<w:rPr>' . $base . '</w:rPr>';
        }

        preg_match_all('/<(\w+:\w+)\b[^>]*?(?:\/>|>.*?<\/\1>)/s', $base, $matches, PREG_SET_ORDER);
        $elements = [];
        foreach ($matches as $m) {
            if (!isset($add[$m[1]])) {
                $elements[] = [$m[1], $m[0]];
            }
        }
        foreach ($add as $name => $element) {
            $elements[] = [$name, $element];
        }
        $order = array_flip(self::RPR_ORDER);
        $index = fn(string $name) => 'w:rPrChange' === $name ? 2000 : ($order[$name] ?? 1000);
        usort($elements, fn($a, $b) => $index($a[0]) <=> $index($b[0]));

        return '<w:rPr>' . implode('', array_column($elements, 1)) . '</w:rPr>';
    }
}
