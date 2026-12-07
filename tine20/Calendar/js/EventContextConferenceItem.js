/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

import { getConferences, getConferenceTitle } from './Model/conference';

/**
 * context menu of events: join the online meeting of the event - a submenu with all meetings / dial-in numbers if it
 * has several. Hidden for events without an online meeting.
 */
Tine.Calendar.EventContextConferenceItem = Ext.extend(Ext.menu.Item, {
    event: null,
    datetime: null,
    iconCls: 'action_open_link',

    initComponent: function() {
        const app = Tine.Tinebase.appMgr.get('Calendar');
        const conferences = this.event ? getConferences(this.event.data) : [];
        const join = (conference) => {
            window.open(conference.uri, '_blank', 'noopener,noreferrer');
        };

        this.text = app.i18n._('Join online meeting');
        this.hidden = !conferences.length;
        if (conferences.length === 1) {
            this.handler = () => join(conferences[0]);
        } else if (conferences.length > 1) {
            this.menu = conferences.map((conference) => ({
                text: Ext.util.Format.htmlEncode(getConferenceTitle(conference)),
                iconCls: conference.type === 'phone' ? 'notes_telephoneIcon' : 'action_open_link',
                handler: () => join(conference)
            }));
        }

        Tine.Calendar.EventContextConferenceItem.superclass.initComponent.call(this);
    }
});

// right after "open" (pos 0): the first thing to do with a meeting that starts
Ext.ux.ItemRegistry.registerItem('Calendar-MainScreenPanel-ContextMenu', Tine.Calendar.EventContextConferenceItem, 5);
