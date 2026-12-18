/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiß <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */
Ext.ns('Tine.Admin.config');

/**
 * picks an application, a model or a field of a model: "Sales", "Sales_Model_Boilerplate" or
 * "Sales_Model_Boilerplate.boilerplate" - the keys / values of a config of type array with the type modelPath
 * (Tinebase_Config_Abstract::TYPE_MODEL_PATH), e.g. Tinebase markdown.breaksOverrides
 *
 * The list matches the typed text anywhere (title or path). A value that is not in the list (e.g. of a model that
 * doesn't exist anymore) is shown as it is.
 */
Tine.Admin.config.ModelPathPicker = Ext.extend(Ext.form.ComboBox, {
    /**
     * @cfg {String} fieldSpecialType
     * only the fields of this special type (e.g. markdown) and the models / applications that have such fields
     */
    fieldSpecialType: null,

    mode: 'local',
    triggerAction: 'all',
    editable: true,
    forceSelection: true,
    valueField: 'path',
    displayField: 'title',
    minListWidth: 400,

    initComponent() {
        this.emptyText = this.emptyText || Tine.Tinebase.appMgr.get('Admin').i18n._('Application, model or field ...');
        this.store = new Ext.data.JsonStore({
            fields: ['path', 'title', 'search'],
            data: Tine.Admin.config.ModelPathPicker.getPaths(this.fieldSpecialType)
        });
        this.on('beforequery', this.onBeforeQuery, this);

        Tine.Admin.config.ModelPathPicker.superclass.initComponent.call(this);
    },

    /**
     * matches the typed text anywhere in the title or the path (the local query of the combo matches the start only)
     */
    onBeforeQuery(qe) {
        const query = String(qe.query || '').toLowerCase();
        if (qe.forceAll || !query) {
            this.store.clearFilter();
        } else {
            this.store.filterBy((record) => record.get('search').indexOf(query) >= 0);
        }
        this.lastQuery = qe.query;
        this.selectedIndex = -1;
        this.onLoad();
        qe.cancel = true;
    },

    setValue(value) {
        if (value && this.store.findExact('path', value) < 0) {
            this.store.add([new this.store.recordType({path: value, title: value, search: String(value).toLowerCase()})]);
        }
        return Tine.Admin.config.ModelPathPicker.superclass.setValue.call(this, value);
    }
});

/**
 * the applications, models and fields to pick: [{path, title, search}]
 *
 * @static
 * @param {String} fieldSpecialType see above
 * @return {Array}
 */
Tine.Admin.config.ModelPathPicker.getPaths = function(fieldSpecialType) {
    const apps = {};
    const models = [];
    const fields = [];

    Tine.Tinebase.data.RecordMgr.items.forEach((recordClass) => {
        const appName = recordClass.getMeta('appName');
        const className = recordClass.getPhpClassName();
        if (!appName || !className || !Tine.Tinebase.appMgr.get(appName)) {
            return;
        }
        const modelTitle = `${recordClass.getAppName()} › ${recordClass.getRecordName()}`;
        const modelFields = _.reduce(recordClass.getModelConfiguration?.()?.fields || {}, (result, definition, name) => {
            if (!fieldSpecialType || definition?.specialType === fieldSpecialType) {
                const label = definition?.label ? Tine.Tinebase.appMgr.get(appName).i18n._hidden(definition.label) : name;
                result.push({path: `${className}.${name}`, title: `${modelTitle} › ${label}`});
            }
            return result;
        }, []);
        if (fieldSpecialType && !modelFields.length) {
            return;
        }

        apps[appName] = recordClass.getAppName();
        models.push({path: className, title: modelTitle});
        fields.push(...modelFields);
    });

    const paths = _.sortBy(Object.keys(apps).map((appName) => ({path: appName, title: apps[appName]})), 'title')
        .concat(_.sortBy(models, 'title'), _.sortBy(fields, 'title'));

    return paths.map((path) => ({
        ...path,
        title: `${path.title} (${path.path})`,
        search: `${path.title} ${path.path}`.toLowerCase()
    }));
};

Ext.reg('admin-config-modelpathpicker', Tine.Admin.config.ModelPathPicker);

/**
 * the title of a path (e.g. "Sales › Textbaustein (Sales_Model_Boilerplate)"), the path itself if it is unknown
 *
 * @static
 * @param {String} path
 * @param {String} fieldSpecialType see getPaths()
 * @return {String}
 */
Tine.Admin.config.ModelPathPicker.getTitle = function(path, fieldSpecialType) {
    const titles = Tine.Admin.config.ModelPathPicker.titles = Tine.Admin.config.ModelPathPicker.titles || {};
    const cacheKey = fieldSpecialType || '';
    if (!titles[cacheKey]) {
        titles[cacheKey] = _.fromPairs(Tine.Admin.config.ModelPathPicker.getPaths(fieldSpecialType)
            .map((entry) => [entry.path, entry.title]));
    }
    return titles[cacheKey][path] || path;
};
