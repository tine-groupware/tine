/*
 * tine Groupware
 *
 * @package     Forms
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * the rules of the items (visibility = if / required = if), the same as on the server
 * (Forms_Controller_FormResponse::_isVisible() / _ruleMatches()) - the server decides, the client only shows /
 * hides the questions while the form is filled in
 *
 * items: plain data of Forms_Model_FormItem, answersByItem: item id => plain data of Forms_Model_Answer,
 * itemTypes: registry itemTypes of Forms (type id => {expectsAnswer, hasChoices, valueField})
 */

const BOOL_FIELD = 'value_bool'
const CHOICES_FIELD = 'value_choices'

const isTicked = (value) => value === true || value === 1 || value === '1' || value === 'true'

/**
 * true / false, null: no value (yes / no of a consent)
 */
export const parseBool = (value) => {
  if (isTicked(value)) {
    return true
  }
  return value === false || value === 0 || value === '0' || value === 'false' ? false : null
}

/**
 * whether a consent is answered with yes or no (two checkboxes) instead of a single checkbox - config yes_no of the
 * item type (like Forms_ItemType_Consent::isYesNo(), a type without it: no)
 */
export const isYesNo = (item, itemTypes) => {
  const definition = itemTypes?.[item?.type]?.config?.yes_no
  if (!definition) {
    return false
  }
  const value = item.config?.yes_no
  return value === null || value === undefined || value === '' ? !!definition.default : !!value
}

/**
 * the chosen choice ids of an answer (strings, unique)
 */
export const getChosenIds = (answer) => {
  const value = answer?.[CHOICES_FIELD]
  if (!Array.isArray(value)) {
    return []
  }
  return [...new Set(value.filter((id) => typeof id === 'string' && id !== ''))]
}

export const expectsAnswer = (item, itemTypes) => !!itemTypes?.[item?.type]?.expectsAnswer

/**
 * whether the answer of the item is empty (a consent with yes / no: neither, a single checkbox: not ticked)
 */
export const isEmpty = (item, answer, itemTypes) => {
  const valueField = itemTypes?.[item?.type]?.valueField
  if (!answer || !valueField) {
    return true
  }
  if (valueField === CHOICES_FIELD) {
    return getChosenIds(answer).length === 0
  }
  if (valueField === BOOL_FIELD) {
    return isYesNo(item, itemTypes) ? parseBool(answer[BOOL_FIELD]) === null : !isTicked(answer[BOOL_FIELD])
  }
  const value = answer[valueField]
  return value === null || value === undefined || (typeof value === 'string' && value.trim() === '')
}

const getComparableValue = (item, answer, itemTypes) => {
  const valueField = itemTypes[item.type].valueField
  if (valueField === CHOICES_FIELD) {
    return getChosenIds(answer)
  }
  if (valueField === BOOL_FIELD) {
    return isYesNo(item, itemTypes) ? parseBool(answer[BOOL_FIELD]) : isTicked(answer[BOOL_FIELD])
  }
  return answer[valueField]
}

/**
 * a number like the server takes it (PHP is_numeric()): decimal with an optional sign, decimal point and exponent,
 * blanks around it - no hex (0x10), no decimal comma (12,5), no Infinity
 */
const NUMBER = /^\s*[+-]?(\d+(\.\d*)?|\.\d+)([eE][+-]?\d+)?\s*$/

/**
 * @param {*} value
 * @return {Number|null} the number, null if the value is no number for the server
 */
export const parseNumber = (value) => {
  if (typeof value === 'number') {
    return isFinite(value) ? value : null
  }
  if (typeof value !== 'string' || !NUMBER.test(value)) {
    return null
  }
  const number = Number(value)
  return isFinite(number) ? number : null
}

export const isNumeric = (value) => parseNumber(value) !== null

