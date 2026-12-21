import { isEmptyValue, isSameValue, getUnsavedChanges } from 'widgets/dialog/unsavedChanges'

describe('unsavedChanges', () => {
  test('empty values', () => {
    expect([null, undefined, '', [], {}].map(isEmptyValue)).toEqual([true, true, true, true, true])
    expect([0, false, '0', ' ', [null], { id: null }].map(isEmptyValue)).toEqual([false, false, false, false, false, false])
  })

  test('empty values in another representation are the same', () => {
    expect(isSameValue('', undefined)).toBe(true)
    expect(isSameValue(null, '')).toBe(true)
    expect(isSameValue([], null)).toBe(true)
    expect(isSameValue({}, undefined)).toBe(true)
  })

  test('a record and its id are the same', () => {
    const container = { id: 'c1', name: 'Internal Contacts', account_grants: { editGrant: true } }
    expect(isSameValue('c1', container)).toBe(true)
    expect(isSameValue(container, 'c1')).toBe(true)
    expect(isSameValue(5, { id: 5 })).toBe(true)
    // accounts have the accountId as id
    expect(isSameValue('a1', { accountId: 'a1', accountDisplayName: 'Admin' })).toBe(true)
  })

  test('real changes', () => {
    // a number is no empty value: 0 instead of nothing is a change (e.g. an empty money field gives 0)
    expect(isSameValue(null, 0)).toBe(false)
    expect(isSameValue(0, '')).toBe(false)
    expect(isSameValue(false, null)).toBe(false)
    expect(isSameValue(null, 'unit1')).toBe(false)
    expect(isSameValue('', 'text')).toBe(false)
    expect(isSameValue('c1', { id: 'c2' })).toBe(false)
    expect(isSameValue({ id: 'c1' }, 'c2')).toBe(false)
    expect(isSameValue('c1', { name: 'no id' })).toBe(false)
    expect(isSameValue(null, { id: 'c1' })).toBe(false)
    expect(isSameValue({ id: 'c1' }, null)).toBe(false)
    // both records (or both ids): the record compares them already
    expect(isSameValue({ id: 'c1', name: 'a' }, { id: 'c1', name: 'b' })).toBe(false)
    expect(isSameValue(['a'], 'a')).toBe(false)
  })

  test('only the changes of the user remain', () => {
    const changes = { account_id: undefined, container_id: { id: 'c1' }, unit: 'u1', title: 'new' }
    const modified = { account_id: '', container_id: 'c1', unit: null, title: 'old' }
    expect(getUnsavedChanges(changes, modified)).toEqual({ unit: 'u1', title: 'new' })
    expect(getUnsavedChanges({}, {})).toEqual({})
    expect(getUnsavedChanges(undefined, undefined)).toEqual({})
  })
})
