/*
 * tine Groupware
 *
 * @package     Forms
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

import { t, getItemTypes, getText, getDefaultLanguage, createUploadButton, getOriginalJson, getOriginalValue } from './common'
import { RuleEvaluator, getChosenIds, isEmpty } from './rules'

Ext.ns('Tine.Forms')

const encode = (text) => Ext.util.Format.htmlEncode(text ?? '')
const nl2br = (text) => encode(text).replace(/\n/g, '<br />')

/**
 * sets the html of a box, also before it is rendered
 */
const setHtml = (box, html) => {
  if (box.rendered) {
    box.getEl().update(html)
  } else {
    box.html = html
  }
}

/**
 * the answers of a response, shown as the form with its fields (e.g. in the registration dialog): the admin sees and
 * changes the answers, questions are shown / hidden by their rules like in the public form. With preview: true it is
 * the preview of the form editor.
 *
 * It is a field of the edit dialog of the owner (e.g. name 'form_response'): the form comes from the owner
 * (setForm()), getValue() / setValue() with the data of Forms_Model_FormResponse. The server checks the answers on
 * save, its errors per question are shown with markErrors().
 */
Tine.Forms.ResponsePanel = Ext.extend(Ext.Panel, {
  /**
   * @cfg {String} name of the field in the record of the dialog
   */
  name: 'form_response',

  /**
   * @cfg {Boolean} preview of the form editor (no response)
   */
  preview: false,

  isFormField: true,
  border: false,
  autoScroll: true,
  bodyStyle: 'padding: 10px;',
  cls: 'forms-response-panel',

  /**
   * the fields of the questions are not fields of the dialog's form (Ext.FormPanel collects the fields of every added
   * container by these bubbling events): the dialog would check them (e.g. an invalid value in the preview blocks
   * saving the event, admins save answers without checks) - the panel itself is the field
   */
  bubbleEvents: [],

  initComponent () {
    this.itemTypes = getItemTypes()
    this.form = null
    this.response = null
    this.rows = {}
    if (this.preview) {
      this.isFormField = false
    }
    Tine.Forms.ResponsePanel.superclass.initComponent.call(this)
  },

  getLang () {
    return this.lang || this.response?.language || getDefaultLanguage()
  },

  /**
   * @param {Object} form data of Forms_Model_Form with items and choices
   * @param {Object|null} response data of Forms_Model_FormResponse (null: keep the current one)
   * @param {String|null} lang language of the texts (default: language of the response)
   */
  setForm (form, response, lang) {
    this.form = form
    if (response !== undefined && response !== null) {
      this.response = response
    }
    this.lang = lang || null
    this.renderForm()
  },

  getSortedItems () {
    return _.sortBy(this.form?.items || [], (item) => item.sorting || 0)
  },

  renderForm () {
    const answers = _.size(this.rows) ? this.getAnswersByItem() : this.getResponseAnswersByItem()
    this.removeAll(true)
    this.rows = {}

    const items = this.getSortedItems()
    if (!items.length) {
      this.add({ xtype: 'box', html: '<div class="forms-response-empty">' + encode(t('The form has no questions yet.')) + '</div>' })
    }
    items.forEach((item) => {
      const row = this.createRow(item, answers[item.id])
      this.rows[item.id] = row
      this.add(row.container)
    })
    this.doLayout()
    this.updateRules()
  },

  createRow (item, answer) {
    const lang = this.getLang()
    const type = this.itemTypes[item.type] || {}
    const label = getText(item.label, lang)
    const description = getText(item.description, lang)
    const level = Math.min(Math.max(parseInt(item.level, 10) || 1, 1), 5)
    const row = { item, type, answer }

    const parts = []
    if (item.type === 'section') {
      parts.push({ xtype: 'box', html: '<h3 class="forms-section-title">' + encode(label) + '</h3>' })
    } else if (!['consent', 'file_ack'].includes(item.type) || !label) {
      row.labelBox = new Ext.BoxComponent({ html: this.renderLabel(label, false), cls: 'forms-item-label' })
      parts.push(row.labelBox)
    }
    if (description) {
      parts.push({ xtype: 'box', cls: 'forms-item-description', html: '<div>' + nl2br(description) + '</div>' })
    }

    if (type.expectsAnswer) {
      row.field = this.createField(item, answer, label)
      if (row.field) {
        parts.push(row.field)
      }
    }
    row.errorBox = new Ext.BoxComponent({ cls: 'forms-item-error', html: '', hidden: true })
    parts.push(row.errorBox)

    row.container = new Ext.Container({
      cls: 'forms-response-item forms-type-' + item.type,
      style: 'margin: 0 0 12px ' + ((level - 1) * 20) + 'px;',
      items: parts
    })
    return row
  },

  renderLabel (label, required) {
    return '<div>' + encode(label) + (required ? ' <span class="forms-flag-required">*</span>' : '') + '</div>'
  },

  createField (item, answer, label) {
    const onChange = () => this.onAnswerChange()
    const lang = this.getLang()
    const config = item.config || {}
    const fieldName = 'forms-' + item.id + '-' + Ext.id()

    const choiceLabel = (choice) => {
      const infos = []
      if (choice.price !== null && choice.price !== undefined && choice.price !== '' && Number(choice.price) !== 0) {
        infos.push(Ext.util.Format.money(choice.price))
      }
      if (!this.preview && choice.total_places !== null && choice.total_places !== undefined && choice.total_places !== '') {
        infos.push(String.format(t('{0} of {1} places booked'), choice.booked_places || 0, choice.total_places))
      }
      return encode(getText(choice.label, lang)) + (infos.length ? ' <span class="forms-choice-info">(' + encode(infos.join(', ')) + ')</span>' : '')
    }
    const choices = _.sortBy(item.choices || [], (choice) => choice.sorting || 0)
    const chosen = getChosenIds(answer)

    switch (item.type) {
      case 'short_text':
      case 'long_text': {
        const FieldClass = item.type === 'short_text' ? Ext.form.TextField : Ext.form.TextArea
        const field = new FieldClass({
          hideLabel: true,
          anchor: '100%',
          enableKeyEvents: true,
          maxLength: config.max_length || undefined,
          value: answer?.value_text ?? '',
          listeners: { keyup: _.debounce(onChange, 300), change: onChange }
        })
        field.getAnswer = () => ({ value_text: field.getValue() })
        return field
      }
      case 'number': {
        const field = new Ext.form.NumberField({
          hideLabel: true,
          width: 150,
          allowDecimals: !config.integer,
          minValue: config.min ?? Number.NEGATIVE_INFINITY,
          maxValue: config.max ?? Number.MAX_VALUE,
          enableKeyEvents: true,
          value: answer?.value_number ?? '',
          listeners: { keyup: _.debounce(onChange, 300), change: onChange }
        })
        field.getAnswer = () => {
          const value = field.getValue()
          return { value_number: value === '' || value === undefined ? null : value }
        }
        return field
      }
      case 'single_choice':
      case 'multi_choice': {
        if (!choices.length) {
          return new Ext.BoxComponent({ html: '<i>' + encode(t('No answers yet.')) + '</i>' })
        }
        const single = item.type === 'single_choice'
        const field = new (single ? Ext.form.RadioGroup : Ext.form.CheckboxGroup)({
          hideLabel: true,
          columns: 1,
          items: choices.map((choice) => ({
            boxLabel: choiceLabel(choice),
            name: single ? fieldName : fieldName + '-' + choice.id,
            inputValue: choice.id,
            choiceId: choice.id,
            checked: chosen.includes(choice.id)
          })),
          listeners: { change: onChange }
        })
        field.getAnswer = () => ({
          value_choices: field.items.getRange().filter((box) => box.getValue()).map((box) => box.choiceId)
        })
        if (single) {
          // a single choice can be cleared again by a click on it (it may be optional)
          field.on('afterrender', () => {
            field.items.each((radio) => {
              radio.wasChecked = radio.getValue()
              radio.getEl().on('click', () => {
                if (radio.wasChecked) {
                  radio.setValue(false)
                  onChange()
                }
                field.items.each((other) => { other.wasChecked = other.getValue() })
              })
            })
          })
        }
        return field
      }
      case 'dropdown': {
        const field = new Ext.form.ComboBox({
          hideLabel: true,
          width: 300,
          mode: 'local',
          triggerAction: 'all',
          editable: false,
          valueField: 'value',
          displayField: 'text',
          store: new Ext.data.ArrayStore({
            fields: ['value', 'text'],
            data: [['', '']].concat(choices.map((choice) => [choice.id, getText(choice.label, lang)]))
          }),
          value: chosen[0] || '',
          listeners: { select: onChange }
        })
        field.getAnswer = () => ({ value_choices: field.getValue() ? [field.getValue()] : [] })
        return field
      }
      case 'consent':
      case 'file_ack': {
        let boxLabel = encode(label)
        if (item.type === 'file_ack') {
          boxLabel += ' <span class="forms-choice-info">(' + encode(config.file_name || t('No file yet')) + ')</span>'
        }
        const field = new Ext.form.Checkbox({
          hideLabel: true,
          boxLabel: boxLabel + '<span class="forms-required-marker"></span>',
          checked: !isEmpty(item, answer, this.itemTypes),
          listeners: { check: onChange }
        })
        field.getAnswer = () => ({ value_bool: field.getValue() })
        return field
      }
      case 'file_upload': {
        const nameBox = new Ext.form.DisplayField({ value: encode(answer?.value_label || t('No file yet')) })
        const field = new Ext.Container({
          layout: 'hbox',
          height: 26,
          items: [nameBox, { xtype: 'spacer', width: 10 }, createUploadButton({ text: t('Upload file') }, (tempFile) => {
            field.fileAnswer = { value_node_id: tempFile.id, value_label: tempFile.name }
            nameBox.setValue(encode(tempFile.name))
            onChange()
          })]
        })
        field.fileAnswer = answer?.value_node_id ? _.pick(answer, ['value_node_id', 'value_label']) : {}
        field.getAnswer = () => ({ ...field.fileAnswer })
        return field
      }
    }
    return null
  },

  /**
   * answers of the fields, item id => answer data (fields that are not rendered yet: the loaded answer)
   */
  getAnswersByItem () {
    const answers = {}
    _.forEach(this.rows, (row, itemId) => {
      if (!row.field?.getAnswer) {
        return
      }
      if (row.field.rendered) {
        answers[itemId] = { item_id: itemId, ...row.field.getAnswer() }
      } else if (row.answer) {
        answers[itemId] = { ...row.answer, item_id: itemId }
      }
    })
    return answers
  },

  getResponseAnswersByItem () {
    return _.keyBy(this.response?.answers || [], (answer) => answer.item_id?.id || answer.item_id)
  },

  onAnswerChange () {
    this.updateRules()
    this.fireEvent('answerchange', this)
  },

  /**
   * shows / hides the questions and the required markers by the rules
   */
  updateRules () {
    const evaluator = new RuleEvaluator(this.form?.items || [], this.getAnswersByItem(), this.itemTypes)
    let layout = false
    _.forEach(this.rows, (row) => {
      // only the rows whose state changed (this runs on every change of an answer)
      const visible = evaluator.isVisible(row.item)
      if (row.shownVisible !== visible) {
        row.shownVisible = visible
        row.container.setVisible(visible)
        layout = true
      }
      if (!row.type.expectsAnswer) {
        return
      }
      const required = evaluator.isRequired(row.item)
      if (row.shownRequired === required && row.shownRequiredRendered) {
        return
      }
      row.shownRequired = required
      if (row.labelBox) {
        setHtml(row.labelBox, this.renderLabel(getText(row.item.label, this.getLang()), required))
        row.shownRequiredRendered = true
      } else if (row.field?.rendered) {
        const marker = row.container.getEl()?.child('.forms-required-marker')
        marker?.update(required ? ' <span class="forms-flag-required">*</span>' : '')
        row.shownRequiredRendered = !!marker
      }
    })
    if (layout) {
      this.doLayout()
    }
  },

  /**
   * shows the errors of the server (Forms_Exception_Validation: item id => message)
   */
  markErrors (errors) {
    _.forEach(this.rows, (row, itemId) => {
      const message = errors?.[itemId]
      setHtml(row.errorBox, message ? '<div>' + encode(message) + '</div>' : '')
      row.errorBox.setVisible(!!message)
      row.container[message ? 'addClass' : 'removeClass']('forms-response-item-invalid')
    })
    const first = _.find(this.rows, (row, itemId) => errors?.[itemId])
    first?.container.getEl()?.scrollIntoView(this.body)
  },

  // --- field interface for the edit dialog ---

  getName () {
    return this.name
  },

  setValue (value) {
    this.response = value && typeof value === 'object' ? _.cloneDeep(value) : null
    if (this.form) {
      this.rows = {}
      this.renderForm()
    }
    this.originalValue = JSON.stringify(this.getValue())
    return this
  },

  /**
   * the response with the answers of the visible questions (ids of existing answers are kept)
   */
  getValue () {
    if (!this.form) {
      return this.response
    }
    const evaluator = new RuleEvaluator(this.form.items || [], this.getAnswersByItem(), this.itemTypes)
    const existing = this.getResponseAnswersByItem()
    const answers = []
    _.forEach(this.getAnswersByItem(), (answer, itemId) => {
      const row = this.rows[itemId]
      if (!row || !evaluator.isVisible(row.item) || isEmpty(row.item, answer, this.itemTypes)) {
        return
      }
      // id and meta data of the stored answer: the server checks concurrent changes by seq / last_modified_time
      const stored = existing[itemId]?.id
        ? _.pick(existing[itemId], ['id', 'seq', 'created_by', 'creation_time', 'last_modified_by', 'last_modified_time'])
        : {}
      answers.push({ ...stored, ...answer })
    })
    return {
      ...(this.response || {}),
      form_id: this.form.id || this.response?.form_id,
      language: this.response?.language || this.getLang(),
      answers
    }
  },

  getRawValue () {
    return this.getValue()
  },

  isDirty () {
    // the preview of the editor has nothing to save (it must not make the dialog dirty)
    if (this.preview) {
      return false
    }
    return getOriginalJson(this) !== JSON.stringify(this.getValue())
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

  markInvalid: Ext.emptyFn,

  clearInvalid () {
    this.markErrors({})
  }
})

Ext.reg('forms.responsepanel', Tine.Forms.ResponsePanel)

export default Tine.Forms.ResponsePanel
