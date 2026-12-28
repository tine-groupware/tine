import {
  createAnswerState, getVisibleItems, toAnswers, validate, isChoiceFull, getStoredChoiceIds,
  getMaxLength
} from 'Forms/vue/formFill'
import { isValidDate } from 'Forms/rules'

const itemTypes = {
  section: { expectsAnswer: false, hasChoices: false, valueField: null },
  short_text: { expectsAnswer: true, hasChoices: false, valueField: 'value_text' },
  number: { expectsAnswer: true, hasChoices: false, valueField: 'value_number' },
  single_choice: { expectsAnswer: true, hasChoices: true, valueField: 'value_choices' },
  multi_choice: { expectsAnswer: true, hasChoices: true, valueField: 'value_choices' },
  // like the registry: answered with yes / no by default
  consent: {
    expectsAnswer: true,
    hasChoices: false,
    valueField: 'value_bool',
    config: { yes_no: { type: 'bool', default: true } }
  },
  file_upload: { expectsAnswer: true, hasChoices: false, valueField: 'value_node_id' },
  date: { expectsAnswer: true, hasChoices: false, valueField: 'value_text' }
}

const form = {
  id: 'form',
  items: [
    { id: 'section', type: 'section', sorting: 1 },
    {
      id: 'room',
      type: 'single_choice',
      required: 'yes',
      sorting: 2,
      choices: [
        { id: 'single', total_places: 1, booked_places: 1, sorting: 1 },
        { id: 'double', total_places: null, booked_places: 5, sorting: 2 }
      ]
    },
    {
      id: 'car',
      type: 'short_text',
      visibility: 'if',
      rules: [{ item_id: 'room', choice_id: 'double', operator: 'chosen' }],
      config: { max_length: 5 },
      sorting: 3
    },
    { id: 'nights', type: 'number', required: 'no', config: { min: 1, max: 14, integer: true }, sorting: 4 },
    { id: 'extras', type: 'multi_choice', config: { max_choices: 1 }, sorting: 5, choices: [{ id: 'a' }, { id: 'b' }] },
    // a single checkbox to tick
    { id: 'consent', type: 'consent', required: 'yes', config: { yes_no: false }, sorting: 6 },
    { id: 'upload', type: 'file_upload', sorting: 7 }
  ]
}

// format-message like: replaces {name}
const t = (msg, params = {}) => msg.replace(/\{(\w+)\}/g, (m, name) => params[name])

