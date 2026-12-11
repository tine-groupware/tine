<template>
  <div class="container poll-container">
    <nav v-if="poll && activePolls.length > 1" class="nav nav-tabs poll-tabs" :style="tabsStyle" :aria-label="formatMessage('Your active polls')">
      <a v-for="p in activePolls" :key="p.id"
         class="nav-link" :class="{active: p.id === pollId}"
         :aria-current="p.id === pollId ? 'page' : null"
         :href="'/CrewScheduling/view/Poll/' + p.id + '/' + p.participantId"
         :title="tabLabel(p)">{{ tabLabel(p) }}</a>
    </nav>
    <Poll :poll="poll"
          sticky-header
          :events="events"
          :userId="participantId"
          :loading="loading"
          :allow-join="false"
          :additional-data="additionalData"
          :suggested-replies="suggestedReplies"
          @saveReply="saveReply"
          @resetPoll="loadPoll"
          @swapParticipant="swapParticipant"
          @tableWidth="onTableWidth"
          @useSuggested="useSuggested"
    >
      <template v-slot:header>
        <div v-if="poll">
          <div class="poll-info">
            <h1><span class="title">{{formatMessage('Availability Poll')}}</span> <span class="site-list">{{ getEventTypeList() }}</span></h1>
            <h3 class="poll-details" v-if="additionalData !== null && additionalData.period_message">{{additionalData.period_message}}</h3>
            <BAlert variant="warning" v-model="poll.account_grants.managePollGrant">
              <h4 class="alert-heading">{{ formatMessage('You are in admin mode') }}</h4>
              <p>{{ formatMessage('Click on the name of a participant to modify their responses.') }}</p>
            </BAlert>
          </div>
        </div>
      </template>
    </Poll>
  </div>
  <div v-if="!loading && !poll" class="row">
    <BAlert variant="danger" v-model="showError">{{formatMessage('Invalid Link')}}</BAlert>
  </div>
</template>

<script>
import axios from 'axios'
import { Poll } from 'Calendar/js/pollClient/src';
import { getDeadlineEnd, isDeadlinePassed } from 'Calendar/js/pollClient/src/deadline';
import { init as initBroadcastClient } from 'Calendar/js/floorplan/src/broadcastClient_spa';
import 'bootstrap/dist/css/bootstrap.css'
import 'bootstrap-vue-next/dist/bootstrap-vue-next.css'
import { BAlert } from 'bootstrap-vue-next'
import { format_date } from 'Tinebase/js/util/datetimeformat'
import PollReply from "../../Model/PollReply";

// minimal JSON-RPC client (same contract as the floorplan's useTineJsonRPC) used to fetch the
// broadcasthub auth token; the json key is injected by the server into window.initialData
let rpcId = 0
const jsonRPC = (method, params) => {
    const body = { jsonrpc: '2.0', method: method, id: ++rpcId, params: params }
    const url = window.location.protocol + '//' + window.location.host + '/index.php?transactionid=' + Math.random().toString(36).slice(2)
    return fetch(url, {
        method: 'POST',
        headers: {
            'content-type': 'application/json',
            'X-Tine20-Request-Type': 'JSON',
            'x-tine20-jsonkey': (window.initialData && window.initialData.jsonKey) || ''
        },
        body: JSON.stringify(body)
    }).then(res => res.json())
}

