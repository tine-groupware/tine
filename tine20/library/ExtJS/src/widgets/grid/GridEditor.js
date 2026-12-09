/*!
 * Ext JS Library 3.1.1
 * Copyright(c) 2006-2010 Ext JS, LLC
 * licensing@extjs.com
 * http://www.extjs.com/license
 */
// private
// This is a support class used internally by the Grid components
Ext.grid.GridEditor = function(field, config){
    Ext.grid.GridEditor.superclass.constructor.call(this, field, config);
    field.monitorTab = false;
};

Ext.extend(Ext.grid.GridEditor, Ext.Editor, {
    alignment: "tl-tl",
    autoSize: "width",
    hideEl : false,
    cls: "x-small-editor x-grid-editor",
    shim:false,
    shadow:false,

    realign : function(autoSize){
        // the row of the cell was rendered again (e.g. its record changed while the editor started): the editor would
        // align to the removed cell - take the cell of the row / column now (grid, row, col: see startEditing)
        if (this.grid && this.boundEl && !this.boundEl.dom.isConnected && this.boundEl.hasClass('x-grid3-cell-inner')) {
            const cell = this.grid.getView().getCell(this.row, this.col);
            if (cell?.firstChild) {
                this.boundEl = Ext.get(cell.firstChild);
            }
        }
        Ext.grid.GridEditor.superclass.realign.call(this, autoSize);
    }
});