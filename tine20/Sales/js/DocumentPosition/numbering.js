/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * numbers ("Pos.") of document positions - pure functions, the positions are plain objects in the order of the
 * document: { id, pos_number, grouping, parent_id, noNumber }
 *
 * noNumber: the number was removed on purpose (e.g. a heading entered as a normal position) - the position keeps an
 * empty number and isn't counted, also by the standard scheme.
 *
 * Standard scheme (standardNumbers): 1, 2, 3, ... per grouping and parent, prefixed with the number of the parent
 * ("3.1") or the beginning of the grouping ("A 1").
 *
 * A number is split into prefix + counter: "A1.2" = "A1." + 2, "A 5" = "A " + 5, "12" = "" + 12, "B" = "" + letter 2.
 * The positions of a level (same grouping and parent) with the same prefix form a range, e.g. A1, A2, A3. A range
 * numbered 1, 2, 3, ... (or A, B, C, ...) in the order of the positions is numbered automatically: adding, moving
 * and removing positions renumber it (getAutoRanges before the change, renumber after it). Other ranges keep their
 * numbers, e.g. 1, 3, 4 of a partial follow-up document or numbers edited by hand - new positions there get the
 * number after the one above them, if it's free.
 */

const SEP = '\u0000'

/**
 * @param {String} number
 * @return {Object|null} { prefix, counter, letter, lower } - null if the number doesn't end with a counter
 */
const parseNumber = (number) => {
    const value = String(number ?? '')
    let m = value.match(/^(.*?)(\d+)$/)
    if (m) {
        return { prefix: m[1], counter: parseInt(m[2], 10), letter: false }
    }
    // a single letter, alone or after a non-letter: "B", "A1.c"
    m = value.match(/^(|.*[^A-Za-z])([A-Za-z])$/)
    if (m) {
        const lower = m[2] === m[2].toLowerCase()
        return { prefix: m[1], counter: m[2].toUpperCase().charCodeAt(0) - 64, letter: true, lower }
    }
    return null
}

/**
 * @param {Object} parsed { prefix, counter, letter, lower }
 * @return {String|null} null if a letter counter is beyond Z
 */
const formatNumber = ({ prefix, counter, letter, lower }) => {
    if (!letter) return `${prefix}${counter}`
    if (counter < 1 || counter > 26) return null
    const char = String.fromCharCode(64 + counter)
    return `${prefix}${lower ? char.toLowerCase() : char}`
}

const levelKey = (position) => `${position.grouping || ''}${SEP}${position.parent_id || ''}`
const rangeKey = (position, parsed) => `${levelKey(position)}${SEP}${parsed.prefix}${SEP}${parsed.letter ? 'L' : 'D'}`
const isEmpty = (number) => number === null || number === undefined || String(number) === ''

/**
 * prefix of the standard scheme for a level: number of the parent + "." or the beginning of the grouping + " "
 */
const standardPrefix = (position, numbers) => {
    if (position.parent_id) {
        // a parent without number: no prefix (not ".1")
        const parentNumber = numbers.get(position.parent_id)
        return parentNumber ? `${parentNumber}.` : ''
    }
    const m = String(position.grouping || '').match(/^([a-z-A-Z0-9[\]_]){1,4}/)
    return m ? `${m[0]} ` : ''
}

/**
 * the standard scheme ("Positionen neu nummerieren")
 *
 * @param {Array} positions
 * @return {Map} id => number
 */
const standardNumbers = (positions) => {
    const counters = {}
    const numbers = new Map()
    positions.forEach((position) => {
        if (position.noNumber) {
            numbers.set(position.id, '')
            return
        }
        const key = levelKey(position)
        counters[key] = (counters[key] || 0) + 1
        numbers.set(position.id, standardPrefix(position, numbers) + counters[key])
    })
    return numbers
}

/**
 * the ranges which are numbered automatically: their counters are 1, 2, 3, ... in the order of the positions
 *
 * @param {Array} positions
 * @return {Set} range keys
 */
const getAutoRanges = (positions) => {
    const ranges = new Map()
    positions.forEach((position) => {
        const parsed = parseNumber(position.pos_number)
        if (!parsed) return
        const key = rangeKey(position, parsed)
        const range = ranges.get(key) || []
        range.push(parsed.counter)
        ranges.set(key, range)
    })
    const auto = new Set()
    ranges.forEach((counters, key) => {
        if (counters.every((counter, idx) => counter === idx + 1)) {
            auto.add(key)
        }
    })
    return auto
}

/**
 * numbers after a change (positions added, moved or removed)
 *
 * - ranges which were numbered automatically before the change (autoRangesBefore) are numbered 1, 2, 3, ... again
 * - a moved position joins the range of the position next to it (above, else below - with a counter of the same kind:
 *   digits / letters), if that range is numbered automatically: C3 moved between A1 and A2 becomes A2, A2 becomes A3
 * - a new position (without number) joins the range of the position above it (or below it, if it's the first of its
 *   level), the first position of an empty level starts the standard scheme
 * - a position whose number was removed on purpose (noNumber) keeps its empty number and isn't counted
 * - in other ranges the numbers stay, a new position gets the number after the one above it if that one is free
 * - sub positions follow the new number of their parent ("3.1" -> "4.1")
 *
 * @param {Array} positions in their order
 * @param {Set} autoRangesBefore getAutoRanges() before the change
 * @param {Set} moved ids of the moved positions
 * @return {Map} id => number, only the numbers which change
 */
