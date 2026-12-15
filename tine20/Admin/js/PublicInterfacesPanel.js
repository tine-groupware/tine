/*
 * Tine 2.0
 *
 * @package     Admin
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/*global Ext, Tine*/

Ext.ns('Tine.Admin');

/**
 * the register of the public interfaces (Admin.getPublicInterfaces): everything that can be called without a login,
 * with its state, how it is secured, the data it touches and as whom it acts
 *
 * @namespace   Tine.Admin
 * @class       Tine.Admin.PublicInterfacesPanel
 * @extends     Ext.grid.GridPanel
 */
Tine.Admin.PublicInterfacesPanel = Ext.extend(Ext.grid.GridPanel, {
    cls: 'tine-public-interfaces',
    border: false,
    stripeRows: true,
    loadMask: true,
    autoExpandColumn: 'description',

    initComponent: function () {
        this.app = Tine.Tinebase.appMgr.get('Admin');
        const _ = this.app.i18n._.bind(this.app.i18n);

        this.typeLabels = {
            route: _('Route'),
            http: _('HTTP API'),
            json: _('JSON API'),
            jsonPublic: _('JSON API (public class)'),
            setup: _('Setup'),
            cli: _('Command line')
        };
        this.securedByLabels = {
            none: _('nothing'),
            token: _('secret in the link'),
            jwt: _('signed token (JWT)'),
            apiKey: _('API key'),
            ip: _('IP address'),
            credentials: _('username and password'),
            password: _('password of the link or poll'),
            protocol: _('protocol (OAuth2 / OpenID Connect / SAML)')
        };
        this.actsAsLabels = {
            anonymous: _('anonymous'),
            linkCreator: _('creator of the link'),
            urlOwner: _('owner of the URL'),
            routeRole: _('anonymous with roles'),
            tokenUser: _('the user who logs in')
        };

        this.store = new Ext.data.GroupingStore({
            reader: new Ext.data.JsonReader({
                idProperty: 'id',
                fields: ['id', 'type', 'application', 'applicationTitle', 'name', 'handler', 'enabled',
                    'applicationEnabled', 'switches', 'securedBy', 'models', 'actsAs', 'roles', 'description',
                    'documented']
            }),
            groupField: 'applicationTitle',
            sortInfo: {field: 'applicationTitle', direction: 'ASC'}
        });

        this.view = new Ext.grid.GroupingView({
            forceFit: true,
            groupTextTpl: '{text} ({[values.rs.length]})',
            emptyText: _('No public interfaces found.')
        });

        this.columns = [
            {id: 'enabled', header: _('State'), dataIndex: 'enabled', width: 50, renderer: this.renderState.createDelegate(this)},
            {id: 'applicationTitle', header: _('Application'), dataIndex: 'applicationTitle', width: 80, hidden: true},
            {id: 'type', header: _('Type'), dataIndex: 'type', width: 70, renderer: (type) => Ext.util.Format.htmlEncode(this.typeLabels[type] || type)},
            {id: 'name', header: _('Interface'), dataIndex: 'name', width: 200, renderer: this.renderName.createDelegate(this)},
            {id: 'description', header: _('Description'), dataIndex: 'description', width: 180, renderer: this.renderDescription.createDelegate(this)},
            {id: 'securedBy', header: _('Secured by'), dataIndex: 'securedBy', width: 110, renderer: this.renderSecuredBy.createDelegate(this)},
            {id: 'actsAs', header: _('Acts as'), dataIndex: 'actsAs', width: 100, renderer: this.renderActsAs.createDelegate(this)},
            {id: 'models', header: _('Data'), dataIndex: 'models', width: 160, renderer: this.renderModels.createDelegate(this)},
            {id: 'switches', header: _('Switched on by'), dataIndex: 'switches', width: 130, renderer: this.renderSwitches.createDelegate(this)}
        ];

        this.searchField = new Ext.ux.SearchField({
            width: 200,
            emptyText: _('Search'),
            cls: 'tine-public-interfaces-search',
            onTrigger1Click: () => { this.searchField.setValue(''); this.applyFilter(); },
            onTrigger2Click: () => this.applyFilter()
        });
        this.searchField.on('keyup', () => this.applyFilter(), this, {buffer: 300});
        this.onlyEnabledButton = new Ext.Button({
            text: _('Only switched on'),
            enableToggle: true,
            cls: 'tine-public-interfaces-only-enabled',
            toggleHandler: () => this.applyFilter()
        });

        this.tbar = [this.searchField, ' ', this.onlyEnabledButton];

        this.actionToolbar = new Ext.Toolbar({
            items: [{
                text: _('Refresh'),
                iconCls: 'action_login',
                scale: 'medium',
                rowspan: 2,
                iconAlign: 'top',
                handler: () => this.loadData()
            }, {
                text: _('Applications'),
                iconCls: 'admin-node-applications',
                scale: 'medium',
                rowspan: 2,
                iconAlign: 'top',
                tooltip: _('Applications can be switched on and off and configured in the applications module.'),
                handler: () => this.openApplications()
            }]
        });

        Tine.Admin.PublicInterfacesPanel.superclass.initComponent.call(this);

        this.on('render', () => this.loadData(), this, {single: true});
    },

    getActionToolbar: function () {
        return this.actionToolbar;
    },

    loadData: async function () {
        this.loadMask?.show?.();
        try {
            const response = await Tine.Admin.getPublicInterfaces();
            const data = response.results.map((entry) => Object.assign({}, entry, {
                applicationTitle: this.getApplicationTitle(entry.application)
            }));
            this.store.loadData(data);
            this.applyFilter();
        } finally {
            this.loadMask?.hide?.();
        }
    },

    getApplicationTitle: function (appName) {
        const app = Tine.Tinebase.appMgr.get(appName);
        return app ? app.getTitle() : appName;
    },

    applyFilter: function () {
        const search = String(this.searchField.getValue() || '').toLowerCase().trim();
        const onlyEnabled = this.onlyEnabledButton.pressed;
        this.store.filterBy((record) => {
            if (onlyEnabled && !record.get('enabled')) {
                return false;
            }
            if (!search) {
                return true;
            }
            const text = [record.get('applicationTitle'), record.get('name'), record.get('handler'),
                record.get('description'), (record.get('models') || []).map((model) => model.model).join(' ')
            ].join(' ').toLowerCase();
            return text.indexOf(search) >= 0;
        });
    },

    renderState: function (enabled, metadata, record) {
        const _ = this.app.i18n._.bind(this.app.i18n);
        let reason = '';
        if (!record.get('applicationEnabled')) {
            reason = _('The application is switched off.');
        } else if (!enabled) {
            reason = _('A switch is off.');
        }
        if (reason) {
            metadata.attr = 'ext:qtip="' + Ext.util.Format.htmlEncode(Ext.util.Format.htmlEncode(reason)) + '"';
        }
        return '<span class="tine-public-interfaces-state tine-public-interfaces-state-' + (enabled ? 'on' : 'off') + '">'
            + Ext.util.Format.htmlEncode(enabled ? _('on') : _('off')) + '</span>';
    },

    renderName: function (name, metadata, record) {
        metadata.attr = 'ext:qtip="' + Ext.util.Format.htmlEncode(Ext.util.Format.htmlEncode(record.get('handler') || '')) + '"';
        return '<span class="tine-public-interfaces-name">' + Ext.util.Format.htmlEncode(name) + '</span>';
    },

    renderDescription: function (description, metadata, record) {
        const _ = this.app.i18n._.bind(this.app.i18n);
        if (!record.get('documented')) {
            return '<span class="tine-public-interfaces-undocumented">' + Ext.util.Format.htmlEncode(_('no details declared')) + '</span>';
        }
        return Ext.util.Format.htmlEncode(description || '');
    },

    renderSecuredBy: function (securedBy) {
        return (securedBy || []).map((value) => Ext.util.Format.htmlEncode(this.securedByLabels[value] || value)).join(', ');
    },

    renderActsAs: function (actsAs, metadata, record) {
        const roles = record.get('roles') || [];
        return (actsAs || []).map((value) => {
            const label = Ext.util.Format.htmlEncode(this.actsAsLabels[value] || value);
            // the roles of the route (PUBLIC_USER_ROLES)
            return value === 'routeRole' && roles.length
                ? label + ': ' + roles.map((role) => Ext.util.Format.htmlEncode(role)).join(', ')
                : label;
        }).join(', ');
    },

    renderModels: function (models) {
        const _ = this.app.i18n._.bind(this.app.i18n);
        return (models || []).map((model) => {
            const recordClass = Tine.Tinebase.data.RecordMgr.get(model.model);
            const name = recordClass ? recordClass.getRecordsName() : (model.label || model.model);
            return Ext.util.Format.htmlEncode(name) + ' (' + Ext.util.Format.htmlEncode(model.access === 'write' ? _('write') : _('read')) + ')';
        }).join(', ');
    },

    renderSwitches: function (switches, metadata, record) {
        const _ = this.app.i18n._.bind(this.app.i18n);
        const parts = [Ext.util.Format.htmlEncode(String.format(_('Application {0}'), record.get('applicationTitle')))
            + (record.get('applicationEnabled') ? '' : ' (' + Ext.util.Format.htmlEncode(_('off')) + ')')];
        (switches || []).forEach((switchInfo) => {
            const typeLabel = switchInfo.type === 'feature' ? _('Feature') : (switchInfo.type === 'app' ? _('Application') : _('Configuration'));
            parts.push(Ext.util.Format.htmlEncode(typeLabel + ' „' + switchInfo.label + '“')
                + ' (' + Ext.util.Format.htmlEncode(switchInfo.enabled ? _('on') : _('off')) + ')');
        });
        return parts.join('<br />');
    },

    /**
     * the applications module: applications are switched on / off and configured there
     */
    openApplications: function () {
        const tree = Ext.getCmp('admin-tree');
        const node = tree?.getNodeById('applications');
        if (node) {
            node.select();
            tree.fireEvent('click', node);
        }
    }
});

Tine.Admin.registerItem({
    text: 'Public interfaces', // _('Public interfaces')
    iconCls: 'admin-node-applications',
    pos: 450,
    dataPanelType: 'Tine.Admin.PublicInterfacesPanel',
    viewRight: 'apps',
    hidden: !Tine.Admin.showModule('publicinterfaces')
});
