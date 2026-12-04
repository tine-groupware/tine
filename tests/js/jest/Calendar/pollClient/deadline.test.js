import { getDeadlineEnd, isDeadlinePassed } from 'Calendar/pollClient/src/deadline'

describe('poll deadline', () => {
  it('ends at the end of the deadline day', () => {
    expect(getDeadlineEnd('2026-12-05 00:00:00')).toEqual(new Date(2026, 11, 6))
    expect(getDeadlineEnd('2026-12-31')).toEqual(new Date(2027, 0, 1))
  })

  it('handles empty / invalid deadlines', () => {
    expect(getDeadlineEnd(null)).toBeNull()
    expect(getDeadlineEnd('')).toBeNull()
    expect(getDeadlineEnd('invalid')).toBeNull()
    expect(isDeadlinePassed(null)).toBe(false)
  })

  it('is open until the end of the deadline day', () => {
    const deadline = '2026-12-05 00:00:00'
    expect(isDeadlinePassed(deadline, new Date(2026, 11, 4, 0, 30))).toBe(false)
    expect(isDeadlinePassed(deadline, new Date(2026, 11, 4, 23, 59))).toBe(false)
    expect(isDeadlinePassed(deadline, new Date(2026, 11, 5, 0, 0))).toBe(false)
    expect(isDeadlinePassed(deadline, new Date(2026, 11, 5, 23, 59, 59))).toBe(false)
    expect(isDeadlinePassed(deadline, new Date(2026, 11, 6, 0, 0))).toBe(true)
  })
})
