const OneIsTruePlugin = function(config) {
    Ext.apply(this, config);
}

Object.assign(OneIsTruePlugin.prototype, {
    /**
     * @cfg {String}
     */
    field: null,

    /**
     * @cfg {Function} groupFn (record) => key: one record per group is true (e.g. per parent), default: one of all
     */
    groupFn: null,

    init: function(grid) {
        this.grid = grid;
        this.bindStore();
        // NOTE: the handlers change records while records are added / removed. The view of the grid must have
        //       inserted / removed their rows before: it updates a row by its index (GridView.refreshRow), a change
        //       before updates the row of another record. The view binds the store when the grid is rendered
        //       (GridPanel.onRender) - so the handlers are bound again then, after the ones of the view.
        if (!grid.rendered) {
            grid.on('render', this.bindStore, this, {single: true});
        }
    },

    /**
     * (re)binds the handlers of the store - after the handlers bound before
     */
    bindStore: function() {
        const store = this.grid.store;
        Object.entries(this.getStoreListeners()).forEach(([eventName, fn]) => {
            store.un(eventName, fn, this);
            store.on(eventName, fn, this);
        });
    },

    /**
     * @returns {Object} the handlers of the store events, by event name (scope: the plugin)
     */
    getStoreListeners: function() {
        return {
            add: this.onStoreAdd,
            update: this.onStoreUpdate
        };
    },

    onStoreAdd: function(store, records) {
        records.forEach((record) => this.onStoreUpdate(store, record));
    },

    // a record that is true unsets the others (of its group, see groupFn)
    onStoreUpdate: function(store, record) {
        const sameGroup = (a, b) => !this.groupFn || this.groupFn(a) === this.groupFn(b);
        if (this.field && !!+record.get(this.field)) {
            store.each((r) => {
                if (r !== record && sameGroup(r, record) && !!+r.get(this.field)) {
                    r.set(this.field, false);
                }
            });
        }
    }
})


Ext.preg('tb-grid-one-is-true', OneIsTruePlugin);

export default OneIsTruePlugin
