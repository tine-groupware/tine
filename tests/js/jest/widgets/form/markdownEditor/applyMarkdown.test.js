import { applyMarkdown, applyEdit } from 'widgets/form/markdownEditor/applyMarkdown';

const placeholders = { bold: 'bold text', italic: 'italic text', list: 'List item', link: 'link text' };

/**
 * applies the format and returns the new value and the selected text
 */
const run = (value, start, end, format) => {
    const edit = applyMarkdown(value, start, end, format, placeholders);
    const newValue = applyEdit(value, edit);
    return { value: newValue, selected: newValue.substring(edit.selectionStart, edit.selectionEnd), edit };
};

describe('applyMarkdown', () => {
    describe('bold / italic', () => {
        it('inserts the placeholder without selection and selects it', () => {
            expect(run('foo ', 4, 4, 'bold')).toMatchObject({ value: 'foo **bold text**', selected: 'bold text' });
            expect(run('', 0, 0, 'italic')).toMatchObject({ value: '*italic text*', selected: 'italic text' });
        });

        it('wraps the selection and keeps it selected', () => {
            expect(run('a word here', 2, 6, 'bold')).toMatchObject({ value: 'a **word** here', selected: 'word' });
        });

        it('keeps surrounding whitespace of the selection outside the markers', () => {
            expect(run('a word here', 1, 7, 'italic')).toMatchObject({ value: 'a *word* here', selected: 'word' });
        });

        it('uses the placeholder for a whitespace only selection', () => {
            expect(run('a  b', 1, 3, 'bold').value).toBe('a  **bold text**b');
        });
    });

    describe('link', () => {
        it('inserts a link and selects the url', () => {
            expect(run('', 0, 0, 'link')).toMatchObject({ value: '[link text](https://)', selected: 'https://' });
        });

        it('uses the selection as link text', () => {
            expect(run('see docs now', 4, 8, 'link')).toMatchObject({ value: 'see [docs](https://) now', selected: 'https://' });
        });
    });

    describe('list', () => {
        it('inserts a list item on an empty line and selects the placeholder', () => {
            expect(run('foo\n', 4, 4, 'list')).toMatchObject({ value: 'foo\n- List item', selected: 'List item' });
        });

        it('turns the line with the cursor into a list item instead of inserting mid-line', () => {
            const { value, edit } = run('first\nsecond line', 9, 9, 'list');
            expect(value).toBe('first\n- second line');
            expect(edit.selectionStart).toBe(11);
            expect(edit.selectionEnd).toBe(11);
        });

        it('removes the prefix if the line already is a list item', () => {
            const { value, edit } = run('- item', 4, 4, 'list');
            expect(value).toBe('item');
            expect(edit.selectionStart).toBe(2);
        });

        it('prefixes all non-empty lines touched by the selection', () => {
            const { value, selected } = run('intro\none\n\ntwo', 8, 14, 'list');
            expect(value).toBe('intro\n- one\n\n- two');
            expect(selected).toBe('- one\n\n- two');
        });

        it('removes the prefixes if all selected lines are list items', () => {
            expect(run('- one\n- two', 0, 11, 'list').value).toBe('one\ntwo');
        });
    });

    it('clamps an invalid selection', () => {
        expect(run('abc', 5, 2, 'bold').value).toBe('abc**bold text**');
        expect(run(null, 0, 0, 'bold').value).toBe('**bold text**');
    });

    it('throws for unknown formats', () => {
        expect(() => applyMarkdown('', 0, 0, 'underline')).toThrow('unknown markdown format');
    });
});
