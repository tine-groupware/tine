/*
 * area locks with validity "lifetime": the client locks the area when the lifetime of the unlock is over
 */
const AREA = 'sales_lock'
const LOCKED = '1970-01-01 01:00:00'
const pad = (n) => String(n).padStart(2, '0')
const fmt = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`

// minimal stand-ins for the globals AreaLocks uses (Ext, Tine, postal, _ and the Ext date functions)
const globalNames = ['Ext', 'Tine', 'postal', '_']
const savedGlobals = {}
let registry, serverLock, AreaLocks

const minutes = (n) => n * 60 * 1000
const at = (time) => new Date(`2026-12-22T${time}`)

const createAreaLocks = (lockStates) => {
  registry.set('areaLocks', lockStates)
  return new AreaLocks()
}

describe('AreaLocks', () => {
  beforeAll(() => {
    globalNames.forEach((name) => { savedGlobals[name] = global[name] })
    global._ = require('lodash')
    global.Ext = { util: { Observable: class { addEvents () {} fireEvent () { return true } } } }
    global.postal = { subscribe () {}, publish () {} }
    global.Tine = {
      log: { error () {} },
      Tinebase: {
        configManager: {
          get: () => ({ records: [{ area_name: AREA, areas: ['Sales'], mfas: ['pin'], validity: 'lifetime', lifetime: 15 }] }),
          set () {}
        },
        registry: {
          data: {},
          get (key) { return this.data[key] },
          set (key, value) { this.data[key] = value }
        }
      },
      Tinebase_AreaLock: {}
    }
    registry = global.Tine.Tinebase.registry
    Date.patterns = { ISO8601Long: 'Y-m-d H:i:s' }
    Date.parseDate = (value) => new Date(value.replace(' ', 'T'))
    // eslint-disable-next-line no-extend-native
    Date.prototype.format = function () { return fmt(this) }

    AreaLocks = require('AreaLocks').AreaLocks
  })

  afterAll(() => {
    globalNames.forEach((name) => { global[name] = savedGlobals[name] })
    delete Date.patterns
    delete Date.parseDate
    delete Date.prototype.format
  })

  beforeEach(() => {
    jest.useFakeTimers()
    jest.setSystemTime(at('10:00:00'))
    serverLock = jest.fn(async (area) => ({ area, expires: LOCKED }))
    global.Tine.Tinebase_AreaLock.lock = serverLock
  })

  afterEach(() => {
    jest.clearAllTimers()
    jest.useRealTimers()
  })

  it('starts with an area lock with validity lifetime', () => {
    expect(() => createAreaLocks([])).not.toThrow()
  })

  it('does not lock a locked area again at start', async () => {
    const areaLocks = createAreaLocks([{ area: AREA, expires: LOCKED }])
    await jest.advanceTimersByTimeAsync(minutes(30))

    expect(serverLock).not.toHaveBeenCalled()
    expect(areaLocks.isLocked(AREA)).toBe(true)
  })

  it('locks an unlocked area when its lifetime is over', async () => {
    const areaLocks = createAreaLocks([{ area: AREA, expires: '2026-12-22 10:10:00' }])

    await jest.advanceTimersByTimeAsync(minutes(10) - 1000)
    expect(serverLock).not.toHaveBeenCalled()
    expect(areaLocks.isLocked(AREA)).toBe(false)

    await jest.advanceTimersByTimeAsync(2000)
    expect(serverLock).toHaveBeenCalledTimes(1)
    expect(serverLock).toHaveBeenCalledWith(AREA)
    expect(areaLocks.isLocked(AREA)).toBe(true)
  })

  it('locks at the expiry of the last unlock, not of an earlier one', async () => {
    const areaLocks = createAreaLocks([{ area: AREA, expires: '2026-12-22 10:10:00' }])
    await jest.advanceTimersByTimeAsync(minutes(5))

    // locked on the server meanwhile (e.g. another session) -> request fails -> unlocked again at 10:05 for 15 minutes
    areaLocks.setLockState(AREA, { area: AREA, expires: LOCKED })
    areaLocks.getProvider = async () => ({ unlock: async () => ({ area: AREA, expires: '2026-12-22 10:20:00' }) })
    await areaLocks.unlock(AREA)
    expect(areaLocks.isLocked(AREA)).toBe(false)

    await jest.advanceTimersByTimeAsync(minutes(15) - 1000)
    expect(serverLock).not.toHaveBeenCalled()
    expect(areaLocks.isLocked(AREA)).toBe(false)

    await jest.advanceTimersByTimeAsync(2000)
    expect(serverLock).toHaveBeenCalledTimes(1)
    expect(areaLocks.isLocked(AREA)).toBe(true)
  })
})
