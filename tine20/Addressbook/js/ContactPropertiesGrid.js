/*
 * Tine 2.0
 *
 * @package     Addressbook
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2023 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 *
 * @param config {Object}
 *  config.fields {Collection} of recordClass fields
 *  config.recordClass {Tine.Tinebase.data.Record}
 * @returns {Ext.grid.PropertyGrid}
 */
export default (config) => {
    const app = Tine.Tinebase.appMgr.get(config.recordClass.getMeta('appName'));

    let editDialog;

    const fieldManager = _.bind(
        Tine.widgets.form.FieldManager.get,
        Tine.widgets.form.FieldManager,
        app.appName,
        config.recordClass,
        _,
        Tine.widgets.form.FieldManager.CATEGORY_PROPERTYGRID
    );

    config.propertyNames = {};
    config.customEditors = {};
    config.customRenderers = {};
    config.fields.forEach((field, idx) => {
        if (field?.specialType === 'Addressbook_Model_ContactProperties_Url') {
            field.type = 'url';
        }
        
        const editor = fieldManager(field.fieldName, {
            selectOnFocus:true,
            expandOnFocus:true,
            cls: `x-grid-editor-${field.fieldName}`,
            type: field.type,
        });
        const name = `${_.padStart( String(idx), 3, '0')}_${field.fieldName}`;
        config.propertyNames[name] = editor.fieldLabel;
        config.customEditors[name] = new Ext.grid.GridEditor(Ext.create(editor));

        const renderer = Tine.widgets.grid.RendererManager.get(app.appName, config.recordClass, field.fieldName, Tine.widgets.grid.RendererManager.CATEGORY_GRIDPANEL);
        config.customRenderers[name] =  (value, metaData, record) => {
            // the preferred e-mail is marked at the end of its value (DefaultRecordPlugin below)
            const result = renderer(value, metaData, record);

            if (editDialog.useMultiple) {
                const fieldName = record.get('name').replace(/^\d{3}_/, '');
                const multiData = _.find(editDialog.interRecord.multiData, { name: fieldName });
                if (multiData?.equalValues === false) {
                    metaData.css += 'tinebase-editmultipledialog-noneedit ';
                }
            }

            return result;
        }
    });

    // config.isValid = function() {
    //     let valid = true;
    //     const values = this.getSource();
    //     _.forEach(config.customEditors, (gridEditor, name) => {
    //         const field = gridEditor.field;
    //         field.setValue(values[name]);
    //         if (!field.validate()) {
    //             valid = false;
    //             // mark row invalid somehow!
    //             return false;
    //         }
    //     });
    //     return valid;
    // };
    //
    // /* needed for isFormField cycle */
    // config.isFormField = true;
    // config.markInvalid = Ext.form.Field.prototype.markInvalid;
    // config.clearInvalid = Ext.form.Field.prototype.clearInvalid;
    // config.getMessageHandler = Ext.form.Field.prototype.getMessageHandler;
    // config.getName = Ext.form.Field.prototype.getName;
    // config.getValue = Ext.emptyFn;
    // config.setValue = Ext.emptyFn;
    // config.validate = function() { return this.isValid(); };

    // the preferred e-mail and the preferred phone number look like the default record of other grids: the name in bold,
    // a star and the label at the end of the value (DefaultRecordPlugin). Each is a field of the contact that names one
    // of the rows (preferred_email, preferred_phone), set with the menu of the row
    const fieldNameOf = (record) => String(record?.get('name') ?? '').replace(/^\d{3}_/, '');
    const getEditDialog = () => editDialog || propertyGrid.findParentBy((c) => c instanceof Tine.widgets.dialog.EditDialog);
    const fieldsOf = (specialType) => _.filter(config.recordClass.getModelConfiguration().fields,
        (field) => field?.specialType === specialType && !field.disabled).map((field) => field.fieldName);
    const isPhoneField = (fieldName) => fieldsOf('Addressbook_Model_ContactProperties_Phone').includes(fieldName);
    const preferredFieldOf = (fieldName) => {
        if (fieldsOf('Addressbook_Model_ContactProperties_Email').includes(fieldName)) return 'preferred_email';
        return isPhoneField(fieldName) ? 'preferred_phone' : null;
    };
    const defaultRecordPlugin = Ext.ComponentMgr.createPlugin({
        ptype: 'tb-grid-default-record',
        label: app.i18n._('Preferred'),
        autoDefault: false,
        isDefaultFn: (record) => {
            const preferredField = preferredFieldOf(fieldNameOf(record));
            return !!record.get('value') && !!preferredField && getEditDialog()?.record.get(preferredField) === fieldNameOf(record);
        },
        canBeDefaultFn: (record) => !!record.get('value') && !!preferredFieldOf(fieldNameOf(record)),
        setDefaultFn: (record) => {
            getEditDialog().record.set(preferredFieldOf(fieldNameOf(record)), fieldNameOf(record));
        }
    });

    const propertyGrid = new Ext.grid.PropertyGrid(Object.assign({
        border: false,
        hideHeaders: true,
        plugins: [defaultRecordPlugin],
        storeConfig: {
            isEditableValue: () => {
                return true
            },
        },
    }, config));

    propertyGrid.afterIsRendered().then(() => {
        editDialog = propertyGrid.findParentBy(function (c) {
            return c instanceof Tine.widgets.dialog.EditDialog
        });
        editDialog.on('load', onRecordLoad);
        editDialog.on('recordUpdate', onRecordUpdate);
        // the menu of an e-mail or a phone number with a value: right click on its name or value, click on its name, and
        // a click on its value instead of the editor (the menu has "Edit")
        propertyGrid.on('cellmousedown', (grid, row, col) => {
            menuOnClick = col === 1 && hasMenu(propertyGrid.store.getAt(row));
        });
        propertyGrid.on('beforeedit', () => {
            const cancel = menuOnClick;
            menuOnClick = false;
            return !cancel;
        });
        propertyGrid.on('cellclick', (grid, row, col, e) => {
            menuOnClick = false;
            showMenu(row, e);
        });
        propertyGrid.on('rowcontextmenu', (grid, row, e) => {
            e.stopEvent();
            showMenu(row, e);
        });

        editDialog.on('multipleRecordUpdate', onMultipleRecordUpdate);

        // NOTE: in case we are rendered after record was load
        onRecordLoad(editDialog, editDialog.record);
    });

    const onRecordLoad = (editDialog, record) => {
        let recordGrants = _.get(record, record.constructor.getMeta('grantsPath'));
        if (record.phantom) recordGrants = record?.json?.container_id?.account_grants ?? record?.json?.account_grants;

        propertyGrid.setSource(config.fields.reduce((source, field, idx) => {
            const requiredGrants = field.requiredGrants; // NOTE: at the moment this means rw!
            if (! requiredGrants
                || recordGrants?.adminGrant
                || requiredGrants?.some((requiredGrant) => { return recordGrants?.[requiredGrant] })
            ) {
                const name = `${_.padStart(String(idx), 3, '0')}_${field.fieldName}`;
                source[name] = record.get(field.fieldName);
            }
            return source;
        }, {}));
    };

    const onRecordUpdate = (editDialog, record) => {
        _.forEach(propertyGrid.getSource(), (value, name) => {
            const fieldName = name.replace(/^\d{3}_/, '');
            record.set(fieldName, value);
        });
    };

    const onMultipleRecordUpdate = (p, changes) => {
        // if currentValue differs from startValue add to changes
        _.forEach(propertyGrid.getSource(), (value, name) => {
            const fieldName = name.replace(/^\d{3}_/, '');
            const multiData = _.find(p.interRecord.multiData, { name: fieldName });
            if (multiData && multiData.startValue != value) {
                changes.push({name: fieldName, value});
            }
        });
    };

    let menuOnClick = false;
    const hasMenu = (record) => !!record?.get('value') && !!preferredFieldOf(fieldNameOf(record));

    const showMenu = (row, e) => {
        const record = propertyGrid.store.getAt(row);
        if (!hasMenu(record)) return;
        const value = String(record.get('value'));
        const readOnly = !!getEditDialog()?.readOnly;
        const fieldName = fieldNameOf(record);
        const isPhone = isPhoneField(fieldName);

        const items = [new Ext.Action({
            text: isPhone ? app.i18n._('Set as preferred Phone') : app.i18n._('Set as preferred E-Mail'),
            iconCls: 'action_default_record',
            disabled: readOnly || defaultRecordPlugin.isDefault(record),
            handler: () => defaultRecordPlugin.setDefault(record),
        })];
        if (isPhone) {
            items.push(new Ext.Action({
                text: app.i18n._('Call'),
                iconCls: 'action_call_phone',
                handler: () => {
                    // the normalized number as the tel: links of the phone renderer - not for a number changed in the
                    // dialog (normalized when saved)
                    const contact = getEditDialog()?.record;
                    const normalized = contact?.get(fieldName) === record.get('value')
                        ? contact?.get(`${fieldName}_normalized`) : null;
                    const link = document.createElement('a');
                    link.href = `tel:${normalized || value.replace(/\s+/g, '')}`;
                    link.click();
                },
            }));
        } else if (Tine.Tinebase.appMgr.isEnabled('Felamimail')) {
            items.push(new Ext.Action({
                text: i18n._('Compose Message To'),
                iconCls: 'action_composeEmail',
                handler: () => {
                    const defaults = Tine.Felamimail.Model.Message.getDefaultData();
                    defaults.to = [value];
                    Tine.Felamimail.MessageEditDialog.openWindow({
                        record: new Tine.Felamimail.Model.Message(defaults, 0)
                    });
                },
            }));
        }
        items.push(new Ext.Action({
            text: i18n._('Copy to Clipboard'),
            iconCls: 'action_copy',
            handler: async () => {
                await navigator.clipboard.writeText(value);
                Ext.ux.Notification.show(i18n._('Copied to clipboard'),
                    window.formatMessage('"{value}" was copied to clipboard', {value}));
            },
        }), new Ext.Action({
            text: i18n._('Edit'),
            iconCls: 'action_edit',
            hidden: readOnly,
            handler: () => propertyGrid.startEditing(row, 1),
        }));

        const menu = new Ext.menu.Menu({items});
        // NOTE: deferred - the handler of the clicked item runs after the hide
        menu.on('hide', () => menu.destroy.defer(100, menu));
        menu.showAt(e.getXY());
    };

    return propertyGrid;
}
