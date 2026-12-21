import { map, sortBy } from 'lodash'
import Attendee from 'Calendar/Model/Attendee'

const modelConfigs = require('../../CrewScheduling/data/modelConfigs.json')

// user_id is a record field in the model config of the server (Calendar_Model_Attender)
Attendee.setModelConfiguration({
    ...modelConfigs.Attender,
    fields: {
        ...modelConfigs.Attender.fields,
        user_id: {
            ...modelConfigs.Attender.fields.user_id,
            type: 'record',
            config: { appName: 'Addressbook', modelName: 'Contact' }
        }
    }
})

describe('attendee', () => {
    it('sorts by the name of the contact, account, group or resource', () => {
        const sortType = Attendee.getField('user_id').sortType
        const attendee = [
            { user_type: 'user', user_id: { id: '1', n_fileas: 'Zander, Udo' } },
            { user_type: 'group', user_id: { id: '2', name: 'Buchhaltung' } },
            { user_type: 'resource', user_id: { id: '3', name: 'Raum 1' } },
            { user_type: 'user', user_id: { id: '4', accountId: '4', accountDisplayName: 'Admin, tine' } }
        ].map((data) => new Attendee(data))

        const sorted = sortBy(attendee, (attender) => sortType(attender.get('user_id')))
        expect(map(sorted, (attender) => attender.get('user_id').id)).toEqual(['4', '2', '3', '1'])
    })
})
