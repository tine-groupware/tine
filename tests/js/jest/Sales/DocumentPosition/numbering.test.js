import { parseNumber, formatNumber, standardNumbers, getAutoRanges, renumber, hasSubPositions } from 'Sales/DocumentPosition/numbering'

// positions from [id, pos_number, grouping, parent_id]
const P = (rows) => rows.map(([id, pos_number, grouping, parent_id]) => ({ id, pos_number, grouping, parent_id }))
// numbers after the change: autoRanges of the positions before the change, the positions after it
const after = (before, changed, moved = []) => {
    const result = renumber(changed, getAutoRanges(before), new Set(moved))
    return changed.map((p) => [p.id, result.has(p.id) ? result.get(p.id) : (p.pos_number ?? '')])
}

describe('Sales position numbering', () => {
    test('parse and format numbers', () => {
        expect(parseNumber('12')).toEqual({ prefix: '', counter: 12, letter: false })
        expect(parseNumber('A 5')).toEqual({ prefix: 'A ', counter: 5, letter: false })
        expect(parseNumber('A1.2')).toEqual({ prefix: 'A1.', counter: 2, letter: false })
        expect(parseNumber('3.10')).toEqual({ prefix: '3.', counter: 10, letter: false })
        expect(parseNumber('B')).toEqual({ prefix: '', counter: 2, letter: true, lower: false })
        expect(parseNumber('A1.c')).toEqual({ prefix: 'A1.', counter: 3, letter: true, lower: true })
        expect(parseNumber('IV')).toBeNull()
        expect(parseNumber('')).toBeNull()
        expect(parseNumber(null)).toBeNull()
        expect(formatNumber({ prefix: 'A1.', counter: 3, letter: false })).toBe('A1.3')
        expect(formatNumber({ prefix: '', counter: 3, letter: true, lower: false })).toBe('C')
        expect(formatNumber({ prefix: '', counter: 27, letter: true })).toBeNull()
    })

    test('standard scheme: per grouping and parent', () => {
        const numbers = standardNumbers(P([
            ['a', null, '', null], ['b', null, '', null], ['b1', null, '', 'b'], ['b2', null, '', 'b'],
            ['g1', null, 'Hardware', null], ['g2', null, 'Hardware', null],
        ]))
        expect([...numbers.values()]).toEqual(['1', '2', '2.1', '2.2', 'Hard 1', 'Hard 2'])
    })

    test('automatic ranges are numbered 1, 2, 3, ...', () => {
        const auto = getAutoRanges(P([['a', '1'], ['b', '2'], ['c', 'A1'], ['d', 'A2'], ['e', '5'], ['f', 'B1'], ['g', 'B3']]))
        // "1, 2, 5" isn't automatic (gap), "B1, B3" neither, "A1, A2" is
        expect(auto.size).toBe(1)
        expect([...auto][0]).toContain('\u0000A\u0000D')
    })

    test('standard numbering: add, move and remove renumber', () => {
        const before = P([['a', '1'], ['b', '2'], ['c', '3']])
        // added at the end / in between
        expect(after(before, P([['a', '1'], ['b', '2'], ['c', '3'], ['n', null]]))).toEqual([['a', '1'], ['b', '2'], ['c', '3'], ['n', '4']])
        expect(after(before, P([['a', '1'], ['n', null], ['b', '2'], ['c', '3']]))).toEqual([['a', '1'], ['n', '2'], ['b', '3'], ['c', '4']])
        // moved to the top
        expect(after(before, P([['c', '3'], ['a', '1'], ['b', '2']]), ['c'])).toEqual([['c', '1'], ['a', '2'], ['b', '3']])
        // removed
        expect(after(before, P([['a', '1'], ['c', '3']]))).toEqual([['a', '1'], ['c', '2']])
    })

    test('own numbering (partial follow-up document) stays, new positions get the next number', () => {
        const before = P([['a', '1'], ['c', '3'], ['d', '4']])
        expect(after(before, P([['a', '1'], ['c', '3'], ['d', '4'], ['n', null]]))).toEqual([['a', '1'], ['c', '3'], ['d', '4'], ['n', '5']])
        // moved: numbers stay
        expect(after(before, P([['d', '4'], ['a', '1'], ['c', '3']]), ['d'])).toEqual([['d', '4'], ['a', '1'], ['c', '3']])
        // the next number is taken (between 3 and 4): no number, the user sets it
        expect(after(before, P([['a', '1'], ['c', '3'], ['n', null], ['d', '4']]))).toEqual([['a', '1'], ['c', '3'], ['n', ''], ['d', '4']])
        // after the first: 2 is free
        expect(after(before, P([['a', '1'], ['n', null], ['c', '3'], ['d', '4']]))).toEqual([['a', '1'], ['n', '2'], ['c', '3'], ['d', '4']])
    })

    test('positions added at the end (e.g. read from a file) get the next numbers', () => {
        const added = P([['n1', null], ['n2', null]])
        const auto = P([['a', '1'], ['b', '2']])
        expect(after(auto, auto.concat(added))).toEqual([['a', '1'], ['b', '2'], ['n1', '3'], ['n2', '4']])
        const own = P([['a', '1'], ['b', '3'], ['c', '4']])
        expect(after(own, own.concat(added)))
            .toEqual([['a', '1'], ['b', '3'], ['c', '4'], ['n1', '5'], ['n2', '6']])
        const prefixed = P([['a', 'A1'], ['b', 'A2']])
        expect(after(prefixed, prefixed.concat(added))).toEqual([['a', 'A1'], ['b', 'A2'], ['n1', 'A3'], ['n2', 'A4']])
        expect(after([], added)).toEqual([['n1', '1'], ['n2', '2']])
    })

    test('prefixes are ranges: A, A1, A2, B, ... C3 moved between A1 and A2', () => {
        const before = P([['A', 'A'], ['a1', 'A1'], ['a2', 'A2'], ['B', 'B'], ['b1', 'B1'], ['C', 'C'], ['c1', 'C1'], ['c2', 'C2'], ['c3', 'C3']])
        expect(after(before, P([['A', 'A'], ['a1', 'A1'], ['c3', 'C3'], ['a2', 'A2'], ['B', 'B'], ['b1', 'B1'], ['C', 'C'], ['c1', 'C1'], ['c2', 'C2']]), ['c3']))
            .toEqual([['A', 'A'], ['a1', 'A1'], ['c3', 'A2'], ['a2', 'A3'], ['B', 'B'], ['b1', 'B1'], ['C', 'C'], ['c1', 'C1'], ['c2', 'C2']])
        // a new position at the end of A
        expect(after(before, P([['A', 'A'], ['a1', 'A1'], ['a2', 'A2'], ['n', null], ['B', 'B'], ['b1', 'B1'], ['C', 'C'], ['c1', 'C1'], ['c2', 'C2'], ['c3', 'C3']])))
            .toEqual([['A', 'A'], ['a1', 'A1'], ['a2', 'A2'], ['n', 'A3'], ['B', 'B'], ['b1', 'B1'], ['C', 'C'], ['c1', 'C1'], ['c2', 'C2'], ['c3', 'C3']])
        // C2 moved to the top (no range of digits there): it stays a C, the range is numbered in its order
        expect(after(before, P([['c2', 'C2'], ['A', 'A'], ['a1', 'A1'], ['a2', 'A2'], ['B', 'B'], ['b1', 'B1'], ['C', 'C'], ['c1', 'C1'], ['c3', 'C3']]), ['c2']))
            .toEqual([['c2', 'C1'], ['A', 'A'], ['a1', 'A1'], ['a2', 'A2'], ['B', 'B'], ['b1', 'B1'], ['C', 'C'], ['c1', 'C2'], ['c3', 'C3']])
        // C3 moved directly below B1: it joins B
        expect(after(before, P([['A', 'A'], ['a1', 'A1'], ['a2', 'A2'], ['B', 'B'], ['b1', 'B1'], ['c3', 'C3'], ['C', 'C'], ['c1', 'C1'], ['c2', 'C2']]), ['c3'])[5])
            .toEqual(['c3', 'B2'])
    })

    test('deeper schemes: A1.1, A1.2, ...', () => {
        const before = P([['x', 'A1.1'], ['y', 'A1.2']])
        expect(after(before, P([['x', 'A1.1'], ['y', 'A1.2'], ['n', null]]))).toEqual([['x', 'A1.1'], ['y', 'A1.2'], ['n', 'A1.3']])
        expect(after(before, P([['y', 'A1.2'], ['x', 'A1.1']]), ['y'])).toEqual([['y', 'A1.1'], ['x', 'A1.2']])
    })

    test('sub positions follow their parent, a new grouping starts the standard scheme', () => {
        const before = P([['a', '1'], ['b', '2'], ['b1', '2.1', '', 'b'], ['b2', '2.2', '', 'b']])
        expect(after(before, P([['b', '2'], ['b1', '2.1', '', 'b'], ['b2', '2.2', '', 'b'], ['a', '1']]), ['b']))
            .toEqual([['b', '1'], ['b1', '1.1'], ['b2', '1.2'], ['a', '2']])
        expect(after(before, P([['a', '1'], ['b', '2'], ['b1', '2.1', '', 'b'], ['b2', '2.2', '', 'b'], ['n', null, 'Services']])))
            .toEqual([['a', '1'], ['b', '2'], ['b1', '2.1'], ['b2', '2.2'], ['n', 'Serv 1']])
    })

    test('a new document is numbered with the standard scheme', () => {
        expect(after([], P([['a', null], ['b', null]]))).toEqual([['a', '1'], ['b', '2']])
    })

    test('a number removed on purpose stays empty and is not counted', () => {
        // h: heading entered as a normal position, its number removed by the user
        const noNumber = (positions, ids) => positions.map((p) => ({ ...p, noNumber: ids.includes(p.id) }))
        const before = noNumber(P([['a', '1'], ['h', ''], ['b', '2'], ['c', '3']]), ['h'])
        // added, moved, removed: h stays empty, the others are numbered around it
        expect(after(before, noNumber(P([['a', '1'], ['h', ''], ['b', '2'], ['c', '3'], ['n', null]]), ['h'])))
            .toEqual([['a', '1'], ['h', ''], ['b', '2'], ['c', '3'], ['n', '4']])
        expect(after(before, noNumber(P([['h', ''], ['a', '1'], ['b', '2'], ['c', '3']]), ['h']), ['h']))
            .toEqual([['h', ''], ['a', '1'], ['b', '2'], ['c', '3']])
        expect(after(before, noNumber(P([['a', '1'], ['h', ''], ['c', '3']]), ['h'])))
            .toEqual([['a', '1'], ['h', ''], ['c', '2']])
        // a new position below it gets the number after the position above h
        expect(after(before, noNumber(P([['a', '1'], ['h', ''], ['n', null], ['b', '2'], ['c', '3']]), ['h'])))
            .toEqual([['a', '1'], ['h', ''], ['n', '2'], ['b', '3'], ['c', '4']])
        // the number removed in an automatic range (1, 2, 3): the gap is closed like for a removed position
        expect(after(P([['a', '1'], ['h', '2'], ['b', '3']]), noNumber(P([['a', '1'], ['h', ''], ['b', '3']]), ['h'])))
            .toEqual([['a', '1'], ['h', ''], ['b', '2']])
        // without noNumber an empty number is a new position (added in the dialog, not saved yet)
        expect(after(before, P([['a', '1'], ['h', ''], ['b', '2'], ['c', '3']])))
            .toEqual([['a', '1'], ['h', '2'], ['b', '3'], ['c', '4']])

        // standard scheme ("Renumber Positions"): not counted either, its sub positions have no prefix
        const numbers = standardNumbers(noNumber(P([
            ['h', 'X', '', null], ['a', null, '', null], ['s', null, '', null], ['s1', null, '', 's'],
            ['h2', null, '', null], ['s2', null, '', 'h2'], ['b', null, '', null],
        ]), ['h', 'h2']))
        expect([...numbers.entries()]).toEqual([['h', ''], ['a', '1'], ['s', '2'], ['s1', '2.1'], ['h2', ''], ['s2', '1'], ['b', '3']])
    })

    test('sub positions: by parent or numbered below the number of the position', () => {
        const positions = P([['h', ''], ['a', '1'], ['s', '2'], ['s1', '2.1'], ['p', '3'], ['p1', null, '', 'p'], ['k', '11'], ['n', null]])
        expect(hasSubPositions(positions, 's')).toBe(true)
        expect(hasSubPositions(positions, 'p')).toBe(true)
        expect(hasSubPositions(positions, 'a')).toBe(false)
        // "1" has no sub positions in "11.1" or "1."
        expect(hasSubPositions(P([['a', '1'], ['b', '11.1'], ['c', '1.']]), 'a')).toBe(false)
        // a position without number (e.g. a heading changed to a product) has none by number
        expect(hasSubPositions(positions, 'h')).toBe(false)
        expect(hasSubPositions(positions, 'n')).toBe(false)
    })
})
