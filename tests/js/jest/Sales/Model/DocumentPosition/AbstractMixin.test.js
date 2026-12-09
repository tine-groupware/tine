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

    test('clearPrice empties the price, not the quantity', () => {
        const position = new Position({ type: 'PRODUCT', ...productValues })
        position.clearPrice()
        expect(position.data.quantity).toBe(1)
        expect(Position.priceFields.map((fieldName) => position.data[fieldName])).toEqual(Position.priceFields.map(() => null))
    })
})
