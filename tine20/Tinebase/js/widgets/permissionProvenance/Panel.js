/*
 * Tine 2.0
 *
 * @package     Tinebase
 * @subpackage  widgets
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/*global Ext, Tine, i18n*/

Ext.ns('Tine.widgets.permissionProvenance');

/**
 * the origin of rights and grants: which permissions there are and where they come from (paths as chips)
 *
 * modes:
 * - subject: the permissions of a user / group / role - application → object → permission
 * - membership: what a member gets through a group / role - application → object → permission, with a preview
 *   user: new / already there
 * - object: who has which permission on an object - recipient → permission
 *
 * The data comes from loadData (an async function), e.g. Admin.getEffectivePermissions, Admin.getMembershipEffect,
 * Admin.getObjectPermissions or Tinebase_Container.getContainerPermissions. Filters (application, object type,
 * search) work on the loaded data. A chip with a link opens the place where the path can be changed.
 *
 * @namespace   Tine.widgets.permissionProvenance
 * @class       Tine.widgets.permissionProvenance.Panel
 * @extends     Ext.Panel
 */
Tine.widgets.permissionProvenance.Panel = Ext.extend(Ext.Panel, {
    /**
     * @cfg {String} mode subject|membership|object
     */
    mode: 'subject',

    /**
     * @cfg {Function} loadData async function returning {results, rules?, members?}
     */
    loadData: null,

    /**
     * @cfg {Boolean} autoLoadData load when shown the first time
     */
    autoLoadData: true,

    /**
     * @cfg {Array} tbarItems additional toolbar items (e.g. a user picker)
     */
    tbarItems: null,

    layout: 'border',
    border: false,

    /**
     * @private
     */
    response: null,
    loaded: false,

    initComponent: function () {
        if (this.title === undefined) {
            this.title = i18n._('Effective permissions');
        }

        this.appFilter = new Ext.form.ComboBox({
            store: new Ext.data.ArrayStore({fields: ['value', 'text'], data: []}),
            mode: 'local',
            valueField: 'value',
            displayField: 'text',
            triggerAction: 'all',
            editable: false,
            width: 140,
            emptyText: i18n._('All applications'),
            // the object view is about one object
            hidden: this.mode === 'object',
            listeners: {scope: this, select: this.applyFilter}
        });
        this.objectTypeFilter = new Ext.form.ComboBox({
            store: new Ext.data.ArrayStore({fields: ['value', 'text'], data: []}),
            mode: 'local',
            valueField: 'value',
            displayField: 'text',
            triggerAction: 'all',
            editable: false,
            width: 120,
            emptyText: i18n._('All types'),
            hidden: this.mode === 'object',
            listeners: {scope: this, select: this.applyFilter}
        });
        this.searchField = new Ext.form.TextField({
            cls: 'tine-provenance-search',
            width: 160,
            emptyText: i18n._('Search'),
            enableKeyEvents: true,
            listeners: {
                scope: this,
                keyup: {fn: this.applyFilter, buffer: 300}
            }
        });
        this.membersButton = new Ext.Button({
            text: i18n._('Show members'),
            enableToggle: true,
            hidden: this.mode !== 'object',
            scope: this,
            handler: () => this.load()
        });

        this.tbar = (this.tbarItems || []).concat([
            this.appFilter,
            ' ',
            this.objectTypeFilter,
            ' ',
            this.searchField,
            this.membersButton,
            '->',
            {
                text: i18n._('Reload'),
                iconCls: 'x-tbar-loading',
                scope: this,
                handler: () => this.load()
            }
        ]);

        this.tree = new Ext.ux.tree.TreeGrid({
            region: 'center',
            // a table: no slide animation when a node is expanded
            animate: false,
            cls: 'tine-provenance-tree',
            enableSort: false,
            enableHdMenu: false,
            border: false,
            columns: this.getColumns(),
            root: new Ext.tree.AsyncTreeNode({text: 'root', expanded: true, children: []})
        });

        this.rulesGrid = new Ext.grid.GridPanel({
            region: 'south',
            title: i18n._('Rules'),
            height: 130,
            split: true,
            collapsible: true,
            // the effect of a membership has no rules
            hidden: this.mode === 'membership',
            border: false,
            store: new Ext.data.JsonStore({
                fields: ['id', 'app', 'label', 'description', 'source', 'permissions', 'condition', 'applies']
            }),
            autoExpandColumn: 'description',
            columns: [{
                header: i18n._('Rule'),
                dataIndex: 'label',
                width: 160,
                renderer: Ext.util.Format.htmlEncode
            }, {
                header: i18n._('Application'),
                dataIndex: 'app',
                width: 100,
                renderer: (app) => Ext.util.Format.htmlEncode(this.getAppTitle(app))
            }, {
                header: i18n._('Permissions'),
                dataIndex: 'permissions',
                width: 160,
                renderer: (permissions) => Ext.util.Format.htmlEncode((permissions || []).map(
                    (name) => this.getPermissionLabel({kind: 'grant', name: name})
                ).join(', '))
            }, {
                id: 'description',
                header: i18n._('Description'),
                dataIndex: 'description',
                renderer: (description, meta, record) => Ext.util.Format.htmlEncode(
                    [description, record.get('condition')].filter(Boolean).join(' ')
                )
            }, {
                header: i18n._('Applies'),
                dataIndex: 'applies',
                width: 70,
                hidden: this.mode !== 'subject',
                renderer: (applies) => applies === undefined ? '' : (applies ? i18n._('Yes') : i18n._('No'))
            }]
        });

        this.items = [this.tree, this.rulesGrid];

        Tine.widgets.permissionProvenance.Panel.superclass.initComponent.call(this);

        if (this.autoLoadData) {
            this.on('show', this.onFirstShow, this);
            this.on('activate', this.onFirstShow, this);
        }
    },

    afterRender: function () {
        Tine.widgets.permissionProvenance.Panel.superclass.afterRender.call(this);
        // a click on a chip with a link is a click on its tree node
        this.tree.on('click', (node, e) => {
            const target = e.getTarget('.tine-provenance-chip-link');
            if (target) {
                this.onChipClick(e, target);
            }
        });
        if (this.autoLoadData && this.isVisible() && !this.loaded) {
            this.onFirstShow();
        }
    },

    onFirstShow: function () {
        if (!this.loaded) {
            this.load();
        }
    },

    /**
     * @return {Array} the columns of the tree grid
     */
    getColumns: function () {
        const columns = [{
            header: this.mode === 'object' ? i18n._('Recipient') : i18n._('Application / object'),
            dataIndex: 'text',
            width: 320
        }, {
            header: i18n._('Granted'),
            dataIndex: 'grantedHtml',
            width: 70,
            tpl: new Ext.XTemplate('{grantedHtml}')
        }];
        if (this.mode === 'membership') {
            columns.push({
                header: i18n._('For the user'),
                dataIndex: 'previewHtml',
                width: 100,
                tpl: new Ext.XTemplate('{previewHtml}')
            });
        }
        columns.push({
            header: i18n._('Where from'),
            dataIndex: 'pathsHtml',
            width: 560,
            tpl: new Ext.XTemplate('{pathsHtml}')
        }, {
            header: i18n._('Conditions'),
            dataIndex: 'conditionsHtml',
            width: 160,
            tpl: new Ext.XTemplate('{conditionsHtml}')
        });
        return columns;
    },

    /**
     * (re)load the data
     */
    load: async function () {
        if (!this.loadData) {
            return;
        }
        this.loaded = true;
        const mask = this.rendered ? new Ext.LoadMask(this.getEl(), {msg: i18n._('Loading...')}) : null;
        if (mask) mask.show();
        try {
            this.response = await this.loadData({expandMembers: this.membersButton.pressed});
            this.initFilterStores();
            this.applyFilter();
            this.rulesGrid.getStore().loadData(this.response.rules || []);
            this.rulesGrid.setTitle(i18n._('Rules') + ' (' + (this.response.rules || []).length + ')');
            this.fireEvent('dataload', this, this.response);
        } catch (e) {
            this.loaded = false;
            Tine.Tinebase.ExceptionHandler.handleRequestException(e);
        } finally {
            if (mask) mask.hide();
        }
    },

    /**
     * @return {Array} [{permission, alreadyThere?}] of the response
     */
    getItems: function () {
        const items = ((this.response && this.response.results) || []).map((result) => {
            return this.mode === 'membership' ? result : {permission: result};
        });
        if (this.mode === 'object') {
            // the people with the right of a rule (right → role → members), e.g. "manage timeaccounts"
            ((this.response && this.response.ruleAccess) || []).forEach((ruleAccess) => {
                if (ruleAccess.permission) {
                    items.push({permission: ruleAccess.permission, ruleAccess: ruleAccess});
                }
            });
        }
        return items;
    },

    /**
     * @return {Object} the rule of the response with the given id
     */
    getRule: function (id) {
        return _.find((this.response && this.response.rules) || [], {id: id}) || {id: id, label: id};
    },

    initFilterStores: function () {
        const apps = {};
        const types = {};
        // the permissions of rules are rights of applications, not permissions on the object
        this.getItems().filter((item) => !item.ruleAccess).forEach(({permission}) => {
            const app = permission.object.app || '';
            apps[app] = this.getAppTitle(app);
            types[permission.object.type] = this.getObjectTypeLabel(permission.object.type);
        });
        const toData = (map) => [['', i18n._('All')]].concat(
            _.sortBy(Object.keys(map).map((key) => [key, map[key]]), (entry) => entry[1])
        );
        this.appFilter.getStore().loadData(toData(apps));
        this.objectTypeFilter.getStore().loadData(toData(types));
    },

    /**
     * build the tree from the loaded data and the filters
     */
    applyFilter: function () {
        const app = this.appFilter.getValue();
        const objectType = this.objectTypeFilter.getValue();
        const search = String(this.searchField.getValue() || '').trim().toLowerCase();

        const items = this.getItems().filter(({permission, ruleAccess}) => {
            if (app && !ruleAccess && (permission.object.app || '') !== app) return false;
            if (objectType && !ruleAccess && permission.object.type !== objectType) return false;
            if (search) {
                const text = [
                    this.getAppTitle(permission.object.app),
                    this.getObjectText(permission.object),
                    this.getSubjectText(permission.subject),
                    this.getPermissionLabel(permission.permission),
                    permission.permission.name,
                    ruleAccess ? this.getRule(ruleAccess.rule).label : ''
                ].concat(permission.paths.map((path) => this.getPathLabel(path))).join(' ').toLowerCase();
                if (text.indexOf(search) < 0) return false;
            }
            return true;
        });

        // a search shows the matching permissions at once
        this.expandGroups = !!search;
        const root = this.tree.getRootNode();
        root.attributes.children = this.mode === 'object' ? this.buildObjectTree(items) : this.buildSubjectTree(items);
        this.tree.getLoader().load(root, () => root.expand());
    },

    /**
     * application → object → permission
     */
    buildSubjectTree: function (items) {
        const apps = {};
        items.forEach((item) => {
            const permission = item.permission;
            const appName = permission.object.app || '';
            const app = apps[appName] = apps[appName] || {text: this.getAppTitle(appName), objects: {}};
            const objectKey = permission.object.type + ':' + permission.object.id;
            const object = app.objects[objectKey] = app.objects[objectKey] || {
                text: this.getObjectText(permission.object),
                items: []
            };
            object.items.push(item);
        });

        return _.sortBy(Object.keys(apps).map((appName) => {
            const app = apps[appName];
            const objects = _.sortBy(Object.keys(app.objects).map((key) => {
                const object = app.objects[key];
                return this.getGroupNode(object.text, object.items.map((item) => this.getPermissionNode(item)));
            }), 'sortText');
            return this.getGroupNode(app.text, objects);
        }), 'sortText');
    },

    /**
     * the three groups of the object view, so nobody stays invisible:
     * - "Has access": the recipients of grants and the people with a right that gives access (rules)
     * - "Can get access": the people with a right that lets them give themselves grants (rules)
     * - a hint line with the rules that depend on the single record (e.g. the attendees of an event)
     */
    buildObjectTree: function (items) {
        const ruleAccess = (this.response && this.response.ruleAccess) || [];
        const groupNodes = [];
        const addGroup = (text, effect) => {
            const children = this.buildRecipientNodes(items.filter((item) => {
                return effect === 'access'
                    ? !item.ruleAccess || item.ruleAccess.effect === effect
                    : item.ruleAccess && item.ruleAccess.effect === effect;
            })).concat(ruleAccess.filter((entry) => entry.missingRight && entry.effect === effect).map((entry) => {
                return this.getHintNode(String.format(
                    i18n._('Rule "{0}": the people are not shown - you need the Admin right "View roles"'),
                    this.getRule(entry.rule).label
                ), 'tine-provenance-members-hidden');
            }));
            if (children.length || effect === 'access') {
                const node = this.getGroupNode(text, children);
                node.expanded = true;
                node.cls = 'tine-provenance-effect-' + effect;
                groupNodes.push(node);
            }
        };
        addGroup(i18n._('Has access'), 'access');
        addGroup(i18n._('Can get access'), 'can_get_access');

        const perRecord = ((this.response && this.response.rules) || []).filter((rule) => rule.effect === 'per_record');
        if (perRecord.length) {
            groupNodes.push(this.getHintNode(String.format(
                i18n._('Also, depending on the single record: {0}'),
                perRecord.map((rule) => rule.label).join(', ')
            ), 'tine-provenance-per-record'));
        }
        return groupNodes;
    },

    /**
     * a line of text in the tree, e.g. a hint
     */
    getHintNode: function (text, cls) {
        return {
            text: Ext.util.Format.htmlEncode(text),
            leaf: true,
            cls: 'x-tree-noicon ' + (cls || ''),
            grantedHtml: '',
            previewHtml: '',
            pathsHtml: '',
            conditionsHtml: ''
        };
    },

    /**
     * recipient → permission (+ members of groups / roles)
     */
    buildRecipientNodes: function (items) {
        const recipients = {};
        items.forEach((item) => {
            const subject = item.permission.subject;
            const key = subject.type + ':' + subject.id;
            const recipient = recipients[key] = recipients[key] || {subject: subject, items: []};
            recipient.items.push(item);
        });

        const members = (this.response && this.response.members) || {};
        return _.sortBy(Object.keys(recipients).map((key) => {
            const recipient = recipients[key];
            const children = recipient.items.map((item) => this.getPermissionNode(item));
            if (members[key]) {
                children.push(this.getMembersNode(members[key]));
            }
            const node = this.getGroupNode(this.getSubjectText(recipient.subject), children);
            node.iconCls = this.getSubjectIconCls(recipient.subject);
            return node;
        }), 'sortText');
    },

    /**
     * a tree node with children (application, object, recipient) - shows how many permissions are granted
     */
    getGroupNode: function (text, children) {
        const permissions = this.collectPermissionNodes(children);
        const granted = permissions.filter((node) => node.granted).length;
        return {
            text: Ext.util.Format.htmlEncode(text),
            sortText: String(text).toLowerCase(),
            leaf: false,
            expanded: !!this.expandGroups,
            children: children,
            granted: granted > 0,
            grantedHtml: '<span class="tine-provenance-count">' + granted + ' / ' + permissions.length + '</span>',
            previewHtml: '',
            pathsHtml: '',
            conditionsHtml: ''
        };
    },

    collectPermissionNodes: function (nodes) {
        return _.flatten(nodes.map((node) => node.isPermission ? [node] : this.collectPermissionNodes(node.children || [])));
    },

    getPermissionNode: function (item) {
        const permission = item.permission;
        let label = this.getPermissionLabel(permission.permission);
        if (item.ruleAccess) {
            // the right of a rule, e.g. 'Manage timeaccounts (rule "Manage timeaccounts")'
            label = String.format(i18n._('{0} (rule "{1}")'), label, this.getRule(item.ruleAccess.rule).label);
        }
        let previewHtml = '';
        if (item.alreadyThere === true) {
            previewHtml = '<span class="tine-provenance-already">' + i18n._('already there') + '</span>';
        } else if (item.alreadyThere === false) {
            previewHtml = '<span class="tine-provenance-new">' + i18n._('new') + '</span>';
        }
        return {
            text: Ext.util.Format.htmlEncode(label),
            leaf: true,
            cls: 'x-tree-noicon',
            isPermission: true,
            granted: permission.granted,
            grantedHtml: permission.granted
                ? '<span class="tine-provenance-granted" ext:qtip="' + i18n._('granted') + '">✓</span>'
                : '<span class="tine-provenance-denied" ext:qtip="' + i18n._('not granted') + '">✗</span>',
            previewHtml: previewHtml,
            pathsHtml: this.getPathChips(permission.paths),
            conditionsHtml: (permission.conditions || []).map((condition) => {
                return '<span class="tine-provenance-condition'
                    + (condition.blocking ? ' tine-provenance-condition-blocking' : '') + '" ext:qtip="'
                    + Ext.util.Format.htmlEncode(condition.blocking ? i18n._('blocks the permission') : i18n._('hint'))
                    + '">' + Ext.util.Format.htmlEncode(condition.label) + '</span>';
            }).join('')
        };
    },

    getMembersNode: function (members) {
        if (members.missingRight) {
            // the admin of a container sees which group / role has a grant, but its members only with the right to
            // view groups / roles (the server sends no members then, not even their number)
            const text = members.missingRight === 'view_roles'
                ? i18n._('Members not shown: you need the Admin right "View roles"')
                : i18n._('Members not shown: you need the Admin right "View accounts"');
            return {
                text: Ext.util.Format.htmlEncode(text),
                leaf: true,
                cls: 'x-tree-noicon tine-provenance-members-hidden',
                grantedHtml: '',
                previewHtml: '',
                pathsHtml: '',
                conditionsHtml: ''
            };
        }
        const children = members.results.map((member) => {
            return {
                text: Ext.util.Format.htmlEncode(member.name || member.id),
                iconCls: this.getSubjectIconCls(member),
                leaf: true,
                grantedHtml: '',
                previewHtml: '',
                pathsHtml: '',
                conditionsHtml: ''
            };
        });
        let text = i18n._('Members') + ' (' + members.totalcount + ')';
        if (members.totalcount > members.results.length) {
            text += ' - ' + String.format(i18n._('the first {0}'), members.results.length);
        }
        return {
            text: Ext.util.Format.htmlEncode(text),
            leaf: false,
            expanded: false,
            children: children,
            grantedHtml: '',
            previewHtml: '',
            pathsHtml: '',
            conditionsHtml: ''
        };
    },

    /**
     * the chips of the paths - paths with the same label are one chip (e.g. "implied by Admin" for two checks)
     */
    getPathChips: function (paths) {
        const chips = [];
        const byKey = {};
        paths.forEach((path) => {
            const editAt = path.editAt && this.canOpen(path.editAt.type) ? path.editAt : null;
            const key = [path.source, this.getPathLabel(path), editAt ? editAt.type + ':' + editAt.id : ''].join('|');
            if (!byKey[key]) {
                byKey[key] = {paths: [], editAt: editAt};
                chips.push(byKey[key]);
            }
            byKey[key].paths.push(path);
        });
        return chips.map((chip) => this.getPathChip(chip.paths, chip.editAt)).join('');
    },

    /**
     * a chip for paths with the same label - with a link if they can be changed somewhere
     */
    getPathChip: function (paths, editAt) {
        const encode = Ext.util.Format.htmlEncode;
        // the tip is HTML (ext:qtip): the names in it are encoded, and then the whole tip for the attribute
        const tip = paths.map((path) => {
            let line = (path.chain || []).map((step) => encode(step.name || step.id)).join(' → ');
            if (path.appliedBy) {
                line += '<br>' + encode(i18n._('counts only for')) + ': ' + path.appliedBy.map(encode).join(', ');
            }
            return line;
        }).join('<br><br>') + (editAt ? '<br>' + encode(i18n._('click to change it')) : '');
        return '<span class="tine-provenance-chip tine-provenance-chip-' + encode(paths[0].source)
            + (editAt ? ' tine-provenance-chip-link' : '') + '"'
            + (editAt ? ' data-edit-type="' + encode(editAt.type) + '" data-edit-id="' + encode(editAt.id) + '"' : '')
            + ' ext:qtip="' + encode(tip) + '">'
            + encode(this.getPathLabel(paths[0])) + '</span>';
    },

    /**
     * e.g. "direct", "group X", "role Y via group X", "anyone", "implied by Admin", "inherited from /shared/…"
     */
    getPathLabel: function (path) {
        const step = (type) => _.find(path.chain || [], {type: type});
        const name = (s) => s ? (s.name || s.id) : '';
        switch (path.source) {
            case 'direct':
                return i18n._('direct');
            case 'group':
                return String.format(i18n._('group "{0}"'), name(step('group')));
            case 'role':
                return String.format(i18n._('role "{0}"'), name(step('role')));
            case 'group_role':
                return String.format(i18n._('role "{0}" via group "{1}"'), name(step('role')), name(step('group')));
            case 'anyone':
                return i18n._('anyone');
            case 'implied':
                return String.format(i18n._('implied by {0}'), path.impliedBy
                    ? this.getPermissionLabel(path.impliedBy) : '');
            case 'inherited':
                return String.format(i18n._('inherited from {0}'), path.inheritedFrom
                    ? (path.inheritedFrom.name || path.inheritedFrom.id) : '');
            case 'runtime':
                return i18n._('at runtime');
            default:
                return path.source;
        }
    },

    /**
     * the label of a right / grant - the backend has labels for rights, the grants are translated here
     */
    getPermissionLabel: function (permission) {
        // the titles of the grants grid are translated, the labels of grants from the backend not always (e.g. "read")
        const title = permission.kind !== 'right' && Tine.widgets.container.GrantsGrid.prototype[permission.name + 'Title'];
        if (title) {
            return i18n._(title);
        }
        if (permission.label) {
            return permission.label;
        }
        const match = String(permission.name).match(/^(.+)Grant$/);
        return match ? Ext.util.Format.capitalize(match[1]) : permission.name;
    },

    getAppTitle: function (appName) {
        if (!appName) {
            return i18n._('General');
        }
        const app = Tine.Tinebase.appMgr.get(appName);
        return app ? app.getTitle() : appName;
    },

    getObjectTypeLabel: function (type) {
        return {
            application: i18n._('Application'),
            container: i18n._('Container'),
            node: i18n._('Folder'),
            tag: i18n._('Tag'),
            customfield: i18n._('Custom field'),
            favorite: i18n._('Favorite'),
            mailaccount: i18n._('Email account')
        }[type] || type;
    },

    getObjectText: function (object) {
        if (object.type === 'application') {
            return i18n._('Rights of the application');
        }
        return this.getObjectTypeLabel(object.type) + ': ' + (object.name || object.id);
    },

    getSubjectText: function (subject) {
        if (subject.type === 'anyone') {
            return i18n._('Anyone');
        }
        const typeLabel = {user: i18n._('User'), group: i18n._('Group'), role: i18n._('Role')}[subject.type];
        return (typeLabel ? typeLabel + ': ' : '') + (subject.name || subject.id);
    },

    getSubjectIconCls: function (subject) {
        return {
            user: 'tinebase-accounttype-user',
            group: 'tinebase-accounttype-group',
            role: 'tinebase-accounttype-role',
            anyone: 'tinebase-accounttype-addressbook'
        }[subject.type] || '';
    },

    /**
     * the place to change a path can be opened (needs the Admin app)
     */
    canOpen: function (type) {
        if (!Tine.Tinebase.appMgr.get('Admin') || !Tine.Admin) {
            return false;
        }
        return {
            user: !!Tine.Admin.UserEditDialog,
            group: !!(Tine.Admin.Groups && Tine.Admin.Groups.EditDialog),
            role: !!(Tine.Admin.Roles && Tine.Admin.Roles.EditDialog),
            container: !!Tine.Admin.ContainerEditDialog,
            tag: !!(Tine.Admin.Tags && Tine.Admin.Tags.EditDialog),
            customfield: !!Tine.Admin.CustomfieldEditDialog
        }[type] || false;
    },

    onChipClick: function (e, target) {
        const type = target.getAttribute('data-edit-type');
        const id = target.getAttribute('data-edit-id');
        switch (type) {
            case 'user':
                Tine.Admin.UserEditDialog.openWindow({recordId: id});
                break;
            case 'group':
                Tine.Admin.Groups.EditDialog.openWindow({recordId: id});
                break;
            case 'role':
                Tine.Admin.Roles.EditDialog.openWindow({role: new Tine.Tinebase.Model.Role({id: id}, id)});
                break;
            case 'container':
                Tine.Admin.ContainerEditDialog.openWindow({recordId: id});
                break;
            case 'tag':
                Tine.Admin.Tags.EditDialog.openWindow({tag: new Tine.Tinebase.Model.Tag({id: id}, id)});
                break;
            case 'customfield':
                Tine.Admin.CustomfieldEditDialog.openWindow({recordId: id});
                break;
        }
    }
});

