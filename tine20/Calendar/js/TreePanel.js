/* 
 * Tine 2.0
 * 
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2009-2011 Metaways Infosystems GmbH (http://www.metaways.de)
 */

Ext.ns('Tine.Calendar');

import FreeBusyUrlGridDialog from './freeBusyUrl/GridDialog'

/**
 * @namespace   Tine.Calendar
 * @class       Tine.Calendar.FilterPanel
 * @extends     Tine.widgets.persistentfilter.PickerPanel
 * 
 * <p>Calendar Favorites Panel</p>
 * 
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * 
 * @param       {Object} config
 * @constructor
 * Create a new Tine.Calendar.FilterPanel
 */
Tine.Calendar.FilterPanel = Ext.extend(Tine.widgets.persistentfilter.PickerPanel, {
    filter: [{field: 'model', operator: 'equals', value: 'Calendar_Model_EventFilter'}],
    
    initComponent : function() {
        // TODO this is set to null somewhere in the Calendar, find a better place to fix this
        this.contentType = 'Event';

        Tine.Calendar.FilterPanel.superclass.initComponent.call(this);
    },
    
    /**
     * returns filter toolbar of mainscreen center panel of app this picker panel belongs to
     */
    getFilterToolbar: function() {
        return this.app.getMainScreen().getCenterPanel().filterToolbar;
    },
    
    storeOnBeforeload: function(store, options) {
        store.un('beforeload', this.storeOnBeforeload, this);
        
        options.params.filter = options.persistentFilter.get('filters');
        
        // take a full clone to not taint the original filter
        options.params.filter = Ext.decode(Ext.encode(options.params.filter));
        
        var cp = Tine.Tinebase.appMgr.get('Calendar').getMainScreen().getCenterPanel();
        var period = cp.getCalendarPanel(cp.activeView).getView().getPeriod();
        
        // remove all existing period filters
        Ext.each(options.params.filter, function(filter) {
            if (filter.field === 'period') {
                options.params.filter.remove(filter);
                return false;
            }
        }, this);
        
        options.params.filter.push({field: 'period', operator: 'within', value: period});
    }
});

/**
 * @namespace Tine.Calendar
 * @class     Tine.Calendar.CalendarSelectTreePanel
 * @extends   Tine.widgets.container.TreePanel
 * 
 * Main Calendar Select Panel
 * 
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2009 Metaways Infosystems GmbH (http://www.metaways.de)
 */
