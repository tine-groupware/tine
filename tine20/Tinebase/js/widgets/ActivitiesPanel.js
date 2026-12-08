/*
 * Tine 2.0
 * 
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Philipp Schuele <p.schuele@metaways.de>
 * @author      Michael Spahn <m.spahn@metaways.de
 * @copyright   Copyright (c) 2007-2014 Metaways Infosystems GmbH (http://www.metaways.de)
 **/

/*global Ext, Tine, Locale*/

Ext.ns('Tine.widgets', 'Tine.widgets.activities');

const tagStyle = require('./tags/tagStyle');
const tagHistory = require('./tags/tagHistory');
const { getTagsCache } = require('./tags/TagsCache');


/************************* tab panel *********************************/

/**
 * Class for a activities tab with notes/activities grid*
 * 
 * @namespace   Tine.widgets.activities
 * @class       Tine.widgets.activities.ActivitiesTabPanel
 * @extends     Ext.Panel
 */
Tine.widgets.activities.ActivitiesTabPanel = Ext.extend(Ext.Panel, {

    /**
     * @cfg {String} app Application which uses this panel
     */
    app: '',
    
    /**
     * @var {Ext.data.JsonStore}
     * Holds activities of the record this panel is displayed for
     */
    store: null,
    
    /**
     * the translation object
     */
    translation: null,

    /**
     * @cfg {Object} paging defaults
     */
    paging: {
        start: 0,
        limit: 20,
        sort: 'creation_time',
        dir: 'DESC'
    },

    /**
     * the record id
     */
    record_id: null,
    
    /**
     * the record model
     */
    record_model: null,

    /**
     * @cfg {Number} pos
     * position 500 = 100 + 100*4 -> means fourth one after app specific tabs
     */
    pos: 500,

    /**
     * other config options
     */
    title: null,
    layout: 'vbox',
    layoutConfig: {
        align: 'stretch',
        pack: 'start'
    },
    canonicalName: 'HistoryGrid',
    border: false,
    
    getActivitiesGrid: function () {
        // @todo add row expander on select ?
        // @todo add context menu ?
        // @todo add buttons ?        
        // @todo add more renderers ?
        
        // the columnmodel
        var columnModel = new Ext.grid.ColumnModel([
            { resizable: true, id: 'note_type_id', header: this.translation.gettext('Type'), width: 25, renderer: Tine.Tinebase.widgets.keyfield.Renderer.get('Tinebase', 'noteType')},
            { resizable: true, id: 'restricted_to', header: this.translation.gettext('Restricted To'), width: 25},
            { resizable: true, id: 'note', header: this.translation.gettext('Note'), renderer: this.noteRenderer.createDelegate(this)},
            { resizable: true, id: 'created_by', header: this.translation.gettext('Created By'), width: 70},
            { resizable: true, id: 'creation_time', header: this.translation.gettext('Timestamp'), width: 50, 
                renderer: Tine.Tinebase.common.dateTimeRenderer }
        ]);

        columnModel.defaultSortable = true; // by default columns are sortable
        
        // the rowselection model
        var rowSelectionModel = new Ext.grid.RowSelectionModel({multiSelect: true});

        // the paging toolbar
        var pagingToolbar = new Ext.PagingToolbar({
            pageSize: parseInt(Tine.Tinebase.registry.peek('preferences').get('pageSize'), 10) || 50,
            store: this.store,
            displayInfo: true,
            displayMsg: this.translation.gettext('Displaying history records {0} - {1} of {2}'),
            emptyMsg: this.translation.gettext("No history to display")
        });

        // the gridpanel
        var gridPanel = new Ext.grid.GridPanel({
            cls: 'tw-activities-grid',
            store: this.store,
            cm: columnModel,
            tbar: pagingToolbar,     
            selModel: rowSelectionModel,
            border: false,                  
            //autoExpandColumn: 'note',
            //enableColLock:false,
            //autoHeight: true,
            viewConfig: {
                autoFill: true,
                forceFit: true,
                ignoreAdd: true,
                autoScroll: true
            }  
        });
        
        return gridPanel;
    },

    noteRenderer: function(note) {
        var editDialog = this.findParentBy(function(c){return !!c.record}),
            record = editDialog ? editDialog.record : {},
            recordClass = Tine.Tinebase.data.RecordMgr.get(this.record_model) || Tine.Tinebase.data.RecordMgr.get(this.app + '_Model_' + this.record_model),
            appName = recordClass.getMeta('appName'),
            app = Tine.Tinebase.appMgr.get(appName),
            i18n = app ? app.i18n : window.i18n,
            fieldTags = ['added', 'removed', 'modified'].map((tag) => { return window.i18n._hidden(tag) + ':'}).concat('-&gt;');

        // NOTE: generated html is replaced by placeholders, so that subsequent field regexps can't capture
        //       (and re-render) html of previous replacements. Values are encoded once and rendered once only.
        const htmlParts = [];
        const protect = (html) => {
            htmlParts.push(String(html));
            return `\u0000${htmlParts.length - 1}\u0000`;
        };

        note = Ext.util.Format.htmlEncode(String(note ?? '').replace(/\u0000/g, ''));
        note = note.replace(new RegExp(`( +[^ ]+ \\([^\u0000]*? (${fieldTags.join('|')}) [^)\u0000]*)\\)`,'g'), (match) => {
            return protect('<br> \u00A0\u2022\u00A0 ') + match;
        });

        if (recordClass) {
            Ext.each(recordClass.getFieldDefinitions(), function(field) {
                var _ = window.lodash,
                    i18nLabel = field.label ? i18n._hidden(field.label) : field.name,
                    encodedLabel = Ext.util.Format.htmlEncode(i18nLabel),
                    regexp = new RegExp(' (' + _.escapeRegExp(field.name) +'|' + _.escapeRegExp(encodedLabel) + `) \\(([^\u0000]*?) (-&gt;) ([^)\u0000]*)\\)`),
                    renderer = Tine.widgets.grid.RendererManager.get(appName, recordClass, field.name, Tine.widgets.grid.RendererManager.CATEGORY_GRIDPANEL),
                    isRecordField = ['record', 'records'].indexOf(_.get(field, 'fieldDefinition.type')) >= 0;

                if (field.name === 'tags' || _.get(field, 'fieldDefinition.type') === 'tag') {
                    note = this.renderTagChanges(note, field, encodedLabel, record, protect);
                    return;
                }

                if (regexp.test(note)) {
                    note = note.replace(regexp, (all, label, oldValue, arrow, newValue) => {
                        if (! isRecordField) {
                            // values are encoded already, renderers encode themselves
                            oldValue = renderer(Ext.util.Format.htmlDecode(oldValue), {}, record);
                            newValue = renderer(Ext.util.Format.htmlDecode(newValue), {}, record);
                        }
                        return protect(encodedLabel + ' (' + oldValue + ' \u27bd ' + newValue + ')');
                    });
                } else {
                    // alternative form
                    regexp = new RegExp(' (' + _.escapeRegExp(field.name) +'|' + _.escapeRegExp(encodedLabel) + ') \\(([^)\u0000][^)\u0000])\\)');

                    note = note.replace(regexp, (all, label, value) => {
                        return protect('<br> \u00A0\u2022\u00A0 ' + encodedLabel + ' (') + value + ')';
                    });
                }

            }, this);
        }

        return note.replace(/\u0000(\d+)\u0000/g, (match, idx) => htmlParts[idx]);
    },

    /**
     * render the tag changes of a note as tags (the note contains the ids or the names of the tags)
     *
     * @param {String} note html encoded note
     * @param {Object} field definition of the tags field
     * @param {String} encodedLabel
     * @param {Tine.Tinebase.data.Record|Object} record of the edit dialog
     * @param {Function} protect see noteRenderer
     * @return {String} note
     */
    renderTagChanges: function(note, field, encodedLabel, record, protect) {
        const _ = window.lodash;
        const decode = Ext.util.Format.htmlDecode;
        const encode = Ext.util.Format.htmlEncode;
        const label = field.label ? encodedLabel : encode(window.i18n._('Tags'));
        const fieldRegExp = `(${_.escapeRegExp(field.name)}|${_.escapeRegExp(encodedLabel)})`;
        // NOTE: the server writes the actions in the language of the user who changed the record
        const actions = _.fromPairs(['added', 'removed', 'modified'].map((action) => [action, window.i18n._hidden(action)]));

        // the tags of the record and the tags the user may use
        const knownTags = [].concat(_.get(record, 'data.tags') || [], getTagsCache().getData() || [])
            .map((tag) => (tag && _.isFunction(tag.beginEdit) ? tag.data : tag))
            .filter((tag) => tag && tag.id);
        const renderTag = (tag, name) => {
            if (tag) {
                return tagStyle.label(tag);
            }
            // unknown tag (e.g. deleted or a personal tag of another user) -> neutral color
            return name ? tagStyle.label({ name }, { state: 'none' })
                : tagStyle.label({ name: window.i18n._('No Information') }, { state: 'none', qtip: false });
        };
        const renderChange = (action, count, tagsHtml) => `${count} ${encode(actions[action])}: ${tagsHtml}`;

        // ids of the old and the new tags
        note = note.replace(new RegExp(` ${fieldRegExp} \\(([^\u0000]*?) -&gt; ([^)\u0000]*)\\)`), (all, l, oldValue, newValue) => {
            const oldIds = tagHistory.parseIds(decode(oldValue));
            const newIds = tagHistory.parseIds(decode(newValue));
            if (!oldIds || !newIds) return all;

            const { added, removed } = tagHistory.diffIds(oldIds, newIds);
            const changes = [['added', added], ['removed', removed]].filter(([, ids]) => ids.length).map(([action, ids]) => {
                return renderChange(action, ids.length, ids.map((id) => renderTag(_.find(knownTags, { id }))).join(' '));
            });
            return changes.length ? protect(`${label} (${changes.join(' - ')})`) : all;
        });

        // added / removed tags by name
        note = note.replace(new RegExp(` ${fieldRegExp} \\(([^)\u0000]+)\\)`), (all, l, value) => {
            const changes = tagHistory.parseChanges(decode(value), actions);
            if (!changes) return all;

            return protect(`${label} (${changes.map(({ action, count, text, names }) => {
                return renderChange(action, count, names && action !== 'modified'
                    ? names.map((name) => renderTag(_.find(knownTags, { name }), name)).join(' ')
                    : encode(text));
            }).join(' - ')})`);
        });

        return note;
    },

    /**
     * init the contacts json grid store
     */
    initStore: function () {

        this.store = new Ext.data.JsonStore({
            id: 'id',
            autoLoad: false,
            root: 'results',
            totalProperty: 'totalcount',
            fields: Tine.Tinebase.Model.Note,
            remoteSort: true,
            baseParams: {
                method: 'Tinebase.searchNotes'
            },
            sortInfo: {
                field: this.paging.sort,
                direction: this.paging.dir
            }
        });
        
        // register store
        Ext.StoreMgr.add('NotesGridStore', this.store);
        
        // prepare filter
        this.store.on('beforeload', function (store, options) {
            if (!options.params) {
                options.params = {};
            }

            this.paging.limit = parseInt(Tine.Tinebase.registry.peek('preferences').get('pageSize'), 10);
            
            // paging toolbar only works with this properties in the options!
            options.params.sort  = store.getSortState() ? store.getSortState().field : this.paging.sort;
            options.params.dir   = store.getSortState() ? store.getSortState().direction : this.paging.dir;
            options.params.start = options.params.start ? options.params.start : this.paging.start;
            options.params.limit = options.params.limit ? options.params.limit : this.paging.limit;
            
            options.params.paging = Ext.copyTo({}, options.params, 'sort,dir,start,limit');
            
            var filterToolbar = Ext.getCmp('activitiesFilterToolbar'),
                filter = filterToolbar ? filterToolbar.getValue() : [],
            // sanitize model name, we need APP_Model_MODELNAME here
                model = this.record_model.match(/_Model_/) ? this.record_model : this.app + '_Model_' + this.record_model;

            filter.push(
                {field: 'record_model', operator: 'equals', value: model },
                {field: 'record_id', operator: 'equals', value: this.getRecordId() },
                {field: 'record_backend', operator: 'equals', value: 'Sql' }
            );
                        
            options.params.filter = filter;
        }, this);
        
        // add new notes from notes store
        this.store.on('load', function (store, operation) {
            var notesStore = Ext.StoreMgr.lookup('NotesStore');
            if (notesStore) {
                notesStore.each(function (note) {
                    if (!note.data.creation_time) {
                        store.insert(0, note);
                    }
                });
            }
        }, this);
    },

    /**
     * @public
     *
     * @returns {string}
     */
    getRecordId: function() {
        return (this.record_id) ? this.record_id : 0;
    },

    /**
     * @private
     */
    initComponent: function () {
        const recordClass = Tine.Tinebase.data.RecordMgr.get(this.app, this.record_model);

        this.plugins = this.plugins || [];
        this.plugins.push({
            ptype: 'ux.itemregistry',
            key:   [recordClass.getMeta('appName'), recordClass.getMeta('modelName'), 'EditDialog-ActivitiesPanel'].join('-')
        });

        // get translations
        this.translation = new Locale.Gettext();
        this.translation.textdomain('Tinebase');
        
        // translate / update title
        this.title = this.translation.gettext('History');
        
        // get store
        this.initStore();

        // get grid
        this.activitiesGrid = this.getActivitiesGrid();
        
        // the filter toolbar
        var filterToolbar = new Tine.widgets.grid.FilterToolbar({
            id : 'activitiesFilterToolbar',
            filterModels: [
                {label: i18n._('Quick Search'), field: 'query',         operators: ['contains']},
                //{label: this.translation._('Time'), field: 'creation_time', operators: ['contains']}
                {label: this.translation.gettext('Time'), field: 'creation_time', valueType: 'datetime', pastOnly: true},
                // user search is note working yet -> see NoteFilter.php
                //{label: this.translation._('User'), field: 'created_by', defaultOperator: 'contains'},
                // type search isn't implemented yet
                {
                    label: this.translation._('Type'),
                    field: 'note_type_id',
                    filtertype: 'tine.widget.keyfield.filter',
                    app: 'Tinebase',
                    keyfieldName: 'noteType',
                    defaultOperator: 'notin'
                },
            ],
            defaultFilter: 'query',
            filters: [
                {field: 'query',        operator: 'contains',   value: ''},
            ],
        });
        
        filterToolbar.on('change', function () {
            this.store.load({});
        }, this);
                                                
        this.items = [        
            new Ext.Panel({
                flex: 1,
                layout: 'border',
                border: false,
                items: [{
                    region: 'center',
                    xtype: 'panel',
                    layout: 'fit',
                    border: false,
                    items: this.activitiesGrid
                }, {
                    region: 'north',
                    border: false,
                    items: filterToolbar,
                    listeners: {
                        scope: this,
                        afterlayout: function (ct) {
                            ct.suspendEvents();
                            ct.setHeight(filterToolbar.getHeight());
                            ct.ownerCt.layout.layout();
                            ct.resumeEvents();
                        }
                    }
                }]
            })
        ];
                
        // load store on activate
        this.on('activate', function (panel) {
            panel.store.load({});
        });
        
        // no support for multiple edit
        Tine.widgets.dialog.MultipleEditDialogPlugin.prototype.registerSkipItem(this);
        
        Tine.widgets.activities.ActivitiesTabPanel.superclass.initComponent.call(this);
    }
});
Ext.reg('tineactivitiestabpanel', Tine.widgets.activities.ActivitiesTabPanel);

/************************* helper *********************************/
