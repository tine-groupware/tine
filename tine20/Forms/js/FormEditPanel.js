/*
 * tine Groupware
 *
 * @package     Forms
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

import DDSortPlugin from 'ux/grid/DDSortPlugin'
import { getLocalizedLangPicker } from 'widgets/form/LocalizedLangPicker'
import {
  translate, getItemTypes, getTypeNames, renderKeyfield, getText, getDefaultLanguage, getOriginalJson, getOriginalValue
} from './common'
import ItemPanel from './ItemPanel'
import './ResponsePanel'

Ext.ns('Tine.Forms')

export const MAX_INDENTATION = 5

// the data of a question sent to the server - with the meta data: the server checks concurrent changes by seq /
// last_modified_time (a question without them would count as changed since its creation)
const ITEM_FIELDS = ['id', 'form_id', 'type', 'label', 'description', 'required', 'visibility', 'rule_match',
  'rules', 'indentation', 'sorting', 'config', 'choices',
  'seq', 'created_by', 'creation_time', 'last_modified_by', 'last_modified_time']

/**
 * editor of a form: the questions on the left, the selected question on the right, a preview
 *
 * It is a field of the edit dialog of the owner (e.g. name 'form' in the event dialog): getValue() / setValue() with
 * the data of Forms_Model_Form (with items, choices and localized texts). The texts are edited in the language of
 * the language picker of the dialog (or an own picker if the dialog has none).
 */
