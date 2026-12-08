import { parseIds, diffIds, parseChanges } from "widgets/tags/tagHistory";

const actions = { added: 'hinzugefügt', removed: 'entfernt', modified: 'geändert' };

describe('widgets/tags/tagHistory parseIds', () => {
    it('parses the ids of the tags', () => {
        expect(parseIds(' 0: 6a019e6b80e1 1: b43cb13d0ce1')).toEqual(['6a019e6b80e1', 'b43cb13d0ce1']);
        expect(parseIds(' 0: 6a019e6b80e1 ')).toEqual(['6a019e6b80e1']);
    });

    it('is an empty list without tags', () => {
        expect(parseIds('')).toEqual([]);
        expect(parseIds(' ')).toEqual([]);
        expect(parseIds(null)).toEqual([]);
    });

    it('is null for other values', () => {
        expect(parseIds('[]')).toBeNull();
        expect(parseIds(' 0: 6a019e6b80e1 something else')).toBeNull();
    });
});

describe('widgets/tags/tagHistory diffIds', () => {
    it('finds added and removed tags', () => {
        expect(diffIds(['a', 'b'], ['b', 'c'])).toEqual({ added: ['c'], removed: ['a'] });
        expect(diffIds([], ['a'])).toEqual({ added: ['a'], removed: [] });
        expect(diffIds(['a'], [])).toEqual({ added: [], removed: ['a'] });
    });
});

describe('widgets/tags/tagHistory parseChanges', () => {
    it('parses added and removed tags', () => {
        expect(parseChanges('1 hinzugefügt: Grün - 2 entfernt: Rot, Blau (alt)', actions)).toEqual([
            { action: 'added', count: 1, text: 'Grün', names: ['Grün'] },
            { action: 'removed', count: 2, text: 'Rot, Blau (alt)', names: ['Rot', 'Blau (alt)'] },
        ]);
    });

    it('keeps the name of a single tag together', () => {
        expect(parseChanges('1 hinzugefügt: Rot, Grün', actions)).toEqual([
            { action: 'added', count: 1, text: 'Rot, Grün', names: ['Rot, Grün'] },
        ]);
    });

    it('has no names if the names of several tags can not be split', () => {
        expect(parseChanges('2 hinzugefügt: Rot, Gelb, Grün', actions)).toEqual([
            { action: 'added', count: 2, text: 'Rot, Gelb, Grün', names: null },
        ]);
    });

    it('splits only at the next change', () => {
        expect(parseChanges('1 hinzugefügt: A - B', actions)).toEqual([
            { action: 'added', count: 1, text: 'A - B', names: ['A - B'] },
        ]);
    });

    it('is null for other values', () => {
        expect(parseChanges(' -> 0: 6a019e6b80e1', actions)).toBeNull();
        expect(parseChanges('1 added: Grün', actions)).toBeNull();
        expect(parseChanges('', actions)).toBeNull();
    });
});
