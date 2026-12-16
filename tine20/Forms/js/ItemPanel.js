/*
 * tine Groupware
 *
 * @package     Forms
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

import {
  translate, getItemTypes, getTypeName, renderKeyfield, getKeyfieldText, getText, setText, getAllowedFileTypes,
  openFilePreview
} from './common'
import { formatRuleValue, getOperators, getValueKind, parseRuleValue, ruleFits, usesValue } from './rules'
import DDSortPlugin from 'ux/grid/DDSortPlugin'

const MAX_INDENTATION = 5

// the options grid of a choice question: at least this high, else as high as its options (fitChoicesGrid())
const CHOICES_MIN_HEIGHT = 200

const getConfigLabels = () => ({
  max_length: translate('Maximum length'),
  min: translate('Minimum'),
  max: translate('Maximum'),
  integer: translate('Whole numbers only'),
  min_choices: translate('Minimum number of chosen options'),
  max_choices: translate('Maximum number of chosen options'),
  node_id: translate('File'),
  with_time: translate('With time'),
  yes_no: translate('Answer with yes or no (two checkboxes)')
})

const localCombo = (config, data) => new Ext.form.ComboBox({
  mode: 'local',
  triggerAction: 'all',
  editable: false,
  forceSelection: true,
  valueField: 'value',
  displayField: 'text',
  // the texts are entered by users (questions, options): encoded - the default template of Ext doesn't
  tpl: '<tpl for="."><div class="x-combo-list-item">{text:htmlEncode}</div></tpl>',
  store: new Ext.data.ArrayStore({ fields: ['value', 'text'], data }),
  ...config
})

/**
 * shows / hides a component with its label (own inline style - hide() / show() of fields in a form layout don't
 * reliably reverse each other here)
 */
const setShown = (cmp, shown) => {
  const changed = cmp.formsShown !== shown || !cmp.formsShownApplied
  cmp.formsShown = shown
  if (!cmp.rendered) {
    if (!cmp.formsShownListener) {
      cmp.formsShownListener = true
      cmp.on('afterrender', () => setShown(cmp, cmp.formsShown))
    }
    return false
  }
  if (!changed) {
    return false
  }
  cmp.formsShownApplied = true
  const el = cmp.getItemCt?.() || cmp.getEl()
  el.setStyle('display', shown ? '' : 'none')
  if (shown && cmp.findByType) {
    // laid out while hidden: the toolbars of the grids have no size yet
    cmp.doLayout(false, true)
    cmp.findByType('grid').forEach((grid) => grid.getTopToolbar()?.doLayout())
  }
  return true
}

/**
 * the settings of the selected question of Tine.Forms.FormEditPanel
 *
 * Changes are written into the record of the question at once (commit()), the panel has no own state.
 */