export default {
  components: {Poll, BAlert},
  data () {
    return {
      pollId: null,
      participantId: null,
      loading: true,
      poll: null,
      events: [],
      activePolls: [],
      errorStatus: null,
      tableWidth: 0,
      suggestedReplies: {}
    }
  },

  props: {
    pollCode: String,
    userCode: {type: String, default: null},
  },

  watch: {
    loading () {
      if (this.loading) {
        document.getElementsByClassName("tine-viewport-waitcycle")[0].style.display = "block";
      } else {
        document.getElementsByClassName("tine-viewport-waitcycle")[0].style.display = "none";
      }
    },
    // one watcher for poll and participant: both are set in the same tick on mount and must trigger one request only.
    // A participant change (admin mode) refetches the poll so the carried-over replies (suggestedReplies) are
    // computed for the selected participant
    pollKey () {
      if (this.pollKey !== null) {
        this.loadPoll()
      }
    },
    participantId () {
      this.loadActivePolls()
    }
  },

  computed: {
    pollKey () {
      return this.pollId === null ? null : this.pollId + '/' + (this.participantId || '')
    },
    additionalData () {
      if (this.poll === null) {
        return null
      }
      let data = {}
      const deadlineMessage = this.getDeadlineMessage()
      if (deadlineMessage) {
        data.deadline_message = deadlineMessage
      }

      if (!!this.poll.from && !!this.poll.until) {
        data.period_message = this.getPeriodMessage()
      }

      return data
    },
    showError: function () {
      return this.errorStatus !== null
    },
    tabsStyle () {
      return this.tableWidth > 0 ? { minWidth: this.tableWidth + 'px' } : {}
    }
  },

  mounted () {
    let waitIRef = null
    waitIRef = setInterval(() => {
      if (window.initialData) {
        if (window.initialData.pollId !== this.pollCode) {
          this.globalError = this.formatMessage('An unexpected error occurred.')
          return
        }
        if (this.userCode !== null && window.initialData.participantId !== this.userCode) {
          this.globalError = this.formatMessage('An unexpected error occurred.')
          return
        }
        this.pollId = window.initialData.pollId
        this.participantId = window.initialData.participantId
        clearInterval(waitIRef)
        this.loading = false
        this.initLiveUpdates()
      } else {
        window.location.reload()
      }
    }, 1000)
  },

  beforeUnmount () {
    if (this._onVisibilityChange) {
      document.removeEventListener('visibilitychange', this._onVisibilityChange)
      this._onVisibilityChange = null
    }
    if (this._refetchTimer) {
      clearTimeout(this._refetchTimer)
      this._refetchTimer = null
    }
  },

  methods: {
    loadPoll () {
      this.loading = true
      let url = '/CrewScheduling/Poll/' + this.pollId
      if (this.participantId) {
        url += '/' + this.participantId
      }
      axios.get(url, {}).then(response => {
        if (typeof response.data === 'string') {
          this.globalError = this.formatMessage('An unexpected error occurred.')
          return
        }
        this.poll = response.data.poll
        this.suggestedReplies = this.toSuggestedReplies(response.data.suggestedReplies)
        let events = response.data.events
        events.sort((a, b) => {
          if (a.dtstart < b.dtstart) return -1
          if (a.dtstart > b.dtstart) return 1
          return 0
        })
        events.forEach(event => {
            event.id = PollReply.getEventRef(event)
        })
        this.events = events
      }).catch(error => {
        this.errorStatus = error.response.status

        // redirect to login
        if (this.errorStatus === 403) {
          window.location.replace('/')
        }

        // redirect to correct URL for current user
        if (this.errorStatus === 303) {
          let url = '/CrewScheduling/view/Poll/' + this.pollId + '/' + error.response.data.participantId
          window.location.replace(url)
        }
      }).finally(() => {
        this.loading = false
      })
    },

    loadActivePolls () {
      if (!this.participantId) {
        this.activePolls = []
        return
      }
      axios.get('/CrewScheduling/Poll/active/' + this.participantId).then(response => {
        if (typeof response.data === 'string') {
          this.activePolls = []
          return
        }
        this.activePolls = response.data.polls
      }).catch(() => {
        this.activePolls = []
      })
    },

    // keep the carried-over reply badges (suggestedReplies) up to date when the participant's
    // replies in OTHER polls change, e.g. in another browser tab
    initLiveUpdates () {
      // fallback + safety net: refetch when the tab becomes visible again. Works with or without
      // broadcasthub and covers the "answered in another tab" case on focus.
      this._onVisibilityChange = () => {
        if (document.visibilityState === 'visible') {
          this.scheduleSuggestedRepliesRefresh()
        }
      }
      document.addEventListener('visibilitychange', this._onVisibilityChange)

      // real-time: open a broadcasthub websocket (logged-in users only) and refetch on poll reply changes
      const initialData = window.initialData || {}
      const bhConfig = initialData.broadcasthubConfig
      if (bhConfig && bhConfig.active && initialData.jsonKey) {
        const cb = (data) => {
          // the broadcast model is the class name (e.g. CrewScheduling_Model_PollReply)
          const model = data ? String(data.model).replace('_Model_', '.') : null
          // the message carries the reply id only, so it can't be matched against this participant without a request.
          // Hidden tabs skip it: the visibilitychange handler refetches when the tab is shown again
          if (model === 'CrewScheduling.PollReply' && document.visibilityState === 'visible') {
            this.scheduleSuggestedRepliesRefresh()
          }
        }
        initBroadcastClient(bhConfig.url, jsonRPC, cb).catch(() => {
          // e.g. no auth token available: rely on the visibilitychange fallback
        })
      }
    },

    scheduleSuggestedRepliesRefresh () {
      if (this._refetchTimer) {
        clearTimeout(this._refetchTimer)
      }
      this._refetchTimer = setTimeout(() => {
        this._refetchTimer = null
        this.refreshSuggestedReplies()
      }, 1000)
    },

    refreshSuggestedReplies () {
      if (this.loading || this.pollId === null) {
        return
      }
      let url = '/CrewScheduling/Poll/' + this.pollId
      if (this.participantId) {
        url += '/' + this.participantId
      }
      axios.get(url, {}).then(response => {
        if (typeof response.data === 'string') {
          return
        }
        this.suggestedReplies = this.toSuggestedReplies(response.data.suggestedReplies)
      }).catch(() => {
        // a failed background refresh must not surface an error to the user
      })
    },

    // map event_ref => suggestions; an empty map must stay an object (PHP's json_encode would turn it into [])
    toSuggestedReplies (data) {
      return data && !Array.isArray(data) ? data : {}
    },

    tabLabel (poll) {
      if (poll.description) {
        return poll.description
      }
      return this.formatMessage('{from} - {until}', {from: format_date(poll.from, 'numeric'), until: format_date(poll.until, 'numeric')})
    },

    useSuggested (reply) {
      this.saveReply(reply)
    },

    saveReply (reply) {
      if (reply.poll_participant_id !== this.participantId ) {
        this.loadPoll()
        return
      }
      this.loading = true

      let url = '/CrewScheduling/Poll/' + this.pollId + '/' + reply.poll_participant_id
      axios.post(url, reply, {}).then(response => {
        if (typeof response.data === 'string') {
          console.error(response)
          this.globalError = this.formatMessage('An unexpected error occurred.')
        }
      }).finally(() => {
        this.loading = false
        this.loadPoll()
      })
    },

    swapParticipant (participant) {
      if (this.poll.account_grants.managePollGrant) {
        this.participantId = participant.id
      }
    },

    onTableWidth (width) {
      this.tableWidth = width
    },

    getDeadlineMessage () {
      // answers are possible until the end of the deadline day
      const deadlineEnd = getDeadlineEnd(this.poll.deadline)
      const now = new Date()
      if (!!+this.poll.is_closed || isDeadlinePassed(this.poll.deadline, now)) {
        return this.formatMessage('closed')
      }
      if (deadlineEnd === null) {
        return null
      }

      // remaining days including today
      const diffDays = Math.ceil((deadlineEnd - now) / (1000 * 60 * 60 * 24))
      if (diffDays > 10) {
        const deadlineDay = new Date(deadlineEnd.getFullYear(), deadlineEnd.getMonth(), deadlineEnd.getDate() - 1)
        let deadlineString = format_date(deadlineDay, 'numeric')
        return this.formatMessage('Answers possible until {deadline}', {deadline: deadlineString})
      } else {
        return this.formatMessage('Answers possible for {diffDays} more days', {diffDays: diffDays})
      }
    },

    getPeriodMessage () {
      let from = format_date(this.poll.from, 'numeric')
      let until = format_date(this.poll.until, 'numeric')

      let sites = ''
      if (this.poll.sites && this.poll.sites.length > 0) {
        let siteNames = []
        this.poll.sites.forEach(function (site) {
          siteNames.push(site.site_id.n_fn)
        })
        sites = ', ' + siteNames.join(', ')
      }

      return this.formatMessage('{from} - {until}', {from: from, until: until}) + sites
    },

    getEventTypeList () {
      if (this.poll.event_types && this.poll.event_types.length > 0) {
        let typeNames = []
        this.poll.event_types.forEach(function (type) {
          typeNames.push(type.event_type_id.name)
        })
        return this.formatMessage('for') + ' ' + typeNames.join(', ')
      }
      return ''
    }
  }
}
</script>

