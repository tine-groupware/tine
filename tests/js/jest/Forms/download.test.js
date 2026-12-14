import { getDownloadName, getErrorMessage } from 'Forms/download'

describe('getDownloadName', () => {
  it('takes the UTF-8 name of filename* (umlauts, ß, blanks)', () => {
    const header = 'attachment; filename="Bescheinigung J_rgen Gro_.txt"; ' +
      "filename*=UTF-8''Bescheinigung%20J%C3%BCrgen%20Gro%C3%9F.txt"
    expect(getDownloadName(header)).toBe('Bescheinigung Jürgen Groß.txt')
  })

  it('takes filename without filename*', () => {
    expect(getDownloadName('attachment; filename="passport.pdf"')).toBe('passport.pdf')
    expect(getDownloadName('attachment; filename=passport.pdf')).toBe('passport.pdf')
  })

  it('takes filename if filename* is not valid percent-encoding', () => {
    expect(getDownloadName("attachment; filename=\"a.txt\"; filename*=UTF-8''%E0%A4%A.txt")).toBe('a.txt')
  })

  it('returns the fallback without a name', () => {
    expect(getDownloadName(null)).toBe('file')
    expect(getDownloadName('attachment', 'download')).toBe('download')
  })
})

describe('getErrorMessage', () => {
  // a response of fetch() with the given json (an Error: the body is no json)
  const response = (json) => ({ json: async () => { if (json instanceof Error) throw json; return json } })

  it('takes the error of the json of the server', async () => {
    expect(await getErrorMessage(response({ error: 'quarantined' }))).toBe('quarantined')
  })

  it('returns null without a message', async () => {
    expect(await getErrorMessage(null)).toBe(null)
    expect(await getErrorMessage(response(new SyntaxError('no json')))).toBe(null)
    expect(await getErrorMessage(response({}))).toBe(null)
    expect(await getErrorMessage(response({ error: '' }))).toBe(null)
    expect(await getErrorMessage(response({ error: { code: 403 } }))).toBe(null)
  })
})
