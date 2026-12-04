import { parseReleaseTime, getAvailableUpdate } from "util/versionCheck";

// the registry of a release build and the answer of the version check server (see ci/gitlab-ci/lib/scripts/version_check.sh)
const installed = { codeName: 'Ellie', packageString: '2026.11.3', releaseTime: '2026-11-20 08:15:00' };
const server = (version) => Object.assign({
    codeName: 'Ellie', packageString: '2026.11.4', releaseTime: '2026-12-01 00:00:00', critical: 'false', build: ''
}, version);

describe('version check', () => {
    describe('parseReleaseTime', () => {
        it('parses release times', () => {
            expect(parseReleaseTime('2026-11-20 08:15:00')).toEqual(Date.UTC(2026, 10, 20, 8, 15, 0));
        });

        it('returns null for unknown release times', () => {
            // development builds have no release time
            expect(parseReleaseTime('none')).toBeNull();
            expect(parseReleaseTime(undefined)).toBeNull();
            expect(parseReleaseTime('2026-11-20')).toBeNull();
        });
    });

    describe('getAvailableUpdate', () => {
        it('offers a version released after the installed one', () => {
            expect(getAvailableUpdate(installed, server())).toEqual({ versionString: 'Ellie 2026.11.4', critical: false });
        });

        it('offers no version released before or with the installed one', () => {
            expect(getAvailableUpdate(installed, server({ releaseTime: '2026-11-01 00:00:00' }))).toBeNull();
            expect(getAvailableUpdate(installed, server({ releaseTime: installed.releaseTime }))).toBeNull();
        });

        it('marks critical updates', () => {
            expect(getAvailableUpdate(installed, server({ critical: true })).critical).toBe(true);
            expect(getAvailableUpdate(installed, server({ critical: '1' })).critical).toBe(true);
            expect(getAvailableUpdate(installed, server({ critical: false })).critical).toBe(false);
        });

        it('offers nothing to development builds', () => {
            expect(getAvailableUpdate({ ...installed, releaseTime: 'none' }, server())).toBeNull();
        });

        it('offers nothing without an answer of the server', () => {
            expect(getAvailableUpdate(installed, undefined)).toBeNull();
            expect(getAvailableUpdate(installed, server({ releaseTime: '' }))).toBeNull();
        });
    });
});
