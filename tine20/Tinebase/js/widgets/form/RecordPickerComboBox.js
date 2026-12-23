/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2007-2008 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/*global Ext, Tine*/

Ext.ns('Tine.Tinebase.widgets.form');

import { expandFilter } from 'util/filterSpec';
import RecordEditFieldTriggerPlugin from './RecordEditFieldTriggerPlugin';
import { getLocalizedLangPicker } from '../form/LocalizedLangPicker'

/**
 * @namespace   Tine.Tinebase.widgets.form
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @class       Tine.Tinebase.widgets.form.RecordPickerComboBox
 * @extends     Ext.form.ComboBox
 *
 * <p>Abstract base class for recordPickers like account/group pickers </p>
 *
 * Usage:
 * <pre><code>
var resourcePicker = new Tine.Tinebase.widgets.form.RecordPickerComboBox({
    recordClass: Tine.Calendar.Model.Resource
});
   </code></pre>
 */
Tine.Tinebase.widgets.form.RecordPickerComboBox = Ext.extend(Ext.ux.form.ClearableComboBox, {
    /**
     * @cfg {bool} blurOnSelect
     * blur this combo when record got selected, useful to be used in editor grids (defaults to false)
     */
    blurOnSelect: false,

    /**
     * @cfg {Tine.Tinebase.data.Record} recordClass
     * model of record to be picked (required)
     */
    recordClass: null,

    /**
     * @cfg {Tine.Tinebase.data.RecordProxy} recordProxy
     * record backend
     */
    recordProxy: null,

    /**
     * @property app
     * @type Tine.Tinebase.Application
     */
    app: null,

    /**
     * @type Tine.Tinebase.data.Record selectedRecord
     * @property selectedRecord
     * The last record which was selected
     */
    selectedRecord: null,

    /**
     * @type String noAccessId
     * @property noAccessId
     * id of a record the user can't read (e.g. a contact of the personal addressbook of someone else), see setNoAccessValue
     */
    noAccessId: null,

    /**
     * sort by field
     *
     * @type String
     */
    sortBy: null,

    /**
     * sort direction
     *
     * @type String
     */
    sortDir: 'ASC',

    /**
     * if set to false, it is not possible to add the same record handled in this.editDialog
     * this.editDialog must also be set
     *
     * @cfg {Boolean} allowLinkingItself
     */
    allowLinkingItself: null,

    /**
     * the editDialog, the form is nested in. Just needed if this.allowLinkingItself is set to false
     *
     * @type Tine.widgets.dialog.EditDialog editDialog
     */
    editDialog: null,

    /**
     * always use additional filter
     *
     * @type {Array}
     */
    additionalFilters: null,

    /**
     * config spec for additionalFilters
     *
     * @type: {object} e.g.
     * additionalFilterConfig: {config: { 'name': 'configName', 'appName': 'myApp'}}
     * additionalFilterConfig: {preference: {'appName': 'myApp', 'name': 'preferenceName}}
     * additionalFilterConfig: {favorite: {'appName': 'myApp', 'id': 'favoriteId', 'name': 'optionallyuseaname'}}
     */
    additionalFilterSpec: null,

    /**
     * in case field is a denormalizationOf an other record
     *
     * @type {Tine.Tinebase.data.Record} denormalizationRecordClass
     */
    denormalizationRecordClass: null,

    /**
     * lasy load record if id is given only
     */
    lasyLoading: true,

    /**
     * @cfg {Boolean} useEditPlugin
     */
    useEditPlugin: false,

    triggerAction: 'all',
    pageSize: 50,
    forceSelection: true,
    minListWidth: 300,

    // NOTE: minWidth gets not evaluated by ext - it's just a hint for consumers!
    minWidth: 180,

    getLineTitle: null,

    /**
     * @cfg {Boolean|Function} typedTextEntry
     * free text (forceSelection: false): the list starts with an entry for the text typed, and it is selected - so
     * enter takes the text typed, a record of the list is taken with the arrow keys or the mouse. Enter also keeps the
     * text typed while the list still shows the result of another text (e.g. all records after a click on the
     * trigger), because the query for the text typed is still to come (queryDelay) or running.
     * A function gets the text typed and returns the title (html) of the entry, or false for no entry (e.g. not a valid
     * value); true: the text typed in quotes. (defaults to false)
     */
    typedTextEntry: false,

    initComponent: function () {
        // allow to initialize with string
        this.recordClass = Tine.Tinebase.data.RecordMgr.get(this.recordClass);
        this.recordProxy = this.recordProxy || new Tine.Tinebase.data.RecordProxy({
            recordClass: this.recordClass
        });

        const modelConfig = this.recordClass.getModelConfiguration();
        if (modelConfig?.denormalizationOf) {
            // denormalizationOf means we get denormalization data, but select/pick fresh records
            this.denormalizationRecordClass = this.recordClass;
            this.recordClass = Tine.Tinebase.data.RecordMgr.get(modelConfig.denormalizationOf);
            this.contextRecordClass = Tine.Tinebase.data.RecordMgr.get(_.get(this.denormalizationRecordClass.getModelConfiguration(), `fields[${this.config.refIdField}].config.recordClassName`));

            this.recordProxy =  Tine[this.recordClass.getMeta('appName')][this.recordClass.getMeta('modelName').toLowerCase() + 'Backend'];
            const me = this
            this.plugins = (this.plugins || []).concat(new RecordEditFieldTriggerPlugin(Ext.applyIf(this.recordEditPluginConfig || {}, {
                allowCreateNew: true,
                preserveJsonProps: 'original_id',
                assertState: function(){
                    this.setQtip(!!this.field.selectedRecord ? window.i18n._('Edit copy or original') : 'Add new original')
                    RecordEditFieldTriggerPlugin.prototype.assertState.call(this)
                },
                // NOTE: the dialog config is determined when the dialog is opened, from the selected record at that time -
                //       assertState doesn't run on every change of the selected record (a stale config opens the copy
                //       without the copy config)
                editRecord: function() {
                    this.editDialogConfig = !!this.field.selectedRecord ? {
                        mode: 'local',
                        denormalizationRecordClass: me.denormalizationRecordClass,
                        contextRecordClass: me.contextRecordClass,
                        // NOTE: e.g. Sales_Model_Document_Abstract does not know it's origin yet
                        contentPanelConstructorInterceptor: function(config) {
                            const editDialog = me.findParentBy((c) => {return c instanceof Tine.widgets.dialog.EditDialog})
                            config.contextRecordClass = editDialog ? editDialog.recordClass : config.contextRecordClass
                        }
                    } : {
                        mode: 'remote',
                    }
                    return RecordEditFieldTriggerPlugin.prototype.editRecord.apply(this, arguments)
                }
            })));
            this.useEditPlugin = false;
        }

        this.app = Tine.Tinebase.appMgr.get(this.recordClass.getMeta('appName'));
        this.displayField = this.displayField || this.recordClass.getMeta('titleProperty');
        this.valueField = this.recordClass.getMeta('idProperty');
        this.disableClearer = ! this.allowBlank;

        this.emptyText = _.isString(this.emptyText) ? this.emptyText :
            (this.readOnly || this.disabled ? '' : String.format(i18n._('Search for {0} ...'), this.recordClass.getRecordName() || _('Record')));

        this.listEmptyText = formatMessage('{recordGender, select, male {No matching {recordsName} found} female {No matching {recordsName} found} other {No matching {recordsName} found}}', {
            recordGender: this.recordClass.getRecordGender(),
            recordsName: this.recordClass.getRecordsName()
        });

        this.loadingText = i18n._('Searching...');

        this.sortBy = this.sortBy || this.recordClass.getModelConfiguration()?.defaultSortInfo?.field;
        this.pageSize = parseInt(Tine.Tinebase.registry.peek('preferences').get('pageSize'), 10) || this.pageSize;

        this.store = this.store || new Tine.Tinebase.data.RecordStore({
            remoteSort: true,
            readOnly: true,
            proxy: this.recordProxy || undefined,
            totalProperty: this.totalProperty,
            root: this.root,
            recordClass: this.recordClass
        });

        this.on('beforequery', this.onBeforeQuery, this);
        this.initTemplate();

        this.additionalFilters = expandFilter(this.additionalFilterSpec, this.additionalFilters);

        this.plugins = this.plugins || [];
        if (this.useEditPlugin) {
            this.plugins.push(new RecordEditFieldTriggerPlugin(Ext.applyIf(this.recordEditPluginConfig || {}, {
                allowCreateNew: !(this.additionalFilterSpec || this.additionalFilters?.length >0)
            })));
        }

        this.on('specialkey', this.onSpecialkey, this);
        Tine.Tinebase.widgets.form.RecordPickerComboBox.superclass.initComponent.call(this);
    },

    initList() {
        Tine.Tinebase.widgets.form.RecordPickerComboBox.superclass.initList.apply(this, arguments);
        this.ownLangPicker = getLocalizedLangPicker(this.recordClass);
        if (this.ownLangPicker && this.pageTb) {
            if (this.localizedLangPicker) {
                this.ownLangPicker.setValue(this.localizedLangPicker.getValue())
                this.localizedLangPicker.on('change', (picker, lang) => {
                    this.lastQuery = null
                    this.ownLangPicker.setValue(lang)
                })
            }

            this.ownLangPicker.on('select', (picker, lang) => {
                this.pageTb.doRefresh()
                this.hasFocus = true
                this.expand()
            })
            this.pageTb.insert(10, this.ownLangPicker);
            this.pageTb.doLayout();
        }
    },

    /**
     * respect record.getTitle method
     */
    initTemplate: function() {
        if (! this.tpl) {
            this.tpl = new Ext.XTemplate('<tpl for="."><div class="x-combo-list-item" {[this.getQtip(values.' + this.recordClass.getMeta('idProperty') + ')]}>{[this.getTitle(values.' + this.recordClass.getMeta('idProperty') + ')]}</div></tpl>', {
                getTitle: this.getTitle.createDelegate(this),
                getQtip: this.getQtip.createDelegate(this)
            })
        }
    },

    getTitle(id) {
        const record = this.getStore().getById(id)
        if (record?.typedTextTitle) {
            return record.typedTextTitle;
        }

        const options = {}
        if (this.ownLangPicker) {
            options.language = this.ownLangPicker.getValue()
        }

        if (typeof this.getLineTitle === 'function') {
            let customTitle = this.getLineTitle(record)
            if (customTitle !== false) {
                return (Ext.util.Format.htmlEncode(customTitle))
            }
        }

        let title = record ? record.getTitle(options) : ' ';
        title = title && this.app ? this.app.i18n._hidden(title) : title;

        return Ext.util.Format.htmlEncode(title);
    },

    getQtip(id) {
        const record = this.getStore().getById(id)
        const qtipText = this.getListItemQtip(record);
        return qtipText ? `ext:qtip="${Tine.Tinebase.common.doubleEncode(qtipText)}"` : '';
    },

    initValue: function() {
        Tine.Tinebase.widgets.form.RecordPickerComboBox.superclass.initValue.call(this);
        this.originalSelectedRecord = this.selectedRecord;
    },

    reset: function() {
        Tine.Tinebase.widgets.form.RecordPickerComboBox.superclass.reset.call(this);
        this.selectedRecord = this.originalSelectedRecord;
    },

    getListItemQtip(record) {
        let value = _.get(record, 'data.description', '');

        if (Array.isArray(value)) {
            const langMatch = this.ownLangPicker ?
                _.find(value, { language: this.ownLangPicker.getValue() }) : null;

            value = _.get(langMatch || value[0], 'text', '');
        }

        return value;
    },

    // generic overflow tip from Field.js
    showOverflowTipForText: function(text) {
        const moreText = this.getListItemQtip(this.selectedRecord)
        if (moreText) {
            text = text + '\n\n' + moreText;
            this.el.set({qtip: ''});
        }

        Tine.Tinebase.widgets.form.RecordPickerComboBox.superclass.showOverflowTipForText.call(this, text);
    },

    // TODO re-init this.list if it goes away?
    // NOTE: we sometimes lose this.list (how?). prevent error by checking existence.
    doResize: function(w){
        if(!Ext.isDefined(this.listWidth) && this.list){
            var lw = Math.max(w, this.minListWidth);
            this.list.setWidth(lw);
            this.innerList.setWidth(lw - this.list.getFrameWidth('lr'));
        }
    },

    /**
     * prepare paging and sort
     *
     * @param {Ext.data.Store} store
     * @param {Object} options
     */
    onBeforeLoad: function (store, options) {
        this.isQueryRunning = true;
        Tine.Tinebase.widgets.form.RecordPickerComboBox.superclass.onBeforeLoad.call(this, store, options);

        Ext.apply(options.params, {
            sort: (this.sortBy) ? this.sortBy : this.displayField,
            dir: this.sortDir
        });
    },

    onLoad: function () {
        this.isQueryRunning = false;
        if (this.hasTypedTextEntry()) {
            this.addTypedTextEntry();
        }
        return Tine.Tinebase.widgets.form.RecordPickerComboBox.superclass.onLoad.apply(this, arguments);
    },

    hasTypedTextEntry: function () {
        return !!this.typedTextEntry && !this.forceSelection;
    },

    /**
     * the entry for the text typed: first in the list (the combo selects the first one), see typedTextEntry
     */
    addTypedTextEntry: function () {
        const text = this.getRawValue();
        // NOTE: not for the list of all records (trigger), only for the result of the text typed
        if (!String(text).trim() || text !== this.lastQuery) return;

        const title = _.isFunction(this.typedTextEntry) ? this.typedTextEntry(text)
            : '"' + Ext.util.Format.htmlEncode(text) + '"';
        if (false === title) return;

        const record = new this.recordClass({}, 'typed-text-' + Ext.id());
        record.typedText = text;
        // NOTE: looks different from the records (Tinebase.scss)
        record.typedTextTitle = '<span class="tb-typed-text-entry">' + title + '</span>';
        this.store.insert(0, [record]);
    },

    initEvents: function () {
        Tine.Tinebase.widgets.form.RecordPickerComboBox.superclass.initEvents.apply(this, arguments);

        if (this.hasTypedTextEntry()) {
            const enter = this.keyNav.enter;
            this.keyNav.enter = (e) => {
                const selected = this.store.getAt(this.view?.getSelectedIndexes()[0]);
                if (selected?.typedTextTitle || (!this.inKeyMode && this.isListOutdated())) {
                    // the text typed, like a text without list: the specialkey event follows (Ext.form.ComboBox keyNav
                    // doRelay) - e.g. the quickadd row of a grid adds the text typed
                    // NOTE: not via onViewClick / onSelect - onViewClick focuses the field again (deferred), after the
                    //       quickadd row has blurred it on specialkey
                    this.dqTask.cancel();
                    this.collapse();
                    return;
                }
                return enter.call(this, e);
            };
        }
    },

    /**
     * the list doesn't show the result for the text typed (yet)
     *
     * @return {Boolean}
     */
    isListOutdated: function () {
        return !!this.isQueryRunning || this.getRawValue() !== this.lastQuery;
    },

    onKeyUp: function (e) {
        const key = e.getKey();
        if (this.hasTypedTextEntry() && (key === e.BACKSPACE || !e.isSpecialKey())) {
            // NOTE: an item selected with the arrow keys belongs to the text before
            this.inKeyMode = false;
        }
        return Tine.Tinebase.widgets.form.RecordPickerComboBox.superclass.onKeyUp.apply(this, arguments);
    },

    /**
     * use beforequery to set query filter
     *
     * @param {Object} qevent
     */
    onBeforeQuery: function (qevent) {
        var filter = [
            {field: 'query', operator: 'contains', value: qevent.query }
        ];
        if (this.additionalFilters !== null && this.additionalFilters.length > 0) {
            for (var i = 0; i < this.additionalFilters.length; i++) {
                filter.push(this.additionalFilters[i]);
            }
        }
        if (this.ownLangPicker) {
            _.find(filter, {field: 'query'}).clientOptions = {
                language: this.ownLangPicker.getValue()
            }
        }
        this.store.baseParams.filter = filter;
        this.tpl.lastQuery = qevent.query;
    },

    /**
     * get last usesed query
     *
     * @returns {String}
     */
    getLastQuery: function() {
        return this.lastQuery;
    },

    /**
     * relay contextmenu events
     *
     * @param {Ext.Container} ct
     * @param {Number} position
     * @private
     */
    onRender : function(ct, position){
        Tine.Tinebase.widgets.form.RecordPickerComboBox.superclass.onRender.call(this, ct, position);

        var c = this.getEl();

        this.mon(c, {
            scope: this,
            contextmenu: Ext.emptyFn
        });

        this.relayEvents(c, ['contextmenu']);

        this.localizedLangPicker = this.localizedLangPicker || this.findParentBy((c) => {return c.localizedLangPicker})?.localizedLangPicker
    },

    /**
     * store a copy of the selected record
     *
     * @param {Tine.Tinebase.data.Record} record
     * @param {Number} index
     */
    onSelect: function (record, index) {
        if (record?.typedTextTitle) {
            // the entry for the text typed: the text as it is, no record (see typedTextEntry)
            this.selectedRecord = null;
            this.collapse();
            this.setRawValue(record.typedText);
            this.value = this.lastSelectionText = record.typedText;
            this.fireEvent('select', this, null, index);
            return;
        }
        this.setSelectedRecord(record);
        return Tine.Tinebase.widgets.form.RecordPickerComboBox.superclass.onSelect.apply(this, arguments);
    },

    setSelectedRecord: function (record) {
        this.selectedRecord = record;
        if (this.denormalizationRecordClass && !record.data.original_id) {
            if (!record.json.hasOwnProperty('original_id')) {
                // an original was selected -> init denormalisation
                this.selectedRecord.json.original_id = this.selectedRecord.data.original_id = record.id;
                this.selectedRecord.setId(this.recordClass.generateUID());
                this.selectedRecord.phantom = true;
            } else {
                // NOTE: we use the original models in client which don't have the original_id property
                this.selectedRecord.data.original_id = record.json.original_id;
            }
        }
    },

    /**
     * on keypressed("enter") event to add record
     *
     * @param {Tine.Addressbook.SearchCombo} combo
     * @param {Event} event
     */
    onSpecialkey: function (combo, event) {
        if (event.getKey() === event.ENTER) {
            // NOTE: in an editor (grid) getValue() returns the data of the selected record, not its id
            const value = combo.getValue();
            const record = this.store.getById(Ext.isObject(value) ? value[this.valueField] : value);
            // NOTE: onSelect(undefined) would drop the selected record (e.g. the editor completing with enter)
            if (record) {
                this.onSelect(record);
            }
        }
    },

    // private
    // overwritten as prop might be a template or a multiLang field...
    findRecord : function(prop, value){
        const titleProp = this.recordClass.getMeta('titleProperty')

        var record;
        if(this.store?.getCount() > 0){
            this.store.each(function(r){
                const text = prop === titleProp ? ((typeof r.getComboBoxTitle === "function") ? r.getComboBoxTitle() : r.getTitle({
                    language: this.localizedLangPicker?.getValue()
                })) : r.data[prop];
                // @TODO what if text is a htmlProxy? -> we should cache getTitle results
                if(text === value){
                    record = r;
                    return false;
                }
            });
        }
        return record;
    },

    /**
     * set value and prefill store if needed
     *
     * @param {mixed} value
     */
    setValue: function (value) {
        if (value) {

            if (Ext.isObject(value) && typeof(value.get) !== 'function') {
                // value is record data
                value = this.recordProxy ? this.recordProxy.recordReader({responseText: Ext.encode(value)}) : new this.recordClass(value)
            }

            if (typeof(value.get) === 'function') {
                // value is a record
                // NOTE: setSelectedRecord changes the id of a selected original (denormalization), so getById doesn't find it
                const id = value.get(this.recordClass.getMeta('idProperty'))
                this.store.queryBy((record) => record.id === id).each((existingRecord) => {
                    this.store.remove(existingRecord);
                });
                this.store.addSorted(value);

                value = value.get(this.valueField);
            } else if (Ext.isPrimitive(value) && (value === this.getValue() || value === this.selectedRecord?.id)) {
                if (!this.selectedRecord && (!this.forceSelection || value === this.noAccessId)) {
                    // value is a raw string, no record exists - or the id of a record the user can't read
                    return;
                } else {
                    // value is the current id
                    return this.setValue(this.selectedRecord);
                }
            } else if (value && Ext.isString(value) && !value.match(/^{/) && !value.match(/^current/) && !value.match(/\s/) && !this.store.getById(value) && this.lasyLoading && this.selectedRecord?.getTitle?.() !== value) {
                // value is an id
                try {
                    this.recordProxy.promiseLoadRecord(value).then(record => {
                        this.suspendEvents();
                        this.setValue(record);
                        this.resumeEvents();
                    }).catch(error => this.onLoadValueFailure(value, error))
                } catch (e) {/* do nothing */}
            }
        }

        var r = (value !== "") ? this.findRecord(this.valueField, /* id = */ value) : null,
            text = value,
            description = '';

        if (r){
            text = (typeof r.getComboBoxTitle === "function") ? r.getComboBoxTitle() : r.getTitle({
                language: this.localizedLangPicker?.getValue()
            });
            description = r.get('description') || description;
            this.setSelectedRecord(r);
            if (this.allowLinkingItself === false) {
                // check if editDialog exists
                if (this.editDialog && this.editDialog.record && r.getId() == this.editDialog.record.getId()) {
                    Ext.MessageBox.show({
                        title: i18n._('Failure'),
                        msg: i18n._('You tried to link a record with itself. This is not allowed!'),
                        buttons: Ext.MessageBox.OK,
                        icon: Ext.MessageBox.ERROR
                    });
                    return;
                }
            }

        } else if (Ext.isDefined(this.valueNotFoundText)){
            text = this.valueNotFoundText;
        }
        this.lastSelectionText = text;
        if (this.hiddenField){
            this.hiddenField.value = Ext.value(value, '');
        }
        // assertState executed before Ext.ux.form.ClearableComboBox.setValue , the trigger[0] was not updated in time
        if (this.selectedRecord && this.triggers && this.disableClearer !== true && !this.readOnly) {
            this.triggers[0].show();
        }
        const setValue = _.bind(Tine.Tinebase.widgets.form.RecordPickerComboBox.superclass.setValue, this);
        if (text && text.registerReplacer) {
            text.registerReplacer((text) => {
                // check if value is still valid
                if (value === this.value) {
                    setValue(text);
                    this.value = value;
                }
                return true
            });
        } else {
            setValue(text);
        }

        var el = this.getEl();
        if (el) {
            if (r && typeof this.getListItemQtip === 'function') {
                description = this.getListItemQtip(r);
            }
            el.set({qtip: Tine.Tinebase.common.doubleEncode(description)});
        }

        this.value = value;
        return this;
    },

    /**
     * the record of an id set as value couldn't be loaded
     *
     * @param {String} id
     * @param {ServerError} error
     */
    onLoadValueFailure: function (id, error) {
        if (error?.code === 403 && this.value === id && !this.selectedRecord) {
            this.setNoAccessValue(id);
        } else {
            Tine.log.info('Tine.Tinebase.widgets.form.RecordPickerComboBox::onLoadValueFailure - could not load ' + id, error);
        }
    },

    /**
     * sets the id of a record the user can't read (no grant) as value: saving keeps it, the field shows "No Access"
     * instead of the id - another record can be selected, or the value cleared
     *
     * @param {String} id
     */
    setNoAccessValue: function (id) {
        this.selectedRecord = null;
        this.noAccessId = id;
        Tine.Tinebase.widgets.form.RecordPickerComboBox.superclass.setValue.call(this, i18n._('No Access'));
        this.value = id;
        if (this.el) {
            this.el.addClass(this.emptyClass);
            this.el.set({qtip: ''});
        }
    },

    clearValue: function () {
        Tine.Tinebase.widgets.form.RecordPickerComboBox.superclass.clearValue.apply(this, arguments);
        this.selectedRecord = null;
    },

    getValue: function() {
        let value = Tine.Tinebase.widgets.form.RecordPickerComboBox.superclass.getValue.apply(this, arguments);

        if (this.selectedRecord && (this.inEditor || this.denormalizationRecordClass)) {
            // NOTE: in editorGrids we need the data to show render the title
            // NOTE: denormalized records are depended records, so we need to send all data (or empty string to delete)
            value = { ...this.selectedRecord.data };
        }

        return Tine.Tinebase.common.assertComparable(value);
    },
});
Ext.reg('tinerecordpickercombobox', Tine.Tinebase.widgets.form.RecordPickerComboBox);
