<!--
/*
 * tine Groupware
 *
 * @package     Forms
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */
-->
<template>
  <div class="forms-fill">
    <div
      v-for="item in visibleItems"
      :key="item.id"
      :id="domId('item', item.id)"
      class="forms-fill-item"
      :class="['forms-type-' + item.type, { 'forms-fill-invalid': hasError(item) }]"
      :style="{ marginLeft: (getIndentation(item) - 1) * 2 + 'em' }"
    >
      <h5 v-if="item.type === 'section'" class="forms-fill-section">{{ getLabel(item) }}</h5>
      <div v-else-if="!isCheckType(item) || isYesNo(item)" class="forms-fill-label">
        {{ getLabel(item) }}<span v-if="isRequired(item)" class="forms-fill-required"> *</span>
      </div>
      <MarkdownRenderer v-if="getDescription(item)" :content="getDescription(item)" class="forms-fill-description" />

      <!-- texts -->
      <template v-if="item.type === 'short_text'">
        <BFormInput
          v-model="state[item.id].value_text"
          :maxlength="getMaxLength(item)"
          :disabled="disabled"
          :state="hasError(item) ? false : null"
          @update:model-value="onChange(item)"
        />
      </template>
      <template v-else-if="item.type === 'long_text'">
        <BFormTextarea
          v-model="state[item.id].value_text"
          :maxlength="getMaxLength(item)"
          :disabled="disabled"
          :state="hasError(item) ? false : null"
          rows="4"
          @update:model-value="onChange(item)"
        />
        <small class="text-muted">{{ String(state[item.id].value_text || '').length }} / {{ getMaxLength(item) }}</small>
      </template>

      <!-- number -->
      <template v-else-if="item.type === 'number'">
        <BFormInput
          v-model="state[item.id].value_number"
          type="number"
          class="forms-fill-number"
          :min="item.config?.min ?? undefined"
          :max="item.config?.max ?? undefined"
          :step="item.config?.integer ? 1 : 'any'"
          :disabled="disabled"
          :state="hasError(item) ? false : null"
          @update:model-value="onChange(item)"
        />
      </template>

      <!-- date (answer "YYYY-MM-DD" / "YYYY-MM-DD HH:MM", the input of date and time wants a "T") -->
      <template v-else-if="item.type === 'date'">
        <BFormInput
          :model-value="String(state[item.id].value_text || '').replace(' ', 'T')"
          :type="item.config?.with_time ? 'datetime-local' : 'date'"
          class="forms-fill-date"
          :disabled="disabled"
          :state="hasError(item) ? false : null"
          @update:model-value="(value) => { state[item.id].value_text = String(value || '').replace('T', ' '); onChange(item) }"
        />
      </template>

      <!-- choices -->
      <template v-else-if="item.type === 'single_choice' || item.type === 'multi_choice'">
        <div v-for="choice in getChoices(item)" :key="choice.id" class="form-check">
          <input
            :id="domId('choice', choice.id)"
            class="form-check-input"
            :type="item.type === 'single_choice' ? 'radio' : 'checkbox'"
            :name="domId('item', item.id)"
            :value="choice.id"
            :checked="isChosen(item, choice)"
            :disabled="disabled || (isFull(choice) && !isChosen(item, choice))"
            @click="toggleChoice(item, choice)"
          >
          <label class="form-check-label" :for="domId('choice', choice.id)">
            {{ getText(choice.label) }}
            <span v-if="formatPrice(choice.price)" class="forms-fill-info">({{ formatPrice(choice.price) }})</span>
            <span v-if="showBookedPlaces && hasPlaces(choice)" class="forms-fill-info">
              ({{ formatMessage('{booked} of {total} places booked', { booked: choice.booked_places || 0, total: choice.total_places }) }})
            </span>
            <span v-if="isFull(choice)" class="forms-fill-info forms-fill-full">{{ formatMessage('fully booked') }}</span>
          </label>
        </div>
      </template>
      <template v-else-if="item.type === 'dropdown'">
        <BFormSelect
          :model-value="state[item.id].value_choices[0] ?? null"
          :options="getDropdownOptions(item)"
          :disabled="disabled"
          :state="hasError(item) ? false : null"
          @update:model-value="(value) => { state[item.id].value_choices = value ? [value] : []; onChange(item) }"
        />
      </template>

      <!-- consent / file to acknowledge -->
      <template v-else-if="isCheckType(item)">
        <div v-if="item.type === 'file_ack' && item.config?.node_id" class="forms-fill-file">
          <BButton
            size="sm"
            variant="outline-secondary"
            :disabled="!downloadFile || downloading[item.id]"
            @click="onDownloadFile(item)"
          >
            {{ item.config.file_name || formatMessage('Download file') }}
          </BButton>
          <small v-if="downloading[item.id]" class="text-muted ms-2">{{ formatMessage('Loading ...') }}</small>
          <div v-if="downloadErrors[item.id]" class="forms-fill-error">{{ downloadErrors[item.id] }}</div>
        </div>
        <!-- yes or no (e.g. consents of the GDPR): two checkboxes, ticking one unticks the other, none = no answer -->
        <div v-if="isYesNo(item)" class="forms-fill-yes-no">
          <div v-for="option in [true, false]" :key="String(option)" class="form-check form-check-inline">
            <input
              :id="domId(option ? 'yes' : 'no', item.id)"
              :checked="state[item.id].value_bool === option"
              class="form-check-input"
              type="checkbox"
              :disabled="disabled"
              @change="(event) => { state[item.id].value_bool = event.target.checked ? option : null; onChange(item) }"
            >
            <label class="form-check-label" :for="domId(option ? 'yes' : 'no', item.id)">
              {{ option ? formatMessage('Yes') : formatMessage('No') }}
            </label>
          </div>
        </div>
        <div v-else class="form-check">
          <input
            :id="domId('check', item.id)"
            v-model="state[item.id].value_bool"
            class="form-check-input"
            type="checkbox"
            :disabled="disabled"
            @change="onChange(item)"
          >
          <label class="form-check-label" :for="domId('check', item.id)">
            {{ getLabel(item) }}<span v-if="isRequired(item)" class="forms-fill-required"> *</span>
          </label>
        </div>
      </template>

      <!-- file upload -->
      <template v-else-if="item.type === 'file_upload'">
        <div v-if="state[item.id].value_node_id" class="forms-fill-file">
          <BButton
            v-if="isStoredFile(item)"
            size="sm"
            variant="link"
            class="forms-fill-file-name p-0"
            @click="openFile({ value_node_id: state[item.id].value_node_id, value_label: state[item.id].value_label })"
          >{{ state[item.id].value_label || formatMessage('Uploaded file') }}</BButton>
          <span v-else class="forms-fill-file-name">{{ state[item.id].value_label || formatMessage('Uploaded file') }}</span>
          <BButton v-if="!disabled" size="sm" variant="link" @click="removeFile(item)">{{ formatMessage('Remove file') }}</BButton>
        </div>
        <input
          v-else
          type="file"
          class="form-control"
          :accept="acceptedFileTypes || undefined"
          :disabled="disabled || !uploadFile || uploading[item.id]"
          @change="(event) => onFileSelected(item, event)"
        >
        <small v-if="uploading[item.id]" class="text-muted">{{ formatMessage('Uploading ...') }}</small>
      </template>

      <div v-if="hasError(item)" class="forms-fill-error">{{ getError(item) }}</div>
    </div>
  </div>
