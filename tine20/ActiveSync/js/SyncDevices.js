/*
 * Tine 2.0
 * 
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Lars Kneschke <l.kneschke@metaways.de>
 * @copyright   Copyright (c) 2014-2015 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/*global Ext, Tine*/ 

Ext.ns('Tine.ActiveSync.syncdevices');

/**
 * SyncDevices 'mainScreen'
 * 
 * @static
 */
Tine.ActiveSync.syncdevices.show = function () {
    var app = Tine.Tinebase.appMgr.get('ActiveSync');
    if (! Tine.ActiveSync.syncDevicesGridPanel) {
        Tine.ActiveSync.syncDevicesGridPanel = new Tine.ActiveSync.SyncDevicesGridPanel({
            app: app,
            asAdminModule: true
        });
    } else {
        Tine.ActiveSync.syncDevicesGridPanel.loadGridData.defer(100, Tine.ActiveSync.syncDevicesGridPanel, []);
    }
    
    Tine.Tinebase.MainScreen.setActiveContentPanel(Tine.ActiveSync.syncDevicesGridPanel, true);
    Tine.Tinebase.MainScreen.setActiveToolbar(Tine.ActiveSync.syncDevicesGridPanel.actionToolbar, true);
};

/************** models *****************/
Ext.ns('Tine.ActiveSync.Model');

/**
 * Model of an account
 */
Tine.ActiveSync.Model.SyncDeviceArray = [
    { name: 'id' },
    { name: 'deviceid' },
    { name: 'devicetype' },
    { name: 'owner_id' },
    { name: 'policy_id' },
    //{ name: 'policykey' },
    { name: 'acsversion' },
    { name: 'useragent' },
    { name: 'model' },
    { name: 'imei' },
    { name: 'friendlyname' },
    { name: 'os' },
    { name: 'oslanguage' },
    { name: 'phonenumber' },
    { name: 'pinglifetime' },
    { name: 'pingfolder' },
    { name: 'remotewipe' },
    { name: 'monitor_lastping' },
    { name: 'calendarfilter_id' },
    { name: 'contactsfilter_id' },
    { name: 'emailfilter_id' },
    { name: 'tasksfilter_id' },
    { name: 'lastping', type: 'date', dateFormat: Date.patterns.ISO8601Long },
    // highest ActiveSync protocol version of the device - empty: config defaultMaxProtocolVersion
    { name: 'max_protocol_version', convert: (value) => value || '' },
    { name: 'announced_protocol_versions' }
];

/**
 * protocol versions which are not released yet - the admin can set them for single devices (e.g. test devices)
 */
Tine.ActiveSync.PREVIEW_PROTOCOL_VERSIONS = ['16.0', '16.1'];

/**
 * text of a protocol version (marks the versions which are not released yet)
 *
 * @param {Tine.Tinebase.Application} app
 * @param {String} version
 * @return {String}
 */
Tine.ActiveSync.getProtocolVersionText = function (app, version) {
    return Tine.ActiveSync.PREVIEW_PROTOCOL_VERSIONS.indexOf(version) !== -1
        ? String.format(app.i18n._('{0} (preview)'), version)
        : version;
};

/**
 * text of the default protocol version (config defaultMaxProtocolVersion) - for devices without a version of their own
 *
 * @param {Tine.Tinebase.Application} app
 * @return {String}
 */
Tine.ActiveSync.getDefaultProtocolVersionText = function (app) {
    const config = app.getRegistry().get('config') || {};
    const defaultVersion = config.defaultMaxProtocolVersion ? config.defaultMaxProtocolVersion.value : '14.1';
    return String.format(app.i18n._('Default ({0})'), defaultVersion);
};

/**
 * the values of the field max_protocol_version: [[value, text], ...]
 *
 * @param {Tine.Tinebase.Application} app
 * @return {Array}
 */
Tine.ActiveSync.getProtocolVersionOptions = function (app) {
    return [['', Tine.ActiveSync.getDefaultProtocolVersionText(app)]].concat(
        ['14.1', '16.0', '16.1'].map((version) => [version, Tine.ActiveSync.getProtocolVersionText(app, version)])
    );
};

Tine.ActiveSync.Model.SyncDevice = Tine.Tinebase.data.Record.create(Tine.ActiveSync.Model.SyncDeviceArray, {
    appName: 'ActiveSync',
    modelName: 'SyncDevice',
    idProperty: 'id',
    titleProperty: 'deviceid',
    // ngettext('Sync Device', 'Sync Devices', n);
    recordName: 'Sync Device',
    recordsName: 'Sync Devices'
});

/**
 * returns default account data
 * 
 * @namespace Tine.ActiveSync.Model.SyncDevice
 * @static
 * @return {Object} default data
 */
Tine.ActiveSync.Model.SyncDevice.getDefaultData = function () {
    return {};
};

/************** backend *****************/

Tine.ActiveSync.syncdevicesBackend = new Tine.Tinebase.data.RecordProxy({
    appName: 'ActiveSync',
    modelName: 'SyncDevice',
    recordClass: Tine.ActiveSync.Model.SyncDevice,
    idProperty: 'id'
});
