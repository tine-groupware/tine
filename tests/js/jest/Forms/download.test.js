import { findAttachment, getDownloadName, getErrorMessage } from 'Forms/download'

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

describe('findAttachment', () => {
  // the files of a form of the app: attachments of the response (uploads) / of the form (files to acknowledge)
  const attachments = [
    { id: 'node1', name: 'certificate.txt', path: '/records/Forms_Model_FormResponse/response1/certificate.txt' },
    { id: 'node2', name: 'passport.pdf', path: '/records/Forms_Model_FormResponse/response1/passport.pdf' }
  ]

  it('takes the node of the file from the attachments of its record', () => {
    expect(findAttachment(attachments, 'node2')).toBe(attachments[1])
  })

  it('returns null for a file that is no attachment of the record (e.g. in the Filemanager)', () => {
    expect(findAttachment(attachments, 'node3')).toBe(null)
  })

  it('returns null without attachments or without a node', () => {
    expect(findAttachment(null, 'node1')).toBe(null)
    expect(findAttachment(undefined, 'node1')).toBe(null)
    expect(findAttachment([], 'node1')).toBe(null)
    expect(findAttachment(attachments, null)).toBe(null)
    expect(findAttachment(attachments, '')).toBe(null)
  })
})