</template>

<script setup>
import { computed, inject, reactive, ref, watch, nextTick, useId } from 'vue'
import { BButton, BFormInput, BFormSelect, BFormTextarea } from 'bootstrap-vue-next'
import MarkdownRenderer from '../../../Tinebase/js/MarkdownRenderer.vue'
import { getText as getLocalizedText } from '../localized'
import { getChosenIds, isYesNo as isYesNoItem } from '../rules'
import {
  createAnswerState, createEvaluator, getMaxLength, getSortedChoices, getStoredChoiceIds, getVisibleItems,
  isChoiceFull, toAnswers, validate as validateAnswers
} from './formFill'

const props = defineProps({
  /** data of Forms_Model_Form with items and choices */
  form: { type: Object, required: true },
  /** the item types of the server (Forms_ItemType_Abstract::toArray() of each type) */
  itemTypes: { type: Object, required: true },
  /** the answers (data of Forms_Model_Answer) */
  modelValue: { type: Array, default: () => [] },
  /** language of the texts */
  language: { type: String, default: 'de' },
  defaultLanguage: { type: String, default: 'de' },
  /** errors of the server per item id (Forms_Exception_Validation) */
  errors: { type: Object, default: () => ({}) },
  disabled: { type: Boolean, default: false },
  currency: { type: String, default: 'EUR' },
  /** async (file, item) => temp file {id, name} - the owner uploads the file */
  uploadFile: { type: Function, default: null },
  /**
   * (item) => void | Promise - the owner downloads the file to acknowledge; a rejected promise: its message is shown
   * below the button (e.g. the file is refused by the virus scan)
   */
  downloadFile: { type: Function, default: null },
  acceptedFileTypes: { type: String, default: '' },
  /** the booked / total places of the choices are shown (e.g. for admins) */
  showBookedPlaces: { type: Boolean, default: false },
  /** ({value_node_id, value_label}) => void - opens a stored file of an answer (its name is a link then) */
  openFile: { type: Function, default: null },
  /** (price) => text - the price format of the host (default: Intl with currency) */
  priceFormatter: { type: Function, default: null },
  /** false: the answers are not emitted on every change - the host reads them with getAnswers() */
  emitOnChange: { type: Boolean, default: true }
})

