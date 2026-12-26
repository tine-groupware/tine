<template>
  <BModal v-model="showModal"
          :title="props.opt.title"
          :title-class="'title'"
          :modal-class="'bootstrap-scope vue-message-box dark-reverse'"
          :body-class="props.opt.bodyCls"
          :hide-header-close="!props.opt.closable"
          :hide-footer="!props.opt.buttons"
          :centered="true"
          :no-fade="true"
          :lazy="true"
          v-bind:data-bs-theme="darkmode"
          :noCloseOnBackdrop="true"
          :noCloseOnEsc="true"
          :no-trap="true"
          :focus="false"
          :teleport-disabled="true"
          @shown="onShown"
          @hidden="onHidden"
          @close="closeBox" :style="{'--bs-modal-zindex': otherConfigs.zIndex}"
          @keydown.esc="props.opt.closable ? reject() : null"
  >
    <template #default>
      <div class="container" ref="modalContentRef">
        <div class="row">
          <div class="col-3" v-if="props.opt.icon">
            <PersonaContainer :iconName="opt.icon" :skinColor="opt?.skinColor"/>
          </div>
          <div class="col">
            <div class="pb-1 mb-1">
              <span @click="msgClickHandler" v-html="props.opt.msg"></span>
            </div>
            <div
              class="pb-1 mb-1 ext-mb-textarea" v-if="textAreaElVisiblity">
              <BFormTextarea v-model="textElValue" :rows="textAreaHeight" ref="textAreaField"/>
            </div>
            <div
              class="pb-1 mb-1" v-if="textBoxElVisibility"
              @keyup.enter="confirm">
              <BFormInput v-model="textElValue" ref="inputField"/>
            </div>
            <div v-if="progressBarVisibility">
              <BProgress :max="1" height="2em">
                <BProgressBar
                  :animated="props.opt.wait"
                  :value="props.opt.wait ? 1 : props.opt.progressValue"
                  variant="primary">
                  <span v-html="props.opt.progressText"></span>
                </BProgressBar>
              </BProgress>
            </div>
          </div>
        </div>
      </div>
    </template>
    <template #footer>
      <div class="d-flex flex-row justify-content-between align-items-center w-100">
        <BFormCheckbox v-model="doNotShowAgain" v-if="doNotShowAgainCBBoxVisibility">
          {{ window.i18n._('Do not show this message again') }}
        </BFormCheckbox>
        <div class="ms-auto">
          <BButton class="mx-1 x-tool-close vue-button" v-for="button in buttonToShow" @click="button.clickHandler"
                   :key="button.name" :class="button.class" :variant="button.variant">{{ button.name }}
          </BButton>
        </div>
      </div>
    </template>
  </BModal>
</template>

<script setup>
// TODO: change the progressBar according to `props.opt.waitConfig` if available
// NOTE: Ext.MessageBox.wait is currently not used with any waitConfig, so
// the implementation is not given top priority
/* eslint-disable */
import {computed, inject, nextTick, onBeforeMount, onBeforeUnmount, ref, watch} from "vue"
import PersonaContainer from "../PersonaContainer/PersonaContainer.vue";

import { createFocusTrap } from "focus-trap";

import {SymbolKeys} from ".";

const ExtEventBus = inject(SymbolKeys.ExtEventBusInjectKey);
const textBoxElVisibility = ref(false);
const inputField = ref();
const textAreaElVisiblity = ref(false);
const textAreaField = ref();
const progressBarVisibility = ref(false);
const doNotShowAgainCBBoxVisibility = ref(false);
const doNotShowAgain = ref(false);
const textAreaHeight = ref(0);
const textElValue = ref("");

const darkmode = document.getElementsByTagName('body')[0].classList.contains('dark-mode') ? ref('dark') : ref('light')

const init = async function () {
  if (props.opt.prompt) {
    if (props.opt.multiline) {
      textBoxElVisibility.value = false;
      textAreaElVisiblity.value = true;
      textAreaHeight.value = (typeof props.opt.multiline === "number") ? props.opt.multiline / 25 : props.opt.defaultTextAreaHeight;
    } else {
      textBoxElVisibility.value = true;
      textAreaElVisiblity.value = false;
    }
  } else {
    textBoxElVisibility.value = false;
    textAreaElVisiblity.value = false;
  }
  textElValue.value = props.opt.value;
  progressBarVisibility.value = props.opt.progress === true || props.opt.wait === true;
  doNotShowAgainCBBoxVisibility.value = props.opt.stateId !== null;
  doNotShowAgain.value = false;

  _.delay(() => {
    if(textAreaElVisiblity.value) textAreaField.value.focus()
    if(textBoxElVisibility.value) inputField.value.focus()
  },20)
}

