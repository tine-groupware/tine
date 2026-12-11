/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Michael Spahn <m.spahn@metaways.de>
 * @copyright   Copyright (c) 2017 Metaways Infosystems GmbH (http://www.metaways.de)
 */
import { generatePassword, resolvePolicy } from './util/passwordGenerator';

Ext.ns('Tine.Tinebase');

/**
 * PasswordGenerator.
 *
 * @param config {minLength, minWordChars, minUppercaseChars, minSpecialChars, minNumericalChars, readable}
 *               empty values: the fallbacks of util/passwordGenerator
 * @constructor
 */
Tine.Tinebase.PasswordGenerator = function (config) {
    Object.assign(this, resolvePolicy(config));
    this.readable = !!config?.readable;
};

Tine.Tinebase.PasswordGenerator.prototype = {
    /**
     * Generates a password based on the minimal criteria defined in config: random characters or, if readable, an
     * easy to read pattern like "Adgrg-hfner-hndf7" (see util/passwordGenerator)
     */
    generatePassword: function () {
        return generatePassword(this);
    }
};
