/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Stefanie Stamer <s.stamer@metaways.de>
 * @copyright   Copyright (c) 2017-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

Ext.ns('Tine.CrewScheduling');

/**

* @namespace   Tine.CrewScheduling

* @class       Tine.CrewScheduling.Application

* @extends     Tine.Tinebase.Application

*/

Tine.CrewScheduling.Application = Ext.extend(Tine.Tinebase.Application, {

    /**
     * Get translated application title of the calendar application
     *
     * @return {String}
     */
    getTitle: function() {
        return this.i18n.ngettext('CrewScheduling', 'CrewSchedulings', 1);
    },
    

    routes: {
        'showPoll/(.*)': 'showPoll'
    },

    /**
     * shows the period, sites and event types of a poll in the crew scheduling
     *
     * example: https://tine.example.com/#/CrewScheduling/showPoll/<poll id>
     *
     * @param {String} pollId
     * @return {Promise}
     */
    showPoll: function(pollId) {
        Tine.Tinebase.MainScreenPanel.show(this);
        return this.getMainScreen().showPoll(pollId);
    },

    registerCoreData: function() {
        Tine.log.info('Tine.CrewScheduling.Application - registering core data ... ');
        Tine.CoreData.Manager.registerGrid('cs_scheduling_role', Tine.CrewScheduling.SchedulingRoleGridPanel, {});
    }
});

Tine.Addressbook.Model.ContactMixin.statics.favorite_day = {
    initComponent: function() {
        var bydayItems = [],
            wkdays = ['SU', 'MO', 'TU', 'WE', 'TH', 'FR', 'SA'];

        for (var i=0,d; i<7; i++) {
            d = (i+Ext.DatePicker.prototype.startDay)%7;
            bydayItems.push({
                boxLabel: Date.dayNames[d],
                name: wkdays[d],
                checked: false
            })
        }

        this.byday = new Ext.form.CheckboxGroup({
            cls: 'favorite_days',
            hideLabel: true,
            items: bydayItems
        });

        this.supr().initComponent.call(this);
    },
    afterRender: function() {
        this.supr().afterRender.call(this);
        this.byday.render(this.el.parent());
        this.el.setStyle('display', 'none');
    },
    getValue: function() {
        var values = this.byday.getValue(),
            result = [],
            _ = window.lodash;

        _.each(values, function(day) {
            result.push(day.name);
        });

        return result.toString();
    },
    setValue: function(v) {
        var _ = window.lodash,
            values = _.isString(v) ? v.split(',') :
                     _.isArray(v) ? v : [];

        if (this.byday.items instanceof Array) {
            _.each(this.byday.items, function (day) {
                if (_.indexOf(values, day.name) > -1) {
                    day.checked = true;
                }
            });
        }

        return this;
    }
};
