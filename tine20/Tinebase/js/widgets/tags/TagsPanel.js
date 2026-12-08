/*
 * Tine 2.0
 * 
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2007-2008 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 * TODO make initial color work again in Ext.menu.ColorMenu
 */
 
Ext.ns('Tine.widgets', 'Tine.widgets.tags');

/**
 * Class for a single tag panel
 * 
 * @namespace   Tine.widgets.tags
 * @class       Tine.widgets.tags.TagPanel
 * @extends     Ext.Panel
 */
Tine.widgets.tags.TagPanel = Ext.extend(Ext.Panel, {
    /**
     * @cfg {Tine.Tinebase.Application} app Application which uses this panel
     */
    app: null,
    /**
     * @cfg {Tine.Tinebase.data.Record} recordClass (optional) of the record this panel is displayed for
     * used to search tags of this model and to show pinned tags
     */
    recordClass: null,
    /**
     * @cfg {String} recordId Id of record this panel is displayed for
     */
    recordId: '',
    /**
     * @cfg {Array} tags Initial tags
     */
    tags: null,
    /**
     * @var {Ext.data.JsonStore}
     * Holds tags of the record this panel is displayed for
     */
    recordTagsStore: null,
    /**
     * @var {Ext.data.JsonStore} Store for available tags
     */
    //availableTagsStore: false,
    /**
     * @var {Ext.form.ComboBox} live search field to search tags to add
     */
    searchField: null,
    
    iconCls: 'action_tag',
    // context of the user manual (same for all apps)
    canonicalName: '/Tinebase/TagsPanel',
    layout: 'fit',
    bodyStyle: 'padding: 2px 2px 2px 2px',
    collapsible: true,
    border: false,
    
    /**
     * @private
     */
    initComponent: function(){
        this.title =  i18n._('Tags') + ' (0)';
        this.app = Ext.isString(this.app) ? Tine.Tinebase.appMgr.get(this.app) : this.app;
        
        // init recordTagsStore
        this.tags = [];
        this.recordTagsStore = new Ext.data.JsonStore({
            id: 'id',
            fields: Tine.Tinebase.Model.Tag,
            data: this.tags,
            scope: this,
            listeners: {
                add: this.onChange,
                load: this.onChange,
                remove: this.onChange,
                clear: this.onChange,
                scope: this
            }
        });
        
        // init availableTagsStore
/*        this.availableTagsStore = new Ext.data.JsonStore({
            id: 'id',
            root: 'results',
            totalProperty: 'totalCount',
            fields: Tine.Tinebase.Model.Tag,
            baseParams: {
                method: 'Tinebase.searchTags',
                filter: {
                    application: this.app.appName,
                    grant: 'use'
                },
                paging : {}
            }
        });*/

        this.setRecordClass(this.recordClass);
        // NOTE: most edit dialogs create the panel without recordClass -> take it from the dialog
        this.on('render', () => {
            if (!this.recordClass) {
                this.setRecordClass(this.findParentBy((c) => c instanceof Tine.widgets.dialog.EditDialog)?.recordClass);
                this.updatePinnedTags();
            }
        });

        this.searchField = new Tine.widgets.tags.TagCombo({
            app: this.app,
            onlyUsableTags: true,
            disableClearer: true
        });
        this.searchField.taggedModel = this.recordClass;
        this.searchField.on('select', function(searchField, selectedTag){
            if(this.recordTagsStore.getById(selectedTag.id) === undefined) {
                this.recordTagsStore.add(selectedTag);
            }
            searchField.blur();
            searchField.reset();
        },this);

        this.bottomBar = new Ext.Container({
            layout: 'column',
            items: [
                Ext.apply(this.searchField, {columnWidth: .99}),
            ]

        });

        var tagTpl = new Ext.XTemplate(
            '<tpl for=".">',
                '<div class="x-widget-tag-tagitem tw-tag-item" id="{id}">{[this.label(values)]}</div>',
            '</tpl>' ,{
                label: function(values) {
                    return Tine.widgets.tags.tagStyle.label(values);
                }
            }
        );

        // pinned but not attached tags, click attaches them
        this.pinnedTagsView = new Ext.BoxComponent({
            cls: 'tw-tagspanel-pinned',
            autoEl: { tag: 'div' },
            listeners: {
                render: (cmp) => {
                    cmp.el.on('click', (e) => {
                        const target = e.getTarget('.tw-tag-ghost');
                        const tag = target && _.find(this.quickTags.getPinnedTags(), { id: target.getAttribute('data-tag-id') });
                        if (tag && !this.searchField.disabled && !this.recordTagsStore.getById(tag.id)) {
                            this.recordTagsStore.add(new Tine.Tinebase.Model.Tag(tag, tag.id));
                            this.quickTags.addRecent(tag);
                        }
                    });
                    this.updatePinnedTags();
                }
            }
        });

        this.dataView = new Ext.DataView({
            store: this.recordTagsStore,
            tpl: tagTpl,
            autoHeight:true,
            multiSelect: true,
            overClass:'x-widget-tag-tagitem-over',
            selectedClass:'x-widget-tag-tagitem-selected',
            itemSelector:'div.x-widget-tag-tagitem',
            emptyText: i18n._('No Tags to display')
        });
        this.dataView.on('contextmenu', function(dataView, selectedIdx, node, event){
            if (!this.dataView.isSelected(selectedIdx)) {
                this.dataView.clearSelections();
                this.dataView.select(selectedIdx);
            }
            event.stopEvent();
            
            var selectedTags = this.dataView.getSelectedRecords();
            var selectedTag = selectedTags.length == 1 ? selectedTags[0] : null;
            
            var allowDelete = true;
            for (var i=0; i<selectedTags.length; i++) {
                if (selectedTags[i].get('type') == 'shared') {
                    allowDelete = false;
                }
            }
            
            var menu = new Ext.menu.Menu({
                plugins: [{
                    ptype: 'ux.itemregistry',
                    key:   'Tinebase-MainContextMenu'
                }],
                items: [
                    new Ext.Action({
                        scope: this,
                        text: i18n.ngettext('Detach tag', 'Detach tags', selectedTags.length),
                        iconCls: 'x-widget-tag-action-detach',
                        handler: function() {
                            for (var i=0,j=selectedTags.length; i<j; i++){
                                this.recordTagsStore.remove(selectedTags[i]);
                            }
                        }
                    }),
                    '-',
                    {
                        text: i18n._('Edit tag'),
                        disabled: !(selectedTag && allowDelete),
                        menu: {
                            items: [
                                new Ext.Action({
                                    text: i18n._('Rename Tag'),
                                    selectedTag: selectedTag,
                                    scope: this,
                                    handler: function(action) {
                                        var tag = action.selectedTag;
                                        Ext.Msg.prompt(i18n._('Rename Tag') + ' "'+ tag.get('name') +'"', i18n._('Please enter a new name:'), function(btn, text){
                                            if (btn == 'ok'){
                                                tag.set('name', text);
                                                this.onTagUpdate(tag);
                                            }
                                        }, this, false, tag.get('name'));
                                    }
                                }),
                                new Ext.Action({
                                    text: i18n._('Edit Description'),
                                    selectedTag: selectedTag,
                                    scope: this,
                                    handler: function(action) {
                                        var tag = action.selectedTag;
                                        Ext.Msg.prompt(i18n._('Description for tag') + ' "'+ tag.get('name') +'"', i18n._('Please enter new description:'), function(btn, text){
                                            if (btn == 'ok'){
                                                tag.set('description', text);
                                                this.onTagUpdate(tag);
                                            }
                                        }, this, 30, tag.get('description'));
                                    }
                                }),
                                new Ext.Action({
                                    text: i18n._('Change Color'),
                                    iconCls: 'action_changecolor',
                                    scope: this,
                                    menu: new Ext.menu.ColorMenu({
                                        // not working any longer ->
                                        //value: selectedTag ? selectedTag.get('color') : '#FFFFFF',
                                        // something like this should work -> 
                                        // (from extjs api doc: (value) The initial color to highlight (should be a valid 6-digit color hex code without the # symbol). Note that the hex codes are case-sensitive.)
                                        //value: selectedTag ? Ext.util.Format.lowercase(selectedTag.get('color').substr(1)) : 'ffffff',
                                        scope: this,
                                        listeners: {
                                            select: function(menu, color) {
                                                color = '#' + color;
                                                
                                                if (selectedTag.get('color') != color) {
                                                    selectedTag.set('color', color);
                                                    this.onTagUpdate(selectedTag);
                                                }
                                            },
                                            scope: this
                                        }
                                    })                                        
                                })                                    
                            ]
                        }
                    },
                    new Ext.Action({
                        disabled: !allowDelete,
                        scope: this,
                        text: i18n.ngettext('Delete Tag', 'Delete Tags', selectedTags.length),
                        iconCls: 'action_delete',
                        handler: function() {
                            var tagsToDelete = [];
                            for (var i=0,j=selectedTags.length; i<j; i++){
                                // don't request to delete non existing tags
                                if (selectedTags[i].id.length > 20) {
                                    tagsToDelete.push(selectedTags[i].id);
                                }
                            }

                            Ext.MessageBox.confirm(
                                i18n.ngettext('Really delete selected tag?', 'Really delete selected tags?', selectedTags.length),
                                i18n.ngettext('The selected tag will be deleted and disappear for all entries',
                                                        'The selected tags will be deleted and disappear for all entries', selectedTags.length),
                                function(btn) {
                                    if (btn == 'yes'){
                                        Ext.MessageBox.wait(i18n._('Please wait a moment...'), i18n.ngettext('Deleting Tag', 'Deleting Tags', selectedTags.length));
                                        Ext.Ajax.request({
                                            params: {
                                                method: 'Tinebase.deleteTags', 
                                                ids: tagsToDelete
                                            },
                                            success: function(_result, _request) {
                                                // reset avail tag store
                                                //this.availableTagsStore.lastOptions = null;

                                                this.searchField.lastQuery = null;
                                                for (var i=0,j=selectedTags.length; i<j; i++){
                                                    this.recordTagsStore.remove(selectedTags[i]);
                                                }
                                                Ext.MessageBox.hide();
                                            },
                                            failure: function ( result, request) {
                                                Ext.MessageBox.alert(i18n._('Failed'), i18n._('Could not delete Tag(s).'));
                                            },
                                            scope: this 
                                        });
                                    }
                            }, this);
                        }
                    })
                ]
            });

            if (! this.searchField.disabled) {
                menu.showAt(event.getXY());
            }

        },this);
        
        this.formField = {
            layout: 'form',
            border: false,
            items: new Tine.widgets.tags.TagFormField({
                tagsPanel: this,
                recordTagsStore: this.recordTagsStore
            })
        };
        
        this.items = [{
            xtype: 'panel',
            // NOTE: fit layout renders the first item only
            layout: 'auto',
            autoScroll: true,
            border: false,
            bbar: this.bottomBar,
            items: [
                this.dataView,
                this.pinnedTagsView,
                this.formField
            ]
        }];
        
        Tine.widgets.dialog.MultipleEditDialogPlugin.prototype.registerSkipItem(this);
        Tine.widgets.tags.TagPanel.superclass.initComponent.call(this);
    },
    
    setRecordClass: function(recordClass) {
        this.recordClass = recordClass ? Tine.Tinebase.data.RecordMgr.get(recordClass) : null;
        this.quickTags = this.recordClass?.getMeta ? new Tine.widgets.tags.QuickTags({ recordClass: this.recordClass }) : null;
        // pins might refer to deleted tags -> update ghost tags, when usable tags are (re)loaded
        this.offUsableTagsChange?.();
        this.offUsableTagsChange = this.quickTags?.onUsableTagsChange(() => this.updatePinnedTags());
        this.quickTags?.loadUsableTags().then(() => this.updatePinnedTags()).catch(Ext.emptyFn);
        if (this.searchField) {
            this.searchField.taggedModel = this.recordClass;
        }
    },

    /**
     * show pinned tags, which are not attached, as ghost tags
     */
    updatePinnedTags: function() {
        if (this.isDestroyed || !this.pinnedTagsView?.rendered) return;
        const pinned = this.quickTags && !this.searchField.disabled ? this.quickTags.getPinnedTags() : [];
        this.pinnedTagsView.el.update(pinned.filter((tag) => !this.recordTagsStore.getById(tag.id)).map((tag) => {
            return Tine.widgets.tags.tagStyle.label(tag, { state: 'none', cls: 'tw-tag-ghost', qtip: false })
                .replace('<span class="', `<span data-tag-id="${Ext.util.Format.htmlEncode(tag.id)}" ext:qtip="${i18n._('Add pinned tag')}" class="`)
                .replace('<span class="tw-tag-text">', '<span class="tw-tag-text">+ ');
        }).join(''));
    },

    onDestroy: function() {
        this.offUsableTagsChange?.();
        Tine.widgets.tags.TagPanel.superclass.onDestroy.apply(this, arguments);
    },

    getFormField: function() {
        return this.formField.items;
    },

    onTagUpdate: function(tag) {
        if (tag.get('name').length < 3) {
            Ext.Msg.show({
               title: i18n._('Notice'),
               msg: i18n._('The minimum tag length is three.'),
               buttons: Ext.Msg.OK,
               animEl: 'elId',
               icon: Ext.MessageBox.INFO
            });
        } else {
            this.el.mask();
            Ext.Ajax.request({
                params: {
                    method: 'Tinebase.saveTag', 
                    tag: tag.data
                },
                success: function(_result, _request) {
                    // reset avail tag store
                    //this.availableTagsStore.lastOptions = null;
                    this.searchField.lastQuery = null;
                    this.el.unmask();
                },
                failure: function ( result, request) {
                    Ext.MessageBox.alert(i18n._('Failed'), i18n._('Could not update tag.'));
                    this.el.unmask();
                },
                scope: this 
            });
        }
    },
    
    /**
     * updates the title
     */
    onChange: function() {
        this.updatePinnedTags();
        if (this.recordTagsStore) {
            this.title = i18n._('Tags') + ' (' + this.recordTagsStore.getCount() + ')';
            if (this.header) {
                this.setTitle(this.title);
            }
        }
    }
    
});