/**
 * the views need the Admin rights to view accounts, roles and containers
 *
 * @return {Boolean}
 */
Tine.widgets.permissionProvenance.hasViewRights = function () {
    if (!Tine.Tinebase.appMgr.get('Admin') || !Tine.Admin || !Tine.Admin.registry) {
        return false;
    }
    return ['accounts', 'roles', 'containers'].every((resource) => {
        return Tine.Tinebase.common.hasRight('view', 'Admin', resource)
            || Tine.Tinebase.common.hasRight('manage', 'Admin', resource);
    });
};

/**
 * "Who has access, and why": the permissions of an object in a window
 *
 * @param {Object} config {objectType, objectId, title?}
 * @return {Ext.Window}
 */
Tine.widgets.permissionProvenance.openObjectWindow = function (config) {
    const isContainer = config.objectType === 'container';
    const panel = new Tine.widgets.permissionProvenance.Panel({
        mode: 'object',
        title: '',
        header: false,
        autoLoadData: false,
        loadData: ({expandMembers}) => {
            if (isContainer && !Tine.widgets.permissionProvenance.hasViewRights()) {
                return Tine.Tinebase_Container.getContainerPermissions(config.objectId, expandMembers);
            }
            return Tine.Admin.getObjectPermissions(config.objectType, config.objectId, expandMembers);
        }
    });
    const win = new Ext.Window({
        title: config.title || i18n._('Who has access, and why'),
        width: 1100,
        height: 600,
        layout: 'fit',
        modal: true,
        cls: 'tine-provenance-window',
        items: [panel]
    });
    win.show();
    panel.load();
    return win;
};

