/*
 * tine Groupware
 *
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

Ext.ns('Tine.HumanResources');

/**
 * versions of a working time scheme in an edit dialog (working time scheme or contract)
 *
 * the working hours fields and the working time rules panel of the dialog show the data of the selected version,
 * the data of the scheme itself is the basic version valid before the first version
 *
 * only shared schemes have versions - a change of the working time of a single employee (individual scheme) is a new
 * contract. without versions (and if no version can be added) the version fields are hidden.
 *
 * @param {Object} config
 *   app, blConfigPanel, applyJsonData(json), getJsonData(), getWeekdayFields()
 */
Tine.HumanResources.WorkingTimeSchemeVersions = function (config) {
    Ext.apply(this, config);
    this.schemeData = null;
    this.current = null;
    this.changeableFrom = null;
    this.readOnly = false;
    this.allowVersions = false;
};

Tine.HumanResources.WorkingTimeSchemeVersions.prototype = {
    BASE: 'base',
    NEW: 'new',

    /**
     * @return {Array} items of a columnform row
     */
    getItems: function () {
        const app = this.app;

        this.versionCombo = new Ext.form.ComboBox({
            fieldLabel: app.i18n._('Valid from'),
            store: new Ext.data.ArrayStore({fields: ['key', 'label']}),
            valueField: 'key',
            displayField: 'label',
            mode: 'local',
            triggerAction: 'all',
            editable: false,
            forceSelection: true,
            hidden: true,
            columnWidth: 1/2,
            listeners: {
                scope: this,
                select: (combo, record) => record.get('key') === this.NEW ?
                    this.onNewVersion() : this.select(record.get('key'))
            }
        });

        this.prevButton = new Ext.Button({
            iconCls: 'HumanResourcesVersionPrev',
            tooltip: app.i18n._('Previous version'),
            handler: () => this.step(-1)
        });
        this.nextButton = new Ext.Button({
            iconCls: 'HumanResourcesVersionNext',
            tooltip: app.i18n._('Next version'),
            handler: () => this.step(1)
        });
        this.removeButton = new Ext.Button({
            iconCls: 'action_delete',
            tooltip: app.i18n._('Remove version'),
            handler: this.onRemoveVersion,
            scope: this
        });

        this.buttonContainer = new Ext.Container({
            columnWidth: 1/2,
            hidden: true,
            // align the buttons with the field (labels on top)
            style: 'padding-top: 18px;',
            layout: 'table',
            layoutConfig: {columns: 3},
            defaults: {style: 'margin-right: 4px;'},
            items: [this.prevButton, this.nextButton, this.removeButton]
        });

        return [this.versionCombo, this.buttonContainer];
    },

    /**
     * @param {Object} schemeData data of the working time scheme (with versions)
     * @param {Date|String|null} changeableFrom data valid before this date can't be changed (cleared reports)
     * @param {Boolean} readOnly
     * @param {Boolean} allowVersions versions can be added (shared schemes)
     */
    init: function (schemeData, changeableFrom, readOnly, allowVersions) {
        this.schemeData = schemeData;
        this.schemeData.versions = _.sortBy(_.get(this.schemeData, 'versions') || [],
            (version) => this.toKey(version.valid_from));
        this.changeableFrom = changeableFrom ? this.toKey(changeableFrom) : null;
        this.readOnly = !!readOnly;
        this.allowVersions = !!allowVersions;
        this.current = null;

        this.updateCombo();
        this.select(this.getCurrentKey(), true);
    },

    /**
     * @param {Boolean} allowVersions versions can be added (e.g. the type of the scheme changed)
     */
    setAllowVersions: function (allowVersions) {
        this.allowVersions = !!allowVersions;
        if (this.schemeData) {
            this.updateCombo();
            this.updateButtons();
        }
    },

    canAddVersions: function () {
        return this.allowVersions && !this.readOnly;
    },

    /**
     * @return {Boolean} the data shown is locked as there are cleared working time reports
     */
    isBaseLocked: function () {
        return !!this.changeableFrom;
    },

    toKey: function (date) {
        return Ext.isDate(date) ? date.format('Y-m-d') : String(date).substr(0, 10);
    },

    formatDate: function (date) {
        return date.format(Ext.form.DateField.prototype.format);
    },

    getKeys: function () {
        return [this.BASE].concat(_.map(this.schemeData.versions, (version) => this.toKey(version.valid_from)));
    },

    /**
     * @return {String} key of the version valid today
     */
    getCurrentKey: function () {
        const today = new Date().format('Y-m-d');
        return _.findLast(this.getKeys(), (key) => key === this.BASE || key <= today);
    },

    getLabel: function (key) {
        let label;
        if (key === this.BASE) {
            const first = _.get(this.schemeData.versions, '[0].valid_from');
            label = first ? String.format(this.app.i18n._('until {0}'),
                this.formatDate(Date.parseDate(this.toKey(first), 'Y-m-d').add(Date.DAY, -1))) :
                this.app.i18n._('Basic version');
        } else {
            label = String.format(this.app.i18n._('from {0}'), this.formatDate(Date.parseDate(key, 'Y-m-d')));
        }
        return this.schemeData.versions.length && key === this.getCurrentKey() ?
            String.format('{0} ({1})', label, this.app.i18n._('current')) : label;
    },

    updateCombo: function () {
        const data = _.map(this.getKeys(), (key) => [key, this.getLabel(key)]);
        if (this.canAddVersions()) {
            data.push([this.NEW, this.app.i18n._('New version ...')]);
        }
        this.versionCombo.store.loadData(data);

        const visible = this.schemeData.versions.length > 0 || this.canAddVersions();
        this.versionCombo.setVisible(visible);
        this.buttonContainer.setVisible(visible);
        if (this.buttonContainer.rendered) {
            // the container is hidden when rendered, show() does not remove its display: none, and the columnform lays out
            // the row only when the row itself gets visible (with the first of its cells)
            this.buttonContainer.getEl().setDisplayed(visible);
            this.buttonContainer.ownerCt.ownerCt.doLayout();
        }
        this.updateButtons();
    },

    getTarget: function (key) {
        return key === this.BASE ? this.schemeData :
            _.find(this.schemeData.versions, (version) => this.toKey(version.valid_from) === key);
    },

    isLocked: function (key) {
        return this.readOnly || (!!this.changeableFrom && (key === this.BASE || key < this.changeableFrom));
    },

    /**
     * stores the shown data into the selected version
     */
    saveCurrent: function () {
        if (!this.current || this.isLocked(this.current) || !this.getTarget(this.current)) {
            return;
        }
        const target = this.getTarget(this.current);
        target.json = this.getJsonData();
        target.blpipe = this.blConfigPanel.getFromStoreAsArray();
    },

    select: function (key, skipSave) {
        if (!skipSave) {
            this.saveCurrent();
        }
        const target = this.getTarget(key) || this.schemeData;
        this.current = key;

        // a new scheme has no (or an empty) json yet
        const json = Ext.isString(target.json) && target.json ? Ext.decode(target.json) : target.json;
        this.applyJsonData(json && json.days ? json : {days: [0, 0, 0, 0, 0, 0, 0]});
        this.blConfigPanel.setStoreFromArray(target.blpipe || []);

        const locked = this.isLocked(key);
        _.forEach(this.getWeekdayFields(), (field) => field.setDisabled(locked));
        this.blConfigPanel.setReadOnly(locked);
        this.versionCombo.setValue(key);
        this.updateButtons();
    },

    updateButtons: function () {
        const keys = this.getKeys();
        const index = keys.indexOf(this.current);
        const hasVersions = keys.length > 1;

        this.prevButton.setVisible(hasVersions);
        this.nextButton.setVisible(hasVersions);
        this.prevButton.setDisabled(index <= 0);
        this.nextButton.setDisabled(index < 0 || index >= keys.length - 1);
        this.removeButton.setVisible(this.canAddVersions() && hasVersions);
        this.removeButton.setDisabled(this.current === this.BASE || this.isLocked(this.current));
    },

    /**
     * @param {Number} direction -1: previous version, 1: next version
     */
    step: function (direction) {
        const keys = this.getKeys();
        const key = keys[keys.indexOf(this.current) + direction];
        if (key) {
            this.select(key);
        }
    },

    /**
     * call before the dialog stores the shown working hours / rules into the scheme itself (onRecordUpdate)
     */
    beforeRecordUpdate: function () {
        this.baseData = null;
        if (!this.schemeData) {
            return;
        }
        this.saveCurrent();
        if (this.current !== this.BASE) {
            this.baseData = {
                json: _.cloneDeep(this.schemeData.json),
                blpipe: _.cloneDeep(this.schemeData.blpipe)
            };
        }
    },

    /**
     * call after the dialog stored the shown working hours / rules into the scheme itself: if a version is shown,
     * the basic version gets its data back - the shown version stays selected
     *
     * @param {Object} schemeData data of the scheme as stored in the record by the dialog
     */
    afterRecordUpdate: function (schemeData) {
        if (!this.schemeData || !_.isObject(schemeData)) {
            return;
        }
        if (this.baseData) {
            schemeData.json = this.baseData.json;
            schemeData.blpipe = this.baseData.blpipe;
        }
        schemeData.versions = this.schemeData.versions;
        this.baseData = null;
    },

    onNewVersion: function () {
        // the combo shows the selected version until a new one is created
        this.versionCombo.setValue(this.current);

        const firstChangeable = this.changeableFrom ? Date.parseDate(this.changeableFrom, 'Y-m-d') :
            new Date().getFirstDateOfMonth().add(Date.MONTH, 1);
        const dateField = new Ext.form.DateField({
            fieldLabel: this.app.i18n._('Valid from'),
            value: firstChangeable,
            allowBlank: false,
            anchor: '100%'
        });

        const win = new Ext.Window({
            title: this.app.i18n._('New version'),
            modal: true,
            width: 340,
            layout: 'form',
            bodyStyle: 'padding: 10px;',
            labelAlign: 'top',
            items: [dateField, {
                xtype: 'label',
                text: this.app.i18n._('The new version starts with the shown working hours and rules. It is valid from the first day of the month.')
            }],
            buttons: [{
                text: i18n._('Cancel'),
                iconCls: 'action_cancel',
                handler: () => win.close()
            }, {
                text: i18n._('Ok'),
                iconCls: 'action_saveAndClose',
                handler: () => {
                    if (this.addVersion(dateField.getValue())) {
                        win.close();
                    }
                }
            }]
        });
        win.show();
    },

    /**
     * @param {Date} date
     * @return {Boolean} version added / selected
     */
    addVersion: function (date) {
        if (!date) {
            return false;
        }
        const key = date.getFirstDateOfMonth().format('Y-m-d');

        if (this.changeableFrom && key < this.changeableFrom) {
            Ext.MessageBox.alert(this.app.i18n._('New version'), String.format(
                this.app.i18n._('There are cleared working time reports with this working time scheme. Changes are possible with a version valid from {0} on only.'),
                this.formatDate(Date.parseDate(this.changeableFrom, 'Y-m-d'))
            ));
            return false;
        }
        if (!this.getTarget(key)) {
            // the new version starts with the data shown
            this.saveCurrent();
            this.schemeData.versions.push({
                valid_from: key + ' 00:00:00',
                json: this.getJsonData(),
                blpipe: this.blConfigPanel.getFromStoreAsArray()
            });
            this.schemeData.versions = _.sortBy(this.schemeData.versions,
                (version) => this.toKey(version.valid_from));
            this.updateCombo();
            this.select(key, true);
        } else {
            this.select(key);
        }
        return true;
    },

    onRemoveVersion: function () {
        if (this.current === this.BASE || this.isLocked(this.current)) {
            return;
        }
        const key = this.current;
        this.schemeData.versions = _.filter(this.schemeData.versions,
            (version) => this.toKey(version.valid_from) !== key);
        this.current = null;
        this.updateCombo();
        this.select(this.getCurrentKey(), true);
    }
};
