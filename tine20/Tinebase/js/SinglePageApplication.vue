<template>
  <div :class="[currentRouteClass, {'spa-static-header-footer': staticHeaderFooter}]">
    <!-- Show normal content if no error -->
      <div class="header-section" v-html="initialData.header"></div>
        <div class="route-view">
          <div v-if="errorMessage" class="text-center">
            <h4>{{ errorMessage }}</h4>
          </div>
          <RouterView v-else/>
        </div>
      <div class="footer-section" v-html="initialData.footer"></div>
  </div>
</template>

<script setup>
/* eslint-disable */
import { computed, ref, onBeforeMount, onMounted, onBeforeUnmount, shallowRef, defineProps, defineExpose } from 'vue';

const props = defineProps({
  autoFetch: {type: Boolean, default: true},
  // false: the route components load their data themselves and handle errors (e.g. an expired link)
  showFetchErrors: {type: Boolean, default: true},
  // true: header and footer scroll with the page instead of being fixed, wide content (e.g. a poll table) makes the
  // document scroll horizontally. Nothing around the content is a scroll container, so position: sticky in the
  // content sticks to the viewport (e.g. the event header of a poll, Poll stickyHeader)
  staticHeaderFooter: {type: Boolean, default: false}
})

const initialData = shallowRef({});
const responseData = ref(null);
const errorMessage = ref(null);
import { useRoute } from 'vue-router';
const route = useRoute();
const loading = ref(true);

defineExpose({ initialData });

// Compute a class based on the current route
const currentRouteClass = computed(() => {
  return route.name ?? '';
});

const fetchData = async () => {
  loading.value = true
  // header / footer of the page (Tinebase_Frontend_Http_SinglePageApplication) - also without auto fetch
  if (window.initialData) {
    initialData.value = window.initialData;
  }
  try{
    if (!vue.getCurrentInstance().props.autoFetch) {
      return
    }
    const response = await fetch(window.location.pathname.replace('/view/', '/'))
    responseData.value = await response.json();

    if(!response.ok) {
      console.error('Error fetching data:', responseData.value)
      if (props.showFetchErrors) {
        errorMessage.value = 'Content not found';
      }
    }
  } catch(e) {
    errorMessage.value = e?.message ?? 'Content not found';
  } finally {
    document.getElementsByClassName('tine-viewport-waitcycle')[0].style.display = 'none';
    loading.value = false
  }
}

onBeforeMount(fetchData)

// staticHeaderFooter
// - class for the modals, they are teleported to the body, outside of this component
// - the document scrolls horizontally: without minimum-scale, mobile browsers zoom out to the width of the page and
//   stretch the layout viewport to it - nothing would stick to the visible part anymore
const STATIC_HEADER_FOOTER_ROOT_CLASS = 'spa-static-header-footer-root'
let viewportMeta = null
let viewportMetaContent = null
onMounted(() => {
  if (!props.staticHeaderFooter) {
    return
  }
  document.documentElement.classList.add(STATIC_HEADER_FOOTER_ROOT_CLASS)
  viewportMeta = document.querySelector('meta[name="viewport"]')
  if (viewportMeta) {
    viewportMetaContent = viewportMeta.getAttribute('content')
    viewportMeta.setAttribute('content', 'width=device-width, initial-scale=1, minimum-scale=1')
  }
})
onBeforeUnmount(() => {
  if (!props.staticHeaderFooter) {
    return
  }
  document.documentElement.classList.remove(STATIC_HEADER_FOOTER_ROOT_CLASS)
  viewportMeta?.setAttribute('content', viewportMetaContent)
})

</script>

<style lang="scss">
$primary: #0062a7;
$secondary: #8cb8d7;
@import 'bootstrap/scss/bootstrap.scss';
@import 'bootstrap-vue-next/dist/bootstrap-vue-next.css';

:root {
  --header-height: 100px;
  --footer-height: 90px;
  --spacing: 20px;
}

html, body {
  height: 100%;
  margin: 0;
  padding: 0;
}

.route-view {
  min-height: 100vh;
  display: flex;
  padding-top: var(--header-height);
  padding-bottom: var(--footer-height);
  flex: 1;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  overflow-x: auto;
}

.header-section {
  height: var(--header-height);
  position: fixed;
  top: 0;
  left: 0;
  width: 100%;
  background-color: white;
  padding: 20px;
  display: flex;
  flex-direction: column;
  justify-content: center;
  z-index: 10000;
}

.footer-section {
  height: var(--footer-height);
  position: fixed;
  bottom: 0;
  left: 0;
  width: 100%;
  padding: 10px 20px;
  background-color: #f6f6f6;
  border-top: 1px solid #EDEDED;
  display: flex;
  flex-direction: column;
  justify-content: center;
  overflow: hidden;
  box-sizing: border-box;
  z-index: 10000;
}

/* Generic fix - all modals respect fixed header/footer */
.modal {
  top: var(--header-height);
  bottom: var(--footer-height);
  height: auto;
}

.modal-content {
  display: flex;
  flex-direction: column;
  overflow: hidden;
  max-height: calc(100vh - var(--header-height) - var(--footer-height) - var(--spacing) * 2);
}

.modal-body {
  overflow-y: auto;
  flex: 1;
  min-height: 0;
}

/*
 * staticHeaderFooter: header and footer scroll with the page
 * - the page is as wide as its content: wide content makes the document scroll horizontally. The route view must not
 *   scroll itself - position: sticky in the content would stick inside of it instead of to the viewport
 * - header and footer stay as wide as the viewport and stick to its left edge, they always cover the visible width
 * - the footer is at the end of the page, at the bottom of the viewport if the content is short
 */
.spa-static-header-footer {
  width: -moz-fit-content;
  width: fit-content;
  min-width: 100%;

  .header-section,
  .footer-section {
    position: sticky;
    top: auto;
    bottom: auto;
    left: 0;
    max-width: 100vw;
    /* below the modals (z-index 1055) */
    z-index: auto;
  }

  .route-view {
    /* svh: without the area behind the dynamic toolbars of mobile browsers */
    min-height: calc(100vh - var(--header-height) - var(--footer-height));
    min-height: calc(100svh - var(--header-height) - var(--footer-height));
    padding-top: 0;
    padding-bottom: var(--spacing);
    overflow-x: visible;
  }
}

/* the modals don't need to leave space for header and footer */
html.spa-static-header-footer-root {
  .modal {
    top: 0;
    bottom: 0;
  }

  .modal-content {
    max-height: calc(100vh - var(--bs-modal-margin) * 2);
    max-height: calc(100svh - var(--bs-modal-margin) * 2);
  }
}
</style>