// uploading: a file is uploaded (true) / all uploads ended (false) - the host doesn't send the answers meanwhile
const emit = defineEmits(['update:modelValue', 'uploading'])
// the translations come from the host: createTineApp() of a single page application or Tine.Forms.ResponsePanel
const { formatMessage } = inject(Symbol.for('formatMessage'), { formatMessage: (template) => template })

const state = reactive({})
const storedChoiceIds = ref(new Set())
// the files of the stored answers: item id => node id
const storedFiles = ref({})
// ids of the elements: unique per instance (several forms on one page, e.g. the preview and an answer of the editor)
const instanceId = useId()
const domId = (kind, id) => instanceId + '-' + kind + '-' + id
// client errors: item id => {msg, params}, translated while rendering (textdomain of this component)
const clientErrors = ref({})
const uploading = reactive({})
watch(() => Object.values(uploading).some(Boolean), (value) => emit('uploading', value))
// files to acknowledge: being downloaded (item id => true), the message of a failed download (item id => text)
const downloading = reactive({})
const downloadErrors = reactive({})
// counts the loads of answers: an upload that ends after another load (e.g. another response) is dropped
let loadCount = 0
// questions changed since the last errors of the server: their server error is not shown any more
const changedSinceServerErrors = ref(new Set())
watch(() => props.errors, () => { changedSinceServerErrors.value = new Set() })

const loadAnswers = (answers) => {
  loadCount++
  Object.keys(uploading).forEach((key) => delete uploading[key])
  clientErrors.value = {}
  const newState = createAnswerState(props.form, answers, props.itemTypes)
  Object.keys(state).forEach((key) => delete state[key])
  Object.assign(state, newState)
  storedChoiceIds.value = getStoredChoiceIds(answers)
  storedFiles.value = Object.fromEntries((answers || []).filter((answer) => answer.value_node_id)
    .map((answer) => [answer.item_id?.id || answer.item_id, answer.value_node_id]))
}

// the answers emitted last - an update of modelValue with them is no new load
let emitted = null
watch(() => [props.form, props.itemTypes], () => loadAnswers(props.modelValue), { immediate: true })
watch(() => props.modelValue, (answers) => {
  if (answers !== emitted) {
    loadAnswers(answers)
  }
})

const visibleItems = computed(() => getVisibleItems(props.form, state, props.itemTypes)
  .filter((item) => item.type === 'section' || item.type === 'text' || state[item.id]))
const evaluator = computed(() => createEvaluator(props.form, state, props.itemTypes))

const getText = (localizations) => getLocalizedText(localizations, props.language, props.defaultLanguage)
const getLabel = (item) => getText(item.label)
const getDescription = (item) => getText(item.description)
const getIndentation = (item) => Math.min(Math.max(parseInt(item.indentation, 10) || 1, 1), 5)
const isRequired = (item) => evaluator.value.isRequired(item)
const isCheckType = (item) => item.type === 'consent' || item.type === 'file_ack'
const isYesNo = (item) => isYesNoItem(item, props.itemTypes)
const getChoices = (item) => getSortedChoices(item)
const isChosen = (item, choice) => getChosenIds(state[item.id]).includes(choice.id)
const isFull = (choice) => isChoiceFull(choice, storedChoiceIds.value)
const hasPlaces = (choice) => choice.total_places !== null && choice.total_places !== undefined && choice.total_places !== ''
const isStoredFile = (item) => !!props.openFile && !!state[item.id].value_node_id &&
  storedFiles.value[item.id] === state[item.id].value_node_id

const formatPrice = (price) => {
  if (price === null || price === undefined || price === '' || Number(price) === 0) {
    return ''
  }
  if (props.priceFormatter) {
    return props.priceFormatter(price)
  }
  try {
    return new Intl.NumberFormat(props.language, { style: 'currency', currency: props.currency }).format(Number(price))
  } catch (e) {
    return String(price)
  }
}

