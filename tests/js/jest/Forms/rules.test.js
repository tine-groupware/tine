import {
  RuleEvaluator, getChosenIds, getOperators, isEmpty, isYesNo, parseBool, parseNumber, ruleFits, getValueKind,
  parseRuleValue, formatRuleValue, usesValue
} from 'Forms/rules'

const itemTypes = {
  section: { expectsAnswer: false, hasChoices: false, valueField: null },
  short_text: { expectsAnswer: true, hasChoices: false, valueField: 'value_text' },
  number: { expectsAnswer: true, hasChoices: false, valueField: 'value_number' },
  single_choice: { expectsAnswer: true, hasChoices: true, valueField: 'value_choices' },
  // like the registry: answered with yes / no by default
  consent: {
    expectsAnswer: true,
    hasChoices: false,
    valueField: 'value_bool',
    config: { yes_no: { type: 'bool', default: true } }
  },
  file_ack: { expectsAnswer: true, hasChoices: false, valueField: 'value_bool', config: { node_id: { type: 'file' } } }
}

// room (single / double), car (visible if double), parking (required if car answered),
// children (number), child names (visible if children >= 1), loop a <-> b (cycle)
const items = [
  { id: 'room', type: 'single_choice', visibility: 'always', required: 'yes' },
  {
    id: 'car',
    type: 'short_text',
    visibility: 'if',
    rule_match: 'any',
    rules: [{ item_id: 'room', choice_id: 'double', operator: 'chosen' }]
  },
  {
    id: 'parking',
    type: 'number',
    visibility: 'always',
    required: 'if',
    rules: [{ item_id: 'car', operator: 'answered' }]
  },
  { id: 'children', type: 'number', visibility: 'always' },
  {
    id: 'names',
    type: 'short_text',
    visibility: 'if',
    rule_match: 'all',
    rules: [
      { item_id: 'children', operator: 'greater_or_equal', value: '1' },
      { item_id: 'children', operator: 'less', value: 10 }
    ]
  },
  { id: 'a', type: 'short_text', visibility: 'if', rules: [{ item_id: 'b', operator: 'not_answered' }] },
  { id: 'b', type: 'short_text', visibility: 'if', rules: [{ item_id: 'a', operator: 'not_answered' }] },
  // a single checkbox to tick
  { id: 'consent', type: 'consent', visibility: 'always', config: { yes_no: false } },
  // yes or no (the default)
  { id: 'photos', type: 'consent', visibility: 'always' },
  { id: 'photoNames', type: 'short_text', visibility: 'if', rules: [{ item_id: 'photos', operator: 'chosen' }] },
  { id: 'terms', type: 'file_ack', visibility: 'always' },
  {
    id: 'thanks',
    type: 'short_text',
    visibility: 'if',
    rules: [{ item_id: 'consent', operator: 'chosen' }, { item_id: 'section', operator: 'answered' }]
  },
  { id: 'section', type: 'section' }
]
const byId = (id) => items.find((item) => item.id === id)
const evaluate = (answers) => new RuleEvaluator(items, answers, itemTypes)

