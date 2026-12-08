/* 
 * Tine 2.0
 * 
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2009 Metaways Infosystems GmbH (http://www.metaways.de)
 */
 
import { isString } from 'lodash';
import { getConferences, getConferenceTitle, findDialIns } from './Model/conference';
Ext.ns('Tine.Calendar');

/**
 * @class Tine.Calendar.EventDetailsPanel
 * @namespace Tine.Calendar
 * @extends Tine.widgets.grid.DetailsPanel
 * @author Cornelius Weiss <c.weiss@metaways.de>
 */
Tine.Calendar.EventDetailsPanel = Ext.extend(Tine.widgets.grid.DetailsPanel, {
    border: false,
    defaultHeight: 135,
    
    /**
     * renders attendee names
     * 
     * @param {Array} attendeeData
     * @return {String}
     */
    attendeeRenderer: function(attendeeData) {
        if (! attendeeData) {
            return i18n._('No Information');
        }

        if (isString(attendeeData)) {
            return attendeeData;
        }
        var attendeeStore = Tine.Calendar.Model.Attender.getAttendeeStore(attendeeData);
        
        var a = [];
        attendeeStore.each(function(attender) {
            var name = Tine.Calendar.AttendeeGridPanel.prototype.renderAttenderName.call(Tine.Calendar.AttendeeGridPanel.prototype, attender.get('user_id'), false, attender),
                status = Tine.Tinebase.widgets.keyfield.Renderer.render('Calendar', 'attendeeStatus', attender.get('status')),
                role = Tine.Tinebase.widgets.keyfield.Renderer.render('Calendar', 'attendeeRoles', attender.get('role'));
            a.push(name + ' (' + role + ', ' + status + ')');
        });
        
        return a.join("<br />");
    },
    
    /**
     * renders datetime
     * 
     * @param {Date} dt
     * @return {String}
     */
    datetimeRenderer: function(dt) {
        return Tine.Calendar.Model.Event.datetimeRenderer(dt);
    },
    
    transpRenderer: function(transp) {
        return Tine.Tinebase.common.booleanRenderer(transp == 'OPAQUE');
    },
    
    statusRenderer: function(transp) {
        return Tine.Tinebase.common.booleanRenderer(transp == 'TENTATIVE');
    },
    
    /**
     * online meetings of the event: a link to join each meeting, the dial-in numbers with their PIN
     */
    conferenceRenderer: function(value, metadata, record) {
        const encode = Ext.util.Format.htmlEncode;
        return getConferences(record?.data).map((conference) => {
            const title = encode(getConferenceTitle(conference));
            if (conference.type === 'phone') {
                const pin = conference.pin ? ` (${encode(this.app.i18n._('PIN'))} ${encode(conference.pin)})` : '';
                // like the phone numbers in the address book
                return `<a class="tinebase-phone-link cal-conference-dialin" href="${encode(conference.uri)}">${title}</a>${pin}`;
            }
            return `<a class="cal-conference-join" href="${encode(conference.uri)}" target="_blank" rel="noopener noreferrer"`
                + ` title="${encode(this.app.i18n._('Join online meeting'))}">${title}</a>`;
        }).join('<br />');
    },

    /**
     * button to join the (first) online meeting of the event - on the right of the headline, so it's visible at any
     * panel height (like the "join" button of the Apple calendar)
     */
    joinConferenceRenderer: function(record) {
        const conference = getConferences(record?.data).find((c) => c.type !== 'phone');
        if (!conference) {
            return '';
        }
        const encode = Ext.util.Format.htmlEncode;
        return `<a class="cal-conference-join-button" href="${encode(conference.uri)}" target="_blank"`
            + ` rel="noopener noreferrer" title="${encode(getConferenceTitle(conference))}">`
            + `${encode(this.app.i18n._('Join online meeting'))}</a>`;
    },

    /**
     * the dial-in numbers in the description as tel links - like the phone numbers in the address book
     *
     * @param {HTMLElement} dom of the description (its links are made clickable already)
     * @param {String} description
     */
    linkifyDialIns: function(dom, description) {
        const numbers = findDialIns(description).map((dialIn) => dialIn.label);
        if (!numbers.length || !dom) {
            return;
        }
        const doc = dom.ownerDocument;
        const pattern = new RegExp('(' + numbers.map((n) => n.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|') + ')');
        const walker = doc.createTreeWalker(dom, NodeFilter.SHOW_TEXT);
        const textNodes = [];
        while (walker.nextNode()) {
            if (!walker.currentNode.parentElement.closest('a') && pattern.test(walker.currentNode.nodeValue)) {
                textNodes.push(walker.currentNode);
            }
        }
        textNodes.forEach((node) => {
            const fragment = doc.createDocumentFragment();
            node.nodeValue.split(pattern).forEach((part, idx) => {
                if (idx % 2) {
                    const link = doc.createElement('a');
                    link.className = 'tinebase-phone-link';
                    link.href = 'tel:' + part.replace(/^00/, '+').replace(/[^\d+]/g, '');
                    link.textContent = part;
                    fragment.appendChild(link);
                } else if (part) {
                    fragment.appendChild(doc.createTextNode(part));
                }
            });
            node.parentNode.replaceChild(fragment, node);
        });
    },

    summaryRenderer: function(summary) {
        if (!this.record) {
            return '';
        }

        // Extract core data
        const myAttenderRecord = this.record.getMyAttenderRecord();
        const tags = Tine.Tinebase.common.tagsRenderer(this.record.get('tags'));
        const title = Ext.util.Format.htmlEncode(this.record.getTitle());

        // Build main content
        let result = tags + title;

        // Get status
        const status = myAttenderRecord
            ? Tine.Tinebase.widgets.keyfield.Renderer.render('Calendar', 'attendeeStatus', myAttenderRecord.get('status'))
            : null;

        // Get recurrence info
        let recur = null;
        if (this.record.isRecurBase() || this.record.isRecurInstance()) {
            recur = `<img class="cal-recurring" unselectable="on" src="${Ext.BLANK_IMAGE_URL}">${this.app.i18n._('Recurring Event')}`;
        } else if (this.record.isRecurException()) {
            recur = `<img class="cal-recurring exception" unselectable="on" src="${Ext.BLANK_IMAGE_URL}">${this.app.i18n._('Recurring Event Exception')}`;
        }

        // Add metadata section if we have status or recurrence info
        if (status || recur) {
            const metadata = [status, recur].filter(Boolean).join('&nbsp;&nbsp;');
            result += `&nbsp;&nbsp;&nbsp;(&nbsp;${metadata}&nbsp;)`;
        }

        return result;
    },
    
    /**
     * inits this component
     */
    initComponent: function() {
        this.app = Tine.Tinebase.appMgr.get('Calendar');

        Tine.Calendar.EventDetailsPanel.superclass.initComponent.call(this);
    },
    
    /**
     * default panel w.o. data
     * 
     * @return {Ext.ux.display.DisplayPanel}
     */
    getDefaultInfosPanel: function() {
        if (! this.defaultInfosPanel) {
            this.defaultInfosPanel = new Ext.ux.display.DisplayPanel ({
                layout: 'fit',
                border: false,
                items: [{
                    layout: 'hbox',
                    border: false,
                    defaults:{margins:'0 5 0 0'},
                    layoutConfig: {
                        padding:'5',
                        align:'stretch'
                    },
                    items: [{
                        flex: 1,
                        border: false,
                        layout: 'ux.display',
                        layoutConfig: {
                            background: 'solid',
                            declaration: this.app.i18n.n_('Event', 'Events', 50)
                        }
                    }, {
                        flex: 1,
                        border: false,
                        layout: 'ux.display',
                        layoutConfig: {
                            background: 'border'
                        }
                    }]
                }]
            });
        }
        
        return this.defaultInfosPanel;
    },
    
    /**
     * main event details panel
     * 
     * @return {Ext.ux.display.DisplayPanel}
     */
    getSingleRecordPanel: function() {
        var me = this;
        if (! this.singleRecordPanel) {
            this.singleRecordPanel = new Tine.widgets.display.RecordDisplayPanel({
                recordClass: Tine.Calendar.Model.Event,
                titleRenderer: this.summaryRenderer.createDelegate(this),
                // the button to join the online meeting on the right of the headline, next to the calendar
                containerRenderer: function(container, metadata, record) {
                    const renderer = Tine.widgets.grid.RendererManager.get('Calendar', 'Event', 'container_id',
                        Tine.widgets.grid.RendererManager.CATEGORY_DISPLAYPANEL);
                    return me.joinConferenceRenderer(record) + renderer.apply(this, arguments);
                },
                getBodyItems: function() {
                    return [{
                        layout: 'hbox',
                        flex: 1,
                        border: false,
                        layoutConfig: {
                            padding: '0',
                            align: 'stretch'
                        },
                        defaults: {
                            margins: '0 5 0 0'
                        },
                        items: [{
                            flex: 2,
                            layout: 'ux.display',
                            labelWidth: 100,
                            autoScroll: true,
                            layoutConfig: {
                                background: 'solid'
                            },
                            items: [{
                                xtype: 'ux.displayfield',
                                name: 'dtstart',
                                fieldLabel: this.app.i18n._('Start Time'),
                                renderer: me.datetimeRenderer.createDelegate(me)
                            }, {
                                xtype: 'ux.displayfield',
                                name: 'dtend',
                                fieldLabel: this.app.i18n._('End Time'),
                                renderer: me.datetimeRenderer.createDelegate(me)
                            }, {
                                xtype: 'ux.displayfield',
                                name: 'location',
                                linkify: true,
                                fieldLabel: this.app.i18n._('Event Location')
                            }, {
                                xtype: 'ux.displayfield',
                                name: 'conference',
                                htmlEncode: false,
                                fieldLabel: this.app.i18n._('Meeting'),
                                renderer: me.conferenceRenderer.createDelegate(me),
                                // the row is shown only for events with an online meeting
                                setRawValue: function(value) {
                                    const result = Ext.ux.display.DisplayField.prototype.setRawValue.call(this, value);
                                    if (this.rendered) {
                                        this.getEl().up('.x-form-item')?.setDisplayed(!!this.getEl().dom.innerHTML);
                                    }
                                    return result;
                                }
                            }, {
                                xtype: 'ux.displayfield',
                                name: 'organizer',
                                fieldLabel: this.app.i18n._('Organizer'),
                                renderer: Tine.Calendar.organizerRenderer
                            }, {
                                xtype: 'ux.displayfield',
                                name: 'transp',
                                fieldLabel: this.app.i18n._('Blocking'),
                                renderer: me.transpRenderer.createDelegate(me)
                            }, {
                                xtype: 'ux.displayfield',
                                name: 'status',
                                fieldLabel: this.app.i18n._('Tentative'),
                                renderer: me.statusRenderer.createDelegate(me)
                            }]
                        }, {
                            flex: 3,
                            layout: 'ux.display',
                            labelAlign: 'top',
                            autoScroll: true,
                            layoutConfig: {
                                background: 'solid'
                            },
                            items: [{
                                xtype: 'ux.displayfield',
                                name: 'attendee',
                                nl2br: true,
                                htmlEncode: false,
                                fieldLabel: this.app.i18n._('Attendee'),
                                renderer: me.attendeeRenderer
                            }]
                        }, {
                            flex: 3,
                            layout: 'ux.display',
                            hideLabels: true,
                            border: false,
                            autoScroll: true,
                            items: [{
                                xtype: 'ux.displayfield',
                                name: 'url',
                                ctCls: 'x-ux-dislplay-no-label',
                                itemCls: 'x-ux-dislplay-no-label',
                                fieldLabel: this.app.i18n._('URL'),
                                linkify: true
                            },{
                                cls: 'x-ux-display-background-border',
                                xtype: 'ux.displaytextarea',
                                name: 'description',
                                afterUpdate: (el, value) => me.linkifyDialIns(el?.dom, value)
                            }]
                        }],
                    }];
                }
            });
        }
        
        return this.singleRecordPanel;
    },
    
    /**
     * update event details panel
     * 
     * @param {Tine.Tinebase.data.Record} record
     * @param {Mixed} body
     */
    updateDetails: function(record, body) {
        //this.cardPanel.layout.setActiveItem(this.cardPanel.items.getKey(this.eventDetailsPanel));
        
        this.getSingleRecordPanel().loadRecord.defer(100, this.getSingleRecordPanel(), [record]);

        //return this.supr().updateDetails.apply(this, arguments);
    }
    
//    /**
//     * show default panel
//     * 
//     * @param {Mixed} body
//     */
//    showDefault: function(body) {
//        this.cardPanel.layout.setActiveItem(this.cardPanel.items.getKey(this.defaultPanel));
//    },
//    
//    /**
//     * show template for multiple rows
//     * 
//     * @param {Ext.grid.RowSelectionModel} sm
//     * @param {Mixed} body
//     */
//    showMulti: function(sm, body) {
//        //if (this.multiTpl) {
//        //    this.multiTpl.overwrite(body);
//        //}
//    }
});