describe('Forms public form', () => {
  it('creates the state from the stored answers', () => {
    const state = createAnswerState(form, [
      { id: 'a1', item_id: 'room', value_choices: ['double'] },
      { id: 'a2', item_id: { id: 'consent' }, value_bool: '1' }
    ], itemTypes)
    expect(Object.keys(state)).toEqual(['room', 'car', 'nights', 'extras', 'consent', 'upload'])
    expect(state.room).toMatchObject({ id: 'a1', value_choices: ['double'] })
    expect(state.consent.value_bool).toBe(true)
    expect(state.car).toMatchObject({ id: null, value_text: '' })
  })

  it('handles a closed form - the server sends no questions and no answers', () => {
    const closed = { id: 'form', name: 'Summer party', items: [] }
    const state = createAnswerState(closed, [], itemTypes)
    expect(state).toEqual({})
    expect(getVisibleItems(closed, state, itemTypes)).toEqual([])
    expect(toAnswers(closed, state, itemTypes)).toEqual([])
  })

  it('shows questions by their rules and saves only the shown answers', () => {
    const state = createAnswerState(form, [], itemTypes)
    state.car.value_text = 'HH-1'
    expect(getVisibleItems(form, state, itemTypes).map((item) => item.id)).not.toContain('car')
    expect(toAnswers(form, state, itemTypes)).toEqual([])

    state.room.value_choices = ['double']
    state.nights.value_number = '3'
    state.consent.value_bool = true
    state.upload.value_node_id = 'temp1'
    state.upload.value_label = 'a.pdf'
    expect(getVisibleItems(form, state, itemTypes).map((item) => item.id)).toContain('car')
    expect(toAnswers(form, state, itemTypes)).toEqual([
      { item_id: 'room', value_choices: ['double'] },
      { item_id: 'car', value_text: 'HH-1' },
      { item_id: 'nights', value_number: 3 },
      { item_id: 'consent', value_bool: true },
      { item_id: 'upload', value_node_id: 'temp1', value_label: 'a.pdf' }
    ])
  })

  it('checks the answers like the server', () => {
    const state = createAnswerState(form, [], itemTypes)
    expect(validate(form, state, itemTypes, t)).toEqual({
      room: 'Please answer this question.',
      consent: 'Please answer this question.'
    })

    state.room.value_choices = ['double']
    state.car.value_text = 'too long'
    state.nights.value_number = '2.5'
    state.extras.value_choices = ['a', 'b']
    state.consent.value_bool = true
    expect(validate(form, state, itemTypes, t)).toEqual({
      car: 'Please enter at most 5 characters.',
      nights: 'Please enter a whole number.',
      extras: 'Please choose at most 1 options.'
    })

    state.nights.value_number = '20'
    expect(validate(form, state, itemTypes, t).nights).toBe('Please enter a number of at most 14.')
    state.nights.value_number = 'x'
    expect(validate(form, state, itemTypes, t).nights).toBe('Please enter a number.')
  })

  it('answers a consent with yes or no - no is an answer, none is not, a required one needs yes', () => {
    const gdprForm = {
      id: 'gdpr',
      items: [
        { id: 'photos', type: 'consent', required: 'yes', sorting: 1 },
        { id: 'newsletter', type: 'consent', sorting: 2 }
      ]
    }
    const state = createAnswerState(gdprForm, [{ item_id: 'newsletter', value_bool: '0' }], itemTypes)
    expect(state.photos.value_bool).toBe(null)
    expect(state.newsletter.value_bool).toBe(false)
    expect(validate(gdprForm, state, itemTypes, t)).toEqual({ photos: 'Please answer this question.' })
    expect(toAnswers(gdprForm, state, itemTypes)).toEqual([{ item_id: 'newsletter', value_bool: false }])

    // no is an answer, but a required consent is given with yes only
    state.photos.value_bool = false
    expect(validate(gdprForm, state, itemTypes, t)).toEqual({ photos: 'Please give your consent to send the form.' })
    expect(toAnswers(gdprForm, state, itemTypes)).toEqual([
      { item_id: 'photos', value_bool: false },
      { item_id: 'newsletter', value_bool: false }
    ])

    state.photos.value_bool = true
    expect(validate(gdprForm, state, itemTypes, t)).toEqual({})
  })

  it('knows full choices - a stored choice stays possible', () => {
    const single = form.items[1].choices[0]
    expect(isChoiceFull(single, new Set())).toBe(true)
    expect(isChoiceFull(form.items[1].choices[1], new Set())).toBe(false)

    const stored = [{ item_id: 'room', value_choices: ['single'] }]
    expect(isChoiceFull(single, getStoredChoiceIds(stored))).toBe(false)

    const state = createAnswerState(form, [], itemTypes)
    state.room.value_choices = ['single']
    state.consent.value_bool = true
    expect(validate(form, state, itemTypes, t).room).toBe('There are no places left for this option.')
    expect(validate(form, state, itemTypes, t, getStoredChoiceIds(stored)).room).toBeUndefined()
  })

  it('checks numbers and the length of texts like the server', () => {
    const numberForm = { id: 'form', items: [{ id: 'n', type: 'number', sorting: 1, config: {} }] }
    const errorsOf = (value) => {
      const state = createAnswerState(numberForm, [], itemTypes)
      state.n.value_number = value
      return validate(numberForm, state, itemTypes, (message) => message)
    }
    for (const value of ['-3', ' 12 ', '1e3']) {
      expect(errorsOf(value)).toEqual({})
    }
    for (const value of ['0x10', '12,5', 'Infinity']) {
      expect(errorsOf(value)).toEqual({ n: 'Please enter a number.' })
    }
    const state = createAnswerState(numberForm, [], itemTypes)
    state.n.value_number = ' 1e3 '
    expect(toAnswers(numberForm, state, itemTypes)).toEqual([{ item_id: 'n', value_number: 1000 }])

    expect(getMaxLength({ type: 'short_text', config: {} })).toBe(255)
    expect(getMaxLength({ type: 'long_text', config: { max_length: 100000 } })).toBe(16383)
    expect(getMaxLength({ type: 'long_text', config: { max_length: 500 } })).toBe(500)
  })

  it('checks dates like the server', () => {
    expect(isValidDate('2026-12-24', false)).toBe(true)
    expect(isValidDate('2026-02-30', false)).toBe(false)
    expect(isValidDate('24.12.2026', false)).toBe(false)
    expect(isValidDate('2026-12-24 18:30', true)).toBe(true)
    expect(isValidDate('2026-12-24T18:30', true)).toBe(true)
    expect(isValidDate('2026-12-24 24:00', true)).toBe(false)
    expect(isValidDate('2026-12-24', true)).toBe(false)

    const dateForm = {
      id: 'dates',
      items: [
        { id: 'day', type: 'date', required: 'yes', sorting: 1 },
        { id: 'start', type: 'date', config: { with_time: true }, sorting: 2 }
      ]
    }
    const state = createAnswerState(dateForm, [], itemTypes)
    expect(validate(dateForm, state, itemTypes, t)).toEqual({ day: 'Please answer this question.' })
    state.day.value_text = '2026-02-30'
    state.start.value_text = '2026-12-24'
    expect(validate(dateForm, state, itemTypes, t)).toEqual({
      day: 'Please enter a date.',
      start: 'Please enter a date and a time.'
    })
    state.day.value_text = '2026-12-24'
    state.start.value_text = '2026-12-24 18:30'
    expect(validate(dateForm, state, itemTypes, t)).toEqual({})
    expect(toAnswers(dateForm, state, itemTypes)).toEqual([
      { item_id: 'day', value_text: '2026-12-24' },
      { item_id: 'start', value_text: '2026-12-24 18:30' }
    ])
  })
})
