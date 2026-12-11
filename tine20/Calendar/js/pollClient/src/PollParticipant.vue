<template>
  <tr v-if="dates && !!participant" :class="read_only ? 'inactive' : 'active'">
    <td class="table-info" v-if="participant.id || participant.user_id" @click="onClickParticipant(participant)">
      <span class="row-title">
       {{participant.contact_id?.n_fn || participant.name}}
      </span>
    </td>
    <td v-else>
      <input type="text" name="name" v-model="participant.name" class="form-text" required="required" :placeholder="formatMessage('Name')" @blur="addParticipant"><br />
      <input type="email" name="email" v-model="participant.email" class="form-text" required="required" :placeholder="formatMessage('Email')" @blur="addParticipant">
    </td>
    <td v-for="date in dates" class="reply-field">
      <PollReplyField :date="date" :reply="getReply(date)" :participant_id="participant ? (participant.id || participant.user_id) : null" :read_only="fieldsReadonly" @reply="newReply" @saveReply="saveReply" @useSuggested="useSuggested">
        <template #replyField="{ participant_id, date }" v-slot:replyField>
          <slot name="replyField" :participant_id="participant_id" :date="date"></slot>
        </template>
      </PollReplyField>
    </td>
  </tr>
</template>

<script>
import {defineComponent} from 'vue'
import PollReplyField from "./PollReplyField.vue";

export default defineComponent({
  name: "PollParticipant",
  components: {PollReplyField},
  props: {
    dates: Array,
    participant: Object,
    read_only: Boolean,
    loading: Boolean,
    suggestedReplies: {type: Object, default: null}
  },
  emits: ['saveReply', 'clickedParticipant', 'addParticipant', 'useSuggested'],

  computed: {
    fieldsReadonly () {
      return this.read_only || this.loading || (!this.participant.id && !this.participant.user_id)
    }
  },

  methods: {
    getReply (date) {
      if (this.participant) {
        let correctReply = null;
        _.forEach(this.participant.poll_replies, (reply) => {
          let ref = reply.event_ref || reply.cal_event_id
          if (ref === date.id) {
            correctReply = reply
            return false
          }
        })
        // carried-over replies from other polls (kept visible even when an answer is already set in this poll)
        const suggestions = this.suggestedReplies && this.suggestedReplies[date.id] ? this.suggestedReplies[date.id] : null
        if (correctReply) {
          return suggestions ? { ...correctReply, suggested: true, suggestions } : correctReply
        }
        if (suggestions) {
          return {
            event_ref: date.id,
            suggested: true,
            suggestions: suggestions
          }
        }
        return null
      }
    },
    newReply(reply) {
      if (!this.participant.poll_replies) {
        this.participant.poll_replies = []
      }
      this.participant.poll_replies.push(reply)
      this.saveReply(reply)
    },
    addParticipant() {
      if (this.participant.name && this.participant.email) {
        this.$emit('addParticipant', this.participant)
      }
    },
    saveReply(reply) {
      this.$emit('saveReply', reply)
    },
    useSuggested(reply) {
      this.$emit('useSuggested', reply)
    },
    onClickParticipant(participant) {
      this.$emit('clickedParticipant', participant)
    }
  }
})
</script>

<style scoped lang="scss">
.reply-field {
  min-width: 84px;
}

td {
  padding: 0;
  border: none;
  height: inherit;

  &:first-child {
    position: sticky;
    left: 0;
    z-index: 1;
  }

  &.table-info {
    padding: 5px;
  }
}

tr {
  height: 4em;

  &.active {
    font-weight: bold;
  }

  &.inactive {
    font-weight: normal;
  }
}

table.poll tr.active {
}

.row-title {
  display: inline-block;
  text-align: left;
  white-space: nowrap;
}

input {
  margin: 0;
  border: none;
  padding: 0 5px 0 5px;
  box-sizing: border-box;
  width: 100%;
  height: 50%;

  &:focus {
    outline: none;
    border: none;
  }

  &[type=text] {
    margin-bottom: -1px;
  }
}
</style>