const getDropdownOptions = (item) => [{ value: null, text: '' }]
  .concat(getChoices(item).map((choice) => ({
    value: choice.id,
    text: getText(choice.label) + (isFull(choice) ? ' - ' + formatMessage('fully booked') : ''),
    disabled: isFull(choice) && !isChosen(item, choice)
  })))

const getServerError = (item) => changedSinceServerErrors.value.has(item.id) ? null : props.errors?.[item.id]
const hasError = (item) => !!(clientErrors.value[item.id] || getServerError(item))
const getError = (item) => {
  const error = clientErrors.value[item.id]
  return error ? formatMessage(error.msg, error.params) : getServerError(item)
}

const emitAnswers = () => {
  if (!props.emitOnChange) {
    return
  }
  emitted = toAnswers(props.form, state, props.itemTypes)
  emit('update:modelValue', emitted)
}

const onChange = (item) => {
  if (props.errors?.[item.id] && !changedSinceServerErrors.value.has(item.id)) {
    changedSinceServerErrors.value = new Set([...changedSinceServerErrors.value, item.id])
  }
  if (clientErrors.value[item.id]) {
    const { [item.id]: removed, ...rest } = clientErrors.value
    clientErrors.value = rest
  }
  emitAnswers()
}

const toggleChoice = (item, choice) => {
  const chosen = getChosenIds(state[item.id])
  if (item.type === 'single_choice') {
    // a click on the chosen answer removes it again (the question may be optional)
    state[item.id].value_choices = chosen.includes(choice.id) ? [] : [choice.id]
  } else {
    state[item.id].value_choices = chosen.includes(choice.id)
      ? chosen.filter((id) => id !== choice.id)
      : chosen.concat(choice.id)
  }
  onChange(item)
}

const onFileSelected = async (item, event) => {
  const file = event.target.files?.[0]
  if (!file || !props.uploadFile) {
    return
  }
  const load = loadCount
  uploading[item.id] = true
  try {
    const tempFile = await props.uploadFile(file, item)
    if (load !== loadCount || !state[item.id]) {
      // other answers were loaded meanwhile: the file isn't theirs
      return
    }
    state[item.id].value_node_id = tempFile.id
    state[item.id].value_label = tempFile.name || file.name
    onChange(item)
  } catch (e) {
    if (load === loadCount) {
      clientErrors.value = { ...clientErrors.value, [item.id]: { msg: 'The file could not be uploaded.' } }
    }
  } finally {
    if (load === loadCount) {
      uploading[item.id] = false
    }
    event.target.value = ''
  }
}

const removeFile = (item) => {
  state[item.id].value_node_id = null
  state[item.id].value_label = null
  onChange(item)
}

const onDownloadFile = async (item) => {
  if (!props.downloadFile || downloading[item.id]) {
    return
  }
  downloading[item.id] = true
  delete downloadErrors[item.id]
  try {
    await props.downloadFile(item)
  } catch (e) {
    // the message of the host, e.g. the file is refused by the virus scan
    downloadErrors[item.id] = e?.message || formatMessage('The file could not be opened.')
  } finally {
    delete downloading[item.id]
  }
}

/**
 * checks the answers before sending (the server checks them again)
 *
 * @return {Boolean} valid
 */
const validate = async () => {
  clientErrors.value = validateAnswers(props.form, state, props.itemTypes,
    (msg, params) => ({ msg, params }), storedChoiceIds.value)
  const firstId = visibleItems.value.map((item) => item.id).find((id) => clientErrors.value[id])
  if (firstId) {
    await nextTick()
    document.getElementById(domId('item', firstId))?.scrollIntoView({ behavior: 'smooth', block: 'center' })
  }
  return !firstId
}

defineExpose({ validate, getAnswers: () => toAnswers(props.form, state, props.itemTypes) })
</script>

<style scoped>
.forms-fill-item {
  margin-bottom: 1.25rem;
}

.forms-fill-section {
  font-weight: 600;
  margin-top: 1rem;
  padding-bottom: 0.25rem;
  border-bottom: 1px solid #dee2e6;
}

.forms-fill-label {
  font-weight: 600;
  margin-bottom: 0.25rem;
}

.forms-fill-required,
.forms-fill-error {
  color: #dc3545;
}

.forms-fill-description {
  color: #555;
  margin-bottom: 0.5rem;
}

.forms-fill-info {
  color: #6c757d;
}

.forms-fill-full {
  font-style: italic;
  margin-left: 0.25rem;
}

.forms-fill-number {
  max-width: 12em;
}

.forms-fill-file {
  margin-bottom: 0.5rem;
}

.forms-fill-invalid {
  border-left: 3px solid #dc3545;
  padding-left: 0.75rem;
}
</style>
