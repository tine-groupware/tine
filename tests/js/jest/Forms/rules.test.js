import { RuleEvaluator, getChosenIds, getOperators, isEmpty } from 'Forms/rules'

const itemTypes = {
  section: { expectsAnswer: false, hasChoices: false, valueField: null },
  short_text: { expectsAnswer: true, hasChoices: false, valueField: 'value_text' },
  number: { expectsAnswer: true, hasChoices: false, valueField: 'value_number' },
  single_choice: { expectsAnswer: true, hasChoices: true, valueField: 'value_choices' },
  consent: { expectsAnswer: true, hasChoices: false, valueField: 'value_bool' }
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
  { id: 'consent', type: 'consent', visibility: 'always' },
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

  it('has helpers for the answers and the rule editor', () => {
    expect(getChosenIds({ value_choices: ['x', 'x', '', null, 'y'] })).toEqual(['x', 'y'])
    expect(isEmpty(byId('consent'), { value_bool: 0 }, itemTypes)).toBe(true)
    expect(isEmpty(byId('section'), { value_text: 'x' }, itemTypes)).toBe(true)
    expect(getOperators(byId('room'), itemTypes)).toEqual(['chosen', 'not_chosen'])
    expect(getOperators(byId('children'), itemTypes)).toContain('less')
    expect(getOperators(byId('car'), itemTypes)).not.toContain('less')
    expect(getOperators(byId('section'), itemTypes)).toEqual([])
  })
})
