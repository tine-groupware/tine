/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

Ext.ns('Tine.widgets.form');

/**
 * picker of exactly one subject: a user, a group, a role or anyone
 *
 * The type button chooses what the search combo searches (the types offered: config types); anyone and "myself" are
 * chosen in its menu.
 * - in a picker grid (Tine.widgets.account.PickerGridPanel, e.g. the grants of a container): fires "subjectselect" and
 *   is cleared again (clearOnSelect)
 * - as field of a form (FieldManager: a dynamic record with uiconfig subjectTypes): its value is the id of the subject,
 *   the type goes into the field of the record that holds it (typeField, no own control)
 *
 * a subject: {type: 'user'|'group'|'role'|'anyone', id, name, data, isMyself}
 */
Tine.widgets.form.SubjectPicker = Ext.extend(Ext.Container, {
    layout: 'column',
    cls: 'tw-subjectpicker',

    /**
     * @cfg {String[]|Object} types the types offered (user, group, role, anyone) - or a map type => the value stored
     *  for it in the type field, e.g. {user: 'Tinebase_Model_User', group: 'Tinebase_Model_Group'}
     */
    types: null,

    /**
     * @cfg {String} defaultType the type searched first
     */
    defaultType: 'user',

    /**
     * @cfg {Boolean} selectMyself a menu entry to choose the current user
     */
    selectMyself: false,

    /**
     * @cfg {Boolean} clearOnSelect clear the picker after a subject is chosen (picker grids)
     */
    clearOnSelect: false,

    /**
     * @cfg {String} typeField the field of the record of the form with the type of the subject
     */
    typeField: null,

    /**
     * @cfg {Boolean} showHidden search also disabled users
     */
    showHidden: false,

    /**
     * @cfg {Tine.Tinebase.data.Record} groupRecordClass what the group combo searches (lists of type group by default)
     */
    groupRecordClass: null,

    /**
     * @cfg {Tine.Tinebase.data.Record} roleRecordClass
     */
    roleRecordClass: null,

    // the interface of a form field (Ext.form.FormPanel.isField)
    isFormField: true,

    /**
     * @property {Object|null} subject the subject chosen
     */
    subject: null,

    initComponent() {
        this.typeValues = Ext.isArray(this.types) || !this.types
            ? Object.fromEntries((this.types || ['user', 'group', 'role', 'anyone']).map((type) => [type, type]))
            : { ...this.types };
        if (Tine.Tinebase.configManager.get('anyoneAccountDisabled')) {
            delete this.typeValues.anyone;
        }
        const searchTypes = ['user', 'group', 'role'].filter((type) => this.typeValues.hasOwnProperty(type));
        this.searchType = searchTypes.includes(this.defaultType) ? this.defaultType : searchTypes[0];

        this.groupRecordClass = this.groupRecordClass || Tine.Addressbook.Model.List;
        this.roleRecordClass = this.roleRecordClass || Tine.Tinebase.Model.Role;

        this.combos = {};
        searchTypes.forEach((type) => {
            const combo = this.createCombo(type);
            combo.setVisible(type === this.searchType);
            combo.on('select', (c, record) => this.onComboSelect(type, record));
            this.combos[type] = combo;
        });
        // anyone: no search, its name in place of the combo
        this.anyoneField = new Ext.form.TextField({
            hidden: true,
            readOnly: true,
            submitValue: false,
            value: i18n._('Anyone'),
        });

        this.typeButton = new Ext.Button({
            iconCls: this.getTypeIconCls(this.searchType),
            style: 'margin-right: 5px;',
            menu: new Ext.menu.Menu({ items: this.getTypeMenuItems() }),
        });
        this.comboPanel = new Ext.Panel({
            layout: 'hfit',
            border: false,
            columnWidth: 1,
            items: Object.values(this.combos).concat(this.anyoneField),
        });
        this.items = [this.typeButton, this.comboPanel];

        this.addEvents(
            /**
             * @event subjectselect
             * a subject was chosen
             * @param {Tine.widgets.form.SubjectPicker} this
             * @param {Object} subject
             */
            'subjectselect',
            'change',
            'select'
        );
        Tine.widgets.form.SubjectPicker.superclass.initComponent.call(this);
    },

    getTypeIconCls(type) {
        return { user: 'tinebase-accounttype-user', group: 'tinebase-accounttype-group',
            role: 'tinebase-accounttype-role', anyone: 'tinebase-accounttype-addanyone' }[type];
    },

    getTypeMenuItems() {
        const items = [];
        const add = (type, text, handler) => items.push({
            text, iconCls: this.getTypeIconCls(type), scope: this, handler,
        });
        if (this.combos.user) add('user', i18n._('Search User'), () => this.setSearchType('user'));
        if (this.combos.group) add('group', i18n._('Search Group'), () => this.setSearchType('group'));
        if (this.combos.role) add('role', i18n._('Search Role'), () => this.setSearchType('role'));
        if (this.typeValues.anyone) {
            add('anyone', i18n._('Add Anyone'), () => this.select({ type: 'anyone', id: 0, name: i18n._('Anyone') }));
        }
        if (this.selectMyself && this.typeValues.user) {
            add('user', i18n._('Add Myself'), () => {
                const currentUser = Tine.Tinebase.registry.get('currentAccount');
                this.select({ type: 'user', id: currentUser.accountId, name: currentUser.accountDisplayName,
                    data: currentUser, isMyself: true });
            });
        }
        return items;
    },

    /**
     * @param {String} type user, group or role
     * @return {Tine.Tinebase.widgets.form.RecordPickerComboBox}
     */
    createCombo(type) {
        // NOTE: the combo is part of this field, not a field of the form
        const config = { hidden: true, submitValue: false, validator: () => true, cls: `tw-subjectpicker-${type}` };
        if (type === 'user') {
            return new Tine.Addressbook.SearchCombo(Object.assign(config, {
                userOnly: true,
                emptyText: i18n._('Search for users...'),
                additionalFilters: this.showHidden ? [{ field: 'showDisabled', operator: 'equals', value: true }] : [],
            }));
        }
        if (type === 'group') {
            return new Tine.Tinebase.widgets.form.RecordPickerComboBox(Object.assign(config, {
                recordClass: this.groupRecordClass,
                recordProxy: this.groupRecordClass === Tine.Tinebase.Model.Group ? Tine.Tinebase.groupBackend : null,
                emptyText: i18n._('Search for groups...'),
                additionalFilters: this.groupRecordClass === Tine.Addressbook.Model.List
                    ? [{ field: 'type', operator: 'equals', value: 'group' }] : [],
            }));
        }
        return new Tine.Tinebase.widgets.form.RecordPickerComboBox(Object.assign(config, {
            recordClass: this.roleRecordClass,
            emptyText: i18n._('Search for roles...'),
        }));
    },

    /**
     * shows the combo of the type (and its icon)
     *
     * @param {String} type user, group, role or anyone
     * @param {Boolean} [focus=true] the combo gets the focus (the user chose the type)
     */
    setSearchType(type, focus = true) {
        this.searchType = type;
        Object.entries(this.combos).forEach(([t, combo]) => combo.setVisible(t === type));
        this.anyoneField.setVisible(type === 'anyone');
        this.typeButton.setIconClass(this.getTypeIconCls(type));
        this.comboPanel.doLayout();
        if (focus) {
            this.combos[type]?.focus(false, 50);
        }
    },

    /**
     * a record of a search combo was chosen
     *
     * @param {String} type
     * @param {Tine.Tinebase.data.Record|null} record null: the text typed
     */
    onComboSelect(type, record) {
        if (!record) return;
        const data = record.data;
        if (this.clearOnSelect) {
            this.keepFocus(this.combos[type]);
        }
        this.select({
            user: () => ({ type, id: data.account_id, name: data.n_fileas, data }),
            group: () => ({ type, id: data.group_id || data.id, name: data.name, data }),
            role: () => ({ type, id: data.id, name: data.name, data }),
        }[type]());
    },

    /**
     * the subject is chosen: the type into the record of the form, the events - cleared again in a picker grid
     *
     * @param {Object} subject
     */
    select(subject) {
        this.subject = subject;
        this.isChanged = true;
        if (this.typeField && this.getOwningRecord()) {
            this.getOwningRecord().set(this.typeField, this.typeValues[subject.type] ?? null);
        }
        this.fireEvent('subjectselect', this, subject);
        if (this.clearOnSelect) {
            this.clearValue();
            return;
        }
        this.showSubject();
        this.fireEvent('select', this, subject);
        this.fireEvent('change', this, subject.id);
    },

    /**
     * the search combo keeps the focus for the next subject: the click into its list blurred it for Ext (mimicBlur of
     * TriggerField, 10 ms after the mousedown), the element keeps the focus - a name typed then wouldn't open the list
     *
     * @param {Ext.form.ComboBox} combo
     */
    keepFocus(combo) {
        (() => {
            const dom = combo?.el?.dom;
            if (dom && !combo.isDestroyed && dom.ownerDocument.activeElement === dom && !combo.hasFocus) {
                combo.onFocus();
            }
        }).defer(50);
    },

    /**
     * shows the subject: its type and its name - without taking the focus (a form shows its record)
     */
    showSubject() {
        const subject = this.subject;
        if (!subject) return;
        this.setSearchType(subject.type, false);
        const combo = this.combos[subject.type];
        if (combo) {
            const name = subject.name || String(subject.id);
            combo.setRawValue(name);
            // NOTE: the name is no record of the store of the combo - on blur the combo shows its last selection
            combo.lastSelectionText = name;
        }
    },

    /**
     * @return {Tine.Tinebase.data.Record|null} the record of the edit dialog (form usage)
     */
    getOwningRecord() {
        if (!this.owningRecord) {
            this.owningRecord = this.findParentBy((c) => c instanceof Tine.widgets.dialog.EditDialog)?.record || null;
        }
        return this.owningRecord;
    },

    /**
     * the name of a subject of a (dynamic) record: user, group or role
     *
     * @param {Object|String} value data of the record or its id
     * @return {String}
     */
    getSubjectName(value) {
        if (!Ext.isObject(value)) return String(value ?? '');
        return value.accountDisplayName || value.n_fileas || value.name || value.id || '';
    },

    /**
     * the type of the subject from the type field of the record (form usage)
     *
     * @return {String|null}
     */
    getRecordType() {
        const stored = this.typeField ? this.getOwningRecord()?.get(this.typeField) : null;
        return Object.keys(this.typeValues).find((type) => this.typeValues[type] === stored) || null;
    },

    // the interface of a form field

    getName() {
        return this.name || this.id;
    },

    /**
     * @param {Object|String|null} value the subject of the record: its data (expanded) or its id
     */
    setValue(value) {
        const id = Ext.isObject(value) ? (value.accountId || value.id) : value;
        if (id === undefined || id === null || id === '') {
            this.subject = null;
            this.isChanged = false;
            Object.values(this.combos).forEach((combo) => combo.clearValue());
            return this;
        }
        const type = this.getRecordType() || this.subject?.type || this.searchType;
        this.subject = { type, id, name: this.getSubjectName(value), data: Ext.isObject(value) ? value : null };
        this.isChanged = false;
        if (this.rendered) {
            this.showSubject();
        } else {
            this.on('afterrender', this.showSubject, this, { single: true });
        }
        return this;
    },

    getValue() {
        return this.subject?.id ?? null;
    },

    getRawValue() {
        return this.subject?.name ?? '';
    },

    clearValue() {
        this.subject = null;
        Object.values(this.combos).forEach((combo) => {
            combo.clearValue();
            // NOTE: the same text again (e.g. the next user of the same name) would show the list of the last query
            //       only, which may be gone - it is searched again
            combo.lastQuery = null;
        });
        this.anyoneField.setVisible(false);
        if (this.searchType === 'anyone') {
            this.setSearchType(Object.keys(this.combos)[0]);
        }
    },

    reset() {
        this.clearValue();
    },

    /**
     * the type of the subject of the record may come after its value (the record of the dialog)
     */
    checkState(editDialog, record) {
        this.owningRecord = record;
        const type = this.getRecordType();
        if (this.subject && type && type !== this.subject.type) {
            this.subject.type = type;
            this.showSubject();
        }
    },

    setReadOnly(readOnly) {
        this.readOnly = readOnly;
        this.typeButton.setDisabled(readOnly);
        Object.values(this.combos).forEach((combo) => combo.setReadOnly(readOnly));
    },

    focus() {
        this.combos[this.searchType]?.focus();
    },

    isValid() {
        return this.allowBlank !== false || !!this.subject;
    },

    validate() {
        return this.isValid();
    },

    isDirty() {
        return !!this.isChanged;
    },

    markInvalid(msg) {
        this.combos[this.searchType]?.markInvalid(msg);
    },

    clearInvalid() {
        Object.values(this.combos).forEach((combo) => combo.clearInvalid());
    },
});

Ext.reg('tw-subjectpicker', Tine.widgets.form.SubjectPicker);
