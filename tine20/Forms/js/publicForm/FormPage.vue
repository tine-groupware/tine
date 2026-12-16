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
  <div class="forms-public container py-4">
    <div v-if="loading" class="text-center my-5">{{ formatMessage('Loading ...') }}</div>

    <BAlert v-else-if="loadError" :model-value="true" variant="warning" class="my-5">
      {{ loadError }}
      <div v-if="needsLogin" class="mt-3">
        <a :href="loginUrl">{{ formatMessage('Log in') }}</a>
      </div>
    </BAlert>

    <template v-else>
      <h2 class="forms-public-title mb-3">{{ form.name }}</h2>
      <MarkdownRenderer v-if="form.description" :content="form.description" class="forms-public-description mb-4" />

      <BAlert v-if="!isOpen" :model-value="true" variant="info">
        {{ formatMessage('This form is closed.') }}
      </BAlert>

      <BAlert v-if="submitted" :model-value="true" variant="success">
        {{ formatMessage('Thank you! Your answers have been saved.') }}
        <span v-if="isUser"> {{ formatMessage('You can change them as long as the form is open.') }}</span>
      </BAlert>

      <template v-if="isOpen && (!submitted || isUser)">
        <p v-if="isUser" class="text-muted">
          {{ formatMessage('Logged in as {name}.', { name: userName }) }}
          <span v-if="hasStoredAnswers">{{ formatMessage('Your previous answers are shown - you can change them.') }}</span>
        </p>

        <FormFill
          ref="formFill"
          v-model="answers"
          :form="form"
          :item-types="itemTypes"
          :language="language"
          :default-language="defaultLanguage"
          :errors="serverErrors"
          :upload-file="uploadFile"
          :download-file="downloadFile"
          :accepted-file-types="acceptedFileTypes"
          :emit-on-change="false"
          @uploading="uploading = $event"
        />

        <BAlert v-if="submitError" :model-value="true" variant="danger" class="mt-3">{{ submitError }}</BAlert>

        <div class="mt-4">
          <BButton variant="primary" :disabled="submitting || uploading" @click="submit">
            {{ formatMessage('Send') }}
          </BButton>
        </div>
      </template>
    </template>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { BAlert, BButton } from 'bootstrap-vue-next'
import { useFormatMessage } from '../../../Tinebase/js/SinglePageApplication'
import MarkdownRenderer from '../../../Tinebase/js/MarkdownRenderer.vue'
import { FormFill } from '../vue'
import { downloadUrl } from '../download'

/**
 * the page to fill in a form (route /form/:id of the single page application, see index.es6.js)
 */
const props = defineProps({
  id: { type: String, required: true }
})

const { formatMessage } = useFormatMessage()

const formId = props.id
const language = (document.documentElement.lang || 'de').substring(0, 2)
// a session (cookie) of the browser: the page asks as user first, otherwise only the public link
const hasSession = window.initialData?.hasSession !== false

const loading = ref(true)
const loadError = ref(null)
const needsLogin = ref(false)
const form = ref(null)
const itemTypes = ref({})
// the file types of the config allowedFileTypes of Forms (accept of the file inputs)
const acceptedFileTypes = ref('')
const defaultLanguage = ref('de')
const isOpen = ref(true)
const answers = ref([])
const hasStoredAnswers = ref(false)
const serverErrors = ref({})
const submitError = ref(null)
const submitting = ref(false)
// a file is uploaded: no sending meanwhile (the answer would be sent without the file)
const uploading = ref(false)
const submitted = ref(false)
const formFill = ref(null)
// 'user': logged in (one response per user), 'public': anonymous (public link)
const mode = ref('public')
const userName = ref('')

const isUser = computed(() => mode.value === 'user')
const apiBase = computed(() => `/Forms/${mode.value}/form/${encodeURIComponent(formId)}`)
const loginUrl = computed(() => `/?redirect=${encodeURIComponent(window.location.pathname)}`)

const readJson = async (response) => {
  try {
    return await response.json()
  } catch (e) {
    return {}
  }
}

