<!--
/*
 * tine Groupware
 *
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */
-->

<!-- shown instead of an event that can't be loaded: unknown id, deleted or draft event (not public) -->
<template>
  <div class="event-not-found-container">
    <div class="event-not-found-card">
      <div class="event-not-found-title">{{ formatMessage('Event not found') }}</div>
      <p class="event-not-found-text">
        {{ formatMessage('This event does not exist or is not published (yet).') }}
      </p>
      <router-link :to="{ name: 'events' }" class="btn event-not-found-button">
        {{ formatMessage('To the event overview') }}
      </router-link>
    </div>
  </div>
</template>

<script setup>
import {useFormatMessage} from './index.es6';

const {formatMessage} = useFormatMessage();
</script>

<style lang="scss" scoped>
.event-not-found-container {
  background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
  min-height: 100vh;
  padding: 3rem 1rem;
  width: 100%;
}

.event-not-found-card {
  background: white;
  border-radius: 12px;
  padding: 2.5rem;
  box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
  max-width: 900px;
  margin: 0 auto;
  text-align: center;
}

.event-not-found-title {
  font-size: 2rem;
  font-weight: 700;
  color: #2c3e50;
  margin-bottom: 1rem;
}

.event-not-found-text {
  color: #2c3e50;
  margin-bottom: 2rem;
}

.event-not-found-button {
  font-weight: 500;
  padding: 0.75rem 1.75rem;
  border-radius: 8px;
  color: #2c3e50;
  border: 2px solid #2c3e50;

  &:hover {
    background-color: #2c3e50;
    color: white;
  }
}
</style>
