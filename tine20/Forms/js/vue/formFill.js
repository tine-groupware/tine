/*
 * tine Groupware
 *
 * @package     Forms
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * the logic of the public form (FormFill.vue), no dependencies on Vue / ExtJS
 *
 * state: item id => answer values of the item (value_text, value_number, value_choices, value_bool, value_node_id,
 * value_label, id of the stored answer). The server checks everything again on save - the checks here only show the
 * errors before sending.
 */

import { RuleEvaluator, getChosenIds, isEmpty, isNumeric, isYesNo, parseBool, parseNumber } from '../rules'

export const getSortedItems = (form) => [...(form?.items || [])]
  .sort((a, b) => (a.sorting || 0) - (b.sorting || 0))

export const getSortedChoices = (item) => [...(item?.choices || [])]
  .sort((a, b) => (a.sorting || 0) - (b.sorting || 0))

const getItemId = (answer) => answer?.item_id?.id || answer?.item_id

/**
 * the state of the fields from the stored answers
 */
export const createAnswerState = (form, answers, itemTypes) => {
  const byItem = {}
  for (const answer of answers || []) {
    byItem[getItemId(answer)] = answer
  }
  const state = {}
  for (const item of getSortedItems(form)) {
    if (!itemTypes?.[item.type]?.expectsAnswer) {
      continue
    }
    const answer = byItem[item.id] || {}
    state[item.id] = {
      id: answer.id || null,
      item_id: item.id,
      value_text: answer.value_text ?? '',
      value_number: answer.value_number ?? '',
      value_choices: getChosenIds(answer),
      // a consent with yes / no: true / false / null (not answered), a single checkbox: ticked
      value_bool: isYesNo(item, itemTypes) ? parseBool(answer.value_bool) : parseBool(answer.value_bool) === true,
      value_node_id: answer.value_node_id || null,
      value_label: answer.value_label || null
    }
  }
  return state
}

export const createEvaluator = (form, state, itemTypes) => new RuleEvaluator(form?.items || [], state, itemTypes)

/**
 * the items shown with the current answers
 */
export const getVisibleItems = (form, state, itemTypes) => {
  const evaluator = createEvaluator(form, state, itemTypes)
  return getSortedItems(form).filter((item) => evaluator.isVisible(item))
}

/**
 * the choice ids chosen in the stored answers (a full choice stays possible for them)
 */
export const getStoredChoiceIds = (answers) => new Set((answers || []).flatMap((answer) => getChosenIds(answer)))

export const isChoiceFull = (choice, storedChoiceIds) => {
  const total = choice?.total_places
  if (total === null || total === undefined || total === '') {
    return false
  }
  return Number(choice.booked_places || 0) >= Number(total) && !storedChoiceIds?.has(choice.id)
}

/**
 * the answers to save: only the shown questions with an answer (ids of stored answers are kept)
 */
export const toAnswers = (form, state, itemTypes) => {
  const evaluator = createEvaluator(form, state, itemTypes)
  const answers = []
  for (const item of getSortedItems(form)) {
    const valueField = itemTypes?.[item.type]?.valueField
    const values = state[item.id]
    if (!valueField || !values || !evaluator.isVisible(item) || isEmpty(item, values, itemTypes)) {
      continue
    }
    const answer = { item_id: item.id }
    if (values.id) {
      answer.id = values.id
    }
    if (valueField === 'value_number') {
      // like the server parses it - a value that is no number goes as it is (the server refuses it)
      answer.value_number = parseNumber(values.value_number) ?? values.value_number
    } else if (valueField === 'value_choices') {
      answer.value_choices = getChosenIds(values)
    } else if (valueField === 'value_node_id') {
      answer.value_node_id = values.value_node_id
      answer.value_label = values.value_label
    } else {
      answer[valueField] = values[valueField]
    }
    answers.push(answer)
  }
  return answers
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

const isNumber = (value) => isNumeric(value)

/**
 * the longest text of a short / long text question, like the server: its setting max_length, at most 16383
 * (Forms_ItemType_ShortText::MAX_LENGTH)
 */
export const getMaxLength = (item) => Math.min(
  Number(item?.config?.max_length) || (item?.type === 'short_text' ? 255 : 16383),
  16383
)

/**
 * the errors of the shown questions (item id => message), like the server checks them
 *
 * @param {Function} formatMessage (message, params) => translated message (format-message syntax)
 * @param {Set} storedChoiceIds choices of the stored answers (may be chosen also if full)
 */
export const validate = (form, state, itemTypes, formatMessage, storedChoiceIds = new Set()) => {
  const evaluator = createEvaluator(form, state, itemTypes)
  const errors = {}
  for (const item of getSortedItems(form)) {
    const values = state[item.id]
    if (!values || !evaluator.isVisible(item)) {
      continue
    }
    const config = item.config || {}
    if (isEmpty(item, values, itemTypes)) {
      if (evaluator.isRequired(item)) {
        errors[item.id] = formatMessage('Please answer this question.')
      }
      continue
    }
    // a required consent is given with yes only - no is an answer, but the form can't be sent with it
    if (isYesNo(item, itemTypes) && parseBool(values.value_bool) === false && evaluator.isRequired(item)) {
      errors[item.id] = formatMessage('Please give your consent to send the form.')
      continue
    }
    switch (item.type) {
      case 'short_text':
      case 'long_text': {
        const max = getMaxLength(item)
        if (String(values.value_text).length > max) {
          errors[item.id] = formatMessage('Please enter at most {max} characters.', { max })
        }
        break
      }
      case 'number': {
        const value = values.value_number
        if (!isNumber(value)) {
          errors[item.id] = formatMessage('Please enter a number.')
        } else if (config.integer && !Number.isInteger(parseNumber(value))) {
          errors[item.id] = formatMessage('Please enter a whole number.')
        } else if (isNumber(config.min ?? '') && parseNumber(value) < parseNumber(config.min)) {
          errors[item.id] = formatMessage('Please enter a number of at least {min}.', { min: config.min })
        } else if (isNumber(config.max ?? '') && parseNumber(value) > parseNumber(config.max)) {
          errors[item.id] = formatMessage('Please enter a number of at most {max}.', { max: config.max })
        }
        break
      }
      case 'date': {
        // like Forms_ItemType_Date: "YYYY-MM-DD" / "YYYY-MM-DD HH:MM", a real date
        const withTime = !!config.with_time
        if (!isValidDate(String(values.value_text).trim(), withTime)) {
          errors[item.id] = withTime ? formatMessage('Please enter a date and a time.') : formatMessage('Please enter a date.')
        }
        break
      }
      case 'multi_choice': {
        const count = getChosenIds(values).length
        if (isNumber(config.min_choices ?? '') && count < Number(config.min_choices)) {
          errors[item.id] = formatMessage('Please choose at least {min} options.', { min: config.min_choices })
        } else if (isNumber(config.max_choices ?? '') && count > Number(config.max_choices)) {
          errors[item.id] = formatMessage('Please choose at most {max} options.', { max: config.max_choices })
        }
        break
      }
    }
    if (!errors[item.id] && itemTypes?.[item.type]?.hasChoices) {
      const full = getSortedChoices(item)
        .find((choice) => getChosenIds(values).includes(choice.id) && isChoiceFull(choice, storedChoiceIds))
      if (full) {
        errors[item.id] = formatMessage('There are no places left for this option.')
      }
    }
  }
  return errors
}
