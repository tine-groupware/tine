/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2017-2026 Metaways Infosystems GmbH (http://www.metaways.de)
 *
 */

/*global Ext*/

require("../../../styles/ux/form/PeriodPicker.scss");

Ext.ns('Ext.ux', 'Ext.ux.form');
/**
 * A combination range and paging control
 *
 * @namespace   Ext.ux.form
 * @class       Ext.ux.form.PeriodPicker
 * @extends     Ext.form.Field
 */
Ext.ux.form.PeriodPicker = Ext.extend(Ext.form.Field, {

    /**
     * @cfg {String} availableRanges
     * ranges available in range picker: day, week, month, quarter, halfyear, year, custom
     * - halfyear: january to june or july to december
     * - custom: from any day to any day, picked in a menu - prev / next move it by its number of days
     */
    availableRanges: 'day,week,month,quarter,year',

    /**
     * @cfg {String} range
     * initial range
     */
    range: 'month',

    /**
     * @cfg {Date} startDate
     * defaults to toDay, will be constraint to period, gets overwritten by value
     */
    startDate: null,

    /**
     * @cfg {Boolean} periodIncludesUntil
     * the period includes until timestamp
     */
    periodIncludesUntil: false,

    initComponent: function() {
        Ext.ux.form.PeriodPicker.superclass.initComponent.call(this);

        this.value = Ext.ux.form.PeriodPicker.getPeriod(this.value ? this.value.from : this.startDate || new Date(), this.range, this.periodIncludesUntil);
        this.startDate = this.value.from;
        this.startValue = this.value;
    },

    /**
     * @return {Object} {from: Date, until: Date}
     */
    getValue: function() {
        return this.value;
    },

    /**
     * @param {Object} value {from: Date, until: Date}
     * @param {String} range (optional) range of the value, e.g. 'custom' - else the range the value fits
     */
    setValue: function(value, range) {
        const PP = Ext.ux.form.PeriodPicker;
        value.from = Ext.isDate(value.from) ? value.from : Date.parseDate(value.from, Date.patterns.ISO8601Long);
        value.until = Ext.isDate(value.until) ? value.until : Date.parseDate(value.until, Date.patterns.ISO8601Long);

        this.range = range && this.availableRanges.split(',').indexOf(range) >= 0 ? range :
            PP.getRange(value, this.availableRanges, this.periodIncludesUntil);
        this.value = this.range === 'custom' ?
            PP.getCustomPeriod(value.from, PP.getLastDay(value, this.periodIncludesUntil), this.periodIncludesUntil) :
            PP.getPeriod(value.from, this.range , this.periodIncludesUntil);
        this.startDate = this.value.from;

        this.getRangeCombo().setValue(this.range);
        let dateString;

        switch(this.range) {
            case 'day':
                dateString = Tine.Tinebase.common.dateRenderer(this.startDate);
                break;
            case 'week':
                // NOTE: '+1' is to ensure we display the ISO8601 based week where weeks always start on monday!
                const wkStart = this.startDate.add(Date.DAY, this.startDate.getDay() < 1 ? 1 : 0);
                dateString = wkStart.getWeekOfYear() + ' - ' + (wkStart.getWeekOfYear() === 1 ? this.value.until.format('Y') : this.startDate.format('Y'))
                break;
            case 'month':
                dateString = Date.getShortMonthName(this.startDate.getMonth()) + ' ' + this.startDate.format('Y');
                break;
            case 'quarter':
                dateString = Math.ceil(+this.startDate.format('n')/3) + ' - ' + this.startDate.format('Y');
                break;
            case 'halfyear':
                dateString = Date.getShortMonthName(this.startDate.getMonth()) + ' - ' +
                    Date.getShortMonthName(this.startDate.getMonth() + 5) + ' ' + this.startDate.format('Y');
                break;
            case 'year':
                dateString = this.startDate.format('Y');
                break;
            case 'custom':
                // NOTE: without weekday - the period picker is narrow
                dateString = [this.startDate, PP.getLastDay(this.value, this.periodIncludesUntil)].map((date) => {
                    return Tine.Tinebase.common.dateRenderer.call({format: ['medium']}, date);
                }).join(' - ');
                break;
        }
        this.setPeriodText(dateString, new Date().between(this.value.from, this.value.until));

        if (JSON.stringify(this.value) !== JSON.stringify(this.startValue)) {
            this.fireEvent('change', this, this.value, this.startValue);
        }

        this.startValue = this.value;
    },

    reset : function() {
        this.originalValue = this.startValue;

        Ext.ux.form.PeriodPicker.superclass.reset.apply(this, arguments);
    },

    setStartDate: function(startDate) {
        var value = this.range === 'custom' ?
            // a custom period keeps its number of days
            Ext.ux.form.PeriodPicker.getCustomPeriod(startDate, startDate.add(Date.DAY, this.getNumberOfDays() - 1), this.periodIncludesUntil) :
            Ext.ux.form.PeriodPicker.getPeriod(startDate, this.range, this.periodIncludesUntil);
        this.setValue(value, this.range);
    },

    /**
     * @return {Number} the number of days of the period
     */
    getNumberOfDays: function() {
        const lastDay = Ext.ux.form.PeriodPicker.getLastDay(this.value, this.periodIncludesUntil);
        // NOTE: round - a day has 23 or 25 hours when the daylight saving time starts or ends
        return Math.round((lastDay.getTime() - this.value.from.clearTime(true).getTime()) / 86400000) + 1;
    },

    setPeriodText: function(text, isThis) {
        this.el[(isThis ? 'add' : 'remove') + 'Class']('ux-pp-this');
        this.el.child('.ux-pp-period').update(Ext.util.Format.htmlEncode(text));
    },

    // private
    onRangeComboChange: function() {
        const range = this.getRangeCombo().getValue();
        if (range === 'custom') {
            // keep the current period until the user picked the days in the menu
            this.setValue({from: this.value.from, until: this.value.until}, range);
            this.getCustomPeriodMenu().show(this.el.child('.ux-pp-period'));
        } else {
            this.setValue(Ext.ux.form.PeriodPicker.getPeriod(this.startDate, range, this.periodIncludesUntil), range);
        }
    },

    // private
    onClick: function(e) {
        var mode = e.getTarget('.ux-pp-mode'),
            prev = e.getTarget('.ux-pp-prev'),
            next = e.getTarget('.ux-pp-next'),
            period = e.getTarget('.ux-pp-period');

        if (mode) {
            var newMode = this.mode != 'absolute' ? 'absolute' : 'relative';
            mode.removeClass('ux-pp-mode-' + this.mode);
            mode.addClass('ux-pp-mode-' + newMode);
            this.mode = newMode;

            // set period!
        } else if (next) {
            this.setStartDate(this.value.until.add(Date.SECOND, this.periodIncludesUntil ? 1 : 0));
        } else if (prev) {
            this.setStartDate(this.value.from.add(Date.DAY, this.range === 'custom' ? -1 * this.getNumberOfDays() : -1));
        } else if (period) {
            (this.range === 'custom' ? this.getCustomPeriodMenu() : this.getDatePickerMenu()).show(period);
        }
    },

    // private
    onRender : function(ct, position){
        Ext.ux.form.PeriodPicker.superclass.onRender.call(this, ct, position);

        var rangeCombo = this.getRangeCombo();
        rangeCombo.render(this.el.child('.ux-pp-range'));

        this.onResize(this.getEl().getWidth(), this.getEl().getHeight());

        this.setValue(this.value);
        this.mon(this.getEl(), 'click', this.onClick, this);
    },

    // private
    getAutoCreate: function() {
        this.autoCreate = {
            tag: 'div',
                cls: 'ux-pp-field', // +' x-small-editor',
                cn: [{
                    tag: 'div',
                    cls: 'ux-pp-range',
                }, {
                    tag: 'div',
                    cls: 'ux-pp-controls',
                    cn: [/*{
                        tag: 'div',
                        cls: 'ux-pp-mode ux-pp-mode-' + this.mode
                    },*/ {
                        tag: 'div',
                        cls: 'x-mask-trigger ux-pp-prev'
                    }, {
                        tag: 'div',
                        cls: 'ux-pp-period'
                    }, {
                        tag: 'div',
                        cls: 'x-mask-trigger ux-pp-next'
                    }]
                }]
        };

        return Ext.ux.form.PeriodPicker.superclass.getAutoCreate.apply(this, arguments);
    },

    // private
    onResize: function (w, h) {
        Ext.ux.form.PeriodPicker.superclass.onResize.apply(this, arguments);

        var rw = Math.floor(this.getEl().getWidth() * 0.4),
            cw = Math.floor(this.getEl().getWidth() * 0.6);

        this.el.select('.ux-pp-range').setWidth(rw);
        this.getRangeCombo().wrap.setWidth(rw);
        this.getRangeCombo().setWidth(rw);

        this.el.select('.ux-pp-controls').setWidth(cw);
    },

    getRangeCombo: function() {
        if (! this.rangeCombo) {
            var fieldDef = [];
            Ext.each(this.availableRanges.split(','), function(range) {
                fieldDef.push([range, i18n._hidden(Ext.ux.form.PeriodPicker.rangeNames[range] || Ext.util.Format.capitalize(range))]);
            });

            this.rangeCombo = new Ext.form.ComboBox({
                cls: 'form-select-sm',
                typeAhead: true,
                triggerAction: 'all',
                mode: 'local',
                forceSelection: true,
                allowBlank: false,
                editable: false,
                store: fieldDef,
                isInnerFTBCmp: true,
                // value: this.range,
                listeners: {
                    scope: this,
                    select: this.onRangeComboChange
                }
            });
        }

        return this.rangeCombo;
    },

    /**
     * returns a new datepickerMenu
     *
     * @returns {Ext.menu.DateMenu}
     */
    getDatePickerMenu: function() {
            var me = this;

            return new Ext.menu.DateMenu({
                value: this.startDate,
                hideOnClick: true,
                focusOnSelect: true,
                plugins: [new Ext.ux.DatePickerWeekPlugin({
                    weekHeaderString: Tine.Tinebase.appMgr.get('Calendar').i18n._hidden('WK'),
                    inspectMonthPickerClick: function(btn, e) {
                        if (e.getTarget('button')) {
                            if (me.availableRanges.match('month')) {
                                me.getRangeCombo().setValue('month');
                                me.range = 'month';
                                me.setStartDate(this.activeDate);
                                this.destroy();
                            }
                            return false;
                        }
                    }
                })],
                listeners: {
                    scope: this,
                    select: function(picker, value, weekNumber) {
                        var range = weekNumber ? 'week' : 'day';
                        if (me.availableRanges.match(range)) {
                            this.getRangeCombo().setValue(range);
                            this.range = range;
                            this.setStartDate(value);
                        }
                    }
                }
            });
    },

    /**
     * returns a new menu to pick the first and the last day of a custom period
     *
     * @returns {Ext.menu.Menu}
     */
    getCustomPeriodMenu: function() {
        const fromPicker = new Ext.DatePicker({
            value: this.value.from.clearTime(true),
            listeners: {
                select: (picker, from) => {
                    if (from > untilPicker.getValue()) untilPicker.setValue(from);
                }
            }
        });
        const untilPicker = new Ext.DatePicker({
            value: Ext.ux.form.PeriodPicker.getLastDay(this.value, this.periodIncludesUntil),
            listeners: {
                select: (picker, until) => {
                    if (until < fromPicker.getValue()) fromPicker.setValue(until);
                }
            }
        });
        const menu = new Ext.menu.Menu({
            cls: 'ux-pp-custom-menu',
            enableScrolling: false,
            items: [{
                xtype: 'container',
                cls: 'ux-pp-custom',
                items: [{
                    xtype: 'container',
                    cls: 'ux-pp-custom-day',
                    items: [{xtype: 'label', text: i18n._('First Day')}, fromPicker]
                }, {
                    xtype: 'container',
                    cls: 'ux-pp-custom-day',
                    items: [{xtype: 'label', text: i18n._('Last Day')}, untilPicker]
                }, {
                    xtype: 'container',
                    cls: 'ux-pp-custom-buttons',
                    items: [{
                        xtype: 'button',
                        text: i18n._('Cancel'),
                        handler: () => menu.hide()
                    }, {
                        xtype: 'button',
                        text: i18n._('Ok'),
                        variant: 'primary',
                        handler: () => {
                            menu.hide();
                            this.setValue(Ext.ux.form.PeriodPicker.getCustomPeriod(fromPicker.getValue(),
                                untilPicker.getValue(), this.periodIncludesUntil), 'custom');
                        }
                    }]
                }]
            }],
            listeners: {
                hide: () => menu.destroy.defer(10, menu)
            }
        });

        return menu;
    }
});

/**
 * names of the ranges, translated in the range picker
 * _('Day'), _('Week'), _('Month'), _('Quarter'), _('Half Year'), _('Year'), _('Custom Period')
 */
Ext.ux.form.PeriodPicker.rangeNames = {
    day: 'Day',
    week: 'Week',
    month: 'Month',
    quarter: 'Quarter',
    halfyear: 'Half Year',
    year: 'Year',
    custom: 'Custom Period'
};

/**
 * gets period
 *
 * @static
 * @param {Date} startDate date within period
 * @param {String} range day|week|month|quarter|halfyear|year (custom: see getCustomPeriod)
 * @param {Bool} includeUntil
 * @return {Object} {from: Date, until: Date}
 */
Ext.ux.form.PeriodPicker.getPeriod = function(startDate, range, includeUntil) {
    var from, until;
    switch(range) {
        case 'day':
            from = startDate.clearTime(true);
            until = from.add(Date.DAY, 1);
            break;
        case 'week':
            from = startDate.clearTime(true).add(Date.DAY, -1 * startDate.getDay());
            if (Ext.DatePicker.prototype.startDay) {
                from = from.add(Date.DAY, Ext.DatePicker.prototype.startDay - (startDate.getDay() == 0 ? 7 : 0));
            }
            until = from.add(Date.DAY, 7);
            break;
        case 'month':
            from = startDate.clearTime(true).getFirstDateOfMonth();
            until = from.getLastDateOfMonth().add(Date.DAY, 1);
            break;
        case 'quarter':
            from = startDate.clearTime(true).getFirstDateOfMonth().add(Date.MONTH, -1 * ((+startDate.format('n')-1)%3));
            until = from.add(Date.MONTH, 2).getLastDateOfMonth().add(Date.DAY, 1);
            break;
        case 'halfyear':
            from = startDate.clearTime(true).getFirstDateOfMonth().add(Date.MONTH, -1 * ((+startDate.format('n')-1)%6));
            until = from.add(Date.MONTH, 5).getLastDateOfMonth().add(Date.DAY, 1);
            break;
        case 'year':
            var year = startDate.format('Y');
            from = Date.parseDate(year + '-01-01 00:00:00', 'Y-m-d H:i:s');
            until = Date.parseDate(++year + '-01-01 00:00:00', 'Y-m-d H:i:s');
            break;
    }

    if (includeUntil) {
        until = until.add(Date.SECOND, -1);
    }

    return {from: from, until: until};
};

/**
 * gets a custom period
 *
 * @static
 * @param {Date} firstDay
 * @param {Date} lastDay included in the period
 * @param {Bool} includeUntil
 * @return {Object} {from: Date, until: Date}
 */
Ext.ux.form.PeriodPicker.getCustomPeriod = function(firstDay, lastDay, includeUntil) {
    const from = firstDay.clearTime(true);
    const last = lastDay.clearTime(true);
    const until = (last < from ? from : last).add(Date.DAY, 1);

    return {from: from, until: includeUntil ? until.add(Date.SECOND, -1) : until};
};

/**
 * gets the last day of a period
 *
 * @static
 * @param {Object} period {from: Date, until: Date}
 * @param {Bool} includeUntil
 * @return {Date} the last day (without time)
 */
Ext.ux.form.PeriodPicker.getLastDay = function(period, includeUntil) {
    return new Date(period.until.getTime() - (includeUntil ? 0 : 1)).clearTime(true);
};

/**
 * gets range of a period
 *
 * @static
 * @param {Object} {from: Date, until: Date}
 * @param {String} availableRanges (optional) ranges to choose from: the one the period is exactly, else 'custom' if
 *  it is one of them, else the closest by duration (like without availableRanges)
 * @param {Bool} includeUntil (optional, with availableRanges)
 * @return {String} range day|week|month|quarter|year (|halfyear|custom with availableRanges)
 */
Ext.ux.form.PeriodPicker.getRange = function(period, availableRanges, includeUntil) {
    var from = Ext.isDate(period.from) ? period.from : new Date(period.from),
        until = Ext.isDate(period.until) ? period.until : new Date(period.until),
        ms = from.getElapsed(until),
        msDay = 86400000;

    if (availableRanges) {
        const ranges = availableRanges.split(',');
        const exact = ranges.find((range) => {
            if (range === 'custom') return false;
            const p = Ext.ux.form.PeriodPicker.getPeriod(from, range, includeUntil);
            return p.from.getTime() === from.getTime() && p.until.getTime() === until.getTime();
        });
        if (exact) {
            return exact;
        }
        if (ranges.indexOf('custom') >= 0) {
            return 'custom';
        }
    }

    if (ms > msDay * 300) {
        return 'year';
    } else if (ms > msDay * 80) {
        return 'quarter';
    } else if (ms > msDay * 20) {
        return 'month';
    } else if (ms > msDay * 5) {
        return 'week';
    } else {
        return 'day'
    }

}
Ext.reg('ux-period-picker', Ext.ux.form.PeriodPicker)
