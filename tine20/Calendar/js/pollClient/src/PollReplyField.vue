<template>
  <div class="reply-field"
       :class="[statusClass, suggestions.length ? 'has-suggestions' : '', read_only ? '' : 'clickable']"
       @click="onCellClick">
    <slot v-if="hasAnswer" name="replyField" :participant_id="participant_id" :date="date">
    </slot>
    <template v-if="suggestions.length">
      <div class="cs-roles">
        <span v-for="(s, i) in suggestions" :key="i"
              class="cs-role"
              :class="read_only ? '' : 'clickable'"
              :style="roleBadgeStyle(s)"
              :title="suggestedTitle(s)"
              @click.stop="useSuggested(s)">{{ s.roleKey }}</span>
      </div>
      <!-- the own answer keeps its status icon below the badges of the other polls -->
      <span v-if="hasAnswer && statusClass !== 'needs-action'" class="status-icon" :class="statusClass"></span>
    </template>
  </div>
</template>

<script>
import {defineComponent} from 'vue'
import { getSchema } from 'Tinebase/js/util/colors'

const nextStatus = {
  'NEEDS-ACTION': 'ACCEPTED',
  'ACCEPTED': 'DECLINED',
  'DECLINED': 'TENTATIVE',
  'TENTATIVE': 'NEEDS-ACTION',
}

const statusColor = {
  'ACCEPTED': '#b0d8d2',
  'DECLINED': '#eaa1c3',
  'TENTATIVE': '#fef3cf',
  'NEEDS-ACTION': '#fff'
}

const baseUrl = window.location.origin

export default defineComponent({
  name: "PollReplyField",
  props: {
    date: Object,
    reply: Object,
    participant_id: String,
    read_only: Boolean
  },
  emits: [
    'reply', 'saveReply', 'useSuggested'
  ],
  data () {
    return {
      nextStatus: nextStatus
    }
  },
  computed: {
    hasAnswer () {
      return !!(this.reply && this.reply.status)
    },
    statusClass () {
      return this.hasAnswer ? this.reply.status.toLowerCase() : 'needs-action'
    },
    suggestions () {
      return this.reply && Array.isArray(this.reply.suggestions) ? this.reply.suggestions : []
    }
  },

  methods: {
    onCellClick () {
      if (this.read_only) { return }
      if (this.hasAnswer) {
        this.next(this.reply)
      } else {
        this.newReply()
      }
    },
    next (reply) {
      if (this.read_only) { return }
      reply.status = this.nextStatus[reply.status] ?? 'NEEDS-ACTION'
      this.$emit('saveReply', reply)
    },
    newReply () {
      if (this.read_only) { return }
      let reply = {
        status: this.nextStatus['NEEDS-ACTION'],
        poll_participant_id: this.participant_id,
        event_ref: this.date.id
      }

      this.$emit('reply', reply)
    },
    roleBadgeStyle (s) {
      const schema = s.roleColor ? getSchema(s.roleColor) : null
      return {
        borderColor: schema ? schema.color : '#999',
        background: statusColor[s.status] || '#fff'
      }
    },
    useSuggested (s) {
      if (this.read_only) { return }
      this.$emit('useSuggested', {
        poll_participant_id: this.participant_id,
        event_ref: this.date.id,
        status: s.status
      })
    },
    suggestedTitle (s) {
      return this.formatMessage('Answered as "{roleName}" in another poll. Click to use this answer.', {roleName: s.roleName})
    }
  }
})
</script>

<style scoped lang="scss">
.reply-field {
  height: 100%;
  width: 100%;
  background-repeat: no-repeat;
  background-position: center center;
  background-size: 24px 24px;

  &.clickable {
    cursor: pointer;
  }
}

// the cell shows the status icon - with carried-over suggestions the own answer has its own .status-icon
.reply-field,
.status-icon {
  &.needs-action {
    background-image: url('../../../../images/icon-set/icon_invite.svg');
  }

  &.accepted {
    background-image: url('../../../../images/icon-set/icon_calendar_attendee_accepted.svg');
  }

  &.declined {
    background-image: url('../../../../images/icon-set/icon_calendar_attendee_cancle.svg');
  }

  &.tentative {
    background-image: url('../../../../images/icon-set/icon_calendar_attendee_tentative.svg');
  }
}

/* with carried-over suggestions the role badges are lined up in a row above the own status icon */
.reply-field.has-suggestions {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 2px;
  background-image: none;
}
.reply-field.has-suggestions .cs-roles {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 3px;
}
.reply-field.has-suggestions .cs-role {
  display: inline-block;
  padding: 0 3px;
  border: 1px solid;
  border-radius: 2px;
  font-size: 0.68rem;
  font-weight: 700;
  line-height: 1.4;
  letter-spacing: 0.5px;
}
.reply-field.has-suggestions .cs-role:hover {
  box-shadow: 0 0 0 1px rgba(0, 0, 0, 0.25);
}
.reply-field.has-suggestions .status-icon {
  flex: none;
  width: 24px;
  height: 24px;
  border: none;
  background-color: transparent;
  background-repeat: no-repeat;
  background-position: center center;
  background-size: 24px 24px;
}
</style>
