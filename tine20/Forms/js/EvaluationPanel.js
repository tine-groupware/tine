/*
 * tine Groupware
 *
 * @package     Forms
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

import { getApp, translate } from './common'

const htmlEncode = (text) => Ext.util.Format.htmlEncode(String(text ?? ''))

/**
 * a percentage in the format of the language of the user, e.g. "33,3 %"
 */
const formatPercent = (percent) => {
  const locale = Tine.Tinebase.registry.get('locale')?.locale || 'en'
  return Number(percent || 0).toLocaleString(locale, { maximumFractionDigits: 1 }) + ' %'
}

/**
 * the evaluation of the answers of a form of the app (tab "Evaluation" of Tine.Forms.FormEditDialog): per question how
 * often each option was chosen (with bars), the numbers (minimum, maximum, average, median, sum), the dates (earliest,
 * latest) and the texts with their count - computed by the server from all responses (Forms.getFormEvaluation)
 */
Tine.Forms.EvaluationPanel = Ext.extend(Ext.Panel, {
  border: false,
  autoScroll: true,
  cls: 'forms-evaluation',

  /**
   * @cfg {Number} textRows rows of the texts of a question shown before "Show all"
   */
  textRows: 10,

  /**
   * @cfg {Function} loadEvaluation the evaluation of the id given to setFormId() - a promise: the form of the app
   *  (Forms.getFormEvaluation), an owner of forms loads the evaluation of its record (e.g. of an event)
   */
  loadEvaluation: (formId) => Tine.Forms.getFormEvaluation(formId),

  initComponent () {
    this.formId = null
    this.evaluation = null
    // item id => all texts shown
    this.expanded = {}
    this.actionReload = new Ext.Action({
      text: translate('Reload'),
      iconCls: 'x-tbar-loading',
      handler: () => this.load(),
      scope: this
    })
    this.tbar = ['->', this.actionReload]
    Tine.Forms.EvaluationPanel.superclass.initComponent.call(this)
  },

  afterRender () {
    Tine.Forms.EvaluationPanel.superclass.afterRender.apply(this, arguments)
    this.body.on('click', this.onBodyClick, this)
    this.renderEvaluation()
  },

  /**
   * the form of the evaluation - it is loaded when it is shown (load())
   *
   * @param {String|null} formId the saved form (no responses for a new one) - or the id that loadEvaluation takes
   */
  setFormId (formId) {
    if (formId !== this.formId) {
      this.formId = formId
      this.evaluation = null
      this.expanded = {}
      this.renderEvaluation()
    }
  },

  /**
   * the evaluation of all responses of the form (again)
   */
  async load () {
    const formId = this.formId
    if (!formId) {
      this.evaluation = null
      this.renderEvaluation()
      return
    }
    const mask = this.rendered ? new Ext.LoadMask(this.getEl()) : null
    mask?.show()
    try {
      const evaluation = await this.loadEvaluation(formId)
      // another form in the meantime: its own evaluation is loaded
      if (formId === this.formId) {
        this.evaluation = evaluation
        this.renderEvaluation()
      }
    } catch (e) {
      Tine.Tinebase.ExceptionHandler.handleRequestException(e)
    } finally {
      mask?.hide()
    }
  },

  renderEvaluation () {
    if (this.rendered) {
      this.body.update(this.getHtml())
    }
  },

  /**
   * "Show all" of the texts of a question
   */
  onBodyClick (e) {
    const link = e.getTarget('.forms-evaluation-more')
    if (link) {
      e.preventDefault()
      this.expanded[link.getAttribute('data-item-id')] = true
      this.renderEvaluation()
    }
  },

  getHtml () {
    const evaluation = this.evaluation
    if (!evaluation || !evaluation.responses) {
      return '<div class="forms-response-empty">' + htmlEncode(translate('No responses yet.')) + '</div>'
    }
    const responses = evaluation.responses
    const html = ['<div class="forms-evaluation-summary">' + htmlEncode(
      String.format(getApp().i18n.ngettext('{0} response', '{0} responses', responses), responses)
    ) + '</div>']
    for (const item of evaluation.items || []) {
      const indent = 'margin-left: ' + (Math.max(1, item.indentation || 1) - 1) * 20 + 'px'
      if (item.kind === 'section') {
        html.push('<div class="forms-evaluation-section" style="' + indent + '">' + htmlEncode(item.label) + '</div>')
        continue
      }
      html.push('<div class="forms-evaluation-item" style="' + indent + '">')
      html.push('<div class="forms-evaluation-question">' + htmlEncode(item.label) + '</div>')
      const notes = [String.format(translate('{0} of {1} answered'), item.answered, responses)]
      if (item.type === 'multi_choice') {
        notes.push(translate('several answers possible'))
      }
      if (item.shown !== undefined) {
        // a single checkbox: the responses that showed it - the base of the percent of its rows
        notes.push(String.format(
          getApp().i18n.ngettext('shown in {0} of {1} response', 'shown in {0} of {1} responses', responses),
          item.shown,
          responses
        ))
      }
      html.push('<div class="forms-evaluation-answered">' + htmlEncode(notes.join(' · ')) + '</div>')
      html.push(this.getRowsHtml(item))
      html.push('</div>')
    }
    return html.join('')
  },

  /**
   * counts with a bar (options, yes / no, texts) or values (numbers, dates)
   */
  getRowsHtml (item) {
    // the texts beyond the most frequent ones of the server: one row "other answers", last - only with all texts, while
    // they are collapsed it would count only a part of the hidden ones
    const rows = (item.rows || []).filter((row) => !row.other)
    const otherRows = (item.rows || []).filter((row) => row.other)
    const limit = item.kind === 'texts' && !this.expanded[item.item_id] ? this.textRows : rows.length
    const shownRows = rows.length > limit ? rows.slice(0, limit) : [...rows, ...otherRows]
    const html = ['<table class="forms-evaluation-rows">']
    for (const row of shownRows) {
      if (Object.prototype.hasOwnProperty.call(row, 'count')) {
        const width = Math.min(100, Math.max(0, Number(row.percent) || 0))
        html.push('<tr>' +
          '<td class="forms-evaluation-label">' + htmlEncode(row.label) + '</td>' +
          '<td class="forms-evaluation-bar"><div><div style="width: ' + width + '%"></div></div></td>' +
          '<td class="forms-evaluation-count">' + htmlEncode(row.count) + '</td>' +
          '<td class="forms-evaluation-percent">' + htmlEncode(formatPercent(row.percent)) + '</td>' +
          '</tr>')
      } else {
        html.push('<tr>' +
          '<td class="forms-evaluation-label">' + htmlEncode(row.label) + '</td>' +
          '<td class="forms-evaluation-value" colspan="3">' + htmlEncode(row.text) + '</td>' +
          '</tr>')
      }
    }
    html.push('</table>')
    if (rows.length > limit) {
      html.push('<a href="#" class="forms-evaluation-more" data-item-id="' + htmlEncode(item.item_id) + '">' +
        htmlEncode(String.format(translate('Show all ({0})'), rows.length)) + '</a>')
    }
    return html.join('')
  }
})

// e.g. the tab "Evaluation" of the event dialog (EventManager)
Ext.reg('forms.evaluationpanel', Tine.Forms.EvaluationPanel)
