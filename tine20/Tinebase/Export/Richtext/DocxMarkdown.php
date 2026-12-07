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
 * Supported - and only these: bullet lists ("- ", "* ", "+ ", indented for sub items), bold (**text**, __text__),
 * italic (*text*, _text_), underlined (<u>text</u>, like the web client renders it) and strikethrough (~~text~~).
 * Everything else stays text as it is.
 *
 * Two steps, because the twig output of the docx exports gets escaped (json / html, htmlspecialchars) and a
 * placeholder sits inside a run of the template, whose formatting (font, size ...) has to be kept:
 * 1. toMarkedText(): the twig function returns the text with markers (characters of the unicode private use area,
 *    they survive the escaping) for the formatting, bullets as "•" + tab, line breaks as "\n" (the exports turn them
 *    into <w:br/>)
 * 2. applyMarkers(): after the export, the runs that contain markers are split into runs with the formatting added
 *    to the run properties of the template run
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

    public const BULLET = "\u{2022}";

    protected const MARKER_REGEX = '/[\x{E8F0}-\x{E8F8}]/u';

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
    public static function toMarkedText(string $markdown): string
    {
        $markdown = preg_replace(self::MARKER_REGEX, '', str_replace(["\r\n", "\r"], "\n", $markdown));

        $blocks = [];
        $gap = false;
        foreach (explode("\n", $markdown) as $line) {
            $line = rtrim($line);
            if ('' === $line) {
                $gap = !empty($blocks);
                continue;
            }
            $last = array_key_last($blocks);
            if (preg_match('/^( *)[-*+][ \t]+(.*)$/', $line, $m)) {
                $blocks[] = ['item' => true, 'level' => intdiv(strlen($m[1]), 2), 'text' => $m[2], 'gap' => $gap];
            } elseif (!$gap && null !== $last) {
                // line break within a paragraph / list item (like the web client: gfm with breaks)
                $blocks[$last]['text'] .= "\n" . ($blocks[$last]['item'] ? ltrim($line) : $line);
            } else {
                $blocks[] = ['item' => false, 'level' => 0, 'text' => $line, 'gap' => $gap];
            }
            $gap = false;
        }

        $result = '';
        foreach ($blocks as $i => $block) {
            if ($i > 0) {
                $result .= $block['gap'] ? "\n\n" : "\n";
            }
            $text = self::_inline($block['text']);
            if ($block['item']) {
                $indent = str_repeat(self::TAB, $block['level']);
                $result .= $indent . self::BULLET . self::TAB
                    . str_replace("\n", "\n" . $indent . self::TAB, $text);
            } else {
                $result .= $text;
            }
        }
        return $result;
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

        // markers that were not inside a run of text
        return preg_replace(self::MARKER_REGEX, '', $xml);
    }

    protected static function _splitRun(string $attributes, string $content): string
    {
        $runProperties = '';
        if (preg_match('/^\s*(?:<w:rPr>(.*?)<\/w:rPr>|<w:rPr\/>)/s', $content, $m)) {
            $runProperties = $m[1] ?? '';
            $content = substr($content, strlen($m[0]));
        }

        $pieces = [];
        $state = ['b' => 0, 'i' => 0, 'u' => 0, 's' => 0];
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
                '/([\x{E8F0}-\x{E8F8}])/u',
                $m[1],
                -1,
                PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY
            );
            foreach ($segments as $segment) {
                if (isset($toggles[$segment])) {
                    $flush();
                    [$key, $delta] = $toggles[$segment];
                    $state[$key] = max(0, $state[$key] + $delta);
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
            $result .= '<w:r' . $attributes . '>' . self::_runProperties($runProperties, $pieceState) . $pieceXml
                . '</w:r>';
        }
        return $result;
    }

    /**
     * the run properties of the template run plus the formatting, in schema order
     */
    protected static function _runProperties(string $base, array $state): string
    {
        $add = [];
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