/**
 * the object view can be opened: with the Admin view rights, or for a container as its admin
 *
 * @param {String} objectType
 * @param {Object} grants the account grants of the current user on the object (containers)
 * @return {Boolean}
 */
Tine.widgets.permissionProvenance.canOpenObjectView = function (objectType, grants) {
    if (Tine.widgets.permissionProvenance.hasViewRights()) {
        return true;
    }
    return objectType === 'container' && !!(grants && grants.adminGrant);
};

/**
 * "Effect of a membership": what a member gets through a group / role - with a preview user (new / already there)
 *
 * @param {Object} config {type: group|role, getId: function returning the id of the group / role, title}
 * @return {Tine.widgets.permissionProvenance.Panel}
 */
Tine.widgets.permissionProvenance.createMembershipPanel = function (config) {
    let previewUserId = null;
    let panel = null;
    const userPicker = new Tine.Addressbook.SearchCombo({
        cls: 'tine-provenance-user-picker',
        userOnly: true,
        width: 200,
        emptyText: i18n._('Preview for a user...'),
        listeners: {
            select: (combo, record) => {
                previewUserId = record.get('account_id') || null;
                panel.load();
            },
            change: (combo, value) => {
                if (!value && previewUserId) {
                    previewUserId = null;
                    panel.load();
                }
            }
        }
    });
    panel = new Tine.widgets.permissionProvenance.Panel({
        mode: 'membership',
        title: config.title || i18n._('Effect of a membership'),
        tbarItems: [userPicker, ' '],
        loadData: () => {
            const id = config.getId();
            if (!id) {
                return Promise.resolve({results: [], totalcount: 0});
            }
            return Tine.Admin.getMembershipEffect(config.type, id, previewUserId);
        }
    });
    return panel;
};

/**
 * button "Who has access, and why" for the grants of an object - null if the user can't open the object view
 *
 * @param {Function} getObject returns {type, id, name?} of the object (null while it isn't saved)
 * @param {String} objectType the type of the object (to check the rights before it is known)
 * @param {Object} grants the account grants of the current user on the object (containers)
 * @return {Ext.Button|null}
 */
Tine.widgets.permissionProvenance.createObjectButton = function (getObject, objectType, grants) {
    if (!objectType || !Tine.widgets.permissionProvenance.canOpenObjectView(objectType, grants)) {
        return null;
    }
    return new Ext.Button({
        text: i18n._('Who has access, and why'),
        iconCls: 'action_managePermissions',
        handler: () => {
            const object = getObject();
            if (!object || !object.id) {
                Ext.Msg.alert(i18n._('Who has access, and why'), i18n._('Please save it first.'));
                return;
            }
            Tine.widgets.permissionProvenance.openObjectWindow({
                objectType: object.type,
                objectId: object.id,
                title: i18n._('Who has access, and why') + (object.name ? ': ' + object.name : '')
            });
        }
    });
};
