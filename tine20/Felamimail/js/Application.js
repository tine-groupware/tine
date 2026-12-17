/*
 * Tine 2.0
 * 
 * @package     Felamimail
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Philipp Schüle <p.schuele@metaways.de>
 * @copyright   Copyright (c) 2009-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

import waitFor from "util/waitFor.es6";

Ext.ns('Tine.Felamimail');

/**
* @namespace   Tine.Felamimail
* @class       Tine.Felamimail.Application
* @extends     Tine.Tinebase.Application
*
* <p>Felamimail application obj</p>
* <p>
* </p>
*
* @author      Philipp Schüle <p.schuele@metaways.de>
* @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
*
* @param       {Object} config
*
* @constructor
* Create a new  Tine.Felamimail.Application
*/
Tine.Felamimail.Application = Ext.extend(Tine.Tinebase.Application, {
    
    /**
     * auto hook text i18n._('New Mail')
     */
    addButtonText: 'New Mail',
    
    /**
     * @property checkMailsDelayedTask
     * @type Ext.util.DelayedTask
     */
    checkMailsDelayedTask: null,
    
    /**
     * @property defaultAccount
     * @type Tine.Felamimail.Model.Account
     */
    defaultAccount: null,
    
    /**
     * @type Ext.data.JsonStore
     */
    folderStore: null,
    
    /**
     * @type Ext.data.JsonStore
     */
    accountStore: null,
    
    /**
     * @property updateInterval user defined update interval (milliseconds)
     * @type Number
     */
    updateInterval: null,

    /**
     * @property lockedFolderRetryDelay delay (milliseconds) of the next mail check after the server answered that
     *   another request updates the message cache of the folder (cache_status "updating"), doubled with each such answer
     * @type Number
     */
    lockedFolderRetryDelay: null,

    /**
     * transaction id of current update message cache request
     * @type Number
     */
    updateMessageCacheTransactionId: null,
    
    getFolderStatusTransactionInProgress: false, 
    
    /**
     * unreadcount in default account inbox
     * @type Number
     */
    unreadcountInDefaultInbox: 0,

    routes: {
        'MailTo/:params': 'mailto',
        'MessageGrid(.*)': 'showMessageInGrid',
    },

    /**
     * returns title (Email)
     * 
     * @return {String}
     */
    getTitle: function() {
        return this.i18n._('Email');
    },

    /**
     * start delayed task to init folder store / updateFolderStore
     */
    init: function() {
        Tine.log.info('initialising app');
        this.checkMailsDelayedTask = new Ext.util.DelayedTask(this.checkMails, this);
        
        this.updateInterval = parseInt(Tine.Felamimail.registry.peek('preferences').get('updateInterval')) * 60000;
        Tine.log.debug('user defined update interval is "' + this.updateInterval/1000 + '" seconds');

        Tine.Tinebase.appMgr.isInitialised('Felamimail')
            .then(_.bind(async function() {
                this.initAccountModel();
                this.initGridPanelHooks();
                await this.initAccountStore();

                if (this.defaultAccount) {
                    Tine.log.debug('default account is "' + this.defaultAccount.get('name'));
                }

                if (window.isMainWindow) {
                    if (Tine.Tinebase.appMgr.getActive() !== this && this.updateInterval) {
                        var delayTime = this.updateInterval/20;
                        Tine.log.debug('start preloading mails in "' + delayTime/1000 + '" seconds');
                        this.checkMailsDelayedTask.delay(delayTime);
                    }

                    _.delay(_.bind(this.fillAttachmentCache, this), 15000);
                    _.delay(async () => {
                        const autoSave = Tine.Tinebase.appMgr.get('Felamimail').featureEnabled('autoSaveDrafts');
                        if (autoSave) {
                            const accountIds = _.map(_.get(this.getAccountStore(), 'data.items'), 'data.id');
                            await Tine.Felamimail.cleanupDrafts(accountIds);
                        }
                    }, 5000);
                    this.showActiveVacation();
                    this.registerProtocolHandler();
                    this.registerQuickLookPanel();
                }
            }, this));
    },

    // regularly fill attachmentCache
    fillAttachmentCache: async function() {
        const nowTs = new Date().getTime();
        const lastRunTs = Ext.state.Manager.get('fmail-acache-lr', 0);
        const seconds = lastRunTs ? Math.floor((nowTs - lastRunTs)/1000) : 24 * 3600

        if (!this.fillAttachmentCacheRequest) {
            try {
                const accountIds = _.map(_.get(this.getAccountStore(), 'data.items'), 'data.id');
                this.fillAttachmentCacheRequest = Tine.Felamimail.fillAttachmentCache(accountIds, seconds);
                await this.fillAttachmentCacheRequest;
                this.fillAttachmentCacheRequest = null;
                Ext.state.Manager.set('fmail-acache-lr', nowTs);
            } catch (e) {}
        }

        // run every 5 minutes
        return _.delay(_.bind(this.fillAttachmentCache, this), 300000);
    },
    
    /**
     * show notification with active vacation information
     */
    showActiveVacation: function () {
        var accountsWithActiveVacation = this.getAccountStore().query('sieve_vacation_active', true);
        accountsWithActiveVacation.each(function(item) {
            Ext.ux.Notification.show(
                this.i18n._('Active Vacation Message'), 
                String.format(this.i18n._('Email account "{0}" has an active vacation message.'), item.get('name'))
            );
        }, this);
    },

    /**
     * TODO can this be done in a more elegant way?
     */
    initAccountModel: function() {
        /**
         * @type Object
         */
        Tine.Felamimail.Model.Account.prototype.lastIMAPException = null;


        /**
         * get the last IMAP exception
         *
         * @return {Object}
         */
        Tine.Felamimail.Model.Account.prototype.getLastIMAPException = function() {
            return this.lastIMAPException;
        };

        /**
         * returns sendfolder id
         */
        Tine.Felamimail.Model.Account.prototype.getSendFolderId = function() {
            return this.getSpecialFolderId('sent_folder');
        };

        /**
         * returns trashfolder id
         */
        Tine.Felamimail.Model.Account.prototype.getTrashFolderId = function() {
            return this.getSpecialFolderId('trash_folder');
        };

        /**
         * returns draftsfolder id
         */
        Tine.Felamimail.Model.Account.prototype.getDraftFolderId = function() {
            return this.getSpecialFolderId('drafts_folder');
        };

        /**
         * returns special folder id
         *
         * @param {String} nameProperty
         */
        Tine.Felamimail.Model.Account.prototype.getSpecialFolderId = function(nameProperty) {
            const mainWindow = Ext.ux.PopupWindowMgr.getMainWindow();
            if (!mainWindow) return null;
            const appmgr = mainWindow.Tine?.Tinebase.appMgr;
            if (!appmgr) return null;
            const app = appmgr.get('Felamimail');
            if (!app) return null;
            
            const folderName = this.get(nameProperty);
            const accountId = this.id;
            const folder = folderName ? app.getFolderStore().queryBy(function(record) {
                    return record.get('account_id') === accountId && record.get('globalname') === folderName;
                }, this).first() : null;

            return folder ? folder.id : null;
        };

        /**
         * set or clear IMAP exception and update imap_state
         *
         * @param {Object} exception
         */
        Tine.Felamimail.Model.Account.prototype.setLastIMAPException = function(exception) {
            this.lastIMAPException = exception;
            this.set('imap_status', exception ? 'failure' : 'success');
            this.commit();
        };
    },

    /**
     * initialize grid panel hooks
     */
    initGridPanelHooks: function() {
        new Tine.Felamimail.GridPanelHook({
            app: this,
            foreignAppName: 'Addressbook',
            modelName: 'Contact'
        });
        new Tine.Felamimail.GridPanelHook({
            app: this,
            foreignAppName: 'Addressbook',
            modelName: 'List'
        });
        new Tine.Felamimail.GridPanelHook({
            app: this,
            foreignAppName: 'Crm',
            contactInRelation: true,
            relationType: 'CUSTOMER',
            modelName: 'Lead',
            subjectField: 'lead_name'
        });

        this.initCalendarHook();
    },

    initCalendarHook: function() {
        // NOTE: appMgr.get() returns false if the Calendar app could not be initialised - don't break Felamimail then
        if (!Tine.Tinebase.common.hasRight('run', 'Calendar') || !Tine.Tinebase.appMgr.get('Calendar')) {
            return;
        }

        let eventRecords = null;
        const actionUpdater = function(action, grants, records) {
            eventRecords = records ?? [];
            if (eventRecords.length > 0){
                const hasEmailAddress = eventRecords[0].data?.members?.length > 0 || eventRecords[0].data?.attendee?.length > 0;
                action.setDisabled(!hasEmailAddress);
            }
            if (['to', 'cc', 'bcc', 'mass'].includes(action?.itemId)) {
                const isFilterSelect = action.initialConfig?.selectionModel?.isFilterSelect;
                action.setDisabled(isFilterSelect ? action?.itemId !== 'mass' : false);
            }
        };
        const composeEmail = (to, eventRecords, status) => {
            const recipients = [];
            let massMailingFlag = to === 'mass';
            const firstSelectedEvent = eventRecords[0];

            eventRecords.forEach((eventRecord) => {
                Ext.each(eventRecord.get('attendee'), function (attender) {
                    let recipient = null;
                    if (attender.user_id?.id && ['user', 'groupmember'].includes(attender.user_type)) {
                        attender.user_id.type = 'user';
                        recipient = attender.user_id;
                    }
                    if (attender.user_type === 'email') {
                        recipient = { 'email': attender.user_email};
                    }
                    if (recipient && (status === 'ALL-RECIPIENTS' || attender.status === status)) {
                        recipients.push(recipient);
                    }
                }, this);
            })

            if (firstSelectedEvent.hasPoll()) {
                massMailingFlag = true;
            }

            if (massMailingFlag) to = 'bcc';

            const popupWindow = Tine.Felamimail.MessageEditDialog.openWindow({
                // @TODO fixme, invent better handling to skip gdpr client plugin
                massMailingPlugins: firstSelectedEvent.data?.poll_id ? ['poll'] : ['all'],
                contentPanelConstructorInterceptor: async (config) => {
                    const waitingText = this.i18n._('Loading Recipients...');
                    const mask = await config.setWaitText(waitingText);
                    const mailAddresses = await Tine.Felamimail.GridPanelHook.prototype.getMailAddresses(recipients);

                    config.record = new Tine.Felamimail.Model.Message({
                        subject: _.get(firstSelectedEvent, 'data.poll.name', _.get(firstSelectedEvent, 'data.summary', ''), ''),
                        body: firstSelectedEvent && firstSelectedEvent.hasPoll() ? String.format(this.i18n._('Poll URL: {0}'), firstSelectedEvent.getPollUrl()) : '',
                        massMailingFlag: massMailingFlag,
                        [to]: mailAddresses
                    }, 0);

                    config.listeners = {
                        single: true,
                        load: function () {
                            mask.hide();
                        }
                    };
                },
            });
        }

        const types = ['To', 'CC', 'BCC', 'Mass'].map((to) => {
            const itemId = to.toLowerCase();

            return new Ext.Action({
                text: itemId === 'mass' ? this.i18n._('Mass Mailing') : this.i18n._(to),
                itemId: itemId,
                actionUpdater: actionUpdater,
                menu: ['ALL-RECIPIENTS', 'NEEDS-ACTION', 'ACCEPTED', 'DECLINED', 'TENTATIVE'].map((key) => {
                    const statusConfig = Tine.Tinebase.widgets.keyfield.StoreMgr.get('Calendar', 'attendeeStatus').getById(key);
                    const action = {
                        itemId: key,
                        handler: function (action, e) {
                            composeEmail(itemId, eventRecords, key);
                        }
                    };
                    if (key === 'ALL-RECIPIENTS') {
                        action.text = this.i18n._('All Recipients');
                        action.iconCls = this.getIconCls();
                    }
                    if (statusConfig) {
                        action.text = statusConfig.get('i18nValue');
                        action.icon = statusConfig.get('icon');
                    }
                    return action;
                })
            });
        })

        const action = {
            text: this.i18n._('Compose email'),
            iconCls: this.getIconCls(),
            menu: types,
            actionUpdater: actionUpdater,
        }
        Ext.ux.ItemRegistry.registerItem('Calendar' + '-' + 'Event' + '-GridPanel-ActionToolbar-leftbtngrp', action, 30);
        Ext.ux.ItemRegistry.registerItem('Calendar' + '-' + 'Event' + '-GridPanel-ContextMenu', action, 80);
    },

    registerProtocolHandler: function() {
        var text = String.format(this.i18n._('{0} as default mailer'), Tine.title),
            enabled = true; //Tine.Tinebase.configManager.get('registerMailToHandler', 'Felamimail');
        Tine.Felamimail.registerProtocolHandlerAction.setText(text);

        if (! (enabled && Ext.isFunction(navigator.registerProtocolHandler))) {
            Tine.Felamimail.registerProtocolHandlerAction.setHidden(true);
        }
    },

    /**
     * initialize Filemanager email QuickLook
     *
     * @returns {boolean}
     */
    registerQuickLookPanel: function() {
        if (! Tine.Tinebase.common.hasRight('run', 'Filemanager')) {
            // needs Filemanager
            return false;
        }

        Tine.Filemanager.QuickLookRegistry.registerContentType('message/rfc822', 'felamimaildetailspanel');
        Tine.Filemanager.QuickLookRegistry.registerExtension('eml', 'emltpl', 'felamimaildetailspanel');
        Tine.Filemanager.QuickLookRegistry.registerExtension('msg', 'felamimaildetailspanel');
    
        return true;
    },

    /**
     * check mails
     * 
     * if no folder is given, we find next folder to update ourself
     * 
     * @param {Tine.Felamimail.Model.Folder} [folder]
     * @param {Function} [callback]
     */
    checkMails: function(folder, callback) {
        this.checkMailsDelayedTask.cancel();

        if (! this.getFolderStore().getCount() && this.defaultAccount) {
            this.fetchSubfolders('/' + this.defaultAccount.get('id'));
            return;
        }
        
        Tine.log.info('checking mails' + (folder ? ' for folder ' + folder.get('localname') : '') + ' now: ' + new Date());
        
        if (!this.getMainScreen()) {
            return;
        }
        // if no folder is given, see if there is a folder to check in the folderstore
        if (! folder) {
            folder = this.getNextFolderToUpdate();
        }
        
        // for testing purposes
        //console.log('update disabled');
        //return;
        
        if (folder) {
            var executionTime = folder.isCurrentSelection() ? 10 : Math.min(this.updateInterval/1000, 120);
            
            if (this.updateMessageCacheTransactionId && Tine.Felamimail.folderBackend.isLoading(this.updateMessageCacheTransactionId)) {
                var currentRequestFolder = this.folderStore.query('cache_status', 'pending').first(),
                    expectedResponseIn = Math.floor((this.updateMessageCacheTransactionExpectedResponse.getTime() - new Date().getTime())/1000);
            
                if (currentRequestFolder && (currentRequestFolder !== folder || expectedResponseIn > executionTime)) {
                    Tine.log.debug('aborting current update message request (expected response in ' + expectedResponseIn + ' seconds)');
                    Tine.Felamimail.folderBackend.abort(this.updateMessageCacheTransactionId);
                    currentRequestFolder.set('cache_status', 'incomplete');
                    currentRequestFolder.commit();
                } else {
                    Tine.log.debug('a request updating message cache for folder "' + folder.get('localname') + '" is in progress -> wait for request to return');
                    return;
                }
            }
            
            Tine.log.debug('Updating message cache for folder "' + folder.get('localname') + '" of account ' + folder.get('account_id'));
            Tine.log.debug('Max execution time: ' + executionTime + ' seconds');
            
            this.updateMessageCacheTransactionExpectedResponse = new Date().add(Date.SECOND, executionTime);
            folder.set('cache_status', 'pending');
            folder.commit();
            
            this.updateMessageCacheTransactionId = Tine.Felamimail.folderBackend.updateMessageCache(folder.id, executionTime, {
                scope: this,
                callback: callback,
                failure: this.onBackgroundRequestFail,
                success: function(folder) {
                    var account = this.getAccountStore().getById(folder.get('account_id'));
                    if (account) {
                        account.setLastIMAPException(null);
                    }
                    this.getFolderStore().updateFolder(folder);
                    
                    if (folder.get('cache_status') === 'updating') {
                        // another request (e.g. of a second browser tab of the user) updates the message cache of the
                        // folder: check again soon, it is done in seconds mostly - after the whole update interval, new
                        // messages would show up minutes late (also after a refresh by the user)
                        this.lockedFolderRetryDelay = Math.min((this.lockedFolderRetryDelay || 2500) * 2,
                            this.updateInterval || 300000);
                        Tine.log.debug('updating message cache for folder "' + folder.get('localname') + '" is in progress on the server (folder is locked) -> check again in ' + this.lockedFolderRetryDelay/1000 + ' seconds');
                        return this.checkMailsDelayedTask.delay(this.lockedFolderRetryDelay);
                    }
                    this.lockedFolderRetryDelay = null;
                    this.checkMailsDelayedTask.delay(0);
                }
            });
        } else {
            var allFoldersFetched = this.fetchSubfolders();
            
            if (allFoldersFetched) {
                Tine.log.info('nothing more to do -> will check mails again in "' + this.updateInterval/1000 + '" seconds');
                if (this.updateInterval > 0) {
                    this.checkMailsDelayedTask.delay(this.updateInterval);
                }
            } else {
                this.checkMailsDelayedTask.delay(20000);
            }
        }
    },
    
    /**
     * fetch subfolders by parent path 
     * - if parentPath param is empty, it loops all accounts and account folders to find the next folders to fetch
     * 
     * @param {String} parentPath
     * @return {Boolean} true if all folders of all accounts have been fetched
     */
    fetchSubfolders: function(parentPath) {
        var folderStore = this.getFolderStore(),
            accountStore = this.getAccountStore(),
            doQuery = true,
            allFoldersFetched = false;
        
        if (! parentPath) {
            // find first account that has unfetched folders
            var index = accountStore.findExact('all_folders_fetched', false),
                account = accountStore.getAt(index);
            
            if (account) {
                // determine the next level of folders that is not fetched
                parentPath = '/' + account.id;
                
                var recordsOfAccount = folderStore.query('account_id', account.id);
                if (recordsOfAccount.getCount() > 0) {
                    // loop account folders and find the next folder path that hasn't been queried and has children
                    var path, found = false;
                    recordsOfAccount.each(function(record) {
                        path = parentPath + '/' + record.id;
                        if (! folderStore.isLoadedOrLoading('parent_path', path) && (! account.get('has_children_support') || record.get('has_children'))) {
                            parentPath = path;
                            found = true;
                            Tine.log.debug('fetching next level of subfolders for ' + record.get('globalname'));
                            return false;
                        }
                        return true;
                    }, this);
                    
                    if (! found) {
                        Tine.log.debug('all folders of account ' + account.get('name') + ' have been fetched ...');
                        account.set('all_folders_fetched', true);
                        account.commit();
                        return false;
                    }
                } else {
                    Tine.log.debug('fetching first level of folders for account ' + account.get('name'));
                }
                
            } else {
                Tine.log.debug('all folders of all accounts have been fetched ...');
                return true;
            }
        } else {
            Tine.log.debug('no folders in store yet, fetching first level ...');
        }
        
        if (! folderStore.queriesPending || folderStore.queriesPending.length == 0) {
            folderStore.asyncQuery('parent_path', parentPath, (subfolder) => {
                if (subfolder.getCount()) {
                    this.checkMails();
                }
            }, [], this, folderStore);
        } else {
            this.checkMailsDelayedTask.delay(0);
        }
        
        return false;
    },
    
    /**
     * get folder store
     * 
     * @return {Tine.Felamimail.FolderStore}
     */
    getFolderStore: function() {
        if (! this.folderStore) {
            Tine.log.debug('creating folder store');
            this.folderStore = new Tine.Felamimail.FolderStore({
                listeners: {
                    scope: this,
                    update: this.onUpdateFolder
                }
            });
        }
        
        return this.folderStore;
    },
    
    /**
     * gets next folder which needs to be checked for mails
     * 
     * @return {Model.Folder/null}
     */
    getNextFolderToUpdate: function() {
        var currNode = this.getMainScreen().getTreePanel().getSelectionModel().getSelectedNode(),
            currFolder = currNode ? this.getFolderStore().getById(currNode.id) : null;
        
        // current selection has highest prio!
        if (currFolder && currFolder.needsUpdate(this.updateInterval)) {
            return currFolder;
        }
        
        // check if inboxes need updates
        var inboxes = this.folderStore.queryBy(function(folder) {
            return folder.isInbox() && folder.needsUpdate(this.updateInterval);
        }, this);
        if (inboxes.getCount() > 0) {
            return inboxes.first();
        }
        
        // check for incompletes
        var incompletes = this.folderStore.queryBy(function(folder) {
            return (['complete', 'updating', 'disconnect'].indexOf(folder.get('cache_status')) === -1 && folder.get('is_selectable'));
        }, this);
        if (incompletes.getCount() > 0) {
            Tine.log.debug('Got ' + incompletes.getCount() + ' incomplete folders.');
            var firstIncomplete = incompletes.first();
            Tine.log.debug('First ' + firstIncomplete.get('cache_status') + ' folder to check: ' + firstIncomplete.get('globalname'));
            return firstIncomplete;
        }
        
        // check for outdated
        if (! this.getFolderStatusTransactionInProgress) {
            this.getStatusOfOutdatedFolders();
        } else {
            Tine.log.debug('getFolderStatus() already running ... wait a little more.');
        }
        
        // nothing to update
        return null;
    },
    
    /**
     * collects outdated folders and calls getFolderStatus on server to fetch all folders that need to be updated
     */
    getStatusOfOutdatedFolders: function() {
        var outdated = this.folderStore.queryBy(function(folder) {
            if (! folder.get('is_selectable')) {
                return false;
            }
            
            var timestamp = folder.get('client_access_time');
            if (! Ext.isDate(timestamp)) {
                return true;
            }
            // update inboxes more often than other folders
            if (folder.isInbox() && timestamp.getElapsed() > this.updateInterval) {
                return true;
            } else if (timestamp.getElapsed() > (this.updateInterval * 5)) {
                return true;
            }
            return false;
        }, this);
        
        if (outdated.getCount() > 0) {
            Tine.log.debug('Still got ' + outdated.getCount() + ' outdated folders to update');
            
            // call Felamimail.getFolderStatus() with ids of outdated folders -> update folder store on success
            // get only max 50 folders at once
            var rangeOfFolders = (outdated.getCount() > 50) ? outdated.getRange(0, 49) : outdated.getRange(),
                ids = [],
                now = new Date();
            Ext.each(rangeOfFolders, function(folder) {
                folder.set('client_access_time', now);
                ids.push(folder.id);
            });
            
            var filter = [{field: 'id', operator: 'in', value: ids}];
            Tine.log.debug('Requesting folder status of ' + rangeOfFolders.length + ' folders ...');
            Tine.Felamimail.getFolderStatus(filter).then(
                this.onGetFolderStatusSuccess.createDelegate(this),
                this.onGetFolderStatusFail.createDelegate(this)
            );
            this.getFolderStatusTransactionInProgress = true;
        }
    },
    
    /**
     * get folder status returned -> set folders that need an update to pending status
     * 
     * @param {Array} response
     */
    onGetFolderStatusSuccess: function(response) {
        this.getFolderStatusTransactionInProgress = false;
        Tine.log.debug('Tine.Felamimail.Application::onGetFolderStatusSuccess() -> Folder status update successful.');
        Tine.log.debug(response);
        
        if (response && response.length > 0) {
            Tine.log.debug('Tine.Felamimail.Application::onGetFolderStatusSuccess() -> Got ' + response.length + ' folders that need an update.');
            
            Ext.each(response, function(folder) {
                var folderToUpdate = this.folderStore.getById(folder.id);
                folderToUpdate.set('cache_status', 'pending');
            }, this);
            
            this.checkMailsDelayedTask.delay(1000);
        } else {
            Tine.log.debug('Tine.Felamimail.Application::onGetFolderStatusSuccess() -> No folders for update found.');
        }
    },
    
    /**
     * get folder status failure handler -> route through exception handler
     *
     * @param {Object} error json rpc error
     */
    onGetFolderStatusFail: function(error) {
        this.getFolderStatusTransactionInProgress = false;
        if (error?.data) {
            Tine.Felamimail.handleRequestException(error.data);
        }
    },
    
    /**
     * executed when updateMessageCache requests fail
     * 
     * NOTE: We show the credential error dlg and this only for the first error
     * 
     * @param {Object} exception
     */
    onBackgroundRequestFail: function(exception) {
        var currentRequestFolder = this.folderStore.query('cache_status', 'pending').first();
        var accountId     = currentRequestFolder.get('account_id'),
            account       = accountId ? this.getAccountStore().getById(accountId): null,
            imapStatus    = account ? account.get('imap_status') : null,
            grid          = this.getMainScreen().getCenterPanel(),
            manualRefresh = grid && grid.manualRefresh;
        
        if (manualRefresh) {
            grid.manualRefresh = false;
            grid.pagingToolbar.refresh.enable();
        }
        
        if (exception.code == 913) {
            // folder not found -> remove folder from store and tree panel
            var treePanel = this.getMainScreen().getTreePanel(),
                node = treePanel.getNodeById(currentRequestFolder.id);
            if (node) {
                node.remove();
            }
            this.getFolderStore().remove(currentRequestFolder);
        } else if (account && (manualRefresh ||
            //  do not show exclamation mark for timeouts and connection losses
            (exception.code !== 520 && exception.code !== 510))
        ) {
            account.setLastIMAPException(exception);
            
            this.getFolderStore().each(function(folder) {
                if (folder.get('account_id') === accountId) {
                    folder.set('cache_status', 'disconnect');
                    folder.commit();
                }
            }, this);
            
            if (exception.code == 912 && imapStatus !== 'failure' && Tine.Tinebase.appMgr.getActive() === this) {
                Tine.Felamimail.folderBackend.handleRequestException(exception);
            }
        }
        
        Tine.log.info((manualRefresh ? 'Manual' : 'Background') + ' update failed (' + exception.message
            + ') for folder ' + currentRequestFolder.get('globalname') 
            + ' -> will check mails again in "' + this.updateInterval/1000 + '" seconds');
        Tine.log.debug(exception);
        this.checkMailsDelayedTask.delay(this.updateInterval);
    },
    
    /**
     * executed right before this app gets activated
     */
    onBeforeActivate: function() {
        Tine.log.info('activating felamimail now');
        // abort preloading/old actions and force fresh fetch
        this.checkMailsDelayedTask.delay(0);
    },

    async onActivate() {
        await this.initAccountStore();

        if (this.accountStore.getCount() === 0) {
            Ext.Msg.show({
                buttons: Ext.Msg.OK,
                icon: Ext.MessageBox.INFO,
                title: this.i18n._('No email account has been assigned'),
                msg: this.i18n._('You have not yet been assigned an e-mail account. This view is therefore empty')
            });
        }
    },

    /**
     * on update folder
     * 
     * @param {Tine.Felamimail.FolderStore} store
     * @param {Tine.Felamimail.Model.Folder} record
     * @param {String} operation
     */
    onUpdateFolder: function(store, record, operation) {
        if (operation === Ext.data.Record.EDIT) {
            if (record.isModified('cache_status')) {
                Tine.log.info('Tine.Felamimail.Application::onUpdateFolder(): Folder "' + record.get('localname') + '" updated with cache_status: ' + record.get('cache_status'));
                
                // as soon as we get a folder with status != complete we need to trigger checkmail soon!
                if (['complete', 'pending'].indexOf(record.get('cache_status')) === -1) {
                    this.checkMailsDelayedTask.delay(1000);
                }
                
                // this should not be shown for messages that have been marked "unread" by another client
                if (record.isInbox() && record.isModified('cache_unreadcount') && record.isModified('cache_totalcount')) {
                    this.showNewMessageNotification(record);
                }
                
                if (record.isModified('imap_lastmodseq')) {
                    Tine.log.info('Tine.Felamimail.Application::onUpdateFolder(): flags have changed');
                    // TODO this needs to be reviewed: grid is loaded way to often, selection is lost. maybe we need to have the updated flags here or the messages with updated flags
                    // TODO maybe server needs to be reviewed, too as flags should not be synced if the tine client herself changes the flags
                    // TODO maybe we need cache_lastmodseq, too
                    //this.getMainScreen().getCenterPanel().getStore().reload();
                }
            }

            if (record.isInbox()) {
                if (this.isDefaultAccountId(record.get('account_id'))) {
                    if (record.isModified('cache_unreadcount') || record.get('cache_unreadcount') != this.unreadcountInDefaultInbox) {
                        this.setTitleWithUnreadcount(record.get('cache_unreadcount'));
                    }
                }
                if (record.isModified('quota_usage') || record.isModified('quota_limit')) {
                    this.onUpdateFolderQuota(record);
                }
            }
        }
    },
    
    /**
     * checks default account id
     * 
     * @param {String} accountId
     * @return {Boolean}
     */
    isDefaultAccountId: function(accountId) {
        return accountId == Tine.Felamimail.registry.peek('preferences').get('defaultEmailAccount');
    },
    
    /**
     * show notification for new messages
     * 
     * @param {Tine.Felamimail.Model.Folder} record
     */
    showNewMessageNotification: function(record) {
        var recents = (record.get('cache_unreadcount') - record.modified.cache_unreadcount),
            account = this.getAccountStore().getById(record.get('account_id'));
            
        if (recents > 0 ) {
            Tine.log.info('Show notification: ' + recents + ' new mails.');
            const accountName = account ? account.get('name') : '...';
            const title = this.i18n._('New mails');
            const message = String.format(
                this.i18n._('You got {0} new mail(s) in folder {1} ({2}).'),
                recents,
                record.get('localname'),
                accountName
            );
            
            if (record.isCurrentSelection()) {
                // need to defer the notification because the new messages are not shown yet 
                // -> improve this with a callback fn or something like that / unread count should be updated when the messages become visible, too
                Ext.ux.Notification.show.defer(3500, this, [title, message]);
            } else {
                Ext.ux.Notification.show(title, message);
            }
        }
    },
    
    /**
     * write number of unread messages in all accounts into title
     * 
     * @param {Number} unreadcount
     */
    setTitleWithUnreadcount: function(unreadcount) {
        if (! window.isMainWindow) {
            return;
        }

        this.unreadcountInDefaultInbox = unreadcount;
        if (this.unreadcountInDefaultInbox < 0) {
            this.unreadcountInDefaultInbox = 0;
        }
        Tine.Tinebase.appMgr.get('Felamimail').setDockBadge(this.unreadcountInDefaultInbox)

        Tine.log.info('Updating title with new unreadcount: ' + this.unreadcountInDefaultInbox);
        const currentTitle = document.title;
        const unreadString = this.unreadcountInDefaultInbox ? '(' + this.unreadcountInDefaultInbox + ') ' : '';

        if (currentTitle.match(/^\([0-9]+\) /)) {
            document.title = document.title.replace(/^\([0-9]+\) /, unreadString);
        } else {
            document.title = unreadString + currentTitle;
        }
    },
    
    /**
     * folder quota is updated
     * 
     * @param {Tine.Felamimail.Model.Folder} record
     */
    onUpdateFolderQuota: function(record) {
        if (record.get('quota_usage')) {
            Tine.log.info('Folder "' + record.get('localname') + '" updated with quota values: ' 
                + record.get('quota_usage') + ' / ' + record.get('quota_limit'));

            this.getMainScreen().getCenterPanel().updateQuotaBar(record);
        }
    },
    
    /**
     * get active account
     * @return {Tine.Felamimail.Model.Account}
     */
    getActiveAccount: function() {
        var account = null;
            
        var treePanel = this.getMainScreen().getTreePanel();
        if (treePanel && treePanel.rendered) {
            account = treePanel.getActiveAccount();
        }
        
        if (!account) {
            account = this.getAccountStore().getById(Tine.Felamimail.registry.peek('preferences').get('defaultEmailAccount'));
        }
        
        if (!account) {
            // try to get first account in store
            account = this.getAccountStore().getAt(0);
        }
        
        return account;
    },
    

    initAccountStore: async function() {
        if (this.accountStorePromise) {
            return this.accountStorePromise;
        }
        this.accountStorePromise = new Promise(_.bind((fulfill, reject) => {
            Tine.log.debug('creating account store');

            this.accountStore = new Ext.data.JsonStore({
                fields: Tine.Felamimail.Model.Account,
                id: 'id',
                root: 'results',
                totalProperty: 'totalcount',
                proxy: Tine.Felamimail.accountBackend,
                reader: Tine.Felamimail.accountBackend.getReader(),
                listeners: {
                    load: _.bind(() => {
                        const defaultAccountId = Tine.Felamimail.registry.peek('preferences').get('defaultEmailAccount');
                        this.defaultAccount = this.accountStore.getById(defaultAccountId);
                        if (!this.defaultAccount) {
                            this.defaultAccount = this.accountStore.getAt(0);
                        }
                        fulfill(this.accountStore)
                    }, this)
                }
            });
            this.accountStore.load();

            this.postalSubscriptions = [];

            this.postalSubscriptions.push(postal.subscribe({
                channel: "recordchange",
                topic: "Felamimail.Account.*",
                callback: _.bind(this.onAccountRecordChange, this)
            }));
            this.postalSubscriptions.push(postal.subscribe({
                channel: "recordchange",
                topic: "Admin.EmailAccount.*",
                callback: _.bind(this.onAccountRecordChange, this)
            }));
        }, this));

        return this.accountStorePromise;
    },

    /**
     * get account store
     *
     * @return {Ext.data.JsonStore}
     */
    getAccountStore: function() {
        return this.accountStore;
    },

    /**
     * update account store after account record change
     *
     * @param {} account
     * @param {} e
     */
    onAccountRecordChange: function(account, e) {
        let accountRecord = Tine.Tinebase.data.Record.setFromJson(account, Tine.Felamimail.Model.Account);
        let existingAccount = this.accountStore.getById(account.id);

        if (e.topic.match(/\.create/)) {
            if (_.get(account, 'user_id.accountId') === Tine.Tinebase.registry.get('currentAccount').accountId) {
                this.accountStore.add([accountRecord]);
            }
        } else if (e.topic.match(/\.update/) && existingAccount) {
            existingAccount.update(accountRecord);
            existingAccount.commit();
        } else if (e.topic.match(/\.delete/) && existingAccount) {
            this.accountStore.remove(existingAccount);
        }

        this.getMainScreen().getCenterPanel().action_write.setDisabled(! this.getActiveAccount());
    },

    /**
     * gets default signature of given account
     *
     * @param {Tine.Felamimail.Model.Account} account
     * @return {Tine.Felamimail.Model.Signature}
     */
    getDefaultSignature: function(account) {
        account = _.isString(account) ? this.getAccountStore().getById(account) : account;

        let signatures = _.get(account, 'data.signatures', []);
        let signature =_.find(signatures, (s) => {return !!+_.get(s, 'is_default')}) || signatures[0];

        return signature ?
            Tine.Tinebase.data.Record.setFromJson(signature, Tine.Felamimail.Model.Signature) :
            null;
    },

    /**
     * show felamimail credentials dialog
     *
     * @param {Tine.Felamimail.Model.Account} account
     * @param username
     */
    showCredentialsDialog: function(account, username) {
        const accountId = account.id;
        Tine.Felamimail.credentialsDialog = Tine.widgets.dialog.CredentialsDialog.openWindow({
            windowTitle: String.format(this.i18n._('IMAP Credentials for {0}'), Ext.util.Format.htmlEncode(account.get('name'))),
            appName: 'Felamimail',
            credentialsId: accountId,
            i18nRecordName: this.i18n._('Credentials'),
            recordClass: Tine.Tinebase.Model.Credentials,
            record: new Tine.Tinebase.Model.Credentials({
                id: accountId,
                username: username ?? ''
            }),
            listeners: {
                scope: this,
                'update': function(data) {
                    var account = this.getAccountStore().getById(accountId);
                    var isSystemAccount = account && account.get('type') === 'system';
                    
                    // For system accounts, just refresh the checkMails task
                    // (no folder tree to reload since system accounts are admin-managed)
                    if (isSystemAccount) {
                        this.checkMailsDelayedTask.delay(0);
                        return;
                    }
                    
                    // For user-owned accounts, reload the folder tree
                    var accountNode = this.getMainScreen().getTreePanel().getNodeById(accountId);
                    var folderStore = this.getFolderStore();
                    folderStore.queriesDone.remove(folderStore.getKey('parent_path', '/' + accountId));
                    folderStore.resetQueryAndRemoveRecords('parent_path', '/' + accountId);
                    
                    account.set('all_folders_fetched', true);
                    account.commit();
                    
                    accountNode.loading = false;
                    accountNode.reload(function(callback) {
                        Ext.each(accountNode.childNodes, function(node) {
                            if (Ext.util.Format.lowercase(node.attributes.localname) === 'inbox') {
                                node.select();
                                return false;
                            }
                        }, this);
                    });
                    this.checkMailsDelayedTask.delay(0);
                }
            }
        });
    },

    /**
     * compose mail via mailto link
     *
     * @param paramString from mailto link
     */
    mailto: function(paramString) {
        var decodedParamString = decodeURIComponent(paramString).replace(/mailto:/, ''),
            parts = decodedParamString.split(/\?|&/),
            params = {};

        Ext.each(parts, function(part){
            var pair = part.split('='),
                param = pair[1] ? pair[0] : 'to',
                value = decodeURIComponent(pair[1] ? pair[1] : pair[0]);

            value = param.match(/(body)|(subject)/) ? value : value.split(',');
            param = param == 'body' ? 'msgBody' : param;

            params[param] = value.length > 1 ? value : value[0];
        });

        waitFor(() => {
            return !! Tine.Tinebase.appMgr.get('Felamimail').getActiveAccount();
        }, 10000).then(() => {
            var activeAccount = Tine.Tinebase.appMgr.get('Felamimail').getActiveAccount();
            params['accountId'] = activeAccount ? activeAccount.id : null;

            //@TODO: remove old url from popstate. its ugly!
            Tine.Tinebase.MainScreenPanel.show(this);
            Tine.Felamimail.MessageEditDialog.openWindow(params);
        });
    },

    showMessageInGrid: async function(paramString) {
        const match = /^\/?Filter\/(.+)$/.exec(paramString || '');
        if (!match) return;

        const params = {};
        match[1].split('&').forEach((pair) => {
            const [key, ...rest] = pair.split('=');
            const value = rest.join('=');
            try {
                params[key] = Ext.ux.util.urlCoder.decodeURIComponent(value);
            } catch (e) {
                params[key] = value;        // malformed escape (e.g. a bare "%"), use the raw value
            }
        });

        const messageId = params.message_id;
        if (!messageId) return;

        await waitFor(() => !! this.getActiveAccount(), 5000);

        const account = this.getAccountStore().getById(params.account_id) || this.getActiveAccount();

        //@TODO: remove old url from popstate. its ugly!
        Tine.Tinebase.MainScreenPanel.show(this);

        Ext.MessageBox.wait(
            this.i18n._('Refreshing your inbox... '),
            this.i18n._('Please wait a moment while we refresh your inbox and search for the desired E-Mail.'),
            { estimate: 10000 }
        );

        const grid = this.getMainScreen().getCenterPanel();
        const folderStore = this.getFolderStore();
        const inboxNode = await this.getMainScreen().getTreePanel().selectInbox(account);
        const inbox = inboxNode && folderStore.getById(inboxNode.attributes.id);

        if (!inbox) {
            Ext.MessageBox.hide();
            return;
        }
        // force overrwite the selected inbox to state first
        await this.getMainScreen().getTreePanel().saveState();

        // update the selected inbox cache and wait until it is complete (max 10s)
        await new Promise((resolve) => {
            const timer = setTimeout(done, 10000);
            function done() {
                clearTimeout(timer);
                folderStore.un('update', onUpdate);
                resolve();
            }
            function onUpdate(s, r) {
                if (r.id === inbox.id && r.get('cache_status') === 'complete') done();
            }
            folderStore.on('update', onUpdate);
            this.checkMails(inbox);
        });

        const records = await new Promise((resolve) => {
            grid.store.on('load', function onLoad(s, recs, options) {
                const filters = _.get(options, 'params.filter[0].filters[0].filters', []);
                if (!_.find(filters, {field: 'message_id'})) return;   // ignore unrelated loads
                grid.store.un('load', onLoad);
                resolve(recs);
            });

            const ftb = grid.filterToolbar.activeFilterPanel;
            ftb.setValue([
                {field: 'message_id', operator: 'contains', value: messageId},
                {field: 'path', operator: 'in', value: [inbox.get('path')]}
            ]);
            ftb.onFiltertrigger();
        });

        Ext.MessageBox.hide();

        if (!grid.filterToolbar.isVisible()) {
            grid.filterToolbar.quickFilterPlugin.setDetailsHidden(false);
        }

        if (records.length) {
            grid.selectionModel.selectFirstRow();
        } else {
            Ext.MessageBox.alert(
                this.i18n._('The E-Mail was not found.'),
                this.i18n._('The E-Mail you requested is not in your inbox. It has probably been moved or deleted in the meantime.')
            );
        }
    },
});