const props = defineProps({
  opt: Object,
  otherConfigs: Object
})

const closeBox = () => {
  if (props.opt.closable) {
    deactivateTrap()
    ExtEventBus.emit("close");
  }
}

const buttonOrder = ['cancel', 'no', 'yes', 'ok']

const confirm = () => {
  buttonToShow.value.find((btnCfg) => {
    const clsName = btnCfg.class
    return clsName.startsWith('yes') || clsName.startsWith('ok')
  }).clickHandler()
}

const reject = () => {
  buttonToShow.value.find((btnCfg) => {
    const clsName = btnCfg.class
    return clsName.startsWith('cancel') || clsName.startsWith('no')
  })?.clickHandler() || closeBox()
}

const msgClickHandler = (e) => {
  ExtEventBus.emit("messageClicked", e)
}

const buttonToShow = computed(() => {
  if (props.opt.buttons) {
    let stateIdData = {
      'buttons': props.opt.buttons
    };

    if (doNotShowAgainCBBoxVisibility.value) {
      stateIdData['doNotShowAgain'] = doNotShowAgain.value;
    }

    return buttonOrder.filter( el => Object.keys(props.opt.buttons).includes(el)).map(buttonName => {
      return {
        clickHandler: () => {
          ExtEventBus.emit("buttonClicked", {
            buttonName,
            textElValue: textElValue.value,
            dialogStateIdData: stateIdData
          })
        },
        name: props.otherConfigs.buttonText[buttonName],
        class: `${buttonName}-button`,
        variant: props.otherConfigs.buttonVariant?.[buttonName] || 'secondary'
      }
    })
  } else {
    return []
  }
})

const showModal = ref(false)
const modalContentRef = ref()
let ft = null
// NOTE: the focus is handled here, not by the modal (focus = false): the modal returns it after it is hidden, and would
//       take it away from an element the callback of the box focused meanwhile (e.g. the password after a failed login)
let focusedBefore = null
const returnFocus = () => {
  const el = focusedBefore
  focusedBefore = null
  if (el?.isConnected) el.focus()
}
const isKeyForward = (event) => {
  return !(['text', 'password'].includes(event.target?.type)) && (event.key === 'ArrowDown' || event.key === 'ArrowRight' || (event.key === 'Tab' && !event.shiftKey))
}
const isKeyBackward = (event) => {
  return !(['text', 'password'].includes(event.target?.type)) && (event.key === 'ArrowUp' || event.key === 'ArrowLeft' || (event.key === 'Tab' && event.shiftKey))
}
const onShown = async () => {
  await nextTick()

  deactivateTrap()

  const container = modalContentRef.value?.closest('.modal-content')

  if (!container) return

  ft = createFocusTrap(container, {
    trapStack: props.opt.focusTrapStack,
    isKeyForward, isKeyBackward,
    escapeDeactivates: false,
    returnFocusOnDeactivate: false,
    allowOutsideClick: true,
  })
  try {
    ft.activate()
  } catch (e) {
    const msg = "Your focus-trap must have at least one container with at least one tabbable node in it at all times"
    if (e.message !== msg) throw e
    deactivateTrap()
    // nothing to focus in the box (e.g. wait): take the focus away from the page behind it
    container.closest('.modal')?.focus()
  }
}

const onHidden = () => {
  deactivateTrap()
}

watch(() => props.otherConfigs.visible, newVal => {
  if (newVal) {
    init();
    focusedBefore = document.activeElement
    showModal.value = newVal
  } else {
    // before the callback of the box runs: it may focus another element
    deactivateTrap()
    returnFocus()
    showModal.value = newVal
  }
})

const deactivateTrap = () => {
  const trap = ft
  ft = null

  try {
    trap?.deactivate({
      returnFocus: false,
    })
  } catch (e) {
    const msg = 'Your focus-trap must have at least one container with at least one tabbable node in it at all times'
    if (e.message !== msg) throw e
  }
}

onBeforeUnmount(() => {
  deactivateTrap()
})

onBeforeMount(async () => {
  await init();
})
</script>

<style lang="scss">
.vue-button.x-tool-close {
  background-image: none !important;
}
</style>
