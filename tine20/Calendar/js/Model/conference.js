/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * online meetings of an event: the entries of its field conference (RFC 7986 CONFERENCE, e.g. of invitations) and the
 * meeting links found in its location, url and description - e.g. invitations of Teams / Zoom with the link only in
 * the description, or a link to a meeting room typed into the location
 */

// meeting links of these providers are taken from the url and the description of an event (the location takes any link)
const PROVIDERS = [{
    name: 'Microsoft Teams',
    test: (url) => /(^|\.)teams\.(microsoft|live)\.com$/.test(url.hostname) && /^\/(l\/meetup-join|meet)\//.test(url.pathname)
}, {
    name: 'Zoom',
    test: (url) => /(^|\.)zoom\.(us|com)$/.test(url.hostname) && /^\/(j|w|my|wc)\//.test(url.pathname)
}, {
    name: 'Google Meet',
    test: (url) => url.hostname === 'meet.google.com' && url.pathname.length > 1
}, {
    name: 'Webex',
    test: (url) => /(^|\.)webex\.com$/.test(url.hostname) && /(j\.php|\/meet\/|\/join|joinservice)/.test(url.pathname)
}, {
    name: 'Jitsi',
    test: (url) => (url.hostname === 'meet.jit.si' || /(^|\.)jitsi\./.test(url.hostname)) && url.pathname.length > 1
}, {
    name: 'BigBlueButton',
    test: (url) => /(^|\.)(bbb|bigbluebutton)\./.test(url.hostname)
        || /^\/(b\/[a-z0-9]{3}-[a-z0-9]{3}-[a-z0-9]{3}|rooms\/[a-z0-9-]+\/join)/i.test(url.pathname)
}]

const parseUrl = (uri) => {
    try {
        return new URL(uri)
    } catch (e) {
        return null
    }
}

/**
 * links are opened by the user: no javascript: / data: links
 */
export const isSafeUri = (uri) => /^(https?:\/\/|tel:)/i.test(String(uri || ''))

/**
 * name of the provider of a meeting link, e.g. "Microsoft Teams" - null for other links
 */
export const getProvider = (uri) => {
    const url = parseUrl(uri)
    const provider = url && PROVIDERS.find((p) => p.test(url))
    return provider ? provider.name : null
}

/**
 * the http(s) links in a text, without trailing punctuation (e.g. "see https://example.org/x." or <https://...>)
 */
export const findLinks = (text) => {
    return (String(text || '').match(/https?:\/\/[^\s<>"']+/gi) || [])
        .map((link) => link.replace(/[.,;:!?)\]}>]+$/, ''))
}

// a line with one of these words introduces dial-in numbers (on the line itself or the next lines)
const DIAL_IN = /(einwahl|dial[- ]?in|telefon|phone|anrufen|call[- ]in|audio)/i
// no dots: dates like 08.12.2026 are no phone numbers
const PHONE_NUMBER = /(?:\+|\b00|\b0)\d[\d ()/-]{5,}\d/g
const PIN = /(?:konferenz-id|conference id|meeting id|besprechungs-id|kenncode|passcode|pin)\s*[:#]?\s*(\d[\d ]{2,}\d#?)/i

/**
 * dial-in numbers in a text (e.g. the description of a Teams invitation), with the PIN of the meeting if there is one
 */
export const findDialIns = (text) => {
    const lines = String(text || '').split(/\r?\n/)
    const pinMatch = String(text || '').match(PIN)
    const result = []
    lines.forEach((line, idx) => {
        // the line itself or one of the two lines before mentions the dial-in
        const context = lines.slice(Math.max(0, idx - 2), idx + 1).join(' ')
        if (!DIAL_IN.test(context)) return
        for (const match of line.matchAll(PHONE_NUMBER)) {
            const number = match[0].trim()
            const digits = number.replace(/^00/, '+').replace(/[^\d+]/g, '')
            // e.g. "+49 69 365052226,,123456789#" - the PIN after the number
            const suffix = line.substr(match.index + match[0].length).match(/^,+(\d+#?)/)
            const pin = suffix ? suffix[1] : (pinMatch ? pinMatch[1].trim() : null)
            if (digits.replace('+', '').length >= 7 && !result.find((c) => c.uri === `tel:${digits}`)) {
                result.push({uri: `tel:${digits}`, label: number, type: 'phone', pin})
            }
        }
    })
    return result
}

/**
 * all online meetings of an event: [{uri, label, type (video, audio, phone), provider, pin}], each uri once
 *
 * @param {Object} data of the event (conference, location, url, description)
 */
export const getConferences = (data) => {
    const result = []
    const add = (conference) => {
        const uri = String(conference.uri || '').trim()
        if (!isSafeUri(uri) || result.find((c) => c.uri === uri)) return
        result.push(Object.assign({label: null, pin: null}, conference, {
            uri,
            type: conference.type || (/^tel:/i.test(uri) ? 'phone' : 'video'),
            provider: getProvider(uri)
        }))
    }

    ;(Array.isArray(data?.conference) ? data.conference : []).forEach((conference) => {
        if (conference && typeof conference === 'object') {
            add({uri: conference.uri, label: conference.label || null, type: conference.type || null})
        }
    })
    // a link in the location is the meeting (room)
    findLinks(data?.location).forEach((uri) => add({uri}))
    ;[data?.url, data?.description].forEach((text) => {
        findLinks(text).filter((uri) => getProvider(uri)).forEach((uri) => add({uri}))
    })
    findDialIns(data?.description).forEach(add)

    return result
}

/**
 * the link of the (first) online meeting in the field conference - the field "Online Meeting" of the edit dialog
 */
export const getMeetingUri = (conferences) => {
    const meeting = (Array.isArray(conferences) ? conferences : []).find((c) => c && c.uri && c.type !== 'phone')
    return meeting ? meeting.uri : ''
}

/**
 * the field conference with a new link of the (first) online meeting - the other entries (e.g. dial-in) stay
 *
 * @return {Array|null} null if there is no entry
 */
export const setMeetingUri = (conferences, uri) => {
    const result = (Array.isArray(conferences) ? conferences : []).filter((c) => c && c.uri)
    const idx = result.findIndex((c) => c.type !== 'phone')
    uri = String(uri || '').trim()

    if (idx >= 0 && result[idx].uri === uri) {
        // unchanged (keeps its label)
    } else if (idx >= 0 && uri) {
        result[idx] = {uri, label: null, type: result[idx].type || 'video'}
    } else if (idx >= 0) {
        result.splice(idx, 1)
    } else if (uri) {
        result.unshift({uri, label: null, type: 'video'})
    }
    return result.length ? result : null
}

/**
 * short name of an online meeting, e.g. "Microsoft Teams", "meet.example.org" or the dial-in number
 */
export const getConferenceTitle = (conference) => {
    if (conference.type === 'phone') {
        return conference.label || conference.uri.replace(/^tel:/i, '')
    }
    return conference.provider || conference.label || parseUrl(conference.uri)?.hostname || conference.uri
}
