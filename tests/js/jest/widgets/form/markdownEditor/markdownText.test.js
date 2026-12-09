import { escapeText, normalizeMarkdown } from 'widgets/form/markdownEditor/markdownText';

describe('markdownText', () => {
    describe('escapeText', () => {
        test.each([
            ['plain text', 'plain text'],
            ['markdown characters of inline formats', '2 * 3, snake_case, [x](y), ~a~, `c`, a\\b',
                '2 \\* 3, snake\\_case, \\[x\\](y), \\~a\\~, \\`c\\`, a\\\\b'],
            ['no html: < escaped', '<b>no html</b>', '\\<b>no html\\</b>'],
            ['& as it is', 'Tom & Jerry', 'Tom & Jerry'],
            ['& before an entity escaped', '&amp; &nbsp; &#160; a&b;', '\\&amp; \\&nbsp; \\&#160; a\\&b;'],
            ['> as it is', 'a > b', 'a > b'],
            ['> at the start: no quote', '> no quote', '\\> no quote'],
            ['> at the start after spaces', '  > no quote', '  \\> no quote'],
        ])('%s', (name, text, expected = text) => {
            expect(escapeText(text)).toBe(expected);
        });
    });

    describe('normalizeMarkdown', () => {
        test.each([
            ['empty paragraph: non-breaking space', 'a\n\n&nbsp;\n\nb', 'a\n\n\u00a0\n\nb'],
            ['empty list item: non-breaking space', '- a\n- &nbsp;\n  1. &nbsp;\n- b', '- a\n- \u00a0\n  1. \u00a0\n- b'],
            ['&nbsp; in text stays', 'a&nbsp;b', 'a&nbsp;b'],
            // also empty lines at the end
            ['whitespace at the end', 'a\n\n&nbsp;\n', 'a'],
        ])('%s', (name, markdown, expected) => {
            expect(normalizeMarkdown(markdown)).toBe(expected);
        });
    });
});
