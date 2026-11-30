<!--
/*
 * Tine 2.0
 *
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Sohan Deshar <sdeshar@metaways.de>
 * @copyright   Copyright (c) 2024 Metaways Infosystems GmbH (http://www.metaways.de)
 */
-->
<template>
  <TMenu
    :target="popoverTarget"
    :visible="visibleInternal"
    :placement="placement"
    @hide="hideMenu($event)"
    @keydown.esc="hideMenu($event)"
    @keydown.up.down.left.right.stop="moveFocusAround($event)"
  >
    <div class="tine-application-menu"
         :class="{ 'is-mouse': mouseClicked }"
         @keydown.up.down.left.right.stop.prevent="moveFocusAround($event)"
    >
      <div class="container">
        <BFormInput :aria-label="window.i18n._('Search for applications.')" tabindex="0" class="mb-3 mt-2" v-model="searchTerm" ref="searchField" autocomplete="off"/>
        <hr class="my-1">
        <div class="row row-cols-3">
          <div
            v-for="(item, idx) in menuItemsInternal"
            :key="item.name"
            :ref="el => setAppRef(el, idx)"
            :tabindex=0
            @focus="appInFocus = idx"
            :aria-label="item.title"
            class="col application-menu-item"
            :data-testid="`app-menu-item-${item.name}`"
            role="button"
            @click="emits('itemClicked', item.name)"
            @keydown.enter ="emits('itemClicked', item.name)"
            :class="{
                'application-menu-item__active': appInFocus === idx,
              }"
          >
            <div class="d-flex align-items-center flex-column p-2 cursor-pointer">
              <div class="application-menu-item__icon" :class="item.iconCls"/>
              <div class="application-menu-item__text text-nowrap">{{item.text}}</div>
            </div>
          </div>
        </div>
      </div>

    </div>
  </TMenu>
</template>

<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import TMenu from '../vue/components/TMenu.vue'

const props = defineProps({
  popoverTarget: { type: String, required: true },
  visible: { type: Boolean, default: false },
  placement: { type: String, default: 'right-start' },
  openedViaMouse: { type: Boolean, default: true }
})

const mouseClicked = ref(true)
const appRefs = ref([])
const setAppRef = (el, idx) => {
  if (el) {
    appRefs.value[idx] = el
  }
}

const searchTerm = ref('')

const availableApps = computed(() => {
  const APPLICATION_MENU_ID_PREFIX = 'tine-application-menu'
  const appItems = []
  Tine.Tinebase.appMgr.getAll().each(function (app) {
    if (Tine.Tinebase.common.hasRight('mainscreen', app.appName) && app.hasMainScreen) {
      appItems.push({
        text: app.getTitle(),
        iconCls: app.getIconCls(),
        name: app.name,
        id: `${APPLICATION_MENU_ID_PREFIX}-${app.name.toLowerCase().replace(' ', '-')}`
      })
    }
  }, this)

  return _.sortBy(appItems, 'text')
})

const menuItemsInternal = computed(() => {
  if (searchTerm.value === '') {
    return availableApps.value
  } else {
    return _.filter(availableApps.value, (item) => {
      return item.name.toLowerCase().includes(searchTerm.value.toLowerCase()) ||
        item.text.toLowerCase().includes(searchTerm.value.toLowerCase())
    })
  }
})

const emits = defineEmits(['hide', 'itemClicked'])

const visibleInternal = ref(false)

const searchField = ref()
watch(() => props.visible, newVal => {
  if (newVal) {
    appInFocus.value = -1
    searchTerm.value = ''
    mouseClicked.value = props.openedViaMouse
    nextTick(() => {
      searchField.value.focus()
    })
  }
  visibleInternal.value = newVal
}, { immediate: true })

const hideMenu = (e) => {
  if (!visibleInternal.value) return
  if (e) {
    e.stopPropagation()
  }
  visibleInternal.value = false
  emits('hide', e)

  nextTick(() => {
    const triggerEl = document.getElementById(props.popoverTarget)
    if (triggerEl) {
      triggerEl.focus()
    }
  })
}

const appInFocus = ref(0)

watch(menuItemsInternal, (newVal) => {
  if (appInFocus.value > newVal.length) appInFocus.value = newVal.length - 1
})

const moveFocusAround = (e) => {
  e.preventDefault()
  function moveFocusToIdx (idx) {
    let targetIdx = idx
    if (appInFocus.value === -1) {
      targetIdx = (e.key === 'ArrowUp') ? menuItemsInternal.value.length - 1 : 0
    }
    if (targetIdx < 0 || targetIdx >= menuItemsInternal.value.length) return
    appInFocus.value = targetIdx

    nextTick(() => {
      const el = appRefs.value[targetIdx]
      if (el) el.focus?.() || el.$el?.focus?.()
    })
  }

  switch (e.key) {
    case 'ArrowLeft':
      if (appInFocus.value % 3 > 0) {
        moveFocusToIdx(appInFocus.value - 1)
      }
      break
    case 'ArrowRight':
      if (appInFocus.value % 3 < 2) {
        moveFocusToIdx(appInFocus.value + 1)
      }
      break
    case 'ArrowUp':
      if (appInFocus.value >= 3) {
        moveFocusToIdx(appInFocus.value - 3)
      }
      break
    case 'ArrowDown':
      moveFocusToIdx(appInFocus.value + 3)
      break
    default:
  }
}

</script>

<style scoped lang="scss">
.tine-application-menu {
  width: 320px;
  height: 100%;
  font-size: 11px !important;

  .application-menu-item{

    &__icon{
      width: 40px;
      height: 40px;
      background-repeat: no-repeat !important;
      background-position: center !important;
      background-size: 40px 40px !important;
    }

    &__active{
      background-color: var(--selection-color);
    }

    @media (hover: hover){
      &:hover{
        background-color: var(--selection-color);
      }
    }

    &:active{
      background-color: var(--selection-color) !important;
    }
  }
}

.cursor-pointer{
  cursor: pointer;
}
</style>
