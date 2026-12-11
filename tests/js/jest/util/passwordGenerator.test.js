import { randomInt } from 'crypto';
import { generatePassword, resolvePolicy, READABLE_LETTERS, READABLE_DIGITS } from 'util/passwordGenerator';

// the checks of Tinebase_User_PasswordPolicy::checkPasswordPolicy()
const count = (password, regex) => password.replace(regex, '').length;
const violations = (password, policy) => [
    password.length < policy.minLength && 'length',
    count(password, /[^a-z]/gi) < policy.minWordChars && 'word chars',
    count(password, /[^A-Z]/g) < policy.minUppercaseChars && 'uppercase chars',
    count(password, /[a-z0-9äüöß]/gi) < policy.minSpecialChars && 'special chars',
    count(password, /[^0-9]/g) < policy.minNumericalChars && 'numbers',
    /[^\x00-\x7F]/.test(password) && 'only ascii'
].filter(Boolean);

const random = (max) => randomInt(max);
const READABLE = /^[a-zA-Z0-9]{5}(-[a-zA-Z0-9]{5}){2,}$/;

describe('password generator', () => {
    const policies = {
        defaults: { minLength: 12, minWordChars: 5, minUppercaseChars: 1, minSpecialChars: 1, minNumericalChars: 1 },
        strict: { minLength: 30, minWordChars: 10, minUppercaseChars: 4, minSpecialChars: 5, minNumericalChars: 7 },
        'many numbers': { minLength: 8, minWordChars: 1, minUppercaseChars: 0, minSpecialChars: 0, minNumericalChars: 20 },
        'many uppercase chars': { minLength: 0, minWordChars: 0, minUppercaseChars: 25, minSpecialChars: 0, minNumericalChars: 3 }
    };

    Object.entries(policies).forEach(([name, policy]) => {
        [false, true].forEach((readable) => {
            it(`fulfils the policy "${name}"${readable ? ', easy to read' : ''}`, () => {
                const effective = resolvePolicy(policy);
                for (let i = 0; i < 200; i++) {
                    const password = generatePassword({ ...policy, readable }, random);
                    expect([password, violations(password, effective)]).toEqual([password, []]);
                    if (readable) {
                        expect(password).toMatch(READABLE);
                    }
                }
            });
        });
    });

    it('fulfils random policies', () => {
        for (let i = 0; i < 2000; i++) {
            const policy = {
                minLength: randomInt(40),
                minWordChars: randomInt(12),
                minUppercaseChars: randomInt(12),
                minSpecialChars: randomInt(12),
                minNumericalChars: randomInt(24),
                readable: i % 2 === 0
            };
            const password = generatePassword(policy, random);
            expect([policy, password, violations(password, resolvePolicy(policy))]).toEqual([policy, password, []]);
        }
    });

    it('easy to read passwords have no easily confused chars', () => {
        expect(READABLE_LETTERS + READABLE_DIGITS).not.toMatch(/[ilo01]/i);
        for (let i = 0; i < 200; i++) {
            expect(generatePassword({ minNumericalChars: 5, minUppercaseChars: 5, readable: true }, random))
                .not.toMatch(/[ilo01]/i);
        }
    });

    it('takes the fallbacks for empty policy values', () => {
        expect(resolvePolicy(undefined)).toEqual({
            minLength: 16, minWordChars: 5, minUppercaseChars: 1, minSpecialChars: 1, minNumericalChars: 0
        });
        for (let i = 0; i < 50; i++) {
            const password = generatePassword({}, random);
            expect(password).toHaveLength(16);
            expect(password).toMatch(/[A-Z]/);
            expect(password).toMatch(/[^a-zA-Z0-9]/);
            expect(generatePassword({ readable: true }, random)).toMatch(/^[A-Z][a-z]{4}(-[a-z]{5}){2}$/);
        }
    });

    it('takes policy values stored as strings like the server', () => {
        expect(resolvePolicy({
            minLength: '12', minWordChars: '5', minUppercaseChars: '0', minSpecialChars: '2', minNumericalChars: '1'
        })).toEqual({ minLength: 12, minWordChars: 5, minUppercaseChars: 1, minSpecialChars: 2, minNumericalChars: 1 });

        // "2" + 1 must not give 21 groups
        expect(generatePassword({ minSpecialChars: '2', readable: true }, random)).toMatch(/^[a-zA-Z0-9]{5}(-[a-zA-Z0-9]{5}){2}$/);
        expect(generatePassword({ minLength: '0', minSpecialChars: '0' }, random)).toHaveLength(16);
    });
});
