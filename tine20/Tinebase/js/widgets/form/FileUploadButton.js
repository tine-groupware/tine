/*
 * Tine 2.0
 * 
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2007-2011 Metaways Infosystems GmbH (http://www.metaways.de)
 */
Ext.ns('Tine.widgets.form');

/**
 * Upload Button for a _single_ file
 * Calls handler when upload is complete 
 * 
 * @namespace   Tine.widgets.form
 * @class       Tine.widgets.form.FileUploadButton
 * @extends     Ext.Button
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @constructor
 * @param {Object} config The configuration options.
 */
Tine.widgets.form.FileUploadButton = Ext.extend(Ext.Button, {
    /**
     * @cfg {Array} allowedTypes
     * array with allowed file types (for example: ['jpg', 'gif', 'png']
     */
    allowedTypes: null,

    /**
     * @cfg {String} uploadTempFileMethod
     */
    uploadTempFileMethod: 'Tinebase.uploadTempFile',

    /**
     * @cfg {String} uploadUrl
     */
    uploadUrl: 'index.php',
    /**
     * @cfg {Boolean} showFileName
     * show the name and size of the uploaded file as text of the button
     */
    showFileName: true,

    /**
     * @property browsePlugin
     * @type Ext.ux.file.BrowsePlugin
     */
    browsePlugin: null,
    
    // private config overrides
    iconCls: 'action_upload',
    scale: 'medium',
    iconAlign: 'top',
    multiple: false,
    
    /**
     * init this upload button
     */
    initComponent: function() {
        this.origHandler = this.handler;
        this.origScope = this.scope;
        this.origIconCls = this.iconCls;
        
        this.handler = this.onFileSelect;
        this.scope = this;
        
        this.browsePlugin = new Ext.ux.file.BrowsePlugin({
            multiple: this.multiple,
            allowedTypes: this.allowedTypes
        });
        
        this.plugins = this.plugins || [];
        this.plugins.push(this.browsePlugin);
        
        Tine.widgets.form.FileUploadButton.superclass.initComponent.call(this);
    },
    
    /**
     * called when a file got selected
     * 
     * @param {ux.BrowsePlugin} fileSelector
     * @param {Ext.EventObj} event
     */
    onFileSelect: function(fileSelector, event) {
        this.upload = new Ext.ux.file.Upload({
            fileSelector: fileSelector,
            uploadTempFileMethod: this.uploadTempFileMethod,
            url: this.uploadUrl
        });
        this.upload.on('uploadcomplete', this.onUploadComplete, this);
        this.upload.on('uploadfailure', this.onUploadFailure, this);
        // the failure is handled by onUploadFailure - no unhandled rejection of the promise of the upload
        this.upload.promise?.catch(() => {});
        
        this.setIconClass('x-btn-wait');
        this.upload.upload();
    },
    
    /**
     * called when the upload completed
     * 
     * @param {Ext.ux.file.Upload} upload
     * @param {Ext.ux.file.Upload.file} fileRecord
     */
    onUploadComplete: function(upload, fileRecord) {
        this.fileRecord = fileRecord;

        if (this.showFileName) {
            this.setText([fileRecord.get('name'), ' (', Tine.Tinebase.common.byteRenderer(fileRecord.get('size')), ')'].join(''));
            this.setIconClass('action_saveAndClose');
            // autowidth does not work
            this.setWidth(Ext.util.TextMetrics.measure(this.btnEl, this.text).width + 20);
        } else {
            this.setIconClass(this.origIconCls);
        }

        if (Ext.isFunction(this.origHandler)) {
            this.origHandler.apply(this.origScope, arguments);
        }
    },
    
    /**
     * called when the upload failed: the button can be used again, the user gets a message
     *
     * @param {Ext.ux.file.Upload} upload
     * @param {Ext.ux.file.Upload.file} fileRecord
     */
    onUploadFailure: function(upload, fileRecord) {
        this.setIconClass(this.origIconCls);
        Ext.MessageBox.alert(formatMessage('Upload Failed'),
            formatMessage('Error while uploading "{fileName}". Please try again later.', {fileName: fileRecord.get('name')}));
        this.fireEvent('uploadfailure', this, fileRecord);
    },

    getTempFileId: function() {
        return this.fileRecord ? this.fileRecord.get('tempFile').id : null;
    }
    
});

Ext.reg('tw.uploadbutton', Tine.widgets.form.FileUploadButton);
