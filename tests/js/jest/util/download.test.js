import { downloadUrl, getDownloadName, getErrorMessage, readJson } from 'util/download'

// downloads without leaving the page (Tinebase/js/util/download.js): the name of the Content-Disposition header
// (RFC 6266) and the message of a refused file
describe('download', () => {
  it('takes the UTF-8 name of the header first', () => {
    expect(getDownloadName('attachment; filename="Gro_.pdf"; filename*=UTF-8\'\'Gro%C3%9F.pdf')).toBe('Groß.pdf')
    expect(getDownloadName('attachment; filename="report.pdf"')).toBe('report.pdf')
    expect(getDownloadName('attachment; filename=report.pdf')).toBe('report.pdf')
    // not valid percent-encoding: the plain name
    expect(getDownloadName('attachment; filename="a.txt"; filename*=UTF-8\'\'%E0%A4%A.txt')).toBe('a.txt')
    expect(getDownloadName('attachment', 'fallback.txt')).toBe('fallback.txt')
    expect(getDownloadName(null)).toBe('file')
  })

  it('reads the message of the server', async () => {
    expect(getErrorMessage({ error: 'Quarantined' })).toBe('Quarantined')
    expect(getErrorMessage({ message: 'Pending', reason: 'avscan_pending' })).toBe('Pending')
    expect(getErrorMessage('Not found')).toBe('Not found')
    expect(getErrorMessage({ error: '' })).toBe(null)
    expect(getErrorMessage({ error: { code: 1 } })).toBe(null)
    expect(getErrorMessage(null)).toBe(null)

    expect(await readJson({ json: async () => ({ reason: 'quarantined' }) })).toEqual({ reason: 'quarantined' })
    expect(await readJson({ json: async () => { throw new SyntaxError('no json') } })).toBe(null)
    expect(await readJson(null)).toBe(null)
  })

  describe('a refused file', () => {
    const originalFetch = global.fetch
    afterEach(() => { global.fetch = originalFetch })

    const refuse = (status, data) => {
      global.fetch = jest.fn(async () => ({ ok: false, status, json: async () => data }))
    }

    it('rejects with the message of the server', async () => {
      refuse(403, { error: 'This file could potentially harm your computer.' })
      await expect(downloadUrl('/file/1', 'fallback')).rejects.toMatchObject({
        message: 'This file could potentially harm your computer.',
        status: 403
      })
    })

    it('rejects with the message of the caller', async () => {
      refuse(403, { message: 'The file is quarantined.', reason: 'quarantined' })
      const getMessage = (data) => data?.reason === 'quarantined' ? 'blocked' : null
      await expect(downloadUrl('/file/1', 'fallback', { getMessage })).rejects.toMatchObject({
        message: 'blocked',
        data: { message: 'The file is quarantined.', reason: 'quarantined' }
      })
      refuse(404, 'File not found')
      await expect(downloadUrl('/file/1', 'fallback', { getMessage })).rejects.toThrow('fallback')
    })

    it('rejects with the fallback message without a response', async () => {
      global.fetch = jest.fn(async () => { throw new TypeError('Failed to fetch') })
      await expect(downloadUrl('/file/1', 'fallback')).rejects.toMatchObject({ message: 'fallback', status: 0 })
    })
  })
})