describe('Forms rules', () => {
  it('shows an item if a choice is chosen', () => {
    expect(evaluate({}).isVisible(byId('car'))).toBe(false)
    expect(evaluate({ room: { value_choices: ['single'] } }).isVisible(byId('car'))).toBe(false)
    expect(evaluate({ room: { value_choices: ['double'] } }).isVisible(byId('car'))).toBe(true)
  })

  it('requires an item if another one is answered - answers of hidden items do not count', () => {
    expect(evaluate({ room: { value_choices: ['double'] }, car: { value_text: 'HH-X 1' } })
      .isRequired(byId('parking'))).toBe(true)
    expect(evaluate({ room: { value_choices: ['double'] }, car: { value_text: '  ' } })
      .isRequired(byId('parking'))).toBe(false)
    expect(evaluate({ room: { value_choices: ['single'] }, car: { value_text: 'HH-X 1' } })
      .isRequired(byId('parking'))).toBe(false)
    expect(evaluate({}).isRequired(byId('room'))).toBe(true)
  })

  it('compares numbers, all rules have to match', () => {
    expect(evaluate({ children: { value_number: 0 } }).isVisible(byId('names'))).toBe(false)
    expect(evaluate({ children: { value_number: 2 } }).isVisible(byId('names'))).toBe(true)
    expect(evaluate({ children: { value_number: '3' } }).isVisible(byId('names'))).toBe(true)
    expect(evaluate({ children: { value_number: 12 } }).isVisible(byId('names'))).toBe(false)
  })

  it('stops at rules in a cycle (like the server)', () => {
    // b is evaluated while a is in progress (a counts as hidden), then a sees b without an answer
    const evaluator = evaluate({})
    expect(evaluator.isVisible(byId('a'))).toBe(true)
    expect(evaluator.isVisible(byId('b'))).toBe(true)
  })

  it('treats a not ticked consent as not chosen, rules to items without answers never match', () => {
    expect(evaluate({ consent: { value_bool: false } }).isVisible(byId('thanks'))).toBe(false)
    expect(evaluate({ consent: { value_bool: '1' } }).isVisible(byId('thanks'))).toBe(true)
  })

  it('answers a consent with yes or no: no is an answer, but only yes is chosen', () => {
    expect(isYesNo(byId('photos'), itemTypes)).toBe(true)
    expect(isYesNo(byId('consent'), itemTypes)).toBe(false)
    // a file to acknowledge has no such config
    expect(isYesNo(byId('terms'), itemTypes)).toBe(false)
    expect(isEmpty(byId('photos'), { value_bool: false }, itemTypes)).toBe(false)
    expect(isEmpty(byId('photos'), { value_bool: '0' }, itemTypes)).toBe(false)
    expect(isEmpty(byId('photos'), { value_bool: null }, itemTypes)).toBe(true)
    expect(isEmpty(byId('terms'), { value_bool: false }, itemTypes)).toBe(true)
    expect(evaluate({ photos: { value_bool: true } }).isVisible(byId('photoNames'))).toBe(true)
    expect(evaluate({ photos: { value_bool: false } }).isVisible(byId('photoNames'))).toBe(false)
    expect(evaluate({ photos: { value_bool: null } }).isVisible(byId('photoNames'))).toBe(false)
    expect([true, '1', false, 0, 'false', null, ''].map(parseBool)).toEqual([true, true, false, false, false, null, null])
  })

  it('parses numbers like the server (PHP is_numeric)', () => {
    expect(parseNumber('-3')).toBe(-3)
    expect(parseNumber(' 12 ')).toBe(12)
    expect(parseNumber('1e3')).toBe(1000)
    expect(parseNumber('.5')).toBe(0.5)
    expect(parseNumber(7)).toBe(7)
    expect(parseNumber('0x10')).toBeNull()
    expect(parseNumber('12,5')).toBeNull()
    expect(parseNumber('Infinity')).toBeNull()
    expect(parseNumber('')).toBeNull()
    expect(parseNumber(null)).toBeNull()
  })

  it('has helpers for the answers and the rule editor', () => {
    expect(getChosenIds({ value_choices: ['x', 'x', '', null, 'y'] })).toEqual(['x', 'y'])
    expect(isEmpty(byId('consent'), { value_bool: 0 }, itemTypes)).toBe(true)
    expect(isEmpty(byId('section'), { value_text: 'x' }, itemTypes)).toBe(true)
    expect(getOperators(byId('room'), itemTypes)).toEqual(['chosen', 'not_chosen'])
    expect(getOperators(byId('children'), itemTypes)).toContain('less')
    expect(getOperators(byId('car'), itemTypes)).not.toContain('less')
    expect(getOperators(byId('section'), itemTypes)).toEqual([])
  })

  it('checks whether a rule fits the referenced item (e.g. after its type changed)', () => {
    const room = { id: 'room', type: 'single_choice', choices: [{ id: 'single' }, { id: 'double' }] }
    const chosen = { item_id: 'room', choice_id: 'double', operator: 'chosen' }
    expect(ruleFits(chosen, room, itemTypes)).toBe(true)
    // the question became a short text: no options, no "chosen"
    expect(ruleFits(chosen, { ...room, type: 'short_text', choices: [] }, itemTypes)).toBe(false)
    // an option it doesn't have
    expect(ruleFits({ ...chosen, choice_id: 'suite' }, room, itemTypes)).toBe(false)
    // no answer expected
    expect(ruleFits({ item_id: 'section', operator: 'answered' }, byId('section'), itemTypes)).toBe(false)
    // at least / less than: a number
    const children = byId('children')
    expect(ruleFits({ item_id: 'children', operator: 'greater_or_equal', value: '1' }, children, itemTypes)).toBe(true)
    expect(ruleFits({ item_id: 'children', operator: 'less', value: 'ten' }, children, itemTypes)).toBe(false)
    expect(ruleFits({ item_id: 'children', operator: 'equals', value: 'ten' }, children, itemTypes)).toBe(true)
  })
})