const applyData = (data) => {
  form.value = data.form
  itemTypes.value = data.itemTypes || {}
  acceptedFileTypes.value = (data.allowedFileTypes || []).join(',')
  defaultLanguage.value = data.defaultLanguage || 'de'
  isOpen.value = data.isOpen !== false
  answers.value = data.answers || []
  hasStoredAnswers.value = (data.answers || []).length > 0
  userName.value = data.user?.name || ''
}

const fetchUserForm = () => fetch(`/Forms/user/form/${encodeURIComponent(formId)}`, {
  headers: { Accept: 'application/json' }
})

const isJsonResponse = (response) => response.ok &&
  (response.headers.get('Content-Type') || '').includes('application/json')

/**
 * logged in users first (their own response), the public link otherwise - without a session only the public link
 */
const load = async () => {
  try {
    let userStatus = 401
    if (hasSession) {
      const userResponse = await fetchUserForm()
      if (isJsonResponse(userResponse)) {
        mode.value = 'user'
        applyData(await readJson(userResponse))
        return
      }
      userStatus = userResponse.status
    }
    const publicResponse = await fetch(`/Forms/public/form/${encodeURIComponent(formId)}`, {
      headers: { Accept: 'application/json' }
    })
    const data = await readJson(publicResponse)
    if (publicResponse.ok) {
      mode.value = 'public'
      applyData(data)
    } else if (publicResponse.status === 404) {
      loadError.value = formatMessage('This form does not exist.')
    } else {
      loadError.value = formatMessage('This form can only be filled in after logging in.')
      needsLogin.value = userStatus === 401 || userStatus === 403
    }
  } catch (e) {
    loadError.value = formatMessage('The form could not be loaded. Please try again later.')
  } finally {
    loading.value = false
  }
}

const uploadFile = async (file, item) => {
  const body = new FormData()
  body.append('file', file)
  const response = await fetch(`${apiBase.value}/file/${encodeURIComponent(item.id)}`, { method: 'POST', body })
  const data = await readJson(response)
  if (!response.ok) {
    throw new Error(data.error || formatMessage('The file could not be uploaded.'))
  }
  return data
}

// without leaving the page: a refused file (e.g. quarantined by the virus scan) would replace it with the error, and the
// answers not sent yet would be lost - FormFill shows the message below the button
const downloadFile = async (item) => {
  if (item.config?.node_id) {
    await downloadUrl(
      `${apiBase.value}/file/${encodeURIComponent(item.config.node_id)}`,
      formatMessage('The file could not be opened.')
    )
  }
}

/**
 * the stored answers of the user (e.g. after sending: the stored files instead of the uploaded temp files)
 */
const reloadUserAnswers = async () => {
  try {
    const response = await fetchUserForm()
    if (isJsonResponse(response)) {
      applyData(await readJson(response))
    }
  } catch (e) {
    // the answers sent stay in the form
  }
}

const submit = async () => {
  submitError.value = null
  if (uploading.value || (formFill.value && !(await formFill.value.validate()))) {
    return
  }
  submitting.value = true
  try {
    const response = await fetch(`${apiBase.value}/response`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      // FormFill doesn't emit the answers on every change (emit-on-change false)
      body: JSON.stringify({ answers: formFill.value ? formFill.value.getAnswers() : answers.value, language })
    })
    const data = await readJson(response)
    if (!response.ok) {
      serverErrors.value = data.errors || {}
      submitError.value = data.errors ? formatMessage('Please check your answers.') : (data.error || formatMessage('Your answers could not be saved.'))
      return
    }
    serverErrors.value = {}
    submitted.value = true
    if (isUser.value) {
      // the response can be changed: with the stored answers (a temp file of an upload is gone after a while)
      await reloadUserAnswers()
    } else {
      answers.value = []
    }
    hasStoredAnswers.value = true
    window.scrollTo(0, 0)
  } catch (e) {
    submitError.value = formatMessage('Your answers could not be saved.')
  } finally {
    submitting.value = false
  }
}

onMounted(load)
</script>

<style>
.forms-public {
  max-width: 900px;
}
</style>
