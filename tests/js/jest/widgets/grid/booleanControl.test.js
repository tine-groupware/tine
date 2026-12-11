import { getBooleanControlMode, isChecked, renderBooleanControl, onCellClick } from 'widgets/grid/booleanControl'

describe('booleanControl', () => {
  test('the mode is set by uiconfig.switch of boolean fields only', () => {
    expect(getBooleanControlMode({ type: 'boolean', uiconfig: { switch: true } })).toBe('switch')
    expect(getBooleanControlMode({ type: 'bool', uiconfig: { switch: 1 } })).toBe('switch')
    expect(getBooleanControlMode({ type: 'boolean', uiconfig: { switch: false } })).toBe('checkbox')
    expect(getBooleanControlMode({ type: 'boolean', uiconfig: { switch: '0' } })).toBe('checkbox')

    // without the option grids show yes / no
    expect(getBooleanControlMode({ type: 'boolean' })).toBe(null)
    expect(getBooleanControlMode({ type: 'boolean', uiconfig: { switch: null } })).toBe(null)
    expect(getBooleanControlMode({ type: 'string', uiconfig: { switch: true } })).toBe(null)
    expect(getBooleanControlMode(null)).toBe(null)
  })

  test('values', () => {
    expect([true, 1, '1'].map(isChecked)).toEqual([true, true, true])
    expect([false, 0, '0', '', null, undefined].map(isChecked)).toEqual([false, false, false, false, false, false])
  })

  test('the html of a switch and a checkbox', () => {
    const on = renderBooleanControl(true, 'switch')
    expect(on).toContain('form-check form-switch')
    expect(on).toContain('role="switch"')
    expect(on).toContain(' checked>')

    const off = renderBooleanControl('0', 'checkbox')
    expect(off).not.toContain('form-switch')
    expect(off).toContain('role="checkbox"')
    expect(off).not.toContain('checked')
  })

  describe('a click toggles the value', () => {
    // a minimal grid: column 0 a switch of the field active, column 1 a text
    const getGrid = (data, config = {}, listeners = {}) => {
      const record = {
        data: { ...data },
        get (field) { return this.data[field] },
        set (field, value) { this.data[field] = value }
      }
      const fired = []
      const columns = [{ dataIndex: 'active', booleanControl: 'switch' }, { dataIndex: 'title' }]
      return Object.assign({
        record,
        fired,
        readOnly: false,
        colModel: { getColumnAt: (col) => columns[col] },
        store: { getAt: (row) => row === 0 ? record : undefined },
        stopEditing () { fired.push('stopEditing') },
        fireEvent (name, e) {
          fired.push(name)
          return listeners[name] ? listeners[name](e) : true
        }
      }, config)
    }

    test('toggles with the events of an edit', () => {
      let before = null
      let after = null
      const grid = getGrid({ active: true }, {}, {
        beforeedit: (e) => { before = { field: e.field, value: e.value } },
        afteredit: (e) => { after = { field: e.field, value: e.value, originalValue: e.originalValue } }
      })
      expect(onCellClick(grid, 0, 0)).toBe(true)
      expect(grid.record.data.active).toBe(false)
      expect(grid.fired).toEqual(['beforeedit', 'stopEditing', 'validateedit', 'afteredit'])
      expect(before).toEqual({ field: 'active', value: true })
      expect(after).toEqual({ field: 'active', value: false, originalValue: true })

      expect(onCellClick(grid, 0, 0)).toBe(true)
      expect(grid.record.data.active).toBe(true)
    })

    test('not in other columns, rows, read only grids or the add row', () => {
      const grid = getGrid({ active: true })
      expect(onCellClick(grid, 0, 1)).toBe(false)
      expect(onCellClick(grid, 1, 0)).toBe(false)
      expect(onCellClick(getGrid({ active: true }, { readOnly: true }), 0, 0)).toBe(false)

      const quickadd = getGrid({ active: true })
      quickadd.quickaddRecord = quickadd.record
      expect(onCellClick(quickadd, 0, 0)).toBe(false)
      expect(grid.record.data.active).toBe(true)
      expect(grid.fired).toEqual([])
    })

    test('the grid can prevent it', () => {
      const cancelled = getGrid({ active: false }, {}, { beforeedit: (e) => { e.cancel = true } })
      expect(onCellClick(cancelled, 0, 0)).toBe(false)
      expect(cancelled.record.data.active).toBe(false)

      const invalid = getGrid({ active: false }, {}, { validateedit: () => false })
      expect(onCellClick(invalid, 0, 0)).toBe(false)
      expect(invalid.record.data.active).toBe(false)
      expect(invalid.fired).not.toContain('afteredit')
    })
  })
})
