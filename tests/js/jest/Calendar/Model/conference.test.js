import { getConferences, getProvider, findLinks, findDialIns, getConferenceTitle, isSafeUri, getMeetingUri, setMeetingUri } from 'Calendar/Model/conference'

// the description of a Teams invitation (shortened)
const TEAMS_DESCRIPTION = [
  '________________________________________________________________________________',
  'Microsoft Teams Hilfe? <https://aka.ms/JoinTeamsMeeting?omkt=de-DE>',
  'Jetzt an der Besprechung teilnehmen <https://teams.microsoft.com/l/meetup-join/19%3ameeting_abc%40thread.v2/0?context=%7b%7d>',
  'Besprechungs-ID: 123 456 789 012',
  'Kenncode: AbC123',
  '________________________________',
  'Nur Audio, Telefoneinwahl',
  '+49 69 365052226,,987654321# Germany, Frankfurt',
  'Telefonkonferenz-ID: 987 654 321#',
  'Lokale Nummer suchen <https://dialin.teams.microsoft.com/abc?id=987654321>',
  'Besprechungsoptionen <https://teams.microsoft.com/meetingOptions/?organizerId=1>',
].join('\r\n')

describe('online meetings of events', () => {
  it('knows the meeting links of the common providers', () => {
    expect(getProvider('https://teams.microsoft.com/l/meetup-join/19%3ameeting_abc/0')).toBe('Microsoft Teams')
    expect(getProvider('https://teams.microsoft.com/meet/123456?p=abc')).toBe('Microsoft Teams')
    expect(getProvider('https://us02web.zoom.us/j/81234567890?pwd=abc')).toBe('Zoom')
    expect(getProvider('https://meet.google.com/abc-defg-hij')).toBe('Google Meet')
    expect(getProvider('https://company.webex.com/company/j.php?MTID=m123')).toBe('Webex')
    expect(getProvider('https://meet.jit.si/MyRoom')).toBe('Jitsi')
    expect(getProvider('https://seminar.example.org/b/abc-def-ghi')).toBe('BigBlueButton')
    expect(getProvider('https://bbb.example.org/rooms/abc-def-ghi/join')).toBe('BigBlueButton')
  })

  it('ignores other links of the providers and other pages', () => {
    expect(getProvider('https://teams.microsoft.com/meetingOptions/?organizerId=1')).toBeNull()
    expect(getProvider('https://aka.ms/JoinTeamsMeeting')).toBeNull()
    expect(getProvider('https://zoom.us/pricing')).toBeNull()
    expect(getProvider('https://wiki.example.org/display/TEAM/Weekly')).toBeNull()
    expect(getProvider('no link')).toBeNull()
  })

  it('finds links without the punctuation around them', () => {
    expect(findLinks('see https://example.org/a. and <https://example.org/b>, (https://example.org/c)'))
      .toEqual(['https://example.org/a', 'https://example.org/b', 'https://example.org/c'])
    expect(findLinks(null)).toEqual([])
  })

  it('finds dial-in numbers with their PIN', () => {
    expect(findDialIns(TEAMS_DESCRIPTION)).toEqual([
      {uri: 'tel:+4969365052226', label: '+49 69 365052226', type: 'phone', pin: '987654321#'}
    ])
    expect(findDialIns('Einwahl: 040 1234567\nPIN: 4711')).toEqual([
      {uri: 'tel:0401234567', label: '040 1234567', type: 'phone', pin: '4711'}
    ])
    // numbers without dial-in context and dates are no dial-ins
    expect(findDialIns('Rückfragen unter 040 1234567')).toEqual([])
    expect(findDialIns('Telefonkonferenz am 08.12.2026 10:00')).toEqual([])
  })

  it('takes the meetings of the field conference first', () => {
    const conferences = getConferences({
      conference: [
        {uri: 'https://meet.example.org/room', label: 'Join', type: 'video'},
        {uri: 'tel:+4940123456', label: 'Dial-in', type: 'phone'},
        {uri: 'javascript:alert(1)', type: 'video'},
      ],
      location: 'Raum 1 / https://meet.example.org/room',
    })
    expect(conferences.map((c) => [c.uri, c.type])).toEqual([
      ['https://meet.example.org/room', 'video'],
      ['tel:+4940123456', 'phone'],
    ])
  })

  it('finds the meeting of a Teams invitation in its description', () => {
    const conferences = getConferences({description: TEAMS_DESCRIPTION, location: 'Microsoft Teams-Besprechung'})
    expect(conferences.map((c) => [c.uri, c.type, c.provider])).toEqual([
      ['https://teams.microsoft.com/l/meetup-join/19%3ameeting_abc%40thread.v2/0?context=%7b%7d', 'video', 'Microsoft Teams'],
      ['tel:+4969365052226', 'phone', null],
    ])
  })

  it('takes any link in the location as the meeting room', () => {
    const conferences = getConferences({
      location: 'https://seminar.example.org/rooms/xyz/join',
      description: 'Agenda: https://wiki.example.org/display/TEAM/Weekly',
      url: 'https://wiki.example.org/x',
    })
    expect(conferences.map((c) => c.uri)).toEqual(['https://seminar.example.org/rooms/xyz/join'])
    expect(getConferenceTitle(conferences[0])).toBe('BigBlueButton')
  })

  it('has no meetings for events without links', () => {
    expect(getConferences({location: 'Raum 1', description: 'Weekly'})).toEqual([])
    expect(getConferences({})).toEqual([])
    expect(getConferences(null)).toEqual([])
  })

  it('names meetings by provider, label or host', () => {
    expect(getConferenceTitle({uri: 'https://meet.example.org/x', provider: null, label: null, type: 'video'})).toBe('meet.example.org')
    expect(getConferenceTitle({uri: 'https://meet.example.org/x', provider: null, label: 'Room', type: 'video'})).toBe('Room')
    expect(getConferenceTitle({uri: 'tel:+4940123', label: null, type: 'phone'})).toBe('+4940123')
  })

  it('edits the link of the online meeting, the dial-in stays', () => {
    const dialIn = {uri: 'tel:+4940123', label: 'Dial-in', type: 'phone'}
    const meeting = {uri: 'https://meet.example.org/a', label: 'Join', type: 'video'}

    expect(getMeetingUri([dialIn, meeting])).toBe('https://meet.example.org/a')
    expect(getMeetingUri(null)).toBe('')
    // unchanged: keeps the label
    expect(setMeetingUri([meeting, dialIn], 'https://meet.example.org/a')).toEqual([meeting, dialIn])
    // changed: the label belonged to the old link
    expect(setMeetingUri([meeting, dialIn], ' https://meet.example.org/b ')).toEqual([
      {uri: 'https://meet.example.org/b', label: null, type: 'video'}, dialIn
    ])
    // removed
    expect(setMeetingUri([meeting, dialIn], '')).toEqual([dialIn])
    expect(setMeetingUri([meeting], '')).toBeNull()
    // added
    expect(setMeetingUri([dialIn], 'https://meet.example.org/c')).toEqual([
      {uri: 'https://meet.example.org/c', label: null, type: 'video'}, dialIn
    ])
    expect(setMeetingUri(null, '')).toBeNull()
  })

  it('opens only http(s) and tel links', () => {
    expect(isSafeUri('https://x.org')).toBe(true)
    expect(isSafeUri('tel:+49')).toBe(true)
    expect(isSafeUri('javascript:alert(1)')).toBe(false)
    expect(isSafeUri('data:text/html,x')).toBe(false)
  })
})
