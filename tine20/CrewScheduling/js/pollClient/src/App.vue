<template>
  <!-- the page header scrolls away, the event header of the poll sticks to the top (PollClient) -->
  <SinglePage :autoFetch="false" staticHeaderFooter />
</template>

<script setup>
import SinglePage from 'Tinebase/js/SinglePageApplication.vue';
</script>
