/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * boolean fields as switch or checkbox in grids that edit their records (quickadd / picker grids, e.g. in edit
 * dialogs): the column shows the control instead of "yes" / "no", and a click on it toggles the value - the column has
 * no editor
 *
 * the ui option of the field (modelconfig): uiconfig.switch
 *   - true: a switch - for a state of the record that is turned on / off (active, enabled, visible, ...)
 *   - false: a checkbox - for a choice of several options (e.g. grants), a confirmation / an option of an action,
 *     and nullable fields (a switch has no third state)
 *   - not set: grids show "yes" / "no" as before
 * edit dialogs take the option as it is (Ext.form.Checkbox#switch, default true)
 */

const SWITCH = 'switch'
const CHECKBOX = 'checkbox'

/**
 * @param {Object} fieldDefinition - of the modelconfig
 * @return {String|null} 'switch' / 'checkbox' or null (no control in grids)
 */
const getBooleanControlMode = (fieldDefinition) => {
  if (['bool', 'boolean'].indexOf(fieldDefinition?.type) < 0) return null
  const option = fieldDefinition?.uiconfig?.switch
  if (option === undefined || option === null) return null
  return option && option !== '0' ? SWITCH : CHECKBOX
}

/**
 * a value of a boolean field (like Tine.Tinebase.common.booleanRenderer)
 *
 * @param {*} value
 * @return {Boolean}
 */
const isChecked = (value) => Boolean(value) && value !== '0'

/**
 * the control of a grid cell: a bootstrap switch / checkbox - the click is handled by the grid (see onCellClick), the
 * input doesn't take it
 *
 * @param {*} value
 * @param {String} mode - 'switch' / 'checkbox'
 * @return {String} html
 */
const renderBooleanControl = (value, mode) => {
  const isSwitch = mode === SWITCH
  return `<div class="bootstrap-scope tine-grid-boolean-control">` +
    `<div class="form-check${isSwitch ? ' form-switch' : ''}">` +
    `<input type="checkbox" class="form-check-input" role="${isSwitch ? 'switch' : 'checkbox'}" tabindex="-1"` +
    `${isChecked(value) ? ' checked' : ''}>` +
    `</div></div>`
}

/**
 * cellclick of a grid: toggles the value of a boolean control column, with the events of an edit (beforeedit,
 * validateedit, afteredit), so the grid can prevent it like for its editors
 *
 * NOTE: don't return its result from an event listener - false stops the other listeners of the event
 *
 * @param {Ext.grid.EditorGridPanel} grid
 * @param {Number} row
 * @param {Number} col
 * @return {Boolean} toggled
 */
const onCellClick = (grid, row, col) => {
  const column = grid.colModel.getColumnAt(col)
  if (!column?.booleanControl || grid.readOnly || column.readOnly) return false

  const record = grid.store.getAt(row)
  // the add row of a quickadd grid is no record yet
  if (!record || record === grid.quickaddRecord) return false

  // the event objects of Ext.grid.EditorGridPanel#startEditing / #onEditComplete
  const field = column.dataIndex
  const originalValue = record.get(field)
  const before = { grid, record, field, value: originalValue, row, column: col, cancel: false }
  if (grid.fireEvent('beforeedit', before) === false || before.cancel) return false

  grid.stopEditing?.()
  const e = { grid, record, field, originalValue, value: !isChecked(originalValue), row, column: col, cancel: false }
  if (grid.fireEvent('validateedit', e) === false || e.cancel) return false

  record.set(field, e.value)
  delete e.cancel
  grid.fireEvent('afteredit', e)
  return true
}

export {
  SWITCH,
  CHECKBOX,
  getBooleanControlMode,
  isChecked,
  renderBooleanControl,
  onCellClick
}
