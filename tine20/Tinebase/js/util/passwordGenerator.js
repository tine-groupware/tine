/*
 * tine Groupware
 *
 * @package     Tinebase
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Jan Evers <j.evers@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 *
 */

/**
 * fallbacks for empty policy values
 * NOTE: keep in sync with Tinebase_User_PasswordPolicy::GENERATOR_POLICY_FALLBACKS
 */
export const POLICY_FALLBACKS = {
    minLength: 16,
    minWordChars: 5,
    minUppercaseChars: 1,
    minSpecialChars: 1,
    minNumericalChars: 0
};

/**
 * easy to read passwords: letters / digits without the easily confused i, l, o, 0, 1
 * NOTE: keep in sync with Tinebase_User_PasswordPolicy::_generateReadablePassword()
 */
export const READABLE_LETTERS = 'abcdefghjkmnpqrstuvwxyz';
export const READABLE_DIGITS = '23456789';
const READABLE_GROUP_LENGTH = 5;
const READABLE_MIN_GROUPS = 3;
const READABLE_SEPARATOR = '-';

// ascii ranges of the random passwords
const UPPERCASE_CHARS = [65, 90];
const LOWERCASE_CHARS = [97, 122];
const SPECIAL_CHARS = [33, 46];
const NUMERICAL_CHARS = [48, 57];

/**
 * the policy values as numbers - like the server, empty values (also '0' of a config stored as string) by the
 * fallbacks
 *
 * @param {Object} config {minLength, minWordChars, minUppercaseChars, minSpecialChars, minNumericalChars}
 * @return {Object}
 */
export const resolvePolicy = (config) => {
    return Object.keys(POLICY_FALLBACKS).reduce((policy, key) => {
        policy[key] = parseInt(config?.[key], 10) || POLICY_FALLBACKS[key];
        return policy;
    }, {});
};

/**
 * cryptographically secure random integer in [0, max) - rejection sampling avoids the modulo bias
 *
 * @param {Number} max
 * @return {Number}
 */
export const cryptoRandomInt = (max) => {
    const limit = Math.floor(0x100000000 / max) * max;
    const buf = new Uint32Array(1);
    do {
        globalThis.crypto.getRandomValues(buf);
    } while (buf[0] >= limit);
    return buf[0] % max;
};

const randomCharOf = (chars, randomInt) => chars[randomInt(chars.length)];

const randomCharOfRange = (range, randomInt) => String.fromCharCode(range[0] + randomInt(range[1] - range[0] + 1));

/**
 * random characters, shuffled
 */
const generateRandomPassword = (policy, randomInt) => {
    const chars = [];
    const addChars = (range, count) => {
        for (let i = 0; i < count; i++) {
            chars.push(randomCharOfRange(range, randomInt));
        }
    };
    addChars(UPPERCASE_CHARS, policy.minUppercaseChars);
    addChars(SPECIAL_CHARS, policy.minSpecialChars);
    addChars(NUMERICAL_CHARS, policy.minNumericalChars);
    addChars(LOWERCASE_CHARS, policy.minWordChars);
    addChars(LOWERCASE_CHARS, policy.minLength - chars.length);

    // Fisher-Yates shuffle
    for (let i = chars.length - 1; i > 0; i--) {
        const j = randomInt(i + 1);
        [chars[i], chars[j]] = [chars[j], chars[i]];
    }

    return chars.join('');
};

/**
 * easy to read password like "Adgrg-hfner-hndf7": groups of lowercase letters separated by hyphens (they count as
 * special chars). The policy is fulfilled by capitalising letters from the start of the groups, replacing letters at
 * the end of the groups by digits and adding groups as needed.
 */
const generateReadablePassword = (policy, randomInt) => {
    const groupLength = READABLE_GROUP_LENGTH;
    let groupCount = Math.max(READABLE_MIN_GROUPS, policy.minSpecialChars + 1);
    while (groupCount * (groupLength + 1) - 1 < policy.minLength
        || groupCount * groupLength - policy.minNumericalChars < Math.max(policy.minWordChars, policy.minUppercaseChars)) {
        groupCount++;
    }

    const groups = [];
    for (let g = 0; g < groupCount; g++) {
        groups.push([]);
        for (let i = 0; i < groupLength; i++) {
            groups[g].push(randomCharOf(READABLE_LETTERS, randomInt));
        }
    }

    // digits replace the last letters of the groups, starting with the last group
    const used = {};
    for (let k = 0; k < policy.minNumericalChars; k++) {
        const g = groupCount - 1 - (k % groupCount);
        const i = groupLength - 1 - Math.floor(k / groupCount);
        groups[g][i] = randomCharOf(READABLE_DIGITS, randomInt);
        used[g + '-' + i] = true;
    }

    // capitalise the first letters of the groups, starting with the first group
    for (let k = 0, n = 0; n < policy.minUppercaseChars; k++) {
        const g = k % groupCount;
        const i = Math.floor(k / groupCount);
        if (!used[g + '-' + i]) {
            groups[g][i] = groups[g][i].toUpperCase();
            n++;
        }
    }

    return groups.map(group => group.join('')).join(READABLE_SEPARATOR);
};

/**
 * generates a password that fulfils the policy
 * NOTE: keep in sync with Tinebase_User_PasswordPolicy::generatePolicyConformPassword()
 *
 * @param {Object} config {minLength, minWordChars, minUppercaseChars, minSpecialChars, minNumericalChars, readable}
 * @param {Function} [randomInt] random integer in [0, max)
 * @return {String}
 */
export const generatePassword = (config, randomInt = cryptoRandomInt) => {
    const policy = resolvePolicy(config);
    return config?.readable ? generateReadablePassword(policy, randomInt) : generateRandomPassword(policy, randomInt);
};
