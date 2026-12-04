/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * returns the release time as timestamp, null if it is unknown
 *
 * NOTE: release times have the format 'Y-m-d H:i:s' (e.g. '2026-11-12 08:15:00'), development builds have 'none'
 *
 * @param {String} releaseTime
 * @return {Number|null}
 */
const parseReleaseTime = (releaseTime) => {
    const parts = /^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2}):(\d{2})$/.exec(String(releaseTime));
    return parts ? Date.UTC(parts[1], parts[2] - 1, parts[3], parts[4], parts[5], parts[6]) : null;
};

/**
 * returns the update the version check server offers, if it was released after the installed version
 *
 * @param {Object} installed version of the registry: {codeName, packageString, releaseTime, ...}
 * @param {Object} available version of the version check server: {codeName, packageString, releaseTime, critical}
 * @return {{versionString: String, critical: Boolean}|null} null: no newer version, or a release time is unknown
 */
const getAvailableUpdate = (installed, available) => {
    const local = parseReleaseTime(installed?.releaseTime);
    const latest = parseReleaseTime(available?.releaseTime);
    if (local === null || latest === null || latest <= local) {
        return null;
    }

    return {
        versionString: `${available.codeName} ${available.packageString}`,
        // NOTE: the server may send strings, e.g. "false" (see ci/gitlab-ci/lib/scripts/version_check.sh)
        // eslint-disable-next-line eqeqeq
        critical: available.critical == true
    };
};

export {
    parseReleaseTime,
    getAvailableUpdate
}
