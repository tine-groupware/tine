/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2021 Metaways Infosystems GmbH (http://www.metaways.de)
 */

import './AbstractEditDialog';
import DDSortPlugin from 'ux/grid/DDSortPlugin';
import AbstractMixin from "../Model/Document/AbstractMixin";
import { getAutoRanges, hasSubPositions, renumber, standardNumbers } from './numbering';
import { isActivePosition } from './active';
import { confirmPriceTypeOfProduct } from './priceTypeOfProduct';

const AbstractGridPanel = Ext.extend(Tine.widgets.grid.QuickaddGridPanel, {
    autoHeight: true,
    quickaddMode: 'sorted',
    autoExpandColumn: 'title',
    quickaddMandatory: 'title',
    clicksToEdit: 1,

    allowCreateNew: true,
    enableBbar: true,
    disableResponsiveLayout: false,

    // tags are changed locally and saved with the document, also in booked documents
    enableTagsMenu: true,
    tagsWritableIfReadOnly: true,
    // rows are tinted with the colors of their tags
    tagsRowTint: true,

    ddSortCol: 'sorting',
    sortInc: 10000,
    isFormField: true,
    // context of the user manual e.g. /Sales/EditDialog/Document_Offer/Positions
    canonicalName: 'Positions',
    /**
     * @cfg {Boolean} editDiscountPercentage the column of the discount percentage is edited inline as well
     */
    editDiscountPercentage: true,

    initComponent() {
        this.app = Tine.Tinebase.appMgr.get('Sales');
        this.recordClass = Tine.Tinebase.data.RecordMgr.get(this.recordClass);

        this.store = new Ext.data.GroupingStore({
            // groupField: 'grouping',
            reader: new Ext.data.JsonReader({}, this.recordClass),
            sortInfo: {
                field: 'sorting',
                direction: 'ASC'
            }
        });
        this.store.addSorted = this.store.addSorted.createSequence((pos) => { this.lastAddPos = pos });

        this.view = new Ext.grid.GroupingView({
            emptyGroupText: this.app.i18n._('Generic'),
            // forceFit: true,
            showGroupName: false,
            // enableNoGroups: false,
            enableGroupingMenu: false,
            hideGroupedColumn: true,
            // the description in the title cell is markdown: a click into its formatted text (e.g. an item of a nested
            // list) is deeper in the cell than the default 4 levels
            cellSelectorDepth: 12,
            // inactive positions are shown dimmed (also without the feature documentPositionActive, see ./active.js)
            getRowClass: (record) => isActivePosition(record) ? '' : 'sales-document-position-inactive'
        });
        // the responsive layout sets the visibility of the columns again (by their level or by the saved state of the
        // layout - also one saved while the column active was hidden): the column active is always shown, but in the
        // one column layout
        this.view.on('responsivemodeapplied', (view, mode) => {
            if (mode.name !== 'oneColumn') this.keepActiveColumnFirst();
        });

        // skip defaults
        this.quickaddRecord = new this.recordClass({ grouping: '', sorting: this.sortInc }, Ext.id());

        this.on('beforeedit', this.onBeforeEditPosition, this);
        this.on('afteredit', this.onAfterEditPosition, this);
        // a double click opens the position dialog instead of the (delayed) inline editor
        this.on('celldblclick', this.cancelDelayedEditing, this);
        this.on('destroy', () => {
            this.cancelDelayedEditing();
            this.descriptionEditor?.destroy();
        });
        this.on('update', this.onUpdatePosition, this);
        this.on('beforeupdaterecord', this.onBeforeUpdatePosition, this);
        // ids of positions whose number was removed in this dialog (see hasNoNumber)
        this.noNumberIds = new Set();
        this.on('beforeaddrecord', this.onNewProduct, this);
        // inactive positions can't be edited, also not in the position dialog
        this.on('beforeeditrecord', (r) => { return r !== this.quickaddRecord && isActivePosition(r)}, this);
        this.on('beforeremoverecord', this.onBeforeRemovePosition, this);
        this.on('beforecontextmenu', (grid, row) => { const r = this.store.getAt(row); return r !== this.quickaddRecord}, this);

        this.store.on('add', this.checkGroupingState, this, { buffer: 100 });
        this.store.on('update', this.checkGroupingState, this, { buffer: 100 });
        this.store.on('remove', this.checkGroupingState, this, { buffer: 100 });

        // NOTE: delayed - the view removes the row of the record after us (its listener comes later): a refresh before
        //       that removed the row of the next record too. And a position replaced by its version of the position
        //       dialog (removed and inserted again, see onEditDialogRecordUpdate) is in the store again then
        this.store.on('remove', this.onRemovePosition, this, { delay: 1 });

        this.enableDragDrop = true;
        this.ddGroup = this.recordClass.getRecordName();
        this.plugins = [new DDSortPlugin({
            ddSortCol: this.ddSortCol,
            onAfterSort: this.onAfterManualSort.createDelegate(this)
        })];

        this.editDialogConfig = this.editDialogConfig || {};
        Object.assign(this.editDialogConfig, {
            mode: 'local',
            fieldsToExclude: ['document_id']
        });

        this.stateId = this.recordClass.getMeta('appName') + '-' + this.recordClass.getMeta('recordName') + '-EditDialogGridPanel';
        // the columns of the totals per price type of the document (see setDocumentPriceType) are a part of the state
        // NOTE: events, not getState / applyState - main overrides them in another place of this object
        this.priceTypeColumnsState = {};
        this.on('staterestore', (grid, state) => {
            this.priceTypeColumnsState = Object.assign({}, state?.priceTypeColumnsState);
        });
        this.on('beforestatesave', (grid, state) => {
            if (this.documentPriceType) {
                this.priceTypeColumnsState[this.documentPriceType] = this.getPriceTypeColumnsState();
            }
            state.priceTypeColumnsState = this.priceTypeColumnsState;
        });

        // back to the standard numbering (1, 2, 3 ... per group), e.g. after numbering by hand
        this.contextMenuItems = (this.contextMenuItems || []).concat(new Ext.Action({
            text: this.app.i18n._('Renumber Positions'),
            iconCls: 'action_edit',
            handler: () => {
                this.applyNumbering();
                this.getView().refresh();
                this.fireEvent('change', this);
            }
        }));
        const result = AbstractGridPanel.superclass.initComponent.call(this);
        // NOTE: after the quickadd grid, it sets its own cls (the product icon of the product column, Sales.scss)
        this.addClass('sales-document-positiongrid');

        // tab in the title goes to the description first (onTitleEditorKey)
        const sm = this.getSelectionModel();
        const onEditorKey = sm.onEditorKey;
        sm.onEditorKey = (field, e) => {
            if (!this.onTitleEditorKey(field, e)) onEditorKey.call(sm, field, e);
        };
        return result;
    },

    // quickadd
    onNewProduct(position, grid) {
        _.defer(async () => {
            this.store.suspendEvents();
            // copy product properties to position
            let productData = position.get('title');
            const lang = this.lang || this.editDialog?.getForm?.()?.findField('document_language').getValue();

            if (_.isString(productData)) {
                // manual position (quickadd) or position created in the edit dialog: keep what was entered there
                if (position.isProductType()) {
                    position.setManualProductDefaults(null, await this.getDefaultUnit(), this.getDebitorPriceType())
                }

            } else {
                // product position
                position.setFromProduct(productData, lang, this.editDialog.record.getData());
            }

            const vatProcedure = this.editDialog?.getForm?.()?.findField('vat_procedure').getValue();
            if (vatProcedure && vatProcedure !== 'standard') {
                position.set('sales_tax_rate', 0);
            }

            position.setId(Tine.Tinebase.data.Record.generateUID());
            if (!position.get('grouping')) {
                position.set('grouping', this.quickaddRecord.get('grouping'));
            }

            // unfold subproducts
            const positions = [position];
            if (productData.unfold_type) {
                if (productData.unfold_type === 'SET') {
                    position.set('unit', null);
                    position.set('quantity', null);
                    position.clearPrice();
                }
                // Note: subprductMapping / subproducts are not resolved in search -> fetch it
                productData = await Tine.Sales.getProduct(productData.id);
                position.set('product_id', productData)
                _.forEach(productData.subproducts, (subproductMapping, idx) => {
                    const subposition = new this.recordClass({}, Tine.Tinebase.data.Record.generateUID());
                    // NOTE: need to create record to do conversions (string -> int) here!
                    const product = Tine.Tinebase.data.Record.setFromJson(subproductMapping.product_id, Tine.Sales.Model.Product);
                    subposition.setFromProduct(product.data, lang, this.editDialog.record.getData());
                    subposition.set('quantity', subproductMapping.quantity);
                    subposition.computePrice();
                    subposition.set('parent_id', position.id);
                    // NOTE: sorting of subproductmapping sorts inside subpositions only (atm)
                    subposition.set('sorting', position.get('sorting') ? position.get('sorting') + 100 * idx : null);
                    // @TODO where to store shortcut?
                    // @TODO where to start unfold_type? do we need to remember?
                    if (productData.unfold_type === 'BUNDLE') {
                        subposition.clearPrice();
                    }
                    if (!subposition.get('grouping')) {
                        subposition.set('grouping', position.get('grouping'));
                    }
                    positions.push(subposition);
                });
            }

            // NOTE: the unit of a position is a record, products still have a keyfield unit (e.g. 'PIECE') which
            //       setFromProduct copies - no valid unit of a position (record with id = PIECE not found)
            const defaultUnit = await this.getDefaultUnit();
            positions.forEach((pos) => {
                if (pos.get('unit') && !Ext.isObject(pos.get('unit'))) {
                    pos.set('unit', defaultUnit);
                }
            });

            // the price type of the product doesn't fit the one of the debitor: ask whether to convert the prices
            if (!_.isString(productData)) {
                await confirmPriceTypeOfProduct(this.app, positions, this.getDebitorPriceType(),
                    this.editDialog?.getForm?.()?.findField('vat_procedure')?.getValue());
            }

            // add sorted positions
            // shall we ignore sorting of own group?
            const unsorted = _.reduce(positions, (unsorted, pos) => {
                if (pos.get('sorting')) {
                    this.store.addSorted(pos);
                    return unsorted;
                }
                return unsorted.concat(pos);
            }, []);


            const grouped = _.groupBy(unsorted, 'data.grouping');

            // sort in own group
            const ownGroup = _.get(grouped, this.quickaddRecord.get('grouping'), []);
            if (ownGroup.length) {
                // @TODO applySorting is wrong here as we e.g. can append
                // -> use only if not last!
                this.applySorting(ownGroup, this.quickaddRecord, 'above');
                ownGroup.forEach((r) => { this.store.addSorted(r) });
            }

            // append remaining groups
            _.forEach(grouped, (poss, grp) => {
                if (grp !== this.quickaddRecord.get('grouping')) {
                    const last = this.store.data.items.filter((r) => { return r !== this.quickaddRecord && r.get('grouping') == grp })
                        .sort((r) => { return r.get('sorting') })
                        .pop();
                    const sorting = _.get(last, 'data.sorting', 0);
                    _.forEach(poss, (pos, idx) => {
                        pos.set('sorting', sorting + (idx+1)* this.sortInc);
                        this.store.addSorted(pos);
                    });
                }
            });

            this.applySorting([this.quickaddRecord], this.lastAddPos, 'below');

            this.store.resumeEvents();
            this.store.applySort();
            this.checkGroupingState();
            _.defer(() => {
                this.getView().refresh();
                // the next position: the focus goes back to the add row (fluent add, like the quickadd grid does)
                // NOTE: the title editor of the new position took the focus here - the next title typed went into it
                // NOTE: after the refresh: it moves the fields of the add row into the new row, deferred (renderer of
                //       Ext.ux.grid.QuickaddGridPanel) - moving the focused field blurs it. With a fixed delay the
                //       focus got lost on a slow machine
                _.defer(() => {
                    if (!this.isDestroyed) this.getProductPicker().focus();
                });
            });

            let row = this.store.indexOf(position);
            this.selModel.selectRow(row);

            positions.forEach((pos) => { pos.commit() });
            this.applyAutoNumbering();

            this.onAfterEditPosition({record: position}); // manual position from purchasing invoice
            position.commit();
        });
        return false;
    },

    getDefaultUnit() {
        return this.recordClass.getDefaultUnit();
    },

    onAfterManualSort(moved) {
        this.applyAutoNumbering(_.map(moved, 'id'));
    },

    applySorting: DDSortPlugin.prototype.applySorting,

    /**
     * the positions for the numbering (./numbering.js) in their order
     */
    getNumberingPositions() {
        return this.store.data.items.filter((pos) => pos !== this.quickaddRecord).map((pos) => ({
            id: pos.id,
            pos_number: pos.get('pos_number'),
            grouping: pos.get('grouping'),
            parent_id: pos.get('parent_id'),
            noNumber: this.hasNoNumber(pos)
        }));
    },

    /**
     * the number of the position was removed on purpose (e.g. a heading entered as normal position): it stays empty and
     * isn't counted (./numbering.js) - an empty number of a saved position (positions are numbered when they are added)
     * or a number removed in this dialog. A new position without number gets one.
     */
    hasNoNumber(pos) {
        const number = pos.get('pos_number');
        const empty = [null, undefined].indexOf(number) >= 0 || String(number).trim() === '';
        return empty && (this.noNumberIds.has(pos.id) || !!pos.get('creation_time'));
    },

    /**
     * the number of a position was edited (inline or in the position dialog): empty = removed on purpose
     */
    onPosNumberEdited(id, number) {
        const empty = [null, undefined].indexOf(number) >= 0 || String(number).trim() === '';
        this.noNumberIds[empty ? 'add' : 'delete'](id);
    },

    // position dialog: the updated position replaces the one in the grid
    onBeforeUpdatePosition(updatedPosition) {
        const position = this.store.getById(updatedPosition.id);
        if (position && String(position.get('pos_number') ?? '') !== String(updatedPosition.get('pos_number') ?? '')) {
            this.onPosNumberEdited(updatedPosition.id, updatedPosition.get('pos_number'));
        }
    },

    /**
     * standard numbering of all positions ("Renumber Positions")
     */
    applyNumbering() {
        standardNumbers(this.getNumberingPositions()).forEach((number, id) => {
            this.store.getById(id).data.pos_number = number;
        });
        this.autoRanges = getAutoRanges(this.getNumberingPositions());
    },

    /**
     * numbers after positions were added, moved or removed: ranges numbered 1, 2, 3, ... are renumbered, own numbers
     * (e.g. of a partial follow-up document or edited by hand) stay - see ./numbering.js
     */
    applyAutoNumbering(movedIds = []) {
        renumber(this.getNumberingPositions(), this.autoRanges || new Set(), new Set(movedIds)).forEach((number, id) => {
            this.store.getById(id).data.pos_number = number;
        });
        this.autoRanges = getAutoRanges(this.getNumberingPositions());
    },

    // checks and applies if grid is grouped
    // grouping and sorting are data driven (see checkGroupingState) - don't let (per responsive mode) grid state interfere
    getState: function() {
        return _.omit(AbstractGridPanel.superclass.getState.apply(this, arguments), ['group', 'sort']);
    },

    // the saved state of the grid (columns, order) has no column active yet (feature switched on later), or it was
    // moved: it is always the first column
    applyState: function(state, ...args) {
        this.applyingState = true;
        try {
            AbstractGridPanel.superclass.applyState.call(this, _.omit(state, ['group', 'sort']), ...args);
        } finally {
            this.applyingState = false;
        }
        if (this.store) this.checkGroupingState();
        this.keepActiveColumnFirst();
    },

    checkGroupingState: function() {
        // grouping might get lost when grp record is removed/reinserted on update
        this.store.groupBy(this.store.data.items.filter((r) => { return !!r.get('grouping') }).length ? 'grouping' : '');
        this.store.applySort();
    },

    onBeforeEditPosition(e) {
        // all positions can be (de)activated (the switch of the field active, see Tine.widgets.grid.booleanControl),
        // also headings and texts
        if (e.field === 'active') {
            return;
        }

        // inactive positions can't be edited (only activated again)
        if (!isActivePosition(e.record)) {
            e.cancel = true;
            return;
        }

        // the number can be edited in all positions
        if (e.field === 'pos_number') {
            return;
        }

        if (!e.record.isProductType() && ['title'].concat(e.record.get('type') === 'TEXT' ? 'description' : []).indexOf(e.field) < 0 ) {
            e.cancel = true;
        }

        if (e.record.isProductType() && ['title', 'description', 'quantity', 'unit'].indexOf(e.field) < 0
            // @FIXME product BUNDLE detection
            && e.record.get('parent_id') && this.store.getById(e.record.get('parent_id')).get('gross_price')) {
            e.cancel = true;
        }

        if (e.record.isProductType() && ['title', 'description'].indexOf(e.field) < 0
            // @FIXME product SET detection
            // NOTE: a position without number has no sub positions by number - an empty number matched all numbers with a
            //       dot (e.g. a heading changed to a product could not be edited inline)
            && !e.record.get('gross_price') && hasSubPositions(this.getNumberingPositions(), e.record.id)) {
            e.cancel = true;
        }

        // the discount columns edit the amount / the percentage - the one of the discount type if only one of them is
        // shown; a % / currency symbol typed switches the type (see Tine.widgets.form.DiscountField.stripSuffix)
        // NOTE: not in grids without the editor of the percentage (purchase invoice): the field sets the type itself there
        if (!e.cancel && this.editDiscountPercentage && ['position_discount_sum', 'position_discount_percentage'].indexOf(e.field) >= 0) {
            const field = this.colModel.getCellEditor(e.column, e.row)?.field;
            if (field) {
                field.editMode = this.isDiscountColumnShown('SUM') && this.isDiscountColumnShown('PERCENTAGE') ?
                    (e.field === 'position_discount_sum' ? 'SUM' : 'PERCENTAGE') : this.getDiscountType(e.record);
            }
        }
    },

    /**
     * @param {Tine.Tinebase.data.Record} position
     * @return {String} SUM / PERCENTAGE
     */
    getDiscountType(position) {
        return position.get('position_discount_type') === 'PERCENTAGE' ? 'PERCENTAGE' : 'SUM';
    },

    /**
     * @param {String} kind SUM (the column of the amount: Rabatt) / PERCENTAGE
     * @return {Boolean}
     */
    isDiscountColumnShown(kind) {
        const idx = this.colModel.findColumnIndex(kind === 'SUM' ? 'position_discount_sum' : 'position_discount_percentage');
        return idx >= 0 && !this.colModel.isHidden(idx);
    },

    /**
     * a discount column was edited: the value is of the kind typed (a symbol) or shown (see onBeforeEditPosition) - it
     * is the discount type now. The amount of a percentage discount is computed by computePrice.
     *
     * @param {Object} e afteredit event
     */
    onDiscountEdited(e) {
        const position = e.record;
        const value = e.value || 0;
        const kind = this.colModel.getCellEditor(e.column, e.row)?.field?.getKind?.();
        if (kind) {
            position.set('position_discount_type', kind);
        }
        if (this.getDiscountType(position) === 'PERCENTAGE') {
            position.set('position_discount_percentage', value);
        } else {
            position.set('position_discount_sum', value);
            const price = position.get('position_price') || 0;
            position.set('position_discount_percentage', price ? position.constructor.toFixed(value / price * 100) : 0);
        }
    },

    // NOTE: clicksToEdit 1 starts the editor with the first click - the second click of a double click then lands in
    //       the editor and the position dialog (celldblclick) doesn't open. so the editor is started delayed and a
    //       double click cancels it
    editDelay: 300,

    onCellDblClick(grid, row, col, e) {
        // NOTE: Ext.EventObject is reused, remember the clicked element (title or description) now
        // NOTE: the description is markdown, the target can be an element of its formatted text
        const description = e?.getTarget?.('.sales-document-positiongrid-description', 10);
        this.cancelDelayedEditing();
        this.delayedEditing = setTimeout(() => {
            this.delayedEditing = null;
            if (description) {
                this.startDescriptionEditing(row, description);
            } else {
                this.startEditing(row, col);
            }
        }, this.editDelay);
    },

    cancelDelayedEditing() {
        clearTimeout(this.delayedEditing);
        this.delayedEditing = null;
    },

    /**
     * the edit event of the description of a position, null if it can't be edited - same rules as for the cell
     * editors (read only grid, position type, ...)
     */
    getDescriptionEditEvent(row) {
        const record = this.store.getAt(row);
        if (!record) return null;
        const e = {
            grid: this,
            record,
            field: 'description',
            value: record.get('description'),
            row,
            column: this.colModel.findColumnIndex('title'),
            cancel: false
        };
        return this.fireEvent('beforeedit', e) === false || e.cancel ? null : e;
    },

    /**
     * the description is shown below the title in the title cell - it gets an own textarea editor on top of it
     * (enter: new line, ctrl/cmd + enter or leaving the field: done, esc: cancel, tab: the next / previous cell)
     *
     * @param {Number} row
     * @param {HTMLElement} el the description, default: the one of the row (also an empty one, hidden then)
     * @return {Boolean} the editor was started
     */
    startDescriptionEditing(row, el) {
        const e = this.getDescriptionEditEvent(row);
        el = el || this.getView().getCell(row, e?.column)?.querySelector('.sales-document-positiongrid-description');
        if (!e || !el) return false;

        this.stopEditing();
        // an empty description is hidden: shown while it is edited (see hide of the editor)
        Ext.fly(el).removeClass('sales-document-positiongrid-description-empty');
        const editor = this.getDescriptionEditor();
        editor.editingRecord = e.record;
        editor.editingEvent = e;
        editor.startEdit(el, e.record.get('description') || '');
        // NOTE: autosize is fired only for a new height - the (empty) description of this row needs it as well
        editor.field.lastHeight = null;
        editor.field.autoSize();
        return true;
    },

    /**
     * tab order of a position: title -> description -> next cell (shift + tab: the other way round), also if the
     * position has no description yet - so a description is entered without the position dialog
     *
     * @return {Boolean} handled (the description editor was started)
     */
    onTitleEditorKey(field, e) {
        const ed = this.activeEditor;
        const titleCol = this.colModel.findColumnIndex('title');
        if (e.getKey() !== e.TAB || !ed) return false;

        const sm = this.getSelectionModel();
        let row = null;
        if (!e.shiftKey && ed.col === titleCol) {
            row = ed.row;
        } else if (e.shiftKey) {
            // the previous cell is the title: its description comes before
            const prev = this.walkCells(ed.row, ed.col - 1, -1, sm.acceptsNav, sm);
            row = prev && prev[1] === titleCol ? prev[0] : null;
        }
        if (row === null || !this.getDescriptionEditEvent(row)) return false;

        e.stopEvent();
        ed.completeEdit();
        return this.startDescriptionEditing(row);
    },

    onDescriptionEditorKey(editor, e) {
        if (e.getKey() !== e.TAB) return;
        e.stopEvent();
        const row = editor.editingEvent.row;
        const titleCol = editor.editingEvent.column;
        editor.completeEdit();
        if (e.shiftKey) {
            this.startEditing(row, titleCol);
        } else {
            const sm = this.getSelectionModel();
            const next = this.walkCells(row, titleCol + 1, 1, sm.acceptsNav, sm);
            if (next) this.startEditing(next[0], next[1]);
        }
    },

    getDescriptionEditor() {
        if (!this.descriptionEditor) {
            // as high as its text, no extra line - at least one line (line-height + padding + border, see Sales.scss):
            // the editor of an empty description (tab in the title) was 3px high otherwise
            const field = new Ext.form.TextArea({ grow: true, growMin: 16, growMax: 600, growAppend: '' });
            const editor = this.descriptionEditor = new Ext.Editor(field, {
                autoSize: 'width',
                // on top of the description (below the title), not centered on it
                alignment: 'tl-tl',
                ignoreNoChange: true,
                shadow: false,
                cls: 'sales-document-positiongrid-description-editor',
                parentEl: this.getView().getEditorParent(),
                listeners: {
                    scope: this,
                    complete: (editor, value, startValue) => {
                        const record = editor.editingRecord;
                        record.set('description', value);
                        this.fireEvent('afteredit', Object.assign(editor.editingEvent, { value, originalValue: startValue }));
                    },
                    // saved, unchanged or cancelled
                    hide: (editor) => {
                        editor.boundEl?.setStyle('min-height', '');
                        if (!editor.editingRecord?.get('description')) {
                            editor.boundEl?.addClass('sales-document-positiongrid-description-empty');
                        }
                    },
                    specialkey: (field, e) => this.onDescriptionEditorKey(editor, e)
                }
            });
            // the row grows with the editor: the (hidden) description keeps the height of the textarea
            field.on('autosize', (field, height) => {
                if (editor.editing && editor.boundEl) {
                    // NOTE: min-height doesn't include the padding of the description
                    editor.boundEl.setStyle('min-height', `${height - editor.boundEl.getPadding('tb')}px`);
                    editor.realign();
                }
            });
        }
        return this.descriptionEditor;
    },

    // inline edit
    onAfterEditPosition(e) {
        if (e.field === 'pos_number') {
            this.onPosNumberEdited(e.record.id, e.value);
        }
        if ((e.field === 'pos_number' || !e.field) && this.hasNoNumber(e.record)) {
            // a number removed on purpose (e.g. a heading entered as normal position) stays empty - like for a removed
            // position, an automatic range closes the gap (the ranges are still the ones of before the edit)
            this.applyAutoNumbering();
            this.getView().refresh();
        } else if (e.field === 'pos_number' || !e.field) {
            // a number edited by hand: its range is no longer numbered automatically (unless it fits)
            this.autoRanges = getAutoRanges(this.getNumberingPositions());
        }
        if (['position_discount_sum', 'position_discount_percentage'].indexOf(e.field) >= 0) {
            this.onDiscountEdited(e);
        }

        // NOTE: computes the amount of a percentage discount as well (also when quantity or price changed)
        e.record.computePrice();
        this.fireEvent('change', this)
    },

    // editDialog
    onUpdatePosition(grid, position) {
        this.onAfterEditPosition({record: position});
    },

    onBeforeRemovePosition(pos) {
        return pos === this.quickaddRecord ? false : null;
    },

    onRemovePosition(store, record, idx) {
        // replaced by its updated version (position dialog), not removed
        if (this.isDestroyed || this.store.getById(record.id)) return;
        if (record !== this.quickaddRecord) {
            this.applyAutoNumbering();
            this.getView().refresh();
            this.fireEvent('change', this)
        }
    },

    getColumnModel() {
        const modelConfig = this.recordClass.getModelConfiguration();
        const colMgr = _.bind(Tine.widgets.grid.ColumnManager.get, Tine.widgets.grid.ColumnManager, this.recordClass.getMeta('appName'), this.recordClass.getMeta('modelName'), _, 'editDialog', _);
        const fieldMgr = _.bind(Tine.widgets.form.FieldManager.getByModelConfig, Tine.widgets.form.FieldManager, this.recordClass.getMeta('appName'), this.recordClass.getMeta('modelName'), _, 'propertyGrid', _);
        const i18n = this.app.i18n;

        // init all columns
        this.columns = Object.keys(modelConfig.fields).reduce((columns, fieldName) => {
            const col = colMgr(fieldName, { sortable: false });
            if (col && ['id', 'document_id'].indexOf(fieldName) < 0) {
                if (fieldName === 'title') {
                    col.editor = this.getTitleEditor(fieldMgr(fieldName, { selectOnFocus: true, blurOnSelect: false }));
                } else if (['type', 'tags'].indexOf(fieldName) < 0 && !col.booleanControl) {
                    col.editor = Ext.ComponentMgr.create(fieldMgr(fieldName, { selectOnFocus: true, blurOnSelect: false }));
                }
                columns.push(col);
            }
            return columns;
        }, []);

        // some adjustments
        // the type has no column: alternative and optional positions are labelled in front of their title (titleRenderer),
        // headings, texts and page breaks are recognizable by themselves
        this.columns = this.columns.filter((c) => c.dataIndex !== 'type');
        // tags column (click opens tags menu)
        Object.assign(this.columns.find((c) => c.dataIndex === 'tags') || {}, { id: 'tags', header: i18n._('Tags'), width: 50, hidden: false, responsiveLevel: 'small', renderer: Tine.Tinebase.common.tagsRenderer });
        // leading columns: pos, tags
        const leadingCols = ['pos_number', 'tags'].map((dataIndex) => this.columns.find((c) => c.dataIndex === dataIndex)).filter(Boolean);
        this.columns = leadingCols.concat(this.columns.filter((c) => leadingCols.indexOf(c) < 0));
        Object.assign(this.columns.find((c) => c.dataIndex === 'pos_number'),{ width: 40 });
        // NOTE: GroupingView / DDSortPlugin need the columns, but they are never displayed (no responsiveLevel -> stay hidden)
        ['grouping', 'sorting'].forEach((dataIndex) => {
            Object.assign(this.columns.find((c) => c.dataIndex === dataIndex) || {},{ hidden: true, hideable: false, responsiveLevel: null });
        });
        // generic fields are hidden in all responsive levels by default, but users can show them
        ['created_by', 'creation_time', 'last_modified_by', 'last_modified_time'].forEach((dataIndex) => {
            Object.assign(this.columns.find((c) => c.dataIndex === dataIndex) || {},{ hidden: true, responsiveLevel: null });
        });
        // @TODO product_id picker nur sales produkte die noch aktiv
        Object.assign(this.columns.find((c) => c.dataIndex === 'title'),{ quickaddField: this.getProductPicker(), renderer: _.bind(this.titleRenderer, this) });
        // the linked product isn't mixed up with the title ("Product / Service"): own headers in the grid, the product
        // column with the product icon (Sales.scss). Without its column the product is an icon at the title
        // (titleRenderer)
        Object.assign(this.columns.find((c) => c.dataIndex === 'title'), {
            header: i18n._('Designation'),
            tooltip: i18n._('Designation of the position (product / service)')
        });
        const productCol = this.columns.find((c) => c.dataIndex === 'product_id');
        if (productCol) {
            Object.assign(productCol, {
                header: i18n._('Sales Product'),
                tooltip: i18n._('Linked product (Sales › Products)')
            });
        }
        // NOTE: the price columns have the labels of their fields (as in the position dialog)

        // the discount: the amount (Rabatt) and the percentage, both editable - each takes the other kind as well (see
        // onBeforeEditPosition, discountRenderer)
        const discountSumCol = this.columns.find((c) => c.dataIndex === 'position_discount_sum');
        let discountPercentageCol = this.columns.find((c) => c.dataIndex === 'position_discount_percentage');
        if (discountSumCol && !discountPercentageCol) {
            // NOTE: the field is disabled in the model config (the discount is one field), so it has no column - one
            //       next to the amount, shown on demand
            discountPercentageCol = {
                id: 'position_discount_percentage',
                dataIndex: 'position_discount_percentage',
                header: i18n._('Discount (%)'),
                width: 130,
                align: 'right',
                hidden: true,
                sortable: false
            };
            this.columns.splice(this.columns.indexOf(discountSumCol) + 1, 0, discountPercentageCol);
        }
        if (discountSumCol && discountPercentageCol) {
            // room for the other kind in brackets, e.g. "10,00 % (1.000,00 €)"
            discountSumCol.width = Math.max(discountSumCol.width || 0, 130);
            discountSumCol.renderer = (value, metadata, record) => this.discountRenderer(record, 'SUM');
            discountPercentageCol.renderer = (value, metadata, record) => this.discountRenderer(record, 'PERCENTAGE');
            if (this.editDiscountPercentage) {
                // NOTE: the field of the amount (it knows the fields of type, percentage and price), showing the percentage
                discountPercentageCol.editor = Ext.ComponentMgr.create(fieldMgr('position_discount_sum', { selectOnFocus: true, blurOnSelect: false }));
                discountPercentageCol.editable = true;
            }
        }

        // headings, texts, page breaks show no quantity, unit and prices - also not the ones a position kept from a
        // product type (e.g. a discount of 0, saved before computePrice cleared them)
        const commercialFields = ['quantity', 'use_actual_quantity', 'unit'].concat(this.recordClass.priceFields);
        this.columns.filter((col) => commercialFields.indexOf(col.dataIndex) >= 0).forEach((col) => {
            const renderer = col.renderer || Tine.widgets.grid.RendererManager.prototype.defaultRenderer;
            col.renderer = function (value, metadata, record) {
                return record.isProductType() ? renderer.apply(this, arguments) : '';
            };
            // NOTE: the currency symbol is passed to the renderer of a money column via transformMetaData (see
            //       setCurrencySymbol)
            Object.defineProperty(col.renderer, 'transformMetaData', {
                get: () => renderer.transformMetaData,
                set: (fn) => { renderer.transformMetaData = fn; }
            });
        });

        // feature documentPositionActive (without it the column isn't there, see Tine.Tinebase.fieldUiFeatureEnabled):
        // always the first column - a switch, toggled by a click (uiconfig.switch, see Tine.widgets.grid.booleanControl)
        // NOTE: shown in all responsive layouts but the one column layout - a column without a level is shown in the
        //       large layout only (the layouts of the model config don't list it, see GridView.applyResponsiveMode)
        const activeCol = this.columns.find((c) => c.dataIndex === 'active');
        if (activeCol) {
            this.columns.splice(this.columns.indexOf(activeCol), 1);
            this.columns.unshift(Object.assign(activeCol, {
                header: '',
                tooltip: i18n._('Active'),
                width: 40,
                fixed: true,
                hideable: false,
                menuDisabled: true,
                responsiveLevel: 'small'
            }));
        }

        const colModel = AbstractGridPanel.superclass.getColumnModel.call(this);
        // NOTE: also a column moved by the user goes back - but not while the saved state is applied (see applyState)
        colModel.on('columnmoved', () => { if (!this.applyingState) this.keepActiveColumnFirst(); });
        // the product icon at the titles shows only while the product column is hidden (titleRenderer)
        colModel.on('hiddenchange', (cm, idx) => {
            if (cm.getColumnId(idx) === 'product_id' && this.viewReady) this.getView().refresh();
        });
        // a state saved before the column of the discount percentage existed puts it at the end: next to the amount
        this.on('staterestore', (grid, state) => {
            if (!_.find(state?.columns, { id: 'position_discount_percentage' })) {
                const sumIdx = colModel.findColumnIndex('position_discount_sum');
                const percentageIdx = colModel.findColumnIndex('position_discount_percentage');
                if (sumIdx >= 0 && percentageIdx >= 0 && percentageIdx !== sumIdx + 1) {
                    colModel.moveColumn(percentageIdx, percentageIdx > sumIdx ? sumIdx + 1 : sumIdx);
                }
            }
        });
        // a discount column shows the other kind in brackets only while the other column is hidden
        colModel.on('hiddenchange', (cm, idx) => {
            if (['position_discount_sum', 'position_discount_percentage'].indexOf(cm.getDataIndex(idx)) >= 0 && this.viewReady) {
                this.getView().refresh();
            }
        });

        return colModel;
    },

    keepActiveColumnFirst() {
        const colModel = this.colModel;
        const idx = colModel?.findColumnIndex?.('active') ?? -1;
        if (idx > 0) {
            colModel.moveColumn(idx, 0);
        }
        if (idx >= 0 && colModel.isHidden(0)) {
            colModel.setHidden(0, false);
        }
    },

    /**
     * the columns of the totals follow the price type of the document (see setDocumentPriceType) - shown by default:
     * net: the net total, gross: the gross total and the sales tax in it. A user may change them (hidden, width,
     * position), the grid keeps that per price type in its state.
     */
    priceTypeColumns: {
        net: { net_price: true, gross_price: false, sales_tax: false },
        gross: { net_price: false, gross_price: true, sales_tax: true }
    },

    /**
     * @return {String|null} price type (net / gross) of the debitor of the document
     */
    getDebitorPriceType() {
        return this.editDialog?.record?.get('debitor_id')?.price_type || null;
    },

    /**
     * shows the columns of the totals of the price type of the document
     *
     * @param {String} priceType net / gross: gross if all positions are gross, without positions the one of the debitor
     */
    setDocumentPriceType(priceType) {
        priceType = priceType === 'gross' ? 'gross' : 'net';
        if (priceType === this.documentPriceType || !this.colModel) {
            return;
        }
        if (this.documentPriceType) {
            // the columns as the user left them for the price type so far
            this.priceTypeColumnsState[this.documentPriceType] = this.getPriceTypeColumnsState();
        }
        this.documentPriceType = priceType;
        this.applyPriceTypeColumnsState(this.priceTypeColumnsState[priceType]);
        this.saveState();
    },

    /**
     * @return {Object} hidden, width and index of the columns of the totals
     */
    getPriceTypeColumnsState() {
        const colModel = this.colModel;
        return Object.keys(this.priceTypeColumns.net).reduce((state, dataIndex) => {
            const idx = colModel.findColumnIndex(dataIndex);
            if (idx >= 0) {
                const col = colModel.config[idx];
                state[dataIndex] = { hidden: !!col.hidden, width: col.width, index: idx };
            }
            return state;
        }, {});
    },

    /**
     * @param {Object} state of the columns of the totals for the price type of the document, see
     *  getPriceTypeColumnsState - none yet: the defaults of the price type (priceTypeColumns)
     */
    applyPriceTypeColumnsState(state) {
        const colModel = this.colModel;
        const defaults = this.priceTypeColumns[this.documentPriceType];
        // NOTE: the lowest index first - a column moved to its index doesn't move the ones placed before
        const dataIndexes = _.sortBy(Object.keys(defaults), (dataIndex) => state?.[dataIndex]?.index ?? colModel.findColumnIndex(dataIndex));

        this.applyingState = true;
        try {
            dataIndexes.forEach((dataIndex) => {
                let idx = colModel.findColumnIndex(dataIndex);
                const colState = state?.[dataIndex];
                if (idx < 0) {
                    return;
                }
                if (Ext.isNumber(colState?.index) && colState.index !== idx && colState.index < colModel.getColumnCount()) {
                    colModel.moveColumn(idx, colState.index);
                    idx = colState.index;
                }
                if (colState?.width && colModel.isResizable(idx)) {
                    colModel.setColumnWidth(idx, colState.width);
                }
                const hidden = colState ? !!colState.hidden : !defaults[dataIndex];
                if (colModel.isHidden(idx) !== hidden) {
                    colModel.setHidden(idx, hidden);
                }
            });
        } finally {
            this.applyingState = false;
        }
        this.keepActiveColumnFirst();
    },

    /**
     * titles are often long (e.g. of headings): they wrap (see titleRenderer) and are edited in a textarea as high as
     * the title - a title has no line breaks: enter completes the edit (like in the other cells), pasted line breaks
     * become spaces
     *
     * @param {Object} fieldConfig of the title field
     * @return {Ext.grid.GridEditor}
     */
    getTitleEditor(fieldConfig) {
        const lineBreaks = /\s*[\r\n]+\s*/g;
        const field = Ext.ComponentMgr.create(Object.assign(fieldConfig, {
            xtype: 'textarea',
            // as high as its text, no extra line - at least as high as the other cell editors
            grow: true,
            growMin: 20,
            growMax: 600,
            growAppend: '',
            enterIsSpecial: true,
            getValue() {
                const value = Ext.form.TextArea.prototype.getValue.call(this);
                return _.isString(value) ? value.replace(lineBreaks, ' ') : value;
            }
        }));
        field.on('render', () => {
            field.el.on('input', () => {
                const dom = field.el.dom;
                if (!/[\r\n]/.test(dom.value)) return;
                // the cursor stays behind the pasted text
                const cursor = dom.value.slice(0, dom.selectionStart).replace(lineBreaks, ' ').length;
                dom.value = dom.value.replace(lineBreaks, ' ');
                dom.setSelectionRange(cursor, cursor);
                field.autoSize();
            });
        });

        const editor = new Ext.grid.GridEditor(field, {
            cls: 'x-small-editor x-grid-editor sales-document-positiongrid-title-editor'
        });
        const getTitleEl = () => editor.boundEl?.child('.sales-document-positiongrid-title');
        editor.on('startedit', () => {
            // NOTE: autosize is fired only for a new height - the title of this row needs it as well
            field.lastHeight = null;
            field.autoSize();
        });
        // the row grows with the editor: the title (below the editor) keeps the height of the textarea, the description
        // stays below. NOTE: the editor is on top of the cell (with its padding)
        field.on('autosize', (field, height) => {
            if (editor.editing && getTitleEl()) {
                getTitleEl().setStyle('min-height', `${height - editor.boundEl.getPadding('tb')}px`);
                editor.realign();
            }
        });
        editor.on('hide', () => getTitleEl()?.setStyle('min-height', ''));
        return editor;
    },

    getProductPicker() {
        const fieldMgr = _.bind(Tine.widgets.form.FieldManager.getByModelConfig, Tine.widgets.form.FieldManager, this.recordClass.getMeta('appName'), this.recordClass.getMeta('modelName'), _, 'propertyGrid', _);

        this.productPicker = this.productPicker || Ext.ComponentMgr.create(fieldMgr('product_id', {
            blurOnSelect: true,
            minListWidth: 500,
            resizable: true,
            forceSelection: false,
            // the list starts with the title typed (selected): enter adds a position without product, a product is
            // taken with the arrow keys or the mouse
            typedTextEntry: (text) => Ext.util.Format.htmlEncode(this.app.formatMessage('"{title}"', { title: text }))
                + ' <span class="tb-typed-text-entry-hint">' + Ext.util.Format.htmlEncode(this.app.i18n._('(without product)')) + '</span>',
            // the products with a product icon (Sales.scss)
            listClass: 'sales-product-picker-list',
        }))
        return this.productPicker
    },

    titleRenderer(value, metadata, record) {
        const type = record.get('type');
        // alternative and optional positions look like products otherwise (only without total)
        const label = ['ALTERNATIVE', 'OPTIONAL'].indexOf(type) >= 0
            ? `<span class="sales-document-positiongrid-type sales-document-positiongrid-type-${type.toLowerCase()}">`
                + Tine.Tinebase.widgets.keyfield.Renderer.get('Sales', 'documentPositionType', 'text')(type) + '</span>'
            : '';
        let str = '<div class="sales-document-positiongrid-title">' + label + this.getProductLink(record)
            + Tine.Tinebase.EncodingHelper.encode(record.get('title')) + '</div>';
        // NOTE: also an empty description (hidden): the description editor is shown on top of it (tab in the title)
        // the description is markdown, with the line breaks of the description field
        this.descriptionRenderer = this.descriptionRenderer
            || Tine.Tinebase.common.getMarkdownRenderer(record.constructor, 'description');
        str += '<div class="sales-document-positiongrid-description'
            + (record.get('description') ? '' : ' sales-document-positiongrid-description-empty') + '">'
            + (record.get('description') ? this.descriptionRenderer(record.get('description')) : '')
            + '</div>';
        return str;
    },

    /**
     * the linked product as an icon in front of the title while the product column is hidden: a click opens the
     * product, the tooltip shows its name
     *
     * @param {Tine.Sales.Model.DocumentPosition_Abstract} record
     * @return {String} html
     */
    getProductLink(record) {
        const product = record.get('product_id');
        const productCol = this.colModel?.getColumnById?.('product_id');
        if (!product?.id || (productCol && !productCol.hidden)) return '';

        const productRecord = Tine.Tinebase.data.Record.setFromJson(product, Tine.Sales.Model.Product);
        const link = Tine.widgets.grid.RendererManager.getRecordLink(productRecord, 'edit',
            this.app.formatMessage('Linked product: {name}', { name: productRecord.getTitle() }));
        return link ? `<span class="sales-document-positiongrid-product">${link}</span>` : '';
    },

    /**
     * the discount in its columns (Rabatt: the amount, the percentage):
     * - one of them shown: the kind of the discount type first, the other one in brackets - e.g. "10,00 % (100,00 €)"
     * - both shown: each its kind, the one of the discount type bold
     *
     * @param {Tine.Tinebase.data.Record} position
     * @param {String} column SUM (Rabatt) / PERCENTAGE
     * @return {String}
     */
    discountRenderer(position, column) {
        const type = this.getDiscountType(position);
        const amount = position.get('position_discount_sum') || 0;
        const price = position.get('position_price') || 0;
        const percentage = type === 'PERCENTAGE' ? (position.get('position_discount_percentage') || 0) :
            (price ? amount / price * 100 : 0);
        const text = {
            SUM: Ext.util.Format.money(amount, this.currencySymbol ? { currencySymbol: this.currencySymbol } : null),
            PERCENTAGE: Tine.Tinebase.common.percentRenderer(percentage, 'float')
        };

        if (this.isDiscountColumnShown('SUM') && this.isDiscountColumnShown('PERCENTAGE')) {
            return column === type ? `<b>${text[column]}</b>` : text[column];
        }
        const other = type === 'SUM' ? 'PERCENTAGE' : 'SUM';
        return amount || percentage ? `${text[type]} (${text[other]})` : text[type];
    },

    setValue: function(value) {
        this.store.loadData(value || [], false);
        // which ranges of numbers are numbered automatically (see applyAutoNumbering)
        this.autoRanges = getAutoRanges(this.getNumberingPositions());
        const last = this.store.getAt(this.store.getCount() -1);
        if (last) {
            this.quickaddRecord.set('sorting', last.get('sorting') + this.sortInc);
        }
        this.store.add(this.quickaddRecord);
        // NOTE: might be out of order from DB
        // @TODO rethink sort by sorting or numbering?
        //    references will break when renumbering, wouldn't it be better so sort by pos first and rearange sorting numbers???
        //    but headings etc. have no pos numbering!
        //    so sorting by sorting should be the right thing to do - and this is done by loadData already! so out of order from db is already handled here!
        //    pos numbering and sorting must be done right from importers and generators!

        // this.applyNumbering();
    },
    getValue: function () {
        const data = [];
        Tine.Tinebase.common.assertComparable(data);

        this.store.each((record) => {
            if (record !== this.quickaddRecord) {
                data.push(record.data);
            }
        });

        return data;
    },
    checkState(editDialog, record) {
        if (!this.editDialog) {
            this.editDialog = editDialog
            const documentLanguage = this.editDialog.getForm().findField('document_language')
            this.getProductPicker().localizedLangPicker = documentLanguage
            // the record pickers of the inline editors (e.g. the unit) search / show localized records in the document
            // language as well, they don't find the dialog's picker themselves (an editor field has no ownerCt)
            this.colModel.config.forEach((col) => {
                const field = col.editor?.field || col.editor
                if (field instanceof Tine.Tinebase.widgets.form.RecordPickerComboBox) {
                    field.localizedLangPicker = documentLanguage
                }
            })
            Object.assign(this.editDialogConfig, {
                documentEditDialog: editDialog,
                localizedLangPicker: editDialog.fields.document_language,
            })
        }
    },

    setCurrencySymbol: function(currencySymbol) {
        if (currencySymbol !== this.currencySymbol) {
            this.currencySymbol = currencySymbol;
            _.each(this.colModel.config, col => {
                const fieldConfig = this.recordClass.getModelConfiguration().fields[col.dataIndex] || {}
                if (fieldConfig.type === 'money') {
                    col.renderer.transformMetaData = (value, metaData) => {
                        metaData.currencySymbol = currencySymbol
                        return metaData
                    }
                    col.editor?.field?.setCurrencySymbol?.(currencySymbol);
                    col.quickaddField?.setCurrencySymbol?.(currencySymbol);
                    Object.assign(this.editDialogConfig, { currencySymbol });
                }
            })
            this.getView().refresh();
        }
    },
    /* needed for isFormField cycle */
    markInvalid: Ext.form.Field.prototype.markInvalid,
    clearInvalid: Ext.form.Field.prototype.clearInvalid,
    getMessageHandler: Ext.form.Field.prototype.getMessageHandler,
    getName: Ext.form.Field.prototype.getName,
    validate: function() { return true; }
});

const getSums = function(allPositions) {
    const toFixed = AbstractMixin.statics.toFixed
    // inactive positions are not part of the document (like Sales_Model_Document_Abstract::calculatePrices)
    const positions = allPositions.filter((pos) => isActivePosition(pos))

    const sums = positions.reduce((a, pos) => {
        a.document_price_type = a.document_price_type === 'gross' && pos.unit_price_type === 'gross' ? 'gross' : 'net';
        a['positions_net_sum'] = (a['positions_net_sum'] || 0) + (pos['net_price'] || 0)
        a['positions_gross_sum'] = (a['positions_gross_sum'] || 0) + (pos['gross_price'] || 0)
        a['positions_discount_sum'] = (a['positions_discount_sum'] || 0) + (pos['position_discount_sum'] || 0)

        const rate = pos['sales_tax_rate'] || 0
        a['sales_tax_by_rate'][rate] = (a['sales_tax_by_rate'].hasOwnProperty(rate) ? a['sales_tax_by_rate'][rate] : 0) + (pos['sales_tax'] || 0)
        a['net_sum_by_tax_rate'][rate] = (a['net_sum_by_tax_rate'].hasOwnProperty(rate) ? a['net_sum_by_tax_rate'][rate] : 0) + (pos['net_price'] || 0)
        a['gross_sum_by_tax_rate'][rate] = (a['gross_sum_by_tax_rate'].hasOwnProperty(rate) ? a['gross_sum_by_tax_rate'][rate] : 0) + (pos['gross_price'] || 0)

        return a;
    }, {
        positions_net_sum: 0,
        positions_gross_sum: 0,
        positions_discount_sum: 0,
        sales_tax_by_rate: {},
        net_sum_by_tax_rate: {},
        gross_sum_by_tax_rate: {},
        document_price_type: 'gross'
    })

    if (! positions.length) {
        sums.document_price_type = 'net'
    }

    Object.keys(sums).forEach((fld) => {
        if (fld.match(/_sum$/)){
            sums[fld] = toFixed(sums[fld])
        }
    })

    return sums;
}
export default AbstractGridPanel;
export {
    AbstractGridPanel,
    getSums
}