describe('value of a condition', () => {
  const types = {
    short_text: { expectsAnswer: true, hasChoices: false, valueField: 'value_text' },
    number: { expectsAnswer: true, hasChoices: false, valueField: 'value_number' },
    date: { expectsAnswer: true, hasChoices: false, valueField: 'value_text' }
  }

  test('getValueKind: by the type of the question', () => {
    expect(getValueKind({ type: 'number' }, types)).toBe('number')
    expect(getValueKind({ type: 'date' }, types)).toBe('date')
    expect(getValueKind({ type: 'date', config: { with_time: true } }, types)).toBe('datetime')
    expect(getValueKind({ type: 'short_text' }, types)).toBe('text')
    expect(getValueKind(undefined, types)).toBe('text')
  })

  test('parseRuleValue: numbers', () => {
    expect(parseRuleValue('number', '12.5')).toBe(12.5)
    expect(parseRuleValue('number', '0')).toBe(0)
    expect(parseRuleValue('number', 'abc')).toBeNull()
  })

  test('parseRuleValue: dates only as the server compares them', () => {
    expect(parseRuleValue('date', '2026-06-15')).toEqual(new Date(2026, 5, 15))
    expect(parseRuleValue('date', '15.06.2026')).toBeNull()
    expect(parseRuleValue('date', '2026-06-15 10:30')).toBeNull()
    // a date that doesn't exist is not another date
    expect(parseRuleValue('date', '2026-02-31')).toBeNull()
  })

  test('parseRuleValue: dates with time', () => {
    expect(parseRuleValue('datetime', '2026-06-15 10:30')).toEqual(new Date(2026, 5, 15, 10, 30))
    expect(parseRuleValue('datetime', '2026-06-15')).toBeNull()
    expect(parseRuleValue('datetime', '2026-06-15 25:00')).toBeNull()
    // answers are stored without "T" and seconds, the text would never be equal
    expect(parseRuleValue('datetime', '2026-06-15T10:30')).toBeNull()
    expect(parseRuleValue('datetime', '2026-06-15 10:30:00')).toBeNull()
  })

  test('parseRuleValue: no value', () => {
    for (const kind of ['text', 'number', 'date', 'datetime']) {
      for (const value of [null, undefined, '']) {
        expect(parseRuleValue(kind, value)).toBeNull()
      }
    }
    expect(parseRuleValue('text', 'abc')).toBe('abc')
  })

  test('formatRuleValue: the value of the field as stored', () => {
    expect(formatRuleValue('number', 12.5)).toBe('12.5')
    expect(formatRuleValue('number', 0)).toBe('0')
    expect(formatRuleValue('date', new Date(2026, 6, 5))).toBe('2026-07-05')
    expect(formatRuleValue('datetime', new Date(2026, 6, 5, 9, 5))).toBe('2026-07-05 09:05')
    expect(formatRuleValue('date', 'abc')).toBeNull()
    expect(formatRuleValue('text', 'abc')).toBe('abc')
    for (const kind of ['text', 'number', 'date', 'datetime']) {
      expect(formatRuleValue(kind, '')).toBeNull()
      expect(formatRuleValue(kind, null)).toBeNull()
    }
  })

  test('usesValue: not for answered / not answered', () => {
    expect(usesValue('answered')).toBe(false)
    expect(usesValue('not_answered')).toBe(false)
    expect(usesValue('not_equals')).toBe(true)
    expect(usesValue('less')).toBe(true)
  })
})