Ext.reg('Tine.widgets.tags.TagPanel', Tine.widgets.tags.TagPanel);

/**
 * @private Helper class to have tags processing in the standard form/record cycle
 */
Tine.widgets.tags.TagFormField = Ext.extend(Ext.form.Field, {
    /**
     * @cfg {Ext.data.JsonStore} recordTagsStore a store where the record tags are in.
     */
    recordTagsStore: null,
    
    name: 'tags',
    hidden: true,
    labelSeparator: '',

    requiredGrant: 'editGrant',

    /**
     * @private
     */
    initComponent: function() {
        Tine.widgets.tags.TagFormField.superclass.initComponent.call(this);
        //this.hide();
    },
    /**
     * returns tags data of the current record
     */
    getValue: function() {
        var value = [];
        this.recordTagsStore.each(function(tag){
            if(tag.id.length > 5 && ! String(tag.id).match(/ext-record/)) {
                // the data, not only the id: the record keeps its tags when it isn't saved by the dialog (e.g. a
                // document position, saved with its document) - the server takes the id. A tag of the record: its
                // data as it was set (setValue), so an unchanged record isn't modified
                value.push(_.isPlainObject(tag.json) ? tag.json : { ...tag.data, id: tag.id });
            } else {
                //it's a new tag and will be saved on the fly
                value.push(tag.data);
            }
        });
        return value;
    },
    /**
     * sets tags from an array of tag data objects (not records)
     */
    setValue: function(value){
        // set empty value
        value = value || []; 
        
        // replace template fields
        Tine.Tinebase.Model.Tag.replaceTemplateField(value);
        
        this.recordTagsStore.loadData(value);
    },

    setDisabled: function(disabled) {
        // disable combo, btn, context
        this.tagsPanel.searchField.setDisabled(disabled);
        this.tagsPanel.updatePinnedTags();
    }

});

/**
 * Dialog for editing a tag itself
 */
Tine.widgets.tags.TagEditDialog = Ext.extend(Ext.Window, {
    width: 200,
    height: 300,
    layout: 'fit',
    margins: '0px 5px 0px 5px',
    
    initComponent: function() {
        this.items = new Ext.form.FormPanel({
            defaults: {
                xtype: 'textfield',
                anchor: '100%'
            },
            labelAlign: 'top',
            items: [
                {
                    name: 'name',
                    fieldLabel: 'Name'
                },
                {
                    name: 'description',
                    fieldLabel: i18n._('Description')
                },
                {
                    name: 'color',
                    fieldLabel: i18n._('Color')
                }
            ]
            
        });
        
        Tine.widgets.tags.TagEditDialog.superclass.initComponent.call(this);
    }
});

Tine.widgets.tags.EditDialog = Ext.extend(Ext.Window, {
    layout:'border',
    width: 640,
    heigh: 480,
    
    initComponent: function() {
        this.items = [
        {
            region: 'west',
            split: true
        },
        {
            region: 'center',
            split: true
        }
        ];
        Tine.widgets.tags.EditDialog.superclass.call(this);
    }
});
