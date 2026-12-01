<template>
  <SinglePage :autoFetch="false" class="crewscheduling-poll" />
</template>

<script setup>
import SinglePage from 'Tinebase/js/SinglePageApplication.vue';
</script>

<style lang="scss">
/*
 * vertical scrolling of the poll page:
 * - the page header scrolls away with the page
 * - the footer is at the end of the page (at the bottom of the viewport if the poll is short)
 * - the event header of the poll table sticks to the top of the viewport
 *
 * position: sticky only sticks to the nearest scroll container. The table container of the poll scrolls
 * horizontally (overflow-x: auto), which makes it a scroll container for both axes - the thead would stick
 * inside the table container, not to the viewport. So the document is the only scroll container here (also
 * for wide polls, horizontally), and the participants column sticks to its left edge.
 */
.crewscheduling-poll {
  .header-section,
  .footer-section {
    position: static;
  }

  /* wide polls: the footer is as wide as the viewport, its background continues below the whole table */
  .footer-section {
    box-shadow: 0 0 0 100vmax #f6f6f6;
    clip-path: inset(0 -100vmax);
  }

  /* short polls: the footer still ends at the bottom of the viewport */
  .route-view {
    min-height: calc(100vh - var(--header-height) - var(--footer-height));
    padding-top: 0;
    padding-bottom: var(--spacing);
    overflow-x: visible;
  }

  div.table-container {
    overflow: visible;
  }

  table.poll thead {
    position: sticky;
    top: 0;
    z-index: 4;
    background-color: white;
  }

  /* cover the border spacing below the event header, the rows scrolled below it shine through otherwise */
  table.poll thead th {
    box-shadow: 0 6px 0 white;
  }

  table.poll thead th.top-left {
    position: sticky;
    left: 0;
  }
}
</style>