Tine.Calendar.TreePanel = Ext.extend(Tine.widgets.container.TreePanel, {

    recordClass: Tine.Calendar.Model.Event,
    ddGroup: 'cal-event',
    filterMode: 'filterToolbar',
    useContainerColor: true,
    useProperties: true,
    
    initComponent: function() {
        var _ = window.lodash,
            me = this;
        //@TODO improve detection or pipe as config
        this.isMainScreenFilterTree = this.hasContextMenu;
        this.app = Tine.Tinebase.appMgr.get('Calendar');
        this.removeFiltersOnSelectContainer = this.app ? this.app.getRegistry().peek('preferences').get('removeFiltersOnSelectContainer') : false;

        this.extraItems = [
            {
                path: '/shared',
                id: 'resources',
                name: this.app.i18n._('Resources'),
                'leaf': false,
                'editable': false,
                'draggable': false,
                'allowDrag': false,
                'allowDrop': false,
                'singleClickExpand': true,
                'listeners': {
                    'click': (node)=> {
                        node.expand(true, true, (node)=> {
                            const nodes = [];
                            this.loader.findAllNodes(node, nodes);
                            this.loader.fireEvent('virtualNodesSelected', nodes);
                        });
                        return false;
                    }
                }
            }
        ]
        // only apply filter plugin when used as mainscreen leftpanel
        if (this.isMainScreenFilterTree) {
            this.filterPlugin = new Tine.widgets.tree.FilterPlugin({
                treePanel: this,
                /**
                 * overwritten to deal with calendars special filter approach
                 *
                 * @return {Ext.Panel}
                 */
                getGridPanel: function () {
                    return Tine.Tinebase.appMgr.get('Calendar').getMainScreen().getCenterPanel();
                },
            });
        }
        
        this.on('beforeclick', this.onBeforeClick, this);
        this.on('containercolorset', function() {
            Tine.Tinebase.appMgr.get('Calendar').getMainScreen().getCenterPanel().refresh(true);
        });
        
        this.supr().initComponent.call(this);
        // remove resource calendars user has appropriate grants for
        this.loader.processResponse = _.wrap(this.loader.processResponse, function(orig, response, node, callback, scope) {
            const o = response.responseData || Ext.decode(response.responseText);
            response.responseData = o.hasOwnProperty('totalcount') ? o.results : o;
            response.responseData = _.reduce(response.responseData,  (newResponse, nodeData) => {
                const grantsModelName = _.get(nodeData, 'xprops.Tinebase.Container.GrantsModel', 'Tinebase_Model_Grants');
                const accountGrants = _.get(nodeData, 'account_grants', {});
                const hasRequiredGrants = grantsModelName !== 'Calendar_Model_ResourceGrants' ? true : (
                        (
                            _.get(accountGrants, 'resourceInviteGrant', false) ||
                            _.get(accountGrants, 'resourceReadGrant', false)
                        ) && (
                            _.get(accountGrants, 'eventsFreebusyGrant', false) ||
                            _.get(accountGrants, 'eventsReadGrant', false)
                        )
                    );
                if (grantsModelName === 'Calendar_Model_ResourceGrants') {
                    // transform grants for event container selection
                    accountGrants.addGrant = accountGrants.eventsAddGrant;
                    accountGrants.editGrant = accountGrants.eventsEditGrant;
                    accountGrants.deleteGrant = accountGrants.eventsDeleteGrant;
                }
                const isResource = !!nodeData?.xprops?.Calendar?.Resource && nodeData.model === 'Calendar_Model_Event';
                if (hasRequiredGrants) {
                    if(node.id !== 'resources' && !isResource) return newResponse.concat([nodeData]);
                    if(node.id === 'resources' && isResource) return newResponse.concat([nodeData]);
                }
                return newResponse;
            }, []);

            return orig.apply(me.loader, _.drop(arguments));
        });

        // import ics files dropped from the os onto calendars
        if (this.isMainScreenFilterTree && !this.readOnly) {
            this.plugins = this.plugins || [];
            this.plugins.push({
                ptype: 'ux.browseplugin',
                enableFileDialog: false,
                multiple: true,
                onDragOver: function(e) {
                    e.stopPropagation();
                    e.preventDefault();
                    const node = me.getIcsDropNode(e);
                    e.browserEvent.dataTransfer.dropEffect = node ? 'copy' : 'none';
                    me.setIcsDropHighlight(node);
                },
                onDragLeave: function(e) {
                    e.stopPropagation();
                    e.preventDefault();
                    me.setIcsDropHighlight(null);
                },
                onDrop: function(e) {
                    e.stopPropagation();
                    e.preventDefault();
                    me.setIcsDropHighlight(null);
                    // NOTE: Ext.EventObject is reused - resolve the target before the async file handling
                    this.icsDropNode = me.getIcsDropNode(e);
                    if (this.icsDropNode) {
                        this.onInputFileChange(e);
                    }
                },
                handler: this.onIcsFilesDrop.createDelegate(this)
            });
        }
    },

    /**
     * returns calendar node of a (file) drag event if the user is allowed to add events there
     *
     * @param {Ext.EventObject} e
     * @return {Ext.tree.TreeNode|null}
     */
    getIcsDropNode: function(e) {
        const nodeEl = e.getTarget('div.x-tree-node-el');
        const nodeId = nodeEl ? nodeEl.getAttribute('ext:tree-node-id') : null;
        const node = nodeId ? this.getNodeById(nodeId) : null;

        return node?.attributes?.container?.account_grants?.addGrant ? node : null;
    },

    /**
     * highlights the given node as drop target (null to remove the highlight)
     *
     * @param {Ext.tree.TreeNode|null} node
     */
    setIcsDropHighlight: function(node) {
        if (this.icsDropHighlightNode === node) return;
        this.icsDropHighlightNode?.ui?.removeClass('x-tree-drag-append');
        node?.ui?.addClass('x-tree-drag-append');
        this.icsDropHighlightNode = node;
    },

    /**
     * import ics files dropped onto a calendar (with import dialog defaults, current user as attendee)
     *
     * @param {Ext.ux.file.BrowsePlugin} fileSelector
     */
    onIcsFilesDrop: function(fileSelector) {
        const node = fileSelector.icsDropNode;
        const container = node?.attributes?.container;
        fileSelector.icsDropNode = null;
        if (!container) return;

        const files = _.filter(fileSelector.getFileList(), file => /\.ics$/i.test(file.name));
        if (!files.length) {
            return Ext.Msg.alert(this.app.i18n._('Wrong File Type'), this.app.i18n._('Only files of type ics are allowed.'));
        }

        const question = String.format(this.app.i18n.ngettext(
            'Do you really want to import the file "{0}" into the calendar "{1}"? You will be added as attendee.',
            'Do you really want to import {2} files into the calendar "{1}"? You will be added as attendee.',
            files.length), Ext.util.Format.htmlEncode(files[0].name), Ext.util.Format.htmlEncode(container.name), files.length);

        Ext.MessageBox.confirm(this.app.i18n._('Import Events'), question, (btn) => {
            if (btn === 'yes') {
                this.importIcsFiles(files, container);
            }
        });
    },

    /**
     * @param {File[]} files
     * @param {Object} container
     * @return {Promise}
     */
    importIcsFiles: async function(files, container) {
        const centerPanel = this.app.getMainScreen().getCenterPanel();
        const mask = new Ext.LoadMask(centerPanel.getEl(), {msg: this.app.i18n._('Importing Events...')});
        mask.show();

        const definitionId = this.app.getRegistry().get('defaultImportDefinition')?.id;
        const importOptions = Object.assign({}, Tine.Calendar.ImportDialog.defaultImportOptions, {
            container_id: container.id,
            sourceType: 'upload',
            importFileByScheduler: false,
            attendee: [Tine.Calendar.Model.Attender.getDefaultData({
                user_type: 'user',
                user_id: Tine.Tinebase.registry.get('userContact'),
                status: 'ACCEPTED'
            })]
        });

        const results = await Promise.allSettled(_.map(files, async (file) => {
            const upload = new Ext.ux.file.Upload({file: file});
            upload.upload();
            const tempFile = (await upload.promise).fileRecord.get('tempFile');
            return Tine.Calendar.importEvents(tempFile.id, definitionId, importOptions, []);
        }));

        mask.hide();
        centerPanel.refresh(true);

        const errors = _.reduce(results, (errors, result, idx) => {
            const messages = result.status === 'rejected' ?
                [result.reason?.message || result.reason?.data?.message || String(result.reason)] :
                _.map(result.value?.exceptions, exception => exception?.exception?.message || exception?.message);
            return messages.length ? errors.concat(`${Ext.util.Format.htmlEncode(files[idx].name)}: ${Ext.util.Format.htmlEncode(_.compact(messages).join(', '))}`) : errors;
        }, []);

        if (errors.length) {
            Ext.Msg.alert(this.app.i18n._('Import Failed'), errors.join('<br />'));
        }
    },

    initContextMenu: function() {
        this.supr().initContextMenu.call(this);
        this.contextModel = 'Event';
        this.action_editResource = new Ext.Action({
            iconCls: 'cal-resource',
            hidden: true,
            text: this.app.i18n._('Edit Resource'),
            handler: function() {
                var resource = new Tine.Calendar.Model.Resource({id: this.action_editResource.resourceId}, this.action_editResource.resourceId);
                Tine.Calendar.ResourceEditDialog.openWindow({record: resource});
            },
            scope: this
        });

        this.contextMenuSingleContainer.add(this.action_editResource);
        this.contextMenuSingleContainerProperties.add(this.action_editResource);

        this.action_manageFreeBusyUrls = new Ext.Action({
            iconCls: 'cal-free-busy-url',
            text: this.app.i18n._('Share Free/Busy Information ...'),
            handler: function() {
                FreeBusyUrlGridDialog.openWindow({
                    resourceId: this.action_manageFreeBusyUrls.resourceId,
                    personalOwnerId: this.action_manageFreeBusyUrls.personalOwnerId
                })
            },
            scope: this
        });

        this.contextMenuUserFolder.add(this.action_manageFreeBusyUrls);
        this.contextMenuSingleContainerProperties.add(this.action_manageFreeBusyUrls);

        this.action_editExternalCalendar = new Ext.Action({
            iconCls: 'cloud-share',
            handler: function() {
                let containerData = this.action_editExternalCalendar.containerData;
                let ctxNode = this.ctxNode;
                Tine.Calendar.SyncContainerConfigEditDialog.openWindow({
                    containerData,
                    listeners: {
                        scope: this,
                        containerSaved: function(savedContainerData) {
                            if (containerData?.xprops?.syncContainer) {
                                // edit existing container
                                if (savedContainerData.name !== containerData.name) {
                                    ctxNode.setText(Ext.util.Format.htmlEncode(savedContainerData.name));
                                    this.scope.fireEvent('containerrename', savedContainerData, ctxNode, savedContainerData.name);
                                }

                                if (savedContainerData.color !== containerData.color) {
                                    ctxNode.getUI().colorNode.setStyle({color: savedContainerData.color});
                                    ctxNode.attributes.color = savedContainerData.color;
                                    this.scope.fireEvent('containercolorset', savedContainerData);
                                }

                            } else {
                                // new container
                                const newNode = this.loader.createNode(savedContainerData);
                                this.loader.expandChildNode(ctxNode, newNode);
                                this.fireEvent('containeradd', savedContainerData);
                            }
                        }
                    }
                })
            },
            scope: this
        });
        this.contextMenuUserFolder.add(this.action_editExternalCalendar);
        this.contextMenuSingleContainer.add(this.action_editExternalCalendar);
    },

    onContextMenu: function(node, event) {
        const grants = _.get(node, 'attributes.container.account_grants') || {};
        const path = _.get(node, 'attributes.container.path');
        const personalOwnerId = Tine.Tinebase.container.pathIsPersonalNode(path)
        let xprops = _.get(node, 'attributes.container.xprops');
        let resourceId;

        if (Ext.isString(xprops)) {
            xprops = Ext.decode(xprops);
        }

        resourceId = lodash.get(xprops, 'Calendar.Resource.resource_id');

        if (resourceId) {
            this.action_editResource.setText(grants.resourceEditGrant ||
                Tine.Tinebase.common.hasRight('manage', 'Calendar', 'resources') ?
                    this.app.i18n._('Edit Resource') :
                    this.app.i18n._('View Resource')
            );
        }

        this.action_editResource.setHidden(!grants.resourceReadGrant || !resourceId);
        this.action_manageFreeBusyUrls.setHidden((!grants.resourceEditGrant || !resourceId) && !personalOwnerId);
        this.action_editResource.resourceId = this.action_manageFreeBusyUrls.resourceId = resourceId;
        this.action_manageFreeBusyUrls.personalOwnerId = personalOwnerId;

        const syncContainer = _.get(node, 'attributes.container.xprops.syncContainer')
        this.action_editExternalCalendar.containerData = _.get(node, 'attributes.container')
        this.action_editExternalCalendar.setHidden(
            !this.app.featureEnabled('featureCloudCalendarSync') ||
            (!personalOwnerId && node.id !== 'shared' && !syncContainer))
        this.action_editExternalCalendar.setText(syncContainer ? this.app.i18n._('Edit External Calendar') : this.app.i18n._('Add External Calendar'))

        this.supr().onContextMenu.apply(this, arguments);
    },
    /**
     * dissalow loading of all and otherUsers node
     * 
     * @param {Ext.tree.TreeNode} node
     * @param {Ext.EventObject} e
     * @return {Boolean}
     */
    onBeforeClick: function(node, e) {
        if (! node.disabled && node.attributes.path && node.attributes.path.match(/^\/$|^\/personal$/)) {
            this.onClick(node, e);
            return false;
        }
    },
    
    /**
     * adopt attr
     * 
     * @param {Object} attr
     */
    onBeforeCreateNode: function(attr) {
        var xprops = lodash.get(attr, 'xprops'),
            resourceIcon,
            typeId;

        this.supr().onBeforeCreateNode.apply(this, arguments);
        
        if (attr.container) {
            attr.container.capabilites_private = true;
        }

        if (Ext.isString(xprops)) {
            xprops = Ext.decode(xprops);
        }

        typeId = lodash.get(xprops, 'Calendar.Resource.resource_type');

        resourceIcon = Tine.Tinebase.widgets.keyfield.StoreMgr.get('Calendar', 'resourceTypes').getById(typeId);

        
        if (resourceIcon) {
            attr.icon = resourceIcon.get('icon');
            attr.cls = attr.cls || '';
            attr.cls += ' cal-calendartree-resource-icon';
        }
    },
    
    /**
     * called when events are droped on a calendar node
     * 
     * NOTE: atm. event panels only allow d&d for single events
     * 
     * @private
     * @param  {Ext.Event} dropEvent
     * @return {Boolean}
     */
    onBeforeNodeDrop: function(dropEvent) {
        var containerData = dropEvent.target.attributes,
            selection = dropEvent.data.selections,
            mainScreenPanel = Tine.Tinebase.appMgr.get('Calendar').getMainScreen().getCenterPanel(),
            abort = false;

        // @todo move this to dragOver
        if (! containerData.account_grants.addGrant) {
            abort = true;
        }
        
        Ext.each(selection, function(event) {
            if (Tine.Tinebase.container.pathIsMyPersonalContainer(event.get('container_id').path)) {
                // origin container will only be moved for personal events with their origin in
                // a personal container of the current user
                event.set('container_id', containerData.id);
                mainScreenPanel.onUpdateEvent(event);

                dropEvent.cancel = false;
                dropEvent.dropStatus = true;
                
            } else {
                // @todo move displaycal if curruser is attender
                abort = true;
            }
        }, this);
        
        if (abort) {
            return false;
        }
    },

    getSelectedContainer: function(requiredGrants, defaultContainer, onlySingle) {
        var prefs = this.app.getRegistry().peek('preferences');

        if ('none' === prefs.get('defaultCalendarStrategy')) {
            var sm = this.getSelectionModel(),
                selection = typeof sm.getSelectedNodes == 'function' ? sm.getSelectedNodes() : [sm.getSelectedNode()];

            if (selection.length > 1 || selection.length === 0) {
                return null;
            }
        }

        return this.supr().getSelectedContainer.call(this, requiredGrants, defaultContainer, onlySingle);
    },
    
    getTreePath: function(containerPath) {
        let treePath = this.supr().getTreePath.call(this, containerPath);
        const rootId = this.getRootNode().id;
        const nodeId = treePath.split('/').pop();
        const node = this.getNodeById(nodeId);
        const isResource = !!node?.attributes?.xprops?.Calendar?.Resource && node?.attributes?.model === 'Calendar_Model_Event';
        
        if (isResource) treePath = treePath.replace(`${rootId}/shared`, `${rootId}/resources`);
        
        return treePath;
    },

    isTopLevelNode: function(node) {
        let isTopLevelNode = this.supr().isTopLevelNode.call(this, node);
        return isTopLevelNode || (node.attributes.path.match(/^\/shared/) && node.attributes.id === 'resources');
    }
});
