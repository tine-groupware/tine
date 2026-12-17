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
        const sameGroup = (a, b) => !this.groupFn || this.groupFn(a) === this.groupFn(b);
        const fn = (store, record, operation) => {
            if (this.field && !!+record.get(this.field)) {
                store.each((r) => {
                    if (r !== record && sameGroup(r, record) && !!+r.get(this.field)) {
                        r.set(this.field, false);
                    }
                })
            }
        }

        grid.store.on('add', (store, rs) => {
            rs.forEach((r) => {fn(store, r)});
        });
        grid.store.on('update', fn);
    }
})


Ext.preg('tb-grid-one-is-true', OneIsTruePlugin);

export default OneIsTruePlugin