const ItemPanel = Ext.extend(Ext.Panel, {
  layout: 'form',
  autoScroll: true,
  border: false,
  bodyStyle: 'padding: 10px;',
  labelWidth: 130,
  defaults: { anchor: '100%' },

  /**
   * @cfg {Tine.Forms.FormEditPanel} formEditPanel
   */
  formEditPanel: null,

  initComponent () {
    this.itemTypes = getItemTypes()
    // the question is shown, it can't be changed (setReadOnly())
    this.readOnly = false
    this.addEvents('itemchange')
    const onChange = () => this.onFieldChange()
    // texts: the question is written while typing (buffered), the layout doesn't change
    const onTextChange = () => this.onTextChange()
    const textListeners = { keyup: { fn: onTextChange, buffer: 300 }, change: onTextChange }
    // fits the options grid after the layout, once for several changes in a row (fitChoicesGrid())
    this.fitChoicesGridTask = new Ext.util.DelayedTask(this.fitChoicesGrid, this)

    this.emptyInfo = new Ext.BoxComponent({
      html: '<div class="forms-item-empty">' + Ext.util.Format.htmlEncode(translate('Select a question on the left or add a new one.')) + '</div>'
    })

    // the fields of the question: the record form fields of the model FormItem (Tine.widgets.form.RecordForm, in the
    // order and with the labels of the model) - keyfields, localized texts in the language of the language picker,
    // indentation. They belong to the question (loadItem() / commit()), not to the record of the dialog: the form of
    // the dialog collects all fields (Ext.FormPanel.isField()), so they get own names (a field "description" of the
    // event dialog must not get the description of the question) and ignore the checkState() of the dialog
    const fieldConfigs = {
      type: { listeners: { select: () => this.onTypeChange() } },
      label: {
        xtype: 'tw-localized-string-text-field',
        enableKeyEvents: true,
        listeners: textListeners
      },
      description: { height: 70, enableKeyEvents: true, listeners: textListeners },
      required: { listeners: { select: () => this.onRequiredChange() } },
      visibility: { listeners: { select: onChange } },
      rule_match: { listeners: { select: onChange } },
      indentation: { minValue: 1, maxValue: MAX_INDENTATION, anchor: '', width: 60, listeners: { change: onChange } }
    }
    const recordClass = Tine.Tinebase.data.RecordMgr.get('Forms', 'FormItem')
    const interceptor = (fieldName, config) => Object.assign(config, {
      name: 'forms_item_' + fieldName,
      checkState: Ext.emptyFn
    }, fieldConfigs[fieldName] || {})
    this.recordFields = Tine.widgets.form.RecordForm.getFormFields(recordClass, interceptor)
    // the record form leaves out the description (the default dialog has it in its east panel)
    const descriptionConfig = {}
    interceptor('description', descriptionConfig)
    this.recordFields.description = Ext.ComponentMgr.create(Tine.widgets.form.FieldManager.get(
      'Forms', 'FormItem', 'description', Tine.widgets.form.FieldManager.CATEGORY_EDITDIALOG, descriptionConfig))
    this.typeCombo = this.recordFields.type
    this.labelField = this.recordFields.label
    this.descriptionField = this.recordFields.description
    this.requiredCombo = this.recordFields.required
    this.visibilityCombo = this.recordFields.visibility
    this.indentationField = this.recordFields.indentation
    this.ruleMatchCombo = this.recordFields.rule_match
    this.rulesGrid = this.createRulesGrid()
    // "Applies if" (any / all) refers to the conditions above it
    this.rulesContainer = new Ext.Container({
      layout: 'form',
      labelWidth: this.labelWidth,
      items: [this.rulesGrid, this.ruleMatchCombo]
    })

    this.configContainer = new Ext.Container({ layout: 'form', labelWidth: this.labelWidth, defaults: { anchor: '100%' } })

    this.choicesGrid = this.createChoicesGrid()
    this.choicesContainer = new Ext.Container({
      layout: 'form',
      labelWidth: this.labelWidth,
      items: [this.choicesGrid]
    })

    // the indentation before required and visibility: both show the conditions below them
    this.items = [this.emptyInfo, this.typeCombo, this.labelField, this.descriptionField, this.indentationField,
      this.requiredCombo, this.visibilityCombo, this.rulesContainer, this.configContainer, this.choicesContainer]

    ItemPanel.superclass.initComponent.call(this)
    this.on('afterrender', () => this.loadItem(null), this, { single: true })
    // a bigger / smaller dialog: more / less space for the options
    this.on('resize', () => this.fitChoicesGridTask.delay(10))
  },

  getLang () {
    return this.formEditPanel.getLang()
  },

  focusLabel () {
    _.defer(() => this.labelField.focus(true))
  },

  // --- rules ---

  createRulesGrid () {
    const store = new Ext.data.JsonStore({ fields: ['item_id', 'choice_id', 'operator', 'value', 'answer'] })
    const itemEditor = localCombo({ lazyInit: false }, [])
    const operatorEditor = localCombo({ lazyInit: false }, [])
    const choiceEditor = localCombo({ lazyInit: false }, [])

    const columns = [{
      id: 'item_id',
      dataIndex: 'item_id',
      header: translate('Question'),
      width: 200,
      editor: itemEditor,
      renderer: (value) => Ext.util.Format.htmlEncode(
        getText(this.formEditPanel.getItemData(value)?.label, this.getLang()) || translate('(unknown question)'))
    }, {
      id: 'operator',
      dataIndex: 'operator',
      header: translate('Condition'),
      width: 120,
      editor: operatorEditor,
      // keyfield ruleOperator of Forms (html encoded)
      renderer: (value) => renderKeyfield('ruleOperator', value)
    }, {
      id: 'answer',
      dataIndex: 'answer',
      header: translate('Answer'),
      // the editor by the referenced question (cm.getCellEditor() below) - without 'editable' the grid never asks for it
      editable: true,
      renderer: (value, meta, record) => {
        const refItem = this.formEditPanel.getItemData(record.get('item_id'))
        if (this.itemTypes[refItem?.type]?.hasChoices) {
          const choice = _.find(refItem.choices, { id: record.get('choice_id') })
          return Ext.util.Format.htmlEncode(choice ? getText(choice.label, this.getLang()) : '')
        }
        return usesValue(record.get('operator')) ? this.renderRuleValue(refItem, record.get('value')) : ''
      }
    }]

    const cm = new Ext.grid.ColumnModel({ columns, defaults: { sortable: false, menuDisabled: true } })
    // the answer is a choice of the question or a value
    cm.getCellEditor = (colIndex, rowIndex) => {
      if (columns[colIndex].id !== 'answer') {
        return Ext.grid.ColumnModel.prototype.getCellEditor.call(cm, colIndex, rowIndex)
      }
      const record = store.getAt(rowIndex)
      const refItem = this.formEditPanel.getItemData(record.get('item_id'))
      const refType = this.itemTypes[refItem?.type]
      if (!refType || !usesValue(record.get('operator'))) {
        return null
      }
      if (refType.hasChoices) {
        return (this.choiceGridEditor = this.choiceGridEditor || new Ext.grid.GridEditor(choiceEditor))
      }
      if (refType.valueField === 'value_bool') {
        return null
      }
      return this.getRuleValueEditor(getValueKind(refItem, this.itemTypes))
    }

    const grid = new Ext.grid.EditorGridPanel({
      fieldLabel: translate('Conditions'),
      anchor: '100%',
      store,
      cm,
      height: 130,
      clicksToEdit: 1,
      autoExpandColumn: 'answer',
      disableOneColumnLayout: true,
      enableHdMenu: false,
      viewConfig: { markDirty: false, emptyText: translate('No conditions yet.'), deferEmptyText: false },
      sm: new Ext.grid.RowSelectionModel({ singleSelect: true }),
      tbar: [{
        text: translate('Add condition'),
        iconCls: 'action_add',
        handler: () => {
          const items = this.formEditPanel.getRuleItems(this.record?.get('id'))
          if (!items.length) {
            Ext.Msg.alert(translate('Conditions'), translate('There is no other question with an answer yet.'))
            return
          }
          const refItem = items[0]
          const RuleRecord = store.recordType
          store.add([new RuleRecord({
            item_id: refItem.id,
            operator: getOperators(refItem, this.itemTypes)[0],
            choice_id: null,
            value: null,
            answer: null
          })])
          this.commit()
        }
      }, {
        text: translate('Delete condition'),
        iconCls: 'action_delete',
        handler: () => {
          const selected = grid.getSelectionModel().getSelected()
          if (selected) {
            store.remove(selected)
            this.commit()
          }
        }
      }]
    })

    grid.on('beforeedit', (e) => {
      if (this.readOnly) {
        return false
      }
      const refItem = this.formEditPanel.getItemData(e.record.get('item_id'))
      if (e.field === 'item_id') {
        itemEditor.store.loadData(this.formEditPanel.getRuleItems(this.record?.get('id'))
          .map((item) => [item.id, getText(item.label, this.getLang()) || getTypeName(item.type)]))
      } else if (e.field === 'operator') {
        operatorEditor.store.loadData(getOperators(refItem, this.itemTypes)
          .map((operator) => [operator, getKeyfieldText('ruleOperator', operator)]))
      } else if (e.field === 'answer') {
        if (this.itemTypes[refItem?.type]?.hasChoices) {
          choiceEditor.store.loadData((refItem.choices || [])
            .map((choice) => [choice.id, getText(choice.label, this.getLang())]))
          e.record.data.answer = e.record.get('choice_id')
        } else {
          // a stored value that doesn't fit: empty
          e.record.data.answer = parseRuleValue(getValueKind(refItem, this.itemTypes), e.record.get('value')) ?? ''
        }
      }
    })
    grid.on('afteredit', (e) => {
      const refItem = this.formEditPanel.getItemData(e.record.get('item_id'))
      if (e.field === 'item_id') {
        // another question: the condition / answer of the old one don't fit
        const operators = getOperators(refItem, this.itemTypes)
        e.record.set('operator', operators.includes(e.record.get('operator')) ? e.record.get('operator') : operators[0])
        e.record.set('choice_id', null)
        e.record.set('value', null)
      } else if (e.field === 'answer') {
        if (this.itemTypes[refItem?.type]?.hasChoices) {
          e.record.set('choice_id', e.value || null)
          e.record.set('value', null)
        } else if (Ext.isEmpty(e.value) && Ext.isEmpty(e.originalValue)) {
          // an empty field returns null but was opened with '': nothing entered, a value that doesn't fit is kept
          return
        } else {
          e.record.set('value', formatRuleValue(getValueKind(refItem, this.itemTypes), e.value))
          e.record.set('choice_id', null)
        }
      }
      this.commit()
      grid.getView().refresh()
    })
    return grid
  },

  /**
   * the editor of the value of a condition: a number field for numbers, a date (and time) field for dates
   */
  getRuleValueEditor (kind) {
    this.ruleValueEditors = this.ruleValueEditors || {}
    if (!this.ruleValueEditors[kind]) {
      const field = {
        number: () => new Ext.form.NumberField({ allowDecimals: true, decimalPrecision: 10 }),
        date: () => new Ext.form.DateField(),
        datetime: () => new Ext.ux.form.DateTimeField()
      }[kind]?.() || new Ext.form.TextField()
      this.ruleValueEditors[kind] = new Ext.grid.GridEditor(field)
    }
    return this.ruleValueEditors[kind]
  },

  /**
   * the value of a condition in the grid: dates in the format of the user - a value that doesn't fit the question
   * (e.g. a date not as YYYY-MM-DD, saved before) is marked: "is" never matches, "is not" always does
   */
  renderRuleValue (refItem, value) {
    if (value === null || value === undefined || value === '') {
      return ''
    }
    const kind = getValueKind(refItem, this.itemTypes)
    const parsed = parseRuleValue(kind, value)
    if (parsed === null) {
      return '<span class="forms-rule-value-invalid" style="color:#c00" ext:qtip="' +
        Ext.util.Format.htmlEncode(translate('This value does not fit the question - the condition does not work.')) +
        '">' + Ext.util.Format.htmlEncode(value) + '</span>'
    }
    if (kind === 'date') {
      return Ext.util.Format.htmlEncode(Tine.Tinebase.common.dateRenderer.call({ format: ['medium'] }, parsed))
    }
    if (kind === 'datetime') {
      return Ext.util.Format.htmlEncode(Tine.Tinebase.common.dateRenderer.call({ format: ['medium'] }, parsed) + ' ' +
        Tine.Tinebase.common.timeRenderer.call({ format: ['short'] }, parsed))
    }
    return Ext.util.Format.htmlEncode(value)
  },

  // --- choices ---

  /**
   * the answers of a choice question: the quick-add grid of Tinebase with the columns and editors of the model Choice
   * (localized label, money, places), sorted by drag & drop. The label is shown / edited in the language of the form
   * editor (no language picker of its own).
   */
  createChoicesGrid () {
    const appName = 'Forms'
    const modelName = 'Choice'
    const recordClass = Tine.Tinebase.data.RecordMgr.get(appName, modelName)
    const column = (name, config) => {
      const col = Tine.widgets.grid.ColumnManager.get(appName, modelName, name, 'editDialog')
      // label: the empty text of the quick-add field ("Enter {label}...") - translated like the header
      return { ...col, id: name, dataIndex: name, label: col.header, ...config }
    }
    const field = (name, config) => Ext.ComponentMgr.create(Tine.widgets.form.FieldManager.getByModelConfig(
      appName, modelName, name, Tine.widgets.form.FieldManager.CATEGORY_PROPERTYGRID, config))

    // edits the text of one language: its language is set in beforeedit
    this.choiceLabelEditor = field('label', { isConfigured: true })
    // the text of a new option - after Enter the next option is typed in it
    this.choiceQuickaddField = new Ext.form.TextField()

    const grid = new Tine.widgets.grid.QuickaddGridPanel({
      fieldLabel: translate('Answers'),
      anchor: '100%',
      height: CHOICES_MIN_HEIGHT,
      frame: false,
      recordClass,
      store: new Ext.data.Store({
        reader: new Ext.data.JsonReader({ id: 'id' }, recordClass),
        sortInfo: { field: 'sorting', direction: 'ASC' }
      }),
      quickaddMandatory: 'label',
      autoExpandColumn: 'label',
      clicksToEdit: 1,
      // the label is an array of localizations: Ext compares String(value), the label is set in validateedit
      forceValidation: true,
      enableDragDrop: true,
      ddGroup: 'forms-choices-' + Ext.id(),
      plugins: [new DDSortPlugin({ ddSortCol: 'sorting', onAfterSort: () => this.commit() })],
      viewConfig: { markDirty: false, emptyText: translate('No options yet.'), deferEmptyText: false },
      // own toolbar with the remove action only (no search combo of the picker grid)
      enableTbar: false,
      tbar: [],
      columns: [
        { id: 'sorting', dataIndex: 'sorting', hidden: true, hideable: false },
        column('label', {
          editor: new Ext.grid.GridEditor(this.choiceLabelEditor),
          quickaddField: this.choiceQuickaddField
        }),
        column('price', { width: 90, editor: field('price'), quickaddField: field('price') }),
        column('total_places', {
          width: 90,
          tooltip: translate('Leave empty for an unlimited number of places.'),
          editor: field('total_places'),
          quickaddField: field('total_places')
        }),
        // counted by the server
        column('booked_places', { width: 90 })
      ],
      // the answers are edited in the grid (no edit dialog)
      onRowDblClick: Ext.emptyFn,
      preEditValue (record, dataIndex) {
        const value = Tine.widgets.grid.QuickaddGridPanel.prototype.preEditValue.call(this, record, dataIndex)
        // the editor of the label changes the array it gets: the record keeps its label until validateedit
        return dataIndex === 'label' ? _.cloneDeep(value || []) : value
      }
    })
    grid.actionEdit.setHidden(true)
    grid.getTopToolbar().add(grid.actionRemove)

    grid.on('beforeedit', (e) => {
      if (e.field === 'label') {
        this.choiceLabelEditor.lang = this.getLang()
      }
    })
    grid.on('validateedit', (e) => {
      if (e.field !== 'label') {
        return
      }
      e.cancel = true
      const lang = this.getLang()
      const label = setText(e.record.get('label'), lang, _.find(e.value, { language: lang })?.text ?? '')
      if (!_.isEqual(label, e.record.get('label') || [])) {
        e.record.set('label', label)
        this.commit()
      }
    })
    grid.on('afteredit', () => this.commit())
    grid.on('beforeaddrecord', (record) => {
      // the quick-add field of the label is a text of the language of the editor; the new answer comes last
      record.set('label', setText([], this.getLang(), String(record.get('label') ?? '')))
      record.set('sorting', (_.max(grid.store.collect('sorting')) || 0) + 1)
      record.set('booked_places', 0)
      grid.store.addSorted(record)
      this.commit()
      // the grid gives the focus back only to records it adds itself: the next option is typed right away
      _.delay(() => this.choiceQuickaddField.focus(), 100)
      return false
    })
    grid.on('beforeremoverecord', (record) => this.beforeRemoveChoice(record))
    grid.store.on('remove', () => this.commit())
    // options added / removed, and rows that get higher after their rendering (the language of the label)
    grid.on('viewready', () => {
      const observer = new ResizeObserver(() => this.fitChoicesGridTask.delay(10))
      observer.observe(grid.getView().mainBody.dom)
      grid.on('destroy', () => observer.disconnect())
    })
    return grid
  },

  /**
   * the options grid shows all options if the panel has the space for them (a big enough dialog), else it gets the
   * space from its top to the bottom of the panel and its options scroll - never lower than CHOICES_MIN_HEIGHT (in a
   * very small dialog the panel scrolls)
   */
  fitChoicesGrid () {
    const grid = this.choicesGrid
    if (!this.rendered || !grid.rendered || !this.choicesContainer.formsShown || !this.body.isVisible(true)) {
      return
    }
    const view = grid.getView()
    const top = grid.getEl().getY() - this.body.getY() + this.body.dom.scrollTop
    // below the grid: the margin of its form item and the padding of the panel
    const itemCt = grid.getEl().up('.x-form-item')
    const below = (itemCt ? itemCt.getMargins('b') + itemCt.getBottom() - grid.getEl().getBottom() : 0) +
      this.body.getPadding('b')
    const available = this.body.dom.clientHeight - top - below
    // the header gets another height with the new height (columns without / with the vertical scrollbar): again
    // until it fits
    for (let i = 0; i < 3; i++) {
      // toolbar, header with the quick-add fields, a horizontal scrollbar: all but the rows (+ 2px for the borders)
      const wanted = grid.getHeight() - view.scroller.dom.clientHeight + view.mainBody.getHeight() + 2
      const height = Math.max(CHOICES_MIN_HEIGHT, Math.min(wanted, available))
      if (height === grid.getHeight()) {
        break
      }
      grid.setHeight(height)
    }
  },

  /**
   * an answer that has been chosen can't be deleted; rules of other questions to it are removed with it
   */
  beforeRemoveChoice (record) {
    if (record.get('booked_places') > 0) {
      Ext.Msg.alert(translate('Delete option'), translate('This option has been chosen and cannot be deleted.'))
      return false
    }
    const choiceId = record.get('id')
    this.formEditPanel.store.each((r) => {
      if (_.some(r.get('rules') || [], { choice_id: choiceId })) {
        r.set('rules', _.reject(r.get('rules'), { choice_id: choiceId }))
      }
    })
    return true
  },

  // --- type settings ---

  buildConfigFields (type, config) {
    this.configContainer.removeAll(true)
    this.configFields = {}
    const labels = getConfigLabels()
    const onChange = () => this.onFieldChange()

    _.forEach(this.itemTypes[type]?.config || {}, (def, key) => {
      let field
      if (def.type === 'bool') {
        field = new Ext.form.Checkbox({
          fieldLabel: '',
          labelSeparator: '',
          boxLabel: labels[key] || key,
          listeners: { check: onChange }
        })
      } else if (def.type === 'integer' || def.type === 'float') {
        field = new Ext.form.NumberField({
          fieldLabel: labels[key] || key,
          allowDecimals: def.type === 'float',
          anchor: '',
          width: 100,
          listeners: { change: onChange }
        })
      } else if (def.type === 'file') {
        field = this.createFileField(labels[key] || key)
      } else {
        field = new Ext.form.TextField({ fieldLabel: labels[key] || key, listeners: { change: onChange } })
      }
      field.configKey = key
      field.configDefault = def.default
      this.setConfigFieldReadOnly(field)
      this.configFields[key] = field
      this.configContainer.add(field)
    })
    this.setConfigValues(config)
    setShown(this.configContainer, _.size(this.configFields) > 0)
    this.doLayout()
  },

  /**
   * the file to acknowledge: uploaded as temp file, the server stores it in the folder of the owner on save. The name
   * of a stored file opens it in the preview (openFile()) - not of a file uploaded now: a temp file until the form is
   * saved
   */
  createFileField (label) {
    // the temp files uploaded in this panel (their ids are no ids of stored files)
    this.tempFileIds = this.tempFileIds || new Set()
    // no Ext.form.CompositeField in this ExtJS build: a labelled container (not a field of the form)
    const nameField = new Ext.form.DisplayField({
      // a name longer than the space next to the button ends with "..." (the whole name as tooltip)
      style: 'min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;',
      listeners: {
        render: (cmp) => cmp.el.on('click', (e) => {
          e.preventDefault()
          this.openFile(field.fileValue?.node_id)
        }, null, { delegate: 'a' })
      }
    })
    const showName = () => {
      const nodeId = field.fileValue?.node_id
      const name = Ext.util.Format.htmlEncode(field.fileValue?.file_name ||
        (nodeId ? translate('(file)') : translate('No file yet')))
      const title = ' title="' + name + '"'
      nameField.setValue(nodeId && !this.tempFileIds.has(nodeId)
        ? '<a href="#"' + title + '>' + name + '</a>'
        : '<span' + title + '>' + name + '</span>')
    }
    const uploadButton = new Tine.widgets.form.FileUploadButton({
      text: translate('Upload file'),
      iconCls: 'action_attach',
      scale: 'small',
      iconAlign: 'left',
      // the name of the file is shown in the name field
      showFileName: false,
      // never narrower than its text (the name gets the rest of the space)
      style: 'flex-shrink: 0;',
      allowedTypes: getAllowedFileTypes(),
      handler: (upload, fileRecord) => {
        const tempFile = fileRecord.get('tempFile')
        this.tempFileIds.add(tempFile.id)
        field.fileValue = { node_id: tempFile.id, file_name: tempFile.name }
        showName()
        this.onFieldChange()
      }
    })
    // css flex, not an hbox layout: the button follows the name also when the name changes (upload) or the dialog is
    // resized - an hbox layout keeps the positions of its last layout
    const field = new Ext.Container({
      fieldLabel: label,
      style: 'display: flex; align-items: center; gap: 10px;',
      items: [nameField, uploadButton]
    })
    field.isFileField = true
    field.uploadButton = uploadButton
    field.setFileValue = (config) => {
      field.fileValue = { node_id: config?.node_id || null, file_name: config?.file_name || null }
      showName()
    }
    return field
  },

  /**
   * opens the stored file of the question in the preview - the files of the forms of the app are attachments of the
   * form (openFilePreview())
   *
   * @param {String|null} nodeId
   */
  async openFile (nodeId) {
    try {
      await openFilePreview(nodeId, this.formEditPanel?.formData?.attachments || [])
    } catch (e) {
      Ext.Msg.alert(translate('Open file'), translate('The file could not be opened.'))
    }
  },

  setConfigFieldReadOnly (field) {
    if (field.isFileField) {
      field.uploadButton.setDisabled(this.readOnly)
    } else if (field instanceof Ext.form.Checkbox) {
      // a read only checkbox can still be clicked
      field.setDisabled(this.readOnly)
    } else {
      field.setReadOnly(this.readOnly)
    }
  },

  setConfigValues (config) {
    _.forEach(this.configFields, (field, key) => {
      if (field.isFileField) {
        field.setFileValue(config)
      } else if (field instanceof Ext.form.Checkbox) {
        // not set (e.g. a question saved without the setting): the default of the type, like the server
        field.setValue(config?.[key] ?? field.configDefault ?? false)
      } else {
        field.setValue(config?.[key] ?? '')
      }
    })
  },

  getConfigValues () {
    const config = { ...(this.record?.get('config') || {}) }
    _.forEach(this.configFields, (field, key) => {
      if (field.isFileField) {
        Object.assign(config, field.fileValue)
      } else if (field instanceof Ext.form.Checkbox) {
        config[key] = field.getValue()
      } else {
        const value = field.getValue()
        config[key] = value === '' || value === undefined ? null : value
      }
    })
    return config
  },

  // --- load / commit ---

  loadItem (record) {
    this.record = record || null
    if (!this.rendered) {
      return
    }
    this.loading = true
    const data = record?.data || {}
    const type = this.itemTypes[data.type] || {}
    const lang = this.getLang()

    setShown(this.emptyInfo, !record)
    // not _.forEach(): it stops at the first false - setShown() returns false for a field not rendered yet (or not
    // changed), so the fields after it kept their state (e.g. the question shown without a selected question)
    for (const field of [this.typeCombo, this.labelField, this.descriptionField, this.indentationField]) {
      setShown(field, !!record)
    }

    if (record) {
      this.typeCombo.setValue(data.type)
      this.typeCombo.setDisabled(this.readOnly || !this.formEditPanel.isNewItem(data.id))

      const labelName = type.expectsAnswer ? translate('Question') : (data.type === 'section' ? translate('Section title') : translate('Title'))
      this.setFieldLabel(this.labelField, labelName)
      this.setFieldLabel(this.descriptionField, data.type === 'text' ? translate('Text') : translate('Description'))
      const recordClass = Tine.Tinebase.data.RecordMgr.get('Forms', 'FormItem')
      for (const field of [this.labelField, this.descriptionField]) {
        field.configure(recordClass)
      }
      this.labelField.setValue(_.cloneDeep(data.label || []))
      this.descriptionField.setValue(_.cloneDeep(data.description || []))

      this.requiredCombo.setValue(data.required || 'no')
      this.visibilityCombo.setValue(data.visibility || 'always')
      this.indentationField.setValue(data.indentation || 1)
      this.ruleMatchCombo.setValue(data.rule_match || 'any')
      this.rulesGrid.store.loadData((data.rules || []).map((rule) => ({ ...rule })))

      this.buildConfigFields(data.type, data.config)
      this.choicesGrid.store.localizedLang = lang
      this.choicesGrid.setStoreFromArray(_.cloneDeep(data.choices || []))
    } else {
      this.configContainer.removeAll(true)
      this.configFields = {}
    }
    this.updateVisibility()
    this.loading = false
  },

  setFieldLabel (field, label) {
    field.fieldLabel = label
    const labelEl = field.rendered ? field.getEl().up('.x-form-item')?.child('label') : null
    if (labelEl) {
      labelEl.update(Ext.util.Format.htmlEncode(label) + ':')
    }
  },

  updateVisibility () {
    const record = this.record
    const type = this.itemTypes[record?.get('type')] || {}
    const required = this.requiredCombo.getValue()
    const visibility = this.visibilityCombo.getValue()

    const changed = [
      setShown(this.requiredCombo, !!record && !!type.expectsAnswer),
      setShown(this.visibilityCombo, !!record),
      setShown(this.rulesContainer, !!record && (visibility === 'if' || (type.expectsAnswer && required === 'if'))),
      setShown(this.choicesContainer, !!record && !!type.hasChoices),
      setShown(this.configContainer, !!record && _.size(this.configFields) > 0)
    ]
    if (changed.some(Boolean)) {
      this.doLayout()
    }
    // fields shown / hidden above the options grid move its top
    this.fitChoicesGridTask.delay(10)
  },

  /**
   * the type of a new question changes: its settings get the defaults of the new type, its options are kept only if
   * the new type has options. The conditions of other questions to it that don't fit the new type any more (e.g.
   * "chosen" for a question that became a short text) are removed, like when the question is deleted - after asking.
   */
  onTypeChange () {
    if (!this.record) {
      return
    }
    const type = this.typeCombo.getValue()
    const oldType = this.record.get('type')
    const typeDef = this.itemTypes[type] || {}
    this.commit()

    const itemId = this.record.get('id')
    const changedItem = { ...this.record.data, type, choices: typeDef.hasChoices ? (this.record.get('choices') || []) : [] }
    const fits = (rule) => rule.item_id !== itemId || ruleFits(rule, changedItem, this.itemTypes)
    const referencing = this.formEditPanel.store.getRange().filter((r) => r !== this.record &&
      !(r.get('rules') || []).every(fits))

    const changeType = () => {
      referencing.forEach((r) => r.set('rules', (r.get('rules') || []).filter(fits)))
      this.record.set('type', type)
      this.record.set('config', _.mapValues(typeDef.config || {}, (def) => def.default))
      if (!typeDef.hasChoices) {
        this.record.set('choices', [])
      }
      if (!typeDef.expectsAnswer) {
        this.record.set('required', 'no')
      }
      this.loadItem(this.record)
      this.fireEvent('itemchange', this.record)
      if (referencing.length) {
        // the flags of the questions whose conditions are removed
        this.formEditPanel.itemsGrid.getView().refresh()
      }
    }

    if (!referencing.length) {
      changeType()
      return
    }
    Ext.MessageBox.confirm(
      translate('Change type'),
      translate('Conditions of other questions refer to this question and do not fit its new type. These conditions will be deleted. Continue?'),
      (button) => {
        if (button === 'yes') {
          changeType()
        } else {
          this.typeCombo.setValue(oldType)
        }
      }
    )
  },

  onFieldChange () {
    if (this.loading) {
      return
    }
    this.commit()
    this.updateVisibility()
  },

  /**
   * required "if a condition is met": a question required under a condition is mostly shown only under it, so the
   * visibility becomes "if a condition is met" too - only when required changes to it, the user can set it back
   */
  onRequiredChange () {
    if (this.loading || !this.record) {
      return
    }
    if (this.requiredCombo.getValue() === 'if' && this.record.get('required') !== 'if') {
      this.visibilityCombo.setValue('if')
    }
    this.onFieldChange()
  },

  onTextChange () {
    if (this.loading) {
      return
    }
    this.commit()
  },

  /**
   * writes the fields into the record of the question
   */
  /**
   * the localizations of a localized field, without empty texts
   */
  getLocalizations (field) {
    return _.filter(_.cloneDeep(field.getValue() || []), (l) => l.text !== '' && l.text !== null && l.text !== undefined)
  },

  /**
   * the question is shown, it can't be changed (e.g. without the edit grant on the form)
   */
  setReadOnly (readOnly) {
    this.readOnly = !!readOnly
    _.forEach(this.recordFields, (field) => {
      if (field !== this.typeCombo) {
        field.setReadOnly?.(this.readOnly)
      }
    })
    this.typeCombo.setDisabled(this.readOnly || !this.record || !this.formEditPanel.isNewItem(this.record.get('id')))
    this.rulesGrid.getTopToolbar()?.setDisabled(this.readOnly)
    this.choicesGrid.setReadOnly(this.readOnly)
    _.forEach(this.configFields, (field) => this.setConfigFieldReadOnly(field))
  },

  commit () {
    const record = this.record
    if (!record || !this.rendered || this.loading || this.readOnly) {
      return
    }
    const type = this.itemTypes[record.get('type')] || {}
    const indentation = Math.min(Math.max(parseInt(this.indentationField.getValue(), 10) || 1, 1), MAX_INDENTATION)

    const values = {
      label: this.getLocalizations(this.labelField),
      description: this.getLocalizations(this.descriptionField),
      required: type.expectsAnswer ? (this.requiredCombo.getValue() || 'no') : 'no',
      visibility: this.visibilityCombo.getValue() || 'always',
      rule_match: this.ruleMatchCombo.getValue() || 'any',
      rules: this.rulesGrid.store.getRange().map((r) => _.pick(r.data, ['item_id', 'choice_id', 'operator', 'value'])),
      indentation,
      config: this.getConfigValues(),
      choices: type.hasChoices
        ? this.choicesGrid.getFromStoreAsArray().map((choice, idx) => ({ ...choice, sorting: idx + 1 }))
        : []
    }
    const changed = _.pickBy(values, (value, key) => !_.isEqual(record.get(key), value))
    if (_.isEmpty(changed)) {
      return
    }
    record.beginEdit()
    _.forEach(changed, (value, key) => record.set(key, value))
    record.endEdit()
    this.fireEvent('itemchange', record)
  }
})

export default ItemPanel