const valueEquals = (value, ruleValue) => {
  if (Array.isArray(value)) {
    return value.includes(String(ruleValue))
  }
  if (typeof value === 'boolean') {
    return value === ['1', 'true', 'on', 'yes'].includes(String(ruleValue).trim().toLowerCase())
  }
  if (isNumeric(value) && isNumeric(ruleValue)) {
    return parseNumber(value) === parseNumber(ruleValue)
  }
  return String(value ?? '').trim().toLowerCase() === String(ruleValue ?? '').trim().toLowerCase()
}

/**
 * evaluates the rules of a form for the given answers
 */
export class RuleEvaluator {
  constructor (items, answersByItem, itemTypes) {
    this.items = items || []
    this.itemsById = Object.fromEntries(this.items.map((item) => [item.id, item]))
    this.answersByItem = answersByItem || {}
    this.itemTypes = itemTypes || {}
    this.visible = {}
  }

  isVisible (item) {
    if (item.id in this.visible) {
      return this.visible[item.id]
    }
    if (item.visibility !== 'if') {
      return (this.visible[item.id] = true)
    }
    // rules in a cycle: not visible
    this.visible[item.id] = false
    return (this.visible[item.id] = this.rulesMatch(item) ?? true)
  }

  isRequired (item) {
    if (item.required === 'yes') {
      return true
    }
    return item.required === 'if' && !!this.rulesMatch(item)
  }

  /**
   * @return {Boolean|null} null: the item has no rules
   */
  rulesMatch (item) {
    const rules = item.rules || []
    if (rules.length === 0) {
      return null
    }
    const matchAll = item.rule_match === 'all'
    for (const rule of rules) {
      const matches = this.ruleMatches(rule)
      if (matchAll && !matches) {
        return false
      }
      if (!matchAll && matches) {
        return true
      }
    }
    return matchAll
  }

  ruleMatches (rule) {
    const refItem = this.itemsById[rule.item_id]
    if (!refItem || !expectsAnswer(refItem, this.itemTypes)) {
      return false
    }
    // answers of items that are not shown don't count
    const answer = this.isVisible(refItem) ? this.answersByItem[refItem.id] : null
    const empty = isEmpty(refItem, answer, this.itemTypes)
    const value = empty ? null : getComparableValue(refItem, answer, this.itemTypes)
    const ruleValue = rule.value
    const choiceId = rule.choice_id

    switch (rule.operator) {
      case 'chosen':
      case 'not_chosen': {
        // a consent is chosen with yes (ticked), not with no
        const chosen = !empty && (choiceId
          ? Array.isArray(value) && value.includes(choiceId)
          : typeof value !== 'boolean' || value)
        return rule.operator === 'chosen' ? chosen : !chosen
      }
      case 'answered':
        return !empty
      case 'not_answered':
        return empty
      case 'equals':
        return !empty && valueEquals(value, choiceId || ruleValue)
      case 'not_equals':
        return empty || !valueEquals(value, choiceId || ruleValue)
      case 'greater_or_equal':
        return isNumeric(value) && isNumeric(ruleValue) && parseNumber(value) >= parseNumber(ruleValue)
      case 'less':
        return isNumeric(value) && isNumeric(ruleValue) && parseNumber(value) < parseNumber(ruleValue)
    }
    return false
  }
}

/**
 * the operators that fit the referenced item
 */
export const getOperators = (refItem, itemTypes) => {
  const type = itemTypes?.[refItem?.type]
  if (!type?.expectsAnswer) {
    return []
  }
  if (type.hasChoices || type.valueField === BOOL_FIELD) {
    return ['chosen', 'not_chosen']
  }
  if (type.valueField === 'value_number') {
    return ['answered', 'not_answered', 'equals', 'not_equals', 'greater_or_equal', 'less']
  }
  return ['answered', 'not_answered', 'equals', 'not_equals']
}

