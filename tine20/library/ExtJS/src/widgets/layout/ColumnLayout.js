/*!
 * Ext JS Library 3.1.1
 * Copyright(c) 2006-2010 Ext JS, LLC
 * licensing@extjs.com
 * http://www.extjs.com/license
 */
import {getLayoutClass} from "../../../../../Tinebase/js/util/responsiveLayout";

/**
 * @class Ext.layout.ColumnLayout
 * @extends Ext.layout.ContainerLayout
 * <p>This is the layout style of choice for creating structural layouts in a multi-column format where the width of
 * each column can be specified as a percentage or fixed width, but the height is allowed to vary based on the content.
 * This class is intended to be extended or created via the layout:'column' {@link Ext.Container#layout} config,
 * and should generally not need to be created directly via the new keyword.</p>
 * <p>ColumnLayout does not have any direct config options (other than inherited ones), but it does support a
 * specific config property of <b><tt>columnWidth</tt></b> that can be included in the config of any panel added to it.  The
 * layout will use the columnWidth (if present) or width of each panel during layout to determine how to size each panel.
 * If width or columnWidth is not specified for a given panel, its width will default to the panel's width (or auto).</p>
 * <p>The width property is always evaluated as pixels, and must be a number greater than or equal to 1.
 * The columnWidth property is always evaluated as a percentage, and must be a decimal value greater than 0 and
 * less than 1 (e.g., .25).</p>
 * <p>The basic rules for specifying column widths are pretty simple.  The logic makes two passes through the
 * set of contained panels.  During the first layout pass, all panels that either have a fixed width or none
 * specified (auto) are skipped, but their widths are subtracted from the overall container width.  During the second
 * pass, all panels with columnWidths are assigned pixel widths in proportion to their percentages based on
 * the total <b>remaining</b> container width.  In other words, percentage width panels are designed to fill the space
 * left over by all the fixed-width and/or auto-width panels.  Because of this, while you can specify any number of columns
 * with different percentages, the columnWidths must always add up to 1 (or 100%) when added together, otherwise your
 * layout may not render as expected.  Example usage:</p>
 * <pre><code>
// All columns are percentages -- they must add up to 1
var p = new Ext.Panel({
    title: 'Column Layout - Percentage Only',
    layout:'column',
    items: [{
        title: 'Column 1',
        columnWidth: .25
    },{
        title: 'Column 2',
        columnWidth: .6
    },{
        title: 'Column 3',
        columnWidth: .15
    }]
});

// Mix of width and columnWidth -- all columnWidth values must add up
// to 1. The first column will take up exactly 120px, and the last two
// columns will fill the remaining container width.
var p = new Ext.Panel({
    title: 'Column Layout - Mixed',
    layout:'column',
    items: [{
        title: 'Column 1',
        width: 120
    },{
        title: 'Column 2',
        columnWidth: .8
    },{
        title: 'Column 3',
        columnWidth: .2
    }]
});
</code></pre>
 */
