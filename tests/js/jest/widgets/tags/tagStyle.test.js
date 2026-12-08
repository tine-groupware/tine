import { compact, rowTint } from "widgets/tags/tagStyle";

describe('widgets/tags/tagStyle compact', () => {
    it('is empty without tags', () => {
        expect(compact([])).toBe('');
        expect(compact(null)).toBe('');
    });

    it('is empty for values which are no list of tags', () => {
        // e.g. the history passes the old / new value of a change as string
        expect(compact(' 0: 6a019e6b80e1fb61aa1e2257ba186eaa44a5d04b')).toBe('');
        expect(compact({ name: 'tag' })).toBe('');
    });
});

describe('widgets/tags/tagStyle rowTint', () => {
    it('is empty without tags', () => {
        expect(rowTint([])).toBe('');
        expect(rowTint(null)).toBe('');
        expect(rowTint('0: 6a019e6b80e1fb61aa1e2257ba186eaa44a5d04b')).toBe('');
    });

    it('uses one color for one tag', () => {
        expect(rowTint([{ id: '1', color: '#ff0000' }]))
            .toBe('linear-gradient(to right, color-mix(in srgb, #ff0000 14%, transparent), color-mix(in srgb, #ff0000 14%, transparent))');
    });

    it('uses n colors for n tags (in order)', () => {
        const tint = rowTint([{ id: '1', color: '#ff0000' }, { id: '2', color: '00ff00' }, { id: '3', color: '#0000ff' }], 20);
        expect(tint).toBe('linear-gradient(to right, color-mix(in srgb, #ff0000 20%, transparent), '
            + 'color-mix(in srgb, #00ff00 20%, transparent), color-mix(in srgb, #0000ff 20%, transparent))');
    });

    it('does not inject invalid colors', () => {
        expect(rowTint([{ id: '1', color: 'red;background:url(x)' }])).not.toContain('url');
    });
});
