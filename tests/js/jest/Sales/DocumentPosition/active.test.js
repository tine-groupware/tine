import { isActivePosition } from 'Sales/DocumentPosition/active'

describe('Sales position active', () => {
    test('a position is active unless its field active is false', () => {
        // positions without the field (e.g. new ones, saved before the field existed) are active
        expect(isActivePosition({})).toBe(true)
        expect(isActivePosition({ active: null })).toBe(true)
        expect(isActivePosition({ active: true })).toBe(true)
        expect(isActivePosition({ active: 1 })).toBe(true)
        expect(isActivePosition({ active: '1' })).toBe(true)

        expect(isActivePosition({ active: false })).toBe(false)
        expect(isActivePosition({ active: 0 })).toBe(false)
        expect(isActivePosition({ active: '0' })).toBe(false)
    })

    test('the data of a record', () => {
        expect(isActivePosition({ data: { active: false } })).toBe(false)
        expect(isActivePosition({ data: { active: true } })).toBe(true)
        expect(isActivePosition({ data: {} })).toBe(true)
    })
})