Ext.layout.ColumnLayout = Ext.extend(Ext.layout.ContainerLayout, {
    // private
    monitorResize:true,

    type: 'column',

    extraCls: 'x-column',

    scrollOffset : 0,

    // private

    targetCls: 'x-column-layout-ct',

    /**
     * Responsive level at which the content of the Container are stacked horizontally
     * @todo better name
     */
    responsiveStackLevel: 1,

    /**
     * position (px from the start of the row) where an item with the given columnWidth ends when it is the first item
     * of the row - with the same rounding as the items, so parts of items (e.g. the date of a datetimefield, see its
     * splitColumnWidth) can be aligned with the items of other rows
     *
     * @param {Number} columnWidth
     * @return {Number|null} null if not laid out or the items are stacked (responsive)
     */
    getColumnBoundary : function(columnWidth){
        return Ext.isNumber(this.proportionalWidth) ? Math.floor(columnWidth * this.proportionalWidth) : null;
    },

    isValidParent : function(c, target){
        return this.innerCt && c.getPositionEl().dom.parentNode == this.innerCt.dom;
    },

    getLayoutTargetSize : function() {
        var target = this.container.getLayoutTarget(), ret;
        if (target) {
            ret = target.getViewSize();
            ret.width -= target.getPadding('lr');
            ret.height -= target.getPadding('tb');
        }
        return ret;
    },

    renderAll : function(ct, target) {
        if(!this.innerCt){
            // the innerCt prevents wrapping and shuffling while
            // the container is resizing
            this.innerCt = target.createChild({cls:'x-column-inner'});
            this.innerCt.createChild({cls:'x-clear'});
        }
        Ext.layout.ColumnLayout.superclass.renderAll.call(this, ct, this.innerCt);
    },

    // private
    onLayout : function(ct, target){

        ct.enableResponsive = this.enableResponsive ?? ct.ownerCt?.enableResponsive;
        this.enableResponsive = this.enableResponsive ?? ct.enableResponsive

        var cs = ct.items.items, len = cs.length, c, i;

        this.renderAll(ct, target);

        var size = this.getLayoutTargetSize();

        this.layoutClass = getLayoutClass(size.width, this.responsiveBreakpointOverrides)

        const respFlag = this.layoutClass.level < this.responsiveStackLevel && this.enableResponsive
        if(size.width < 1 && size.height < 1){ // display none?
            return;
        }

        var w = size.width - this.scrollOffset,
            h = size.height,
            pw = w;

        const ctHeights = ct.getHeight()

        this.innerCt.setWidth(w);
        if (respFlag) {
            ct.__height = ct.__height ?? h
            ct.setHeight('auto');
            ct._autoHeight = true
        } else {
            if (ct.__height) {
                ct.setHeight(ct.__height);
                delete ct.__height
            }
            ct._autoHeight = false
        }

        // some columns can be percentages while others are fixed
        // so we need to make 2 passes
        for(i = 0; i < len; i++){
            c = cs[i];
            if(!c.columnWidth){
                if (c.__width && !respFlag) {
                    c.setWidth(c.__width);
                    delete c.__width;
                }
                pw -= (c.getWidth() + c.getPositionEl().getMargins('lr'));
            }
        }

        pw = pw < 0 ? 0 : pw;
        // width the columnWidths refer to (null if the items are stacked), see getColumnBoundary
        this.proportionalWidth = respFlag ? null : pw;

        for(i = 0; i < len; i++){
            c = cs[i];
            if (respFlag && ct._autoHeight) {
                // for items with fixed width, cache the width for later
                if (!c.columnWidth && !c.__width) {
                    c.__width = c.getWidth();
                }
                if (c.getWidth() !== w) {
                    c.setWidth(w);
                }
            } else{
                if(c.columnWidth){
                    c.setSize(Math.floor(c.columnWidth * pw) - c.getPositionEl().getMargins('lr'));
                }
            }
        }

        // NOTE: the height change can change the available width again (e.g. a scrollbar of an outer container),
        //       the item then switches between stacked and not stacked again. Relayout the grandparent only once,
        //       otherwise the layouts call each other until the call stack is exceeded.
        if (ctHeights !== ct.getHeight() && this.enableResponsive && !this._responsiveRelayout) {
            this._responsiveRelayout = true;
            try {
                ct.ownerCt?.ownerCt?.doLayout();
            } finally {
                delete this._responsiveRelayout;
            }
        }

        // Browsers differ as to when they account for scrollbars.  We need to re-measure to see if the scrollbar
        // spaces were accounted for properly.  If not, re-layout.
        if (Ext.isIE) {
            if (i = target.getStyle('overflow') && i != 'hidden' && !this.adjustmentPass) {
                var ts = this.getLayoutTargetSize();
                if (ts.width != size.width){
                    this.adjustmentPass = true;
                    this.onLayout(ct, target);
                }
            }
        }
        delete this.adjustmentPass;
    }

    /**
     * @property activeItem
     * @hide
     */
});

Ext.Container.LAYOUTS['column'] = Ext.layout.ColumnLayout;