const renumber = (positions, autoRangesBefore, moved = new Set()) => {
    const numbers = new Map(positions.map((p) => [p.id, isEmpty(p.pos_number) ? '' : String(p.pos_number)]))
    const changed = new Map()
    const setNumber = (position, number) => {
        if (number !== numbers.get(position.id)) {
            numbers.set(position.id, number)
            changed.set(position.id, number)
        }
    }

    // parents before their sub positions: top level first, then the levels of the parents in their order
    const levels = new Map()
    positions.forEach((position) => {
        const key = levelKey(position)
        if (!levels.has(key)) levels.set(key, [])
        levels.get(key).push(position)
    })
    const levelOrder = [...levels.keys()].sort((a, b) => {
        const aIsSub = !a.endsWith(SEP), bIsSub = !b.endsWith(SEP)
        return aIsSub === bIsSub ? 0 : (aIsSub ? 1 : -1)
    })

    levelOrder.forEach((key) => {
        const level = levels.get(key)
        const parentId = level[0].parent_id

        // sub positions follow the new number of their parent
        if (parentId && changed.has(parentId)) {
            const oldParent = positions.find((p) => p.id === parentId)?.pos_number
            level.forEach((position) => {
                const number = numbers.get(position.id)
                if (!isEmpty(oldParent) && number.startsWith(`${oldParent}.`)) {
                    setNumber(position, `${numbers.get(parentId)}.${number.substring(String(oldParent).length + 1)}`)
                }
            })
        }

        // range of each position
        const parsed = level.map((position) => parseNumber(numbers.get(position.id)))
        const ranges = parsed.map((p, idx) => (p ? rangeKey(level[idx], p) : null))
        // moved positions join the automatic range of the position next to them (same kind of counter)
        level.forEach((position, idx) => {
            if (!moved.has(position.id) || !parsed[idx]) return
            const sameKind = (i) => !!(ranges[i] && parsed[i] && parsed[i].letter === parsed[idx].letter)
            const neighbour = sameKind(idx - 1) ? idx - 1 : (sameKind(idx + 1) ? idx + 1 : -1)
            if (neighbour >= 0 && ranges[neighbour] !== ranges[idx] && autoRangesBefore.has(ranges[neighbour])) {
                ranges[idx] = ranges[neighbour]
                parsed[idx] = { ...parsed[neighbour] }
            }
        })
        // new positions: the range of the position above (or below), else the standard scheme
        level.forEach((position, idx) => {
            if (ranges[idx] || position.noNumber) return
            const neighbourIdx = ranges.slice(0, idx).map((r, i) => (r ? i : -1)).filter((i) => i >= 0).pop()
                ?? ranges.findIndex((r, i) => r && i > idx)
            if (neighbourIdx !== undefined && neighbourIdx >= 0 && ranges[neighbourIdx]) {
                ranges[idx] = ranges[neighbourIdx]
                parsed[idx] = { ...parsed[neighbourIdx], isNew: true }
            } else {
                const prefix = standardPrefix(position, numbers)
                parsed[idx] = { prefix, counter: 0, letter: false, isNew: true }
                ranges[idx] = rangeKey(position, parsed[idx])
            }
        })

        // number the ranges
        const rangeMembers = new Map()
        ranges.forEach((key, idx) => {
            // no number on purpose
            if (!key) return
            if (!rangeMembers.has(key)) rangeMembers.set(key, [])
            rangeMembers.get(key).push(idx)
        })
        rangeMembers.forEach((members, key) => {
            const onlyNew = members.every((idx) => parsed[idx].isNew)
            if (autoRangesBefore.has(key) || onlyNew) {
                members.forEach((idx, counter) => {
                    setNumber(level[idx], formatNumber({ ...parsed[idx], counter: counter + 1 }) ?? '')
                })
            } else {
                // own numbering: only the new positions get a number - the one after the position above, if free
                members.forEach((idx, pos) => {
                    if (!parsed[idx].isNew) return
                    const aboveIdx = members[pos - 1]
                    const above = aboveIdx !== undefined ? parseNumber(numbers.get(level[aboveIdx].id)) : null
                    const candidate = above ? formatNumber({ ...above, counter: above.counter + 1 }) : null
                    const used = candidate && [...numbers.values()].includes(candidate)
                    setNumber(level[idx], candidate && !used ? candidate : '')
                })
            }
        })
    })

    return changed
}

/**
 * the position has sub positions (e.g. the products of a set): positions with it as parent, or numbered below its
 * number ("3.1", "3.2" below "3"). A position without number has no sub positions by number.
 *
 * @param {Array} positions
 * @param {String} id of the position
 * @return {Boolean}
 */
const hasSubPositions = (positions, id) => {
    const number = String(positions.find((position) => position.id === id)?.pos_number ?? '').trim()
    return positions.some((position) => position.id !== id && (position.parent_id === id
        || (number !== '' && String(position.pos_number ?? '').startsWith(`${number}.`)
            && String(position.pos_number).length > number.length + 1)))
}

export {
    parseNumber,
    formatNumber,
    standardNumbers,
    getAutoRanges,
    renumber,
    hasSubPositions
}