Tine.Forms.FormEditPanel = Ext.extend(Ext.Panel, {
  /**
   * @cfg {String} name of the field in the record of the dialog
   */
  name: 'form',

  isFormField: true,
  layout: 'card',
  activeItem: 0,
  border: false,

  initComponent () {
    this.itemTypes = getItemTypes()
    this.formData = { items: [] }
    this.originalItemIds = {}
    // the questions are shown, they can't be changed (setReadOnly())
    this.readOnly = false

    // the questions as records of the model FormItem (Tine.Forms.Model.FormItem)
    this.store = new Ext.data.JsonStore({
      fields: Tine.Tinebase.data.RecordMgr.get('Forms', 'FormItem'),
      idProperty: 'id',
      sortInfo: { field: 'sorting', direction: 'ASC' }
    })
    // the value is built again only after a change of the questions (the dialog asks for it on every check)
    const resetValueCache = () => { this.valueCache = null }
    this.store.on({ add: resetValueCache, remove: resetValueCache, update: resetValueCache, datachanged: resetValueCache, clear: resetValueCache })

    this.itemsGrid = this.createItemsGrid()
    this.itemPanel = new ItemPanel({
      region: 'center',
      formEditPanel: this,
      listeners: { scope: this, itemchange: this.onItemChange }
    })

    this.previewPanel = new Tine.Forms.ResponsePanel({ preview: true, autoScroll: true })

    this.items = [{
      layout: 'border',
      border: false,
      items: [this.itemsGrid, this.itemPanel]
    }, {
      layout: 'fit',
      border: false,
      items: [this.previewPanel]
    }]

    this.addMenu = new Ext.menu.Menu({
      items: _.map(_.pick(getTypeNames(), _.keys(this.itemTypes)), (name, type) => ({
        text: name,
        handler: () => this.addItem(type)
      }))
    })
    this.actionAdd = new Ext.Action({
      text: translate('Add question'),
      iconCls: 'action_add',
      menu: this.addMenu
    })
    this.actionDelete = new Ext.Action({
      text: translate('Delete'),
      iconCls: 'action_delete',
      disabled: true,
      handler: this.onDeleteItem,
      scope: this
    })
    this.actionOutdent = new Ext.Action({
      text: translate('Indent less'),
      disabled: true,
      handler: () => this.changeIndentation(-1)
    })
    this.actionIndent = new Ext.Action({
      text: translate('Indent more'),
      disabled: true,
      handler: () => this.changeIndentation(1)
    })
    this.previewButton = new Ext.Button({
      text: translate('Preview'),
      iconCls: 'action_preview',
      enableToggle: true,
      toggleHandler: (btn, pressed) => this.showPreview(pressed)
    })

    this.tbar = [this.actionAdd, this.actionDelete, '-', this.actionOutdent, this.actionIndent, '-', this.previewButton]

    Tine.Forms.FormEditPanel.superclass.initComponent.call(this)

    this.on('added', this.initLangPicker, this, { single: true })
    this.on('afterrender', this.initLangPicker, this, { single: true })
  },

  /**
   * the texts are shown / edited in the language of the dialog's language picker, or an own picker
   */
  initLangPicker () {
    if (this.langPickerInitialized) {
      return
    }
    const parentPicker = this.findParentBy((c) => c.localizedLangPicker)?.localizedLangPicker
    if (!parentPicker && !this.rendered) {
      // wait until the panel is in its dialog
      return
    }
    this.langPickerInitialized = true

    let picker = parentPicker
    if (!picker) {
      picker = getLocalizedLangPicker(Tine.Tinebase.data.RecordMgr.get('Forms', 'FormItem'))
      if (picker) {
        this.getTopToolbar().add('->', picker)
        this.getTopToolbar().doLayout()
      }
    }
    this.localizedLangPicker = picker
    if (picker) {
      picker.on('change', (picker, lang) => this.setLang(lang))
    }
    this.setLang(picker?.getValue() || getDefaultLanguage())
  },

  getLang () {
    return this.lang || getDefaultLanguage()
  },

  setLang (lang) {
    this.itemPanel.commit()
    this.lang = lang
    this.itemsGrid.getView().refresh()
    this.itemPanel.loadItem(this.itemPanel.record)
    if (this.previewButton.pressed) {
      this.showPreview(true)
    }
  },

  createItemsGrid () {
    const grid = new Ext.grid.GridPanel({
      region: 'west',
      width: 320,
      split: true,
      store: this.store,
      enableDragDrop: true,
      ddGroup: 'forms-items-' + Ext.id(),
      autoExpandColumn: 'label',
      disableOneColumnLayout: true,
      enableHdMenu: false,
      sm: new Ext.grid.RowSelectionModel({ singleSelect: true }),
      viewConfig: {
        markDirty: false,
        emptyText: translate('No questions yet - add one with "Add question".'),
        deferEmptyText: false
      },
      columns: [{
        id: 'sorting',
        dataIndex: 'sorting',
        header: '#',
        width: 30,
        hidden: true
      }, {
        id: 'label',
        dataIndex: 'label',
        header: translate('Question'),
        renderer: (value, meta, record) => this.renderItemLabel(record)
      }, {
        id: 'type',
        dataIndex: 'type',
        header: translate('Type'),
        width: 110,
        renderer: (value) => renderKeyfield('itemType', value)
      }],
      plugins: [new DDSortPlugin({
        ddSortCol: 'sorting',
        onAfterSort: () => this.renumber()
      })]
    })
    grid.getSelectionModel().on('selectionchange', this.onSelectionChange, this)
    // the drag zone of the rows exists once the grid is rendered
    grid.on('viewready', this.updateDragDrop, this)
    return grid
  },

  renderItemLabel (record) {
    const type = this.itemTypes[record.get('type')] || {}
    const label = getText(record.get('label'), this.getLang())
    const indent = (Math.min(Math.max(parseInt(record.get('indentation'), 10) || 1, 1), MAX_INDENTATION) - 1) * 16
    const flags = []
    if (type.expectsAnswer && record.get('required') === 'yes') {
      flags.push('<span class="forms-flag-required" ext:qtip="' + translate('Required') + '">*</span>')
    }
    if (record.get('required') === 'if' || record.get('visibility') === 'if') {
      flags.push('<span class="forms-flag-rules" ext:qtip="' + translate('Has conditions') + '">' + translate('if') + '</span>')
    }
    const text = label
      ? Ext.util.Format.htmlEncode(label)
      : '<i>' + renderKeyfield('itemType', record.get('type')) + '</i>'
    const style = 'padding-left:' + indent + 'px;' + (type.expectsAnswer ? '' : 'font-weight:bold;')
    return '<div style="' + style + '">' + text + ' ' + flags.join(' ') + '</div>'
  },

  onSelectionChange (sm) {
    const record = sm.getSelected()
    this.itemPanel.commit()
    this.itemPanel.loadItem(record)
    this.updateActions()
  },

  onItemChange (record) {
    const row = this.store.indexOf(record)
    if (row >= 0) {
      this.itemsGrid.getView().refreshRow(row)
    }
  },

  /**
   * the actions of the toolbar: not in the preview, not read only, delete / indentation for the selected question
   */
  updateActions () {
    const record = this.itemsGrid.getSelectionModel().getSelected()
    const indentation = parseInt(record?.get('indentation'), 10) || 1
    const locked = this.readOnly || !!this.previewButton.pressed
    this.actionAdd.setDisabled(locked)
    this.actionDelete.setDisabled(locked || !record)
    this.actionOutdent.setDisabled(locked || !record || indentation <= 1)
    this.actionIndent.setDisabled(locked || !record || indentation >= MAX_INDENTATION)
    // read only: only the preview (and the language) - disabled buttons look almost like enabled ones
    this.getTopToolbar()?.items?.each((item) => {
      if (item !== this.previewButton && item !== this.localizedLangPicker && !item.isXType?.('tbfill')) {
        item.setVisible(!this.readOnly)
      }
    })
  },

  /**
   * the order of the questions is changed by drag & drop - not if read only
   */
  updateDragDrop () {
    const dragZone = this.itemsGrid.rendered ? this.itemsGrid.getView().dragZone : null
    dragZone?.[this.readOnly ? 'lock' : 'unlock']()
  },

  changeIndentation (diff) {
    const record = this.itemsGrid.getSelectionModel().getSelected()
    if (!record || this.readOnly) {
      return
    }
    this.itemPanel.commit()
    const indentation = Math.min(Math.max((parseInt(record.get('indentation'), 10) || 1) + diff, 1), MAX_INDENTATION)
    record.set('indentation', indentation)
    this.itemPanel.loadItem(record)
    this.updateActions()
  },

  addItem (type) {
    if (this.readOnly) {
      return
    }
    this.itemPanel.commit()
    const selected = this.itemsGrid.getSelectionModel().getSelected()
    const maxSorting = _.max(_.map(this.store.getRange(), (r) => r.get('sorting'))) || 0
    const typeDef = this.itemTypes[type] || {}
    const ItemRecord = this.store.recordType
    const id = Tine.Tinebase.data.Record.generateUID()
    const record = new ItemRecord({
      id,
      type,
      label: [],
      description: [],
      required: 'no',
      visibility: 'always',
      rule_match: 'any',
      rules: [],
      indentation: selected ? selected.get('indentation') : 1,
      sorting: maxSorting + 1,
      config: _.mapValues(typeDef.config || {}, (def) => def.default),
      choices: []
    }, id)

    // directly below the selected question
    if (selected) {
      const selectedSorting = selected.get('sorting')
      this.store.each((r) => {
        if (r.get('sorting') > selectedSorting) {
          r.set('sorting', r.get('sorting') + 1)
        }
      })
      record.set('sorting', selectedSorting + 1)
    }
    this.store.add([record])
    this.store.applySort()
    this.renumber()
    this.itemsGrid.getView().refresh()
    this.itemsGrid.getSelectionModel().selectRecords([record])
    this.itemPanel.focusLabel()
  },

  onDeleteItem () {
    const record = this.itemsGrid.getSelectionModel().getSelected()
    if (!record || this.readOnly) {
      return
    }
    const itemId = record.get('id')
    const referencing = this.store.getRange().filter((r) => r !== record &&
      _.some(r.get('rules') || [], { item_id: itemId }))

    const doDelete = () => {
      this.itemPanel.loadItem(null)
      referencing.forEach((r) => {
        r.set('rules', _.reject(r.get('rules'), { item_id: itemId }))
      })
      this.store.remove(record)
      this.renumber()
      this.itemsGrid.getView().refresh()
    }

    if (referencing.length) {
      Ext.MessageBox.confirm(
        translate('Delete question'),
        translate('Conditions of other questions refer to this question. These conditions will be deleted as well. Continue?'),
        (btn) => { if (btn === 'yes') doDelete() }
      )
    } else {
      doDelete()
    }
  },

  /**
   * sorting 1, 2, 3, ... in the order of the list
   */
  renumber () {
    this.store.getRange().forEach((record, idx) => {
      if (record.get('sorting') !== idx + 1) {
        record.set('sorting', idx + 1)
      }
    })
    this.store.commitChanges()
  },

  /**
   * the items before the given one, for the rules (rules may refer to any other question that has an answer)
   */
  getRuleItems (exceptId) {
    return this.store.getRange()
      .map((r) => r.data)
      .filter((item) => item.id !== exceptId && this.itemTypes[item.type]?.expectsAnswer)
  },

  getItemData (itemId) {
    return this.store.getById(itemId)?.data
  },

  isNewItem (itemId) {
    return !this.originalItemIds[itemId]
  },

  showPreview (show) {
    if (show) {
      this.previewPanel.setForm(this.getValue(), null, this.getLang())
    }
    this.getLayout().setActiveItem(show ? 1 : 0)
    if (this.previewButton.pressed !== show) {
      this.previewButton.toggle(show, true)
    }
    this.updateActions()
    if (!show) {
      this.onSelectionChange(this.itemsGrid.getSelectionModel())
    }
  },

  // --- field interface for the edit dialog ---

  getName () {
    return this.name
  },

  setValue (value) {
    this.valueCache = null
    this.formData = _.cloneDeep(value && typeof value === 'object' ? value : {})
    const items = _.sortBy(this.formData.items || [], (item) => item.sorting || 0)
    delete this.formData.items
    this.originalItemIds = _.fromPairs(items.filter((item) => item.id).map((item) => [item.id, true]))

    this.itemPanel?.loadItem(null)
    this.store.loadData(items.map((item) => ({
      ...item,
      id: item.id || Tine.Tinebase.data.Record.generateUID(),
      rules: item.rules || [],
      choices: _.sortBy(item.choices || [], (choice) => choice.sorting || 0),
      config: _.isPlainObject(item.config) ? item.config : {}
    })))
    this.renumber()
    if (this.previewButton?.pressed) {
      this.showPreview(false)
    }
    this.originalValue = JSON.stringify(this.getValue())
    return this
  },

  getValue () {
    // pending changes of the selected question (they reset the cache)
    this.itemPanel?.commit()
    if (!this.valueCache) {
      this.valueCache = {
        ...this.formData,
        items: this.store.getRange().map((record) => {
          const item = _.pick(record.data, ITEM_FIELDS)
          item.choices = (item.choices || []).map((choice, idx) => ({ ...choice, sorting: idx + 1 }))
          return item
        })
      }
    }
    return this.valueCache
  },

  getRawValue () {
    return this.getValue()
  },

  isDirty () {
    const value = this.getValue()
    if (this.valueJson?.value !== value) {
      this.valueJson = { value, json: JSON.stringify(value) }
    }
    return getOriginalJson(this) !== this.valueJson.json
  },

  reset () {
    this.setValue(getOriginalValue(this))
  },

  isValid () {
    return true
  },

  validate () {
    return true
  },

  markInvalid (msg) {
    Ext.Msg.alert(translate('Form'), msg)
  },

  clearInvalid: Ext.emptyFn,

  /**
   * the questions are shown, they can't be changed (e.g. without the edit grant on the form) - the preview stays
   */
  setReadOnly (readOnly) {
    this.readOnly = !!readOnly
    this.itemPanel.setReadOnly(this.readOnly)
    this.updateActions()
    this.updateDragDrop()
  }
})

Ext.reg('forms.formeditpanel', Tine.Forms.FormEditPanel)

export default Tine.Forms.FormEditPanel
