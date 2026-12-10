/*!
 * Ext JS Library 3.1.1
 * Copyright(c) 2006-2010 Ext JS, LLC
 * licensing@extjs.com
 * http://www.extjs.com/license
 */
/**
 * @class Ext.layout.ToolbarLayout
 * @extends Ext.layout.ContainerLayout
 * Layout manager implicitly used by Ext.Toolbar.
 */
Ext.layout.ToolbarLayout = Ext.extend(Ext.layout.ContainerLayout, {
    monitorResize : true,
    triggerWidth : 18,
    lastOverflow : false,

    noItemsMenuText : '<div class="x-toolbar-no-items">(None)</div>',

    // private
    onLayout : function(ct, target){
        if(!this.leftTr){
            var align = ct.buttonAlign == 'center' ? 'center' : 'left';
            target.addClass('x-toolbar-layout-ct');
            target.insertHtml('beforeEnd',
                 '<table cellspacing="0" role="presentation" class="x-toolbar-ct"><tbody><tr><td class="x-toolbar-left" align="' + align + '"><table role="presentation"cellspacing="0"><tbody><tr class="x-toolbar-left-row"></tr></tbody></table></td><td class="x-toolbar-right" align="right"><table role="presentation"cellspacing="0" class="x-toolbar-right-ct"><tbody><tr><td><table role="presentation"cellspacing="0"><tbody><tr class="x-toolbar-right-row"></tr></tbody></table></td><td><table role="presentation"cellspacing="0"><tbody><tr class="x-toolbar-extras-row"></tr></tbody></table></td></tr></tbody></table></td></tr></tbody></table>');
            this.leftTr = target.child('tr.x-toolbar-left-row', true);
            this.rightTr = target.child('tr.x-toolbar-right-row', true);
            this.extrasTr = target.child('tr.x-toolbar-extras-row', true);
        }

        var side = ct.buttonAlign == 'right' ? this.rightTr : this.leftTr,
            pos = 0,
            items = ct.items.items;

        for(var i = 0, len = items.length, c; i < len; i++, pos++) {
            c = items[i];
            if(c.isFill){
                side = this.rightTr;
                pos = -1;
            }else if(c.isCenter){
                side = this.getCenterRow(target);
                pos = -1;
            }else if(!c.rendered){
                c.render(this.insertCell(c, side, pos));
            }else{
                if(!c.xtbHidden && !this.isValidParent(c, side.childNodes[pos])){
                    var td = this.insertCell(c, side, pos);
                    td.appendChild(c.getPositionEl().dom);
                    c.container = Ext.get(td);
                }
            }
        }
        //strip extra empty cells
        this.cleanup(this.leftTr);
        if (this.centerTr) this.cleanup(this.centerTr);
        this.cleanup(this.rightTr);
        this.cleanup(this.extrasTr);
        this.fitToSize(target);
    },

    /**
     * the row of the items in the middle of the toolbar (after a {@link Ext.Toolbar.Center tbcenter}) - created with
     * the first one: a cell between the left and the right cell, the two share the rest of the width equally (see css
     * x-toolbar-has-center), so it is in the middle
     *
     * @private
     */
    getCenterRow : function(target){
        if(!this.centerTr){
            const leftCell = target.child('td.x-toolbar-left', true);
            Ext.fly(leftCell.parentNode.parentNode.parentNode).addClass('x-toolbar-has-center');
            const centerCell = Ext.DomHelper.insertAfter(leftCell, {
                tag: 'td', cls: 'x-toolbar-center', align: 'center', html:
                    '<table role="presentation" cellspacing="0"><tbody><tr class="x-toolbar-center-row"></tr></tbody></table>'
            });
            this.centerTr = Ext.fly(centerCell).child('tr.x-toolbar-center-row', true);
        }
        return this.centerTr;
    },

    cleanup : function(row){
        var cn = row.childNodes, i, c;
        for(i = cn.length-1; i >= 0 && (c = cn[i]); i--){
            if(!c.firstChild){
                row.removeChild(c);
            }
        }
    },

    insertCell : function(c, side, pos){
        const td = document.createElement('td');
        td.className='x-toolbar-cell';
        side.insertBefore(td, side.childNodes[pos]||null);
        return td;
    },

    getItemWidth : function(c){
        return c.hidden ? (c.xtbWidth || 0) : c.getPositionEl().dom.parentNode.offsetWidth;
    },

    fitToSize : function(toolbarEl){
        const containerWidth = toolbarEl.dom.clientWidth,
            lastContainerWidth = this.lastWidth || 0,
            contentWidth = toolbarEl.dom.firstChild.offsetWidth,
            clipWidth = containerWidth - this.triggerWidth;

        if (containerWidth === 0) return;
        this.lastWidth = containerWidth;

        if (contentWidth > containerWidth || (this.hiddens && containerWidth >= lastContainerWidth)) {
            this.resolveByPriority(clipWidth);
        }

        if (this.hiddens && !this.enableResponsive) {
            this.initMore();
            if (!this.lastOverflow) {
                this.container.fireEvent('overflowchange', this.container, true);
                this.lastOverflow = true;
            }
        } else if (this.more) {
            this.clearMenu();
            this.more.destroy();
            delete this.more;
            if (this.lastOverflow) {
                this.container.fireEvent('overflowchange', this.container, false);
                this.lastOverflow = false;
            }
        }
    },

    resolveByPriority(clipWidth) {
        const toolbarItems = this.container.items.items;
        const itemCount = toolbarItems.length;
        const itemsByPriority = {};

        for (let i = 0; i < itemCount; i++) {
            const item = toolbarItems[i];
            let priority = item.displayPriority ?? 0;

            if (!item.hasOwnProperty('displayPriority') && item.el?.dom.classList.contains('xtb-sep') && i !== itemCount - 1) {
                priority = toolbarItems[i + 1].displayPriority ?? 0;
            }

            if (!itemsByPriority[priority]) itemsByPriority[priority] = [];
            itemsByPriority[priority].push(item);

            this.resetDisplay(item);
        }

        const sortedPriorities = Object.keys(itemsByPriority).sort((a, b) => b - a);

        let usedWidth = 0;
        for (const priority of sortedPriorities) {
            for (const item of itemsByPriority[priority]) {
                if (item.isFill) continue;
                usedWidth = this.resolveItem(item, clipWidth, usedWidth, this);
            }
        }
    },

    resetDisplay(item) {
        if (!item?.el?.dom) return;
        item.el.dom.style.display = '';

        if (this.isOverflowGroup(item)) {
            item.items.items.forEach(child => this.resetDisplay(child));
        }
    },

    isOverflowGroup(item) {
        return item.xtype === 'buttongroup'
            && item.items?.items?.length
            && item.layout instanceof Ext.layout.ToolbarLayout
            && item.layout !== this;
    },

    /**
     * a button group with a table layout (e.g. columns: 4) - its buttons go into the overflow menu one by one, unless
     * the group says overflowAsGroup: true
     */
    isTableGroup(item) {
        return item.xtype === 'buttongroup'
            && item.items?.items?.length
            && item.layout instanceof Ext.layout.TableLayout
            && !item.overflowAsGroup;
    },

    /**
     * a button group with a table layout: as long as it doesn't fit, its buttons are hidden one by one - the ones with
     * the lowest displayPriority first, of the same priority the last one first - and the group is measured again (the
     * buttons are in rows: a button hidden makes the group narrower only if it was in its widest row). Nothing fits:
     * the group is hidden as a whole.
     */
    resolveTableGroup(group, clipWidth, usedWidth, owner) {
        const groupCell = group.getPositionEl?.().dom.parentNode;
        if (!groupCell) return usedWidth;
        // NOTE: buttons hidden by the app stay as they are
        const buttons = group.items.items.filter((child) => !child.isFill && child.getPositionEl?.()
            && (child.xtbHidden || !child.hidden));

        // NOTE: a button group has a fixed width - the width of its table of buttons (see Ext.ButtonGroup.onAfterLayout)
        const measure = () => {
            group.onAfterLayout?.();
            return groupCell.offsetWidth;
        };

        // all shown, then measured
        if (group.xtbHidden) this.setItemHidden(owner, group, false);
        buttons.forEach((button) => button.xtbHidden && this.setItemHidden(owner, button, false));
        const fullWidth = measure();
        if (usedWidth + fullWidth <= clipWidth) {
            return usedWidth + fullWidth;
        }

        const byPriority = buttons.map((button, idx) => ({ button, idx, priority: button.displayPriority ?? 0 }))
            .sort((a, b) => a.priority - b.priority || b.idx - a.idx);
        let width = fullWidth;
        for (const { button } of byPriority) {
            this.setItemHidden(owner, button, true);
            width = measure();
            if (usedWidth + width <= clipWidth) break;
        }

        if (usedWidth + width > clipWidth || buttons.every((button) => button.xtbHidden)) {
            // nothing of the group fits: hidden as a whole (its buttons in the overflow menu with it)
            buttons.forEach((button) => this.setItemHidden(owner, button, false));
            measure();
            this.setItemHidden(owner, group, true);
            return usedWidth + fullWidth;
        }
        return usedWidth + width;
    },

    resolveItem(item, clipWidth, usedWidth, owner) {
        if (this.isTableGroup(item)) {
            return this.resolveTableGroup(item, clipWidth, usedWidth, owner);
        }
        if (this.isOverflowGroup(item)) {
            const groupOwner = item.layout;
            for (const child of item.items.items) {
                if (child.isFill) continue;
                usedWidth = this.resolveItem(child, clipWidth, usedWidth, groupOwner);
            }
            this.syncGroupMoreMenu(groupOwner);
            return usedWidth;
        }

        usedWidth += this.getItemWidth(item);

        if (usedWidth > clipWidth) {
            if (!item.xtbHidden) this.setItemHidden(owner, item, true);
        } else if (item.xtbHidden) {
            this.setItemHidden(owner, item, false);
        }
        return usedWidth;
    },

    setItemHidden(owner, item, hidden) {
        const cell = item.getPositionEl?.().dom.parentNode;
        if (!cell) return;

        item.xtbHidden = hidden;
        item.hidden = hidden;

        if (hidden) {
            item.xtbWidth = cell.offsetWidth;
            cell.style.display = 'none';
            (owner.hiddens = owner.hiddens || []).push(item);
        } else {
            cell.style.display = '';
            if (owner.hiddens) {
                owner.hiddens.remove(item);
                if (owner.hiddens.length < 1) delete owner.hiddens;
            }
        }
    },

    syncGroupMoreMenu(groupOwner) {
        if (groupOwner.hiddens && !groupOwner.more) {
            groupOwner.initMore();
        } else if (!groupOwner.hiddens && groupOwner.more) {
            groupOwner.clearMenu();
            groupOwner.more.destroy();
            delete groupOwner.more;
        }
    },

    createMenuConfig : function(c, hideOnClick){
        var cfg = Ext.apply({}, c.initialConfig),
            group = c.toggleGroup;

        Ext.apply(cfg, {
            text: c.overflowText || c.text,
            iconCls: c.iconCls,
            icon: c.icon,
            itemId: c.itemId,
            disabled: c.disabled,
            handler: c.handler,
            scope: c.scope,
            menu: c.menu,
            hideOnClick: hideOnClick
        });
        if(group || c.enableToggle){
            Ext.apply(cfg, {
                group: group,
                checked: c.pressed,
                listeners: {
                    checkchange: function(item, checked){
                        c.toggle(checked);
                    }
                }
            });
        }
        delete cfg.ownerCt;
        delete cfg.xtype;
        delete cfg.id;
        return cfg;
    },

    // private
    addComponentToMenu : function(m, c){
        if(c instanceof Ext.Toolbar.Separator){
            m.add('-');
        }else if(Ext.isFunction(c.isXType)){
            if(c.isXType('splitbutton')){
                m.add(this.createMenuConfig(c, true));
            }else if(c.isXType('button')){
                m.add(this.createMenuConfig(c, !c.menu));
            }else if(c.isXType('buttongroup')){
                c.items.each(function(item){
                    // not the buttons hidden by the app
                    if (!item.hidden || item.xtbHidden) {
                        this.addComponentToMenu(m, item);
                    }
                }, this);
            }
        }
    },

    clearMenu : function(){
        var m = this.moreMenu;
        if(m && m.items){
            m.items.each(function(item){
                delete item.menu;
            });
        }
    },

    // private
    beforeMoreShow : function(m){
        // NOTE: the hidden items in the order of the toolbar (they are hidden by priority)
        const position = (c) => c.getPositionEl?.()?.dom;
        var h = m.showAll ? this.container.items.items : (this.hiddens || []).slice().sort((a, b) => {
                const pa = position(a), pb = position(b);
                return pa && pb ? (pa.compareDocumentPosition(pb) & Node.DOCUMENT_POSITION_PRECEDING ? 1 : -1) : 0;
            }),
            len = h.length,
            c,
            prev,
            needsSep = function(group, item){
                return group.isXType('buttongroup') && !(item instanceof Ext.Toolbar.Separator);
            };

        this.clearMenu();
        m.removeAll();
        for(var i = 0; i < len; i++){
            c = h[i];
            if(c.xtbHidden || m.showAll){
                if(prev && (needsSep(c, prev) || needsSep(prev, c))){
                    m.add('-');
                }
                this.addComponentToMenu(m, c);
                prev = c;
            }
        }
        // put something so the menu isn't empty
        // if no compatible items found
        if(m.items.length < 1){
            m.add(this.noItemsMenuText);
        }
    },

    initMore : function(){
        if(this.more) return;

        this.moreMenu = new Ext.menu.Menu({
            ownerCt : this.container,
            listeners: {
                beforeshow: this.beforeMoreShow,
                scope: this
            }
        });
        this.more = new Ext.Button({
            iconCls : 'x-toolbar-more-icon',
            cls     : 'x-toolbar-more',
            menu    : this.moreMenu,
            ownerCt : this.container
        });

        const referenceItem = this.hiddens && this.hiddens[0];
        const isRightRow = referenceItem?.el?.dom && this.rightTr?.contains(referenceItem.el.dom);

        var td = this.insertCell(this.more, isRightRow ? this.extrasTr : this.leftTr, 100);
        this.more.render(td);
    },

    destroy : function(){
        Ext.destroy(this.more, this.moreMenu);
        delete this.leftTr;
        delete this.centerTr;
        delete this.rightTr;
        delete this.extrasTr;
        Ext.layout.ToolbarLayout.superclass.destroy.call(this);
    }
});

Ext.Container.LAYOUTS.toolbar = Ext.layout.ToolbarLayout;