<style lang="scss">
  div.container {
    max-width: 90%;
    display: flex;
    flex-direction: column;
    align-items: center;
  }

  /* keep the table (and its horizontal scroll area) within the container width;
     as a centered flex item it would otherwise grow to the table's full width */
  .table-wrapper {
    max-width: 100%;
  }

  .poll-tabs {
    display: inline-flex;
    margin-bottom: 1rem;
    border-bottom: 1px solid #e8ecf1;
  }

  .poll-tabs .nav-link {
    white-space: nowrap;
    max-width: 250px;
    overflow: hidden;
    text-overflow: ellipsis;
    border-radius: 0;
    border: 1px solid #e8ecf1;
    background-color: #e8ecf1;
    color: #444;
    font-size: 0.9rem;
    padding: 0.4rem 0.9rem;
  }

  .poll-tabs .nav-link:hover {
    color: #000;
  }

  .poll-tabs .nav-link.active {
    background-color: #fff;
    color: #444;
    font-weight: bold;
    border-bottom-color: #fff;
  }

  h3.poll-details {
    font-size: 1.2rem;
    font-weight: bold;
  }

  h2.poll-event {
    font-size: 1.25rem;
    font-weight: normal;
  }

  h1 {
    font-size: 1.75rem;
    font-weight: normal;

    span {
      &.site-list {
        font-size: 1.5rem;
      }

      &.title {
        font-weight: bold;
      }
    }
  }

  .poll-info {
    width: 100%;
  }

  div.alert p {
    margin-bottom: 0;
  }

  /* wide polls: as wide as the table (the page scrolls horizontally, see App staticHeaderFooter) */
  .poll-container {
    min-width: min-content;
  }
</style>