/**
 * whether a rule fits the referenced item, like the server checks it when the form is saved
 * (Forms_Controller_Form::_ruleFits()): the item expects an answer, the operator is one of its type, the option is one
 * of its options, the value of "at least" / "less than" is a number
 */
export const ruleFits = (rule, refItem, itemTypes) => {
  if (!rule || !getOperators(refItem, itemTypes).includes(rule.operator)) {
    return false
  }
  if (rule.choice_id) {
    const choices = Array.isArray(refItem.choices) ? refItem.choices : []
    if (!itemTypes[refItem.type].hasChoices || !choices.some((choice) => choice?.id === rule.choice_id)) {
      return false
    }
  }
  return !['greater_or_equal', 'less'].includes(rule.operator) || isNumeric(rule.value)
}

/**
 * "YYYY-MM-DD" (with time: "YYYY-MM-DD HH:MM", also "T" and seconds) of a real date
 */
export const isValidDate = (value, withTime) => {
  const m = withTime
    ? /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(:\d{2})?$/.exec(value)
    : /^(\d{4})-(\d{2})-(\d{2})$/.exec(value)
  if (!m) {
    return false
  }
  const [year, month, day] = [Number(m[1]), Number(m[2]), Number(m[3])]
  const date = new Date(Date.UTC(year, month - 1, day))
  const dateOk = date.getUTCFullYear() === year && date.getUTCMonth() === month - 1 && date.getUTCDate() === day
  return dateOk && (!withTime || (Number(m[4]) <= 23 && Number(m[5]) <= 59))
}

/**
 * whether the condition compares the value (or the option) - "answered" / "not answered" don't
 */
export const usesValue = (operator) => !['answered', 'not_answered'].includes(operator)

/**
 * how the value of a condition on the question is entered and stored: 'number', 'date' (YYYY-MM-DD), 'datetime'
 * (YYYY-MM-DD HH:MM, a date with time) or 'text'
 */
export const getValueKind = (refItem, itemTypes) => {
  if (itemTypes?.[refItem?.type]?.valueField === 'value_number') {
    return 'number'
  }
  if (refItem?.type === 'date') {
    return refItem.config?.with_time ? 'datetime' : 'date'
  }
  return 'text'
}

const isDateKind = (kind) => kind === 'date' || kind === 'datetime'

/**
 * the stored value of a condition as number / Date (local time) / text
 *
 * The condition compares dates as text with the stored answer (Forms_Controller_FormResponse::_ruleMatches()), so only
 * the format of the answers fits: no "T", no seconds.
 *
 * @return {Number|Date|String|null} null: no value or a value that doesn't fit the question
 */
export const parseRuleValue = (kind, value) => {
  if (value === null || value === undefined || value === '') {
    return null
  }
  if (kind === 'number') {
    return parseNumber(value)
  }
  if (isDateKind(kind)) {
    const text = String(value).trim()
    if (text.length !== (kind === 'date' ? 10 : 16) || text.includes('T') || !isValidDate(text, kind === 'datetime')) {
      return null
    }
    const [year, month, day, hours = 0, minutes = 0] = text.split(/[- :]/).map(Number)
    return new Date(year, month - 1, day, hours, minutes)
  }
  return String(value)
}

/**
 * the value of the field as stored in the condition, see parseRuleValue()
 *
 * @return {String|null} null: no value
 */
export const formatRuleValue = (kind, value) => {
  if (value === null || value === undefined || value === '') {
    return null
  }
  if (kind === 'number') {
    const number = parseNumber(value)
    return number === null ? null : String(number)
  }
  if (isDateKind(kind)) {
    if (!(value instanceof Date)) {
      return null
    }
    const pad = (number, length = 2) => String(number).padStart(length, '0')
    const date = [pad(value.getFullYear(), 4), pad(value.getMonth() + 1), pad(value.getDate())].join('-')
    return kind === 'date' ? date : date + ' ' + pad(value.getHours()) + ':' + pad(value.getMinutes())
  }
  return String(value)
}
