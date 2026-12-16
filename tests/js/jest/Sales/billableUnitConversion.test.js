import { getConversionFactor } from 'Sales/billableUnitConversion'

// the tables as the server sends them (Sales_Controller_Invoice::getUnitConversionConfig(), json)
const config = {
    billableUnits: {
        hour: ['HUR', 1],
        piece: ['H87', 1],
        'data volume': ['AD', 1],
        'user account': ['H87', 1],
        'domain name registration': ['H87', 1],
        'ssl certificate': ['H87', 1]
    },
    billableUnitsByModel: {
        WebAccounting_Model_StoragePath: { 'data volume': ['4L', 1] },
        WebAccounting_Model_BackupPath: { 'data volume': ['4L', 1] }
    },
    unitOfMeasureGroups: {
        time: { SEC: 1, MIN: 60, HUR: 3600 },
        data: {
            AD: 1,
            '2P': 1e3, '4L': 1e6, E34: 1e9, E35: 1e12, E36: 1e15,
            E64: 2 ** 10, E63: 2 ** 20, E62: 2 ** 30, E61: 2 ** 40, E60: 2 ** 50, E59: 2 ** 60
        },
        piece: { H87: 1, C62: 1 }
    },
    billableUnitPatterns: {
        '^(total|inclusive|exceeding) cpu time in vcpu hour$': 'HUR'
    }
}

describe('Sales billable unit conversion', () => {
    test('data volume in bytes to gigabyte (the volume of ip addresses)', () => {
        // 2.36 GB in bytes
        expect(2360000000 * getConversionFactor(config, 'Data Volume', 'E34', 'WebAccounting_Model_IpAddress')).toBeCloseTo(2.36)
    })

    test('data volume of storage / backup paths is in MB', () => {
        expect(8240 * getConversionFactor(config, 'Data Volume', 'E34', 'WebAccounting_Model_BackupPath')).toBeCloseTo(8.24)
        expect(getConversionFactor(config, 'Data Volume', '4L', 'WebAccounting_Model_StoragePath')).toBe(1)
    })

    test('binary units', () => {
        expect(2 ** 30 * getConversionFactor(config, 'Data Volume', 'E62')).toBe(1)
    })

    test('hours to minutes and vCPU hours', () => {
        expect(getConversionFactor(config, 'hour', 'MIN')).toBe(60)
        expect(getConversionFactor(config, 'total CPU time in vCPU hour', 'HUR')).toBe(1)
    })

    test('pieces', () => {
        expect(getConversionFactor(config, 'SSL Certificate', 'C62')).toBe(1)
    })

    test('not convertible', () => {
        expect(getConversionFactor(config, 'hour', 'E34')).toBeNull()
        expect(getConversionFactor(config, 'MB hour', 'E34')).toBeNull()
    })

    test('nothing to convert without unit of measure or unit', () => {
        expect(getConversionFactor(config, 'Data Volume', null)).toBe(1)
        expect(getConversionFactor(config, '', 'E34')).toBe(1)
    })

    test('the unit is a unit of measure code already', () => {
        expect(getConversionFactor(config, 'min', 'HUR')).toBeCloseTo(1 / 60)
    })
})
