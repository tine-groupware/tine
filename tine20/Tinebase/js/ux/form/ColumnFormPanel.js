/*
 * Tine 2.0
 * 
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2007-2008 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */
 
Ext.ns('Ext.ux', 'Ext.ux.form');

/**
 * @namespace   Ext.ux.form
 * @class       Ext.ux.form.ColumnFormPanel
 * @description
 * Helper Class for creating form panels with a horizontal layout. This class could be directly
 * created using the new keyword or by specifying the xtype: 'columnform'
 * Example usage:</p>
 * <pre><code>
var p = new Ext.ux.form.ColumnFormPanel({
    title: 'Horizontal Form Layout',
    items: [
        [
            {
                columnWidth: .6,
                fieldLabel:'Company Name', 
                name:'org_name'
            },
            {
                columnWidth: .4,
                fieldLabel:'Street', 
                name:'adr_one_street'
            }
        ],
        [
            {
                columnWidth: .7,
                fieldLabel:'Region',
                name:'adr_one_region'
            },
            {
                columnWidth: .3,
                fieldLabel:'Postal Code', 
                name:'adr_one_postalcode'
            }
        ]
    ]
});
</code></pre>
 */
Ext.ux.form.ColumnFormPanel = Ext.extend(Ext.Panel, {

    formDefaults: {
        xtype:'icontextfield',
        anchor: '100%',
        labelSeparator: '',
    },
    
    layout: 'hfit',
    labelAlign: 'top',

    /**
     * @cfg {String} cellBodyStyle
     * body style of the cells wrapping each form item
     */
    cellBodyStyle: 'padding-left: 2px; padding-right: 2px;',

    /**
     * @cfg {Object} columnLayoutConfig
     * Layout Config overrides to be applied to the underlying column layout
     */
    columnLayoutConfig: null,

    /**
     * @private
     */
    initComponent: function() {
        var items = [];

        // each item is an array with the config of one row
        for (var i=0,j=this.items.length; i<j; i++) {
            
            var initialRowConfig = this.items[i];
            var rowConfig = {
                xtype: 'container',
                border: false,
                layout: 'column',
                cls: initialRowConfig.cls || '',
                items: [],
                listeners: {
                    scope: this,
                    beforeadd: this.onBeforeAddFromItem,
                    afterlayout: this.equalizeLabelHeights
                }
            };

            if (this.columnLayoutConfig) rowConfig.layoutConfig = this.columnLayoutConfig;

            // autoWidth
            if (! this.formDefaults.columnWidth) {
                const flex = _.filter(initialRowConfig, c => c && !c.width);
                const tcw = _.sum(_.map(flex, 'columnWidth')) || 0;
                const nw = _.filter(flex, c => !c.columnWidth);
                nw.forEach(c => { c.columnWidth = (1 - tcw) / nw.length });
            }

            // each row consists of n column objects
            rowConfig.hidden = true;
            for (var n=0,m=initialRowConfig.length; n<m; n++) {
                const column = initialRowConfig[n];
                if (column) {

                    ['show', 'hide'].forEach(event => {
                        if (_.isFunction(column.on)) {
                            column.on(event, this.manageRowVisibility, this)
                        } else {
                            const l = _.get(column, `listeners.${event}`)
                            _.set(column, `listeners.${event}`, l && l.createInterceptor ?
                                l.createInterceptor(this.manageRowVisibility) : this.manageRowVisibility, this);
                        }
                    })

                    rowConfig.hidden = rowConfig.hidden && column.hidden;
                    const cell = this.wrapFormItem(column);
                    rowConfig.items.push(cell);
                }
            }
            items.push(rowConfig);
        }
        this.items = items;
        
        Ext.ux.form.ColumnFormPanel.superclass.initComponent.call(this);
    },

    manageRowVisibility: function(column) {
        const row = column.ownerCt.ownerCt;
        const setVisible = _.reduce(row.items.items, (accu, wrap) => {
            return accu || wrap.items.items[0].visible || wrap.items.items[0].hidden === false;
        }, false);
        if (setVisible !== row.isVisible?.()) {
            row.setVisible(setVisible);
            row.doLayout();
        }
    },

    /**
     * the fields of the cells side by side in a row start at the same height - a label that wraps (long text, narrow
     * cell) would put its field lower than the fields beside it otherwise. The fields below lower labels get the
     * difference as top margin (the labels are inline, a min-height would have no effect).
     *
     * cells wrapped into an own line (narrow screens) are aligned with the cells of their line only
     *
     * @param {Ext.Container} row
     */
    equalizeLabelHeights: function(row) {
        if (this.labelAlign !== 'top' || !row.rendered || !row.isVisible()) {
            return;
        }

        const labels = _.compact(_.map(row.items.items, (cell) => {
            const label = cell.rendered && cell.el.dom.querySelector('.x-form-item-label');
            const field = label && label.nextElementSibling;
            return field ? {top: cell.el.getTop(), label, field} : null;
        }));
        labels.forEach(({field}) => { field.style.marginTop = ''; });

        _.forEach(_.groupBy(labels, 'top'), (line) => {
            const visible = _.filter(line, ({label}) => label.offsetHeight > 0);
            const height = _.max(_.map(visible, ({label}) => label.offsetHeight));
            visible.forEach(({label, field}) => {
                if (label.offsetHeight < height) {
                    field.style.marginTop = (height - label.offsetHeight) + 'px';
                }
            });
        });
    },

    onBeforeAddFromItem: function(column, c, index) {
        if (!c.isWraped) {
            var cell = this.wrapFormItem(c),
                rowItems = [cell].concat(column.items.items),
                totalWidth = 0;

            // normalize columnWidth to fit in row
            Ext.each(rowItems, function(c) {totalWidth += (c.columnWidth || 0)});
            Ext.each(rowItems, function(c) {
                if (c.columnWidth) {
                    c.columnWidth = c.columnWidth/totalWidth;
                }
            });

            column.insert(index, cell);
            return false;
        }
    },

    wrapFormItem: function(c) {
        var cell = {
            isWraped: true,
            columnWidth: c.columnWidth ? c.columnWidth : this.formDefaults.columnWidth,
            labelWidth: c.labelWidth ? c.labelWidth : this.formDefaults.labelWidth,
            layout: 'form',
            labelAlign: this.labelAlign,
            defaults: this.formDefaults,
            bodyStyle: this.cellBodyStyle,
            border: false,
            items: c
        };

        if (c.width) {
            cell.width = c.width;
            delete cell.columnWidth;
            delete c.width;
        }

        return cell;
    }
});

Ext.reg('columnform', Ext.ux.form.ColumnFormPanel);

