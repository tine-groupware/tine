import AbstractMixin from 'Sales/Model/DocumentPosition/AbstractMixin'

// NOTE: the mixin of the documents registers itself in the Tine namespace (globals) - only its toFixed is used here
jest.mock('Sales/Model/Document/AbstractMixin', () => ({
    __esModule: true,
    default: { statics: { toFixed: (number) => Math.round(number * 100) / 100 } }
}))

// a document position with the mixin, without the record class of tine (no globals)
class Position {
    constructor(data) { this.data = { ...data } }
    get(fieldName) { return this.data[fieldName] }
    set(fieldName, value) { this.data[fieldName] = value }
}
Object.assign(Position.prototype, AbstractMixin)
Object.assign(Position, AbstractMixin.statics)

// the values a product position leaves when its type is changed in the position dialog
const productValues = {
    quantity: 1, unit: { id: 'H87' }, unit_price_type: 'net', unit_price: 0, position_price: 0, position_discount_type: 'SUM',
    position_discount_sum: 0, position_discount_percentage: 0, net_price: 0, sales_tax_rate: 19, sales_tax: 0, gross_price: 0
}

describe('Sales document position prices', () => {
    test.each(['HEADING', 'TEXT', 'PAGEBREAK'])('a %s has no quantity, unit and prices', (type) => {
        const position = new Position({ type, title: 'Chapter 1', pos_number: '3', ...productValues })
        position.computePrice()
        expect(position.data).toEqual({
            type, title: 'Chapter 1', pos_number: '3', quantity: null, unit: null, unit_price_type: null, unit_price: null,
            position_price: null, position_discount_type: null, position_discount_sum: null, position_discount_percentage: null,
            net_price: null, sales_tax_rate: null, sales_tax: null, gross_price: null
        })
    })

    test('a position without type (the add row) is left as it is', () => {
        const position = new Position({ title: '' })
        position.computePrice()
        expect(position.data).toEqual({ title: '' })
    })

    test.each([
        ['net', 100, 19, 'gross', 119],
        ['gross', 119, 19, 'net', 100],
        ['net', 10, 7, 'gross', 10.7],
        ['gross', 9.99, 19, 'net', 8.39],
        ['net', 100, 0, 'gross', 100],
        ['net', 100, 19, 'net', 100],
    ])('the unit price %s %p with %p%% tax rate is %s %p', (type, unitPrice, taxRate, priceType, expected) => {
        const position = new Position({ type: 'PRODUCT', ...productValues, unit_price_type: type, unit_price: unitPrice, sales_tax_rate: taxRate })
        expect(position.getUnitPriceOfType(priceType)).toBe(expected)
    })

    test('a position without unit price (e.g. a part of a bundle) has none in the other price type either', () => {
        const position = new Position({ type: 'PRODUCT', ...productValues, unit_price: null })
        expect(position.getUnitPriceOfType('gross')).toBeNull()
    })

    test('convertPriceType converts the unit price and computes the prices again', () => {
        const position = new Position({ type: 'PRODUCT', ...productValues, quantity: 2, unit_price: 100 })
        position.computePrice()
        position.convertPriceType('gross')
        expect(position.data).toMatchObject({
            unit_price_type: 'gross', unit_price: 119, position_price: 238, net_price: 200, sales_tax: 38, gross_price: 238
        })
        position.convertPriceType('net')
        expect(position.data).toMatchObject({
            unit_price_type: 'net', unit_price: 100, position_price: 200, net_price: 200, sales_tax: 38, gross_price: 238
        })
    })

    test('clearPrice empties the price, not the quantity', () => {
        const position = new Position({ type: 'PRODUCT', ...productValues })
        position.clearPrice()
        expect(position.data.quantity).toBe(1)
        expect(Position.priceFields.map((fieldName) => position.data[fieldName])).toEqual(Position.priceFields.map(() => null))
    })
})
