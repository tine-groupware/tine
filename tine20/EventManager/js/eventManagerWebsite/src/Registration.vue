<!--
/*
 * tine Groupware
 *
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2025-2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */
-->

<template>
  <EventNotFound v-if="eventNotFound" />
  <div v-else class="registration-container">
    <b-container class="registration-wrapper">
      <b-row class="title text-center">
        <b-col>
          <h1>{{registrationTitle}}</h1>
          <h3 v-if="eventDetails.subheading">{{eventDetails.subheading}}</h3>
          <h5>{{eventDate}}</h5>
        </b-col>
      </b-row>

      <div v-if="showWelcomeBack" class="alert alert-info welcome-back">
        <strong>{{ formatMessage('Welcome back! ') }}</strong>
        <template v-if="canRegisterSomeoneNew">
          {{ formatMessage('If you want to register someone new, please') }}
          <a href="#" @click.prevent="startNewRegistration">{{ formatMessage('click here') }}</a>.
          {{ formatMessage('Otherwise you can continue to update your registration.') }}
        </template>
        <!-- "Only themselves": no one new to register, so no "otherwise" -->
        <template v-else>
          {{ formatMessage('You can continue to update your registration.') }}
        </template>
      </div>

      <div class="registrant-section">
        <div v-if="isGuardianConsentFlow" class="alert alert-info">
          {{ formatMessage('Please review the participant\'s details and complete the registration as the legal guardian.') }}
        </div>
        <b-form-checkbox
          v-if="showRegistrantCheckbox"
          v-model="isRegistrant"
          :disabled="isGuardianConsentFlow || registersDependants"
        >
          {{ formatMessage('I am completing the registration form for another person') }}
        </b-form-checkbox>
      </div>

      <b-row>
        <b-col>
          <h4
            @click="isOpenParticipant = !isOpenParticipant"
            class="mb-4 collapsible-header section-heading"
          >
            {{ participantSectionTitle }}
            <span class="chevron" :class="{ rotated: !isOpenParticipant }">▼</span>
          </h4>
          <b-collapse id="collapse-1" v-model="isOpenParticipant">
            <div v-if="showParticipantEmailNotice" class="alert alert-info verified-email-notice">
              {{ verifiedEmailNotice }}
            </div>
            <template v-for="fieldName in visibleParticipantContactFields" :key="fieldName">
              <b-form-group
                label-cols-sm="4"
                label-cols-lg="3"
                content-cols-sm
                content-cols-lg="8"
                :label="getParticipantFieldLabel(fieldName)"
                class="mb-3"
              >
                <component
                  :is="contactFieldConfig[fieldName]?.component || BFormInput"
                  v-model="contactDetails[fieldName]"
                  v-bind="contactFieldConfig[fieldName]?.props?.()"
                  :readonly="fieldName === 'email' && isParticipantEmailVerified"
                  @change="fieldName === 'email' && checkSameEmailAsRegistrant()"
                  :class="{
                    'required-field-error': effectiveRequiredParticipantFields.includes(fieldName) && validationErrors.includes(fieldName)
                  }"
                />
                <small v-if="fieldName === 'email' && isParticipantEmailVerified" class="text-muted">
                  {{ verifiedEmailHint }}
                </small>
              </b-form-group>
            </template>
            <b-form-group
              v-if="showParentEmailField"
              label-cols-sm="4"
              label-cols-lg="3"
              content-cols-sm
              content-cols-lg="8"
              :label="formatMessage('Parent/Guardian email') + ' *'"
              class="mb-3"
            >
              <b-form-input
                v-model="parentEmail"
                type="email"
                :class="{ 'required-field-error': validationErrors.includes('parentEmail') }"
              />
              <small class="text-muted">
                {{ formatMessage('This participant is under {age}. We will email the parent/guardian a consent link before the registration is completed.', { age: guardianRequiredAge }) }}
              </small>
            </b-form-group>
          </b-collapse>
        </b-col>
      </b-row>

      <b-row>
        <div v-if="isRegistrant">
          <b-row>
            <b-col>
              <h4
                @click="isOpenRegistrant = !isOpenRegistrant"
                class="mb-4 collapsible-header section-heading"
              >
                {{ formatMessage('I (Registrant)') }}
                <span class="chevron" :class="{ rotated: !isOpenRegistrant }">▼</span>
              </h4>
              <b-collapse id="collapse-3" v-model="isOpenRegistrant">
                <div v-if="showRegistrantEmailNotice" class="alert alert-info verified-email-notice">
                  {{ verifiedEmailNotice }}
                </div>
                <div
                  v-if="mustBeGuardian"
                  class="mb-4"
                  :class="{ 'required-field-error-container': validationErrors.includes('legalGuardian') }"
                >
                  <b-form-checkbox
                    :key="guardianCheckboxKey"
                    :model-value="isLegalGuardian"
                    @update:model-value="onLegalGuardianChange"
                  >
                    {{ formatMessage('I am the legal guardian') }}
                  </b-form-checkbox>
                </div>

                <template v-for="fieldName in visibleRegistrantContactFields" :key="fieldName">
                  <b-form-group
                    label-cols-sm="4"
                    label-cols-lg="3"
                    content-cols-sm
                    content-cols-lg="8"
                    :label="registrationRegistrantContactFields[fieldName].label + (effectiveRequiredRegistrantFields.includes(fieldName) ? ' *' : '')"
                    class="mb-3"
                  >
                    <component
                      :is="contactFieldConfig[fieldName]?.component || BFormInput"
                      v-model="registrantDetails[fieldName]"
                      v-bind="contactFieldConfig[fieldName]?.props?.()"
                      :readonly="fieldName === 'email' && (isGuardianConsentFlow || isRegistrantEmailVerified)"
                      @change="fieldName === 'email' && checkSameEmailAsRegistrant()"
                      :class="{
                        'required-field-error': effectiveRequiredRegistrantFields.includes(fieldName)
                        && validationErrors.includes('registrant.' + fieldName)
                      }"
                    />
                    <small v-if="fieldName === 'email' && isRegistrantEmailVerified" class="text-muted">
                      {{ verifiedEmailHint }}
                    </small>
                  </b-form-group>
                </template>
              </b-collapse>
            </b-col>
          </b-row>
        </div>
      </b-row>

      <b-row>
        <b-col v-if="hasForm">
          <h4
            @click="isOpenEvent = !isOpenEvent"
            class="mb-4 collapsible-header section-heading"
          >
            {{ formatMessage('Event Information:') }}
            <span class="chevron" :class="{ rotated: !isOpenEvent }">▼</span>
          </h4>
          <b-collapse id="collapse-2" v-model="isOpenEvent">
            <h5 class="event-title text-center">{{eventDetails.name}}</h5>
            <FormFill
              ref="formFill"
              v-model="answers"
              :form="eventDetails.form"
              :item-types="eventDetails.form_item_types || {}"
              :language="formLanguage"
              :default-language="eventDetails.form_default_language || 'de'"
              :errors="answerErrors"
              :upload-file="uploadFormFile"
              :download-file="downloadFormFile"
              @uploading="formUploading = $event"
              :accepted-file-types="acceptedFileTypes"
            />
          </b-collapse>
        </b-col>

        <div v-if="isRegistrant" class="mt-3">
          <h6 class="option-group">{{ formatMessage('Communication preference') }}</h6>
          <b-form-group
            label-cols-sm="4"
            label-cols-lg="3"
            content-cols-sm
            content-cols-lg="8"
            :label="formatMessage('Further communication through') + ' *'"
            class="mb-3"
          >
            <BFormSelect
              :model-value="communicationPreference"
              @update:model-value="onCommunicationPreferenceChange"
              :options="communicationPreferenceOptions"
              :disabled="isParticipantUnderage"
              :class="{ 'required-field-error': validationErrors.includes('communicationPreference') }"
            />
            <small v-if="isParticipantUnderage" class="text-muted">
              {{ formatMessage('For participants under {age}, the communication setting is set automatically.', { age: guardianRequiredAge }) }}
            </small>
          </b-form-group>
        </div>

        <div :class="{ 'required-field-error-container': validationErrors.includes('consent') }">
          <b-form-checkbox v-model="hasConsent">
            {{ formatMessage('I consent to the processing and storage of the data I have entered for the purpose of organizing the event.') }}
          </b-form-checkbox>
        </div>

        <div v-if="!isPreview">
          <div v-if="isAlreadyRegistered">
            <div class="button-group">
              <b-button class="action-button" :disabled="isSubmitting || formUploading" @click="() => handlePostRegistration(true)">{{formatMessage('Update Registration')}}</b-button>
              <b-button class="action-button" :disabled="isSubmitting" @click="openCancelConfirmation">{{formatMessage('Cancel Registration')}}</b-button>
            </div>
          </div>

          <div v-else class="button-group">
            <b-button class="action-button" :disabled="isSubmitting || isSendingParentConsent || formUploading" @click="checkWaitingList">{{formatMessage('Register')}}</b-button>
          </div>
        </div>

      </b-row>

      <b-modal
        v-model="modal.show"
        :title="modal.title"
        :ok-only="modal.okOnly"
        :ok-title="modal.okText"
        :ok-variant="modal.dangerButton ? 'danger' : 'primary'"
        :cancel-title="modal.cancelText"
        :cancel-variant="modal.cancelVariant"
        @ok="handleModalAction"
        @cancel="handleModalCancel"
      >
        <p v-html="modal.message"></p>
      </b-modal>
    </b-container>
  </div>
</template>

<script setup>
import {computed, ref, reactive, watch, onMounted} from 'vue';
import {useFormatMessage} from './index.es6';
import { handleExpiredLink } from './expiredLink';
import { getToken, getTokenClaims, getConsentToken, clearConsentToken } from './publicToken';
import EventNotFound from './EventNotFound.vue';
import { FormFill } from '../../../../Forms/js/vue';
const { formatMessage } = useFormatMessage();

// unknown id, deleted or draft event (except the preview): the public api answers with an error (404)
const eventNotFound = ref(false);
import _ from 'lodash';
import { useRoute, useRouter } from 'vue-router';
import { downloadUrl } from './../../../../Tinebase/js/util/download';
import { BFormInput, BFormSelect } from 'bootstrap-vue-next'; //quick fix todo: find out why createBootstrap does not find these components

const router = useRouter();
const route = useRoute();

// the file types the server accepts (config allowedFileType of EventManager, EventManager_Controller::checkFileType())
const acceptedFileTypes = computed(() => (eventDetails.value.allowed_file_types || []).join(','));

const salutations = ref([
  { value: 'MR', text: formatMessage('Mr') },
  { value: 'MS', text: formatMessage('Ms') },
  { value: 'PERSON', text: formatMessage('Person') },
]);

const countries = ref([]);

const REGISTRATION_SCENARIO = {
  UNKNOWN_USER: 'unknown_user',
  NEW_PARTICIPANT_FROM_ACCOUNT: 'new_participant',
  EDIT_EXISTING_REGISTRATION: 'edit_existing_registration',
};

const isOpenParticipant = ref(true);
const isOpenEvent = ref(true);
const isOpenRegistrant = ref(true);
const showRegisteredContactAlert = ref(false);
// the answers to the form of the event (Forms_Model_Answer data), errors of the server per question
const answers = ref([]);
const answerErrors = ref({});
const formFill = ref(null);
const validationErrors = ref([]);
const isVerifyEmailRegistrant = ref(false);
const isAlreadyRegistered = ref(false);
const isExpired = ref(false);
const isUpdate = ref(false);
const isRegistrant = ref(false);
const registrantEmail = ref();
const registrationIdRef = ref();
const selectedParticipantId = ref(null);
const shouldShowRegistrantCheckbox = ref(true);
const registrationId = ref(null);
const isPreview = ref(false);
const hasConsent = ref(false);
const parentEmail = ref('');
const guardianRequiredAge = ref(16);
const isLegalGuardian = ref(false);
const isSendingParentConsent = ref(false);
const consentToken = ref(null);
const communicationPreferenceRecords = ref([]);
const communicationPreference = ref(null);

// Data from backend
const dependantParticipants = ref(null);
const registrations = ref(null);
const accountOwner = ref(null);
const registrationParticipantContactFields = ref([]);
const requiredParticipantContactFields = ref([]);
const registrationRegistrantContactFields = ref([]);
const requiredRegistrantContactFields = ref([]);

const toBool = (v) => v === true || v === 1 || v === '1' || v === 'true';
const isGuardianConsentFlow = computed(() => !!consentToken.value);

// the email address of the token (confirmed with the double opt-in, or the one of the account of the logged in user):
// the server takes no other for the person registering, so it is read only (the guardian link has its own)
const tokenClaims = computed(() => getTokenClaims(getToken(route)));
const verifiedEmail = computed(() => String(tokenClaims.value.email || '').trim().toLowerCase());
const isParticipantEmailVerified = computed(
  () => !!verifiedEmail.value && !isRegistrant.value && !isGuardianConsentFlow.value
);
const isRegistrantEmailVerified = computed(() => !!verifiedEmail.value && !isGuardianConsentFlow.value);
const verifiedEmailHint = computed(() => (tokenClaims.value.userAccount
  ? formatMessage('This is the email address of your user account. To register with another email address, please log out and request a registration link for it.')
  : formatMessage('This is the email address you confirmed. To register with another email address, please request a new registration link for it.')
));
// the event doesn't ask for the email address (contact fields of the event): the registration uses the verified one
// anyway, so tell which
const verifiedEmailNotice = computed(() => `${formatMessage('You register with the email address {email}.', { email: verifiedEmail.value })} ${verifiedEmailHint.value}`);
const showParticipantEmailNotice = computed(
  () => isParticipantEmailVerified.value && !visibleParticipantContactFields.value.includes('email')
);
const showRegistrantEmailNotice = computed(
  () => isRegistrantEmailVerified.value && !visibleRegistrantContactFields.value.includes('email')
);

const applyVerifiedEmail = () => {
  if (!verifiedEmail.value || isGuardianConsentFlow.value) {
    return;
  }
  if (isRegistrant.value) {
    // the participant is someone else - never with the address of the person registering
    if ((contactDetails.value.email || '').trim().toLowerCase() === verifiedEmail.value) {
      contactDetails.value.email = '';
    }
    registrantDetails.value.email = verifiedEmail.value;
  } else {
    contactDetails.value.email = verifiedEmail.value;
  }
};

const showWelcomeBack = computed(() =>
  isAlreadyRegistered.value && !isPreview.value && !isGuardianConsentFlow.value
);

// "Anyone" and "Dependants" (e.g. a parent registers the next child)
const canRegisterSomeoneNew = computed(() => canRegisterOnBehalf.value);

const canRegisterAnother = computed(() =>
  canRegisterSomeoneNew.value
  && !!accountOwner.value?.id
  && !isGuardianConsentFlow.value
);

const REGISTER_OTHERS = {
  ANYONE: '1',
  ONLY_THEMSELVES: '2',
  DEPENDANTS: '3',
};

const registerOthersSetting = computed(() => {
  const v = eventDetails.value.register_others;
  const id = v?.id ?? v;
  return (id === null || id === undefined || id === '') ? REGISTER_OTHERS.ANYONE : String(id);
});

const canRegisterOnBehalf = computed(() =>
  [REGISTER_OTHERS.ANYONE, REGISTER_OTHERS.DEPENDANTS].includes(registerOthersSetting.value)
);

// "Dependants": the registrant always registers another person (e.g. a parent the child), who becomes a dependant
// of the registrant - the server refuses self registrations
const registersDependants = computed(() =>
  registerOthersSetting.value === REGISTER_OTHERS.DEPENDANTS
);

const isOnBehalfAllowed = computed(() =>
  canRegisterOnBehalf.value || isGuardianConsentFlow.value || (isAlreadyRegistered.value && isRegistrant.value)
);

const showRegistrantCheckbox = computed(() =>
  shouldShowRegistrantCheckbox.value && isOnBehalfAllowed.value
);

const startNewRegistration = () => {
  const params = new URLSearchParams({ newProfile: 'true', participantId: 'null' });
  window.location.href = `${window.location.origin}/EventManager/view/event/${route.params.id}`
    + `/registration${route.params.token ? `/${route.params.token}` : ''}?${params}`;
};

const eventDetails = ref({
  name: "",
  start : "",
  end: "",
  location: "",
  type: "",
  status: "",
  fee: "",
  totalPlaces: "",
  bookedPlaces: "",
  availablePlaces: "",
  doubleOptIn: "",
  form: null,
  registrations: [],
  appointments: [],
  description: "",
  isLive: "",
  registrationPossibleUntil: "",
  registerOthers: "",
  contactFields: [],
  unlimitedPlaces: false,
});

// "Dependants": the checkbox "for another person" is ticked and can't be unticked - new registrations only, an
// existing self registration (e.g. from before the setting was changed) stays as it is
// (after eventDetails: watch evaluates its sources right away)
watch([registersDependants, isRegistrant, () => isAlreadyRegistered.value], () => {
  if (registersDependants.value && !isRegistrant.value && !isAlreadyRegistered.value) {
    isRegistrant.value = true;
    shouldShowRegistrantCheckbox.value = true;
  }
});

const communicationPreferenceOptions = computed(() =>
  communicationPreferenceRecords.value.map(record => {
    const value = String(record.id);
    return {
      value,
      text: formatMessage(record.value),
      disabled: value !== COMMUNICATION_PREFERENCE.REGISTRANT && !participantHasEmail.value,
    };
  })
);

const calculateAge = (bday) => {
  if (!bday) return null;
  const birthDate = new Date(bday);
  if (isNaN(birthDate.getTime())) return null;
  const today = new Date();
  let age = today.getFullYear() - birthDate.getFullYear();
  const monthDiff = today.getMonth() - birthDate.getMonth();
  if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birthDate.getDate())) {
    age--;
  }
  return age;
};

const participantAge = computed(() => calculateAge(contactDetails.value.bday));

const isParticipantUnderage = computed(
  () => participantAge.value !== null && participantAge.value < guardianRequiredAge.value
);

const mustBeGuardian = computed(() => isRegistrant.value && isParticipantUnderage.value);

const showParentEmailField = computed(
  () => isParticipantUnderage.value && !isRegistrant.value && !isAlreadyRegistered.value
);

const effectiveRequiredParticipantFields = computed(() => {
  const required = requiredParticipantContactFields.value || [];
  const isEmailConfiguredRequired = required.includes('email');
  const withoutEmail = required.filter(f => f !== 'email');

  if (isRegistrant.value && registrantHasEmail.value) {
    return withoutEmail;
  }

  if (showParentEmailField.value && !isEmailConfiguredRequired) {
    return withoutEmail;
  }

  return visibleParticipantContactFields.value.includes('email')
    ? [...withoutEmail, 'email']
    : withoutEmail;
});

const effectiveRequiredRegistrantFields = computed(() =>
  _.uniq([...(requiredRegistrantContactFields.value || []), 'email'])
);

const participantSectionTitle = computed(() =>
  isRegistrant.value ? formatMessage('Participant') : formatMessage('I (Participant)')
);

const getParticipantFieldLabel = (fieldName) => {
  const baseLabel = registrationParticipantContactFields.value[fieldName].label;
  const requiredSuffix = effectiveRequiredParticipantFields.value.includes(fieldName) ? ' *' : '';
  return `${baseLabel}${requiredSuffix}`;
};

const emptyFieldsFrom = (fieldsRef) => {
  const details = {};
  if (fieldsRef && typeof fieldsRef === 'object') {
    for (const fieldName of Object.keys(fieldsRef)) {
      details[fieldName] = '';
    }
  }
  return details;
};

const emptyContactDetails = () => emptyFieldsFrom(registrationParticipantContactFields.value);
const emptyRegistrantDetails = () => emptyFieldsFrom(registrationRegistrantContactFields.value);

const contactDetails = ref(emptyContactDetails());
const registrantDetails = ref(emptyRegistrantDetails());

const COMMUNICATION_PREFERENCE = {
  PARTICIPANT: '1',
  REGISTRANT: '2',
  PARTICIPANT_CC_REGISTRANT: '3',
};

const communicationPreferenceTouched = ref(false);

const participantHasEmail = computed(
  () => !!(contactDetails.value.email || '').trim()
);

const registrantHasEmail = computed(
  () => !!(registrantDetails.value.email || '').trim()
);

const defaultCommunicationPreference = computed(() =>
  participantHasEmail.value
    ? COMMUNICATION_PREFERENCE.PARTICIPANT_CC_REGISTRANT
    : COMMUNICATION_PREFERENCE.REGISTRANT
);


watch(
  [defaultCommunicationPreference, isRegistrant, isParticipantUnderage],
  ([def]) => {
    if (
      isParticipantUnderage.value
      || !communicationPreferenceTouched.value
      || !participantHasEmail.value
    ) {
      communicationPreference.value = def;
    }
  },
  { immediate: true }
);

const onCommunicationPreferenceChange = (value) => {
  if (isParticipantUnderage.value) {
    return;
  }
  communicationPreference.value = value;
  communicationPreferenceTouched.value = true;
};

const normalizeEmail = (value) => (value || '').trim().toLowerCase();

const checkSameEmailAsRegistrant = () => {
  if (!isRegistrant.value) {
    return false;
  }

  const participantEmail = normalizeEmail(contactDetails.value.email);
  const registrantEmailValue = normalizeEmail(registrantDetails.value.email);

  if (!participantEmail || participantEmail !== registrantEmailValue) {
    return false;
  }

  contactDetails.value.email = '';
  communicationPreferenceTouched.value = false;
  communicationPreference.value = COMMUNICATION_PREFERENCE.REGISTRANT;
  validationErrors.value = validationErrors.value.filter(err => err !== 'email');

  const registrantOptionText = communicationPreferenceOptions.value
    .find(o => o.value === COMMUNICATION_PREFERENCE.REGISTRANT)?.text || '';

  showModal({
    title: formatMessage('Same email address not permitted'),
    message: formatMessage(
      'The participant and the person registering must not use the same email address. The participant\'s email address has been removed and the communication setting has been set to "{setting}".',
      { setting: registrantOptionText }
    ),
    type: 'error',
  });

  return true;
};

const modal = reactive({
  show: false,
  title: '',
  message: '',
  type: 'info',
  okOnly: true,
  okText: 'OK',
  cancelText: 'Cancel',
  dangerButton: false,
  onConfirm: null,
  onCancel: null
});

const showModal = (config) => {
  modal.title = config.title || '';
  modal.message = config.message || '';
  modal.type = config.type || 'info';
  modal.okOnly = config.okOnly !== false;
  modal.okText = config.okText || 'OK';
  modal.cancelText = config.cancelText || formatMessage('Cancel');
  modal.dangerButton = config.dangerButton || false;
  modal.onConfirm = config.onConfirm || null;
  modal.onCancel = config.onCancel || null;
  modal.show = true;
};

const handleModalAction = () => {
  if (modal.onConfirm) {
    modal.onConfirm();
  }
  modal.show = false;
};

const handleModalCancel = () => {
  if (modal.onCancel) {
    modal.onCancel();
  }
  modal.show = false;
};

const registrationTitle = computed(() =>
  `${formatMessage('Registration for')} ${eventDetails.value.name}`
);

const eventDate = computed(() => {
  const dateFormat = {
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  };

  const formatDate = (date, formatter) => {
    const d = new Date(date);
    if (isNaN(d.getTime()) || d.getTime() < 86400000) {
      return null;
    }
    return d.toLocaleString("de-DE", formatter);
  };

  const formattedDate = formatDate(eventDetails.value.start, dateFormat);
  return formattedDate
    ? `${formatMessage('on the')} ${formattedDate}`
    : formatMessage('TBD');
});

const maxBirthDate = computed(() => {
  return new Date().toISOString().split('T')[0];
});

const registrantId = computed(() => {
  if (!registrations.value) {
    return accountOwner.value?.id || null;
  }

  if (registrations.value.id) {
    return registrations.value.id;
  }

  if (registrations.value.length > 0 && registrations.value[0].registrant) {
    return registrations.value[0].registrant.id;
  }

  return null;
});

const hasForm = computed(() => !!eventDetails.value.form?.items?.length);

// the texts of the form in the language of the page (falls back to the main language of the event)
const formLanguage = (document.documentElement.lang || 'de').substring(0, 2);

const formatBirthday = (bday) => {
  if (!bday) return '';

  if (/^\d{4}-\d{2}-\d{2}$/.test(bday)) {
    return bday;
  }

  const date = new Date(bday);
  if (isNaN(date.getTime())) return '';

  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, '0');
  const day = String(date.getDate()).padStart(2, '0');

  return `${year}-${month}-${day}`;
};

const isValidEmail = (email) => {
  const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
  return emailRegex.test(email);
};

const determineRegistrationScenario = (participantId) => {
  if (!accountOwner.value) {
    return REGISTRATION_SCENARIO.UNKNOWN_USER;
  }

  if (!participantId) {
    return REGISTRATION_SCENARIO.NEW_PARTICIPANT_FROM_ACCOUNT;
  } else {
    return REGISTRATION_SCENARIO.EDIT_EXISTING_REGISTRATION;
  }
};

const initializeFormForScenario = async (scenario, participantId) => {
  resetFormState();

  switch (scenario) {
    case REGISTRATION_SCENARIO.UNKNOWN_USER:
      await handleUnknownUser();
      break;

    case REGISTRATION_SCENARIO.NEW_PARTICIPANT_FROM_ACCOUNT:
      await handleNewParticipantFromAccount();
      break;

  case REGISTRATION_SCENARIO.EDIT_EXISTING_REGISTRATION:
      await handleEditExistingRegistration(participantId);
      break;
  }
  applyVerifiedEmail();
};

const resetFormState = () => {
  contactDetails.value = emptyContactDetails();
  registrantDetails.value = emptyRegistrantDetails();
  isRegistrant.value = false;
  shouldShowRegistrantCheckbox.value = true;
  showRegisteredContactAlert.value = false;
  isAlreadyRegistered.value = false;
  hasConsent.value = false;
  isLegalGuardian.value = false;
  communicationPreferenceTouched.value = false;
  communicationPreference.value = defaultCommunicationPreference.value;
  participantPrefilledFromOwner.value = false;
  answers.value = [];
  answerErrors.value = {};
};

const handleUnknownUser = async () => {
  // "Dependants": also the first registration of e.g. a parent is for another person
  shouldShowRegistrantCheckbox.value = registersDependants.value;
  isRegistrant.value = registersDependants.value;
};

const handleNewParticipantFromAccount = async () => {
  if (accountOwner.value) {
    registrantDetails.value = prefillRegistrant(accountOwner.value);
    registrantEmail.value = accountOwner.value.email;
    isVerifyEmailRegistrant.value = true;
  }

  isRegistrant.value = canRegisterOnBehalf.value;
  shouldShowRegistrantCheckbox.value = canRegisterOnBehalf.value;

  if (!canRegisterOnBehalf.value && accountOwner.value) {
    contactDetails.value = prefillParticipant(accountOwner.value);
  }
};

const handleEditExistingRegistration = async (participantId) => {
  if (!accountOwner.value) return;

   await checkAndLoadExistingRegistration(participantId);
};

const participantPrefilledFromOwner = ref(false);

const matchesParticipant = (reg, participantId) => {
  const participant = reg.participant;
  if (!participant || !participantId) {
    return false;
  }
  if (String(participant.id) === String(participantId)) {
    return true;
  }
  if (String(participant.original_id ?? '') !== String(participantId)) {
    return false;
  }
  return String(participantId) !== String(accountOwner.value?.id) || !toBool(reg.has_registrant);
};

const checkAndLoadExistingRegistration = async (participantId) => {
  const registration = eventRegistrations.value.find(reg => {
    if (registrationId.value) {
      return reg.id === registrationId.value;
    }
    return matchesParticipant(reg, participantId);
  });

  if (registration) {
    const isCancelled = String(registration.status_id ?? registration.status) === '3';
    showRegisteredContactAlert.value = !isCancelled;
    isAlreadyRegistered.value = !isCancelled;

    if (!isCancelled) {
      answers.value = registration.answers || [];
      registrationIdRef.value = registration.id;
    }

    contactDetails.value = prefillParticipant(registration.participant, {
      registration_id: registration.id,
    });

    registrantDetails.value = prefillRegistrant(registration.registrant, {
      registration_id: registration.id,
    });

    isRegistrant.value = toBool(registration.has_registrant);
    isLegalGuardian.value = toBool(registration.registrant_is_legal_guardian);

    if (registration.communication_preference && !isParticipantUnderage.value) {
      const cp = registration.communication_preference;
      communicationPreference.value = String(cp?.id ?? cp);
      communicationPreferenceTouched.value = true;
    }

  } else {
    // "Dependants": the account owner is the registrant, never the participant
    if (!registersDependants.value && (accountOwner.value.id === participantId || !canRegisterOnBehalf.value)) {
      contactDetails.value = prefillParticipant(accountOwner.value);
      participantPrefilledFromOwner.value = true;
    } else {
      isRegistrant.value = true;
      const reg = registrations.value.find(reg => matchesParticipant(reg, participantId));
      if (reg) {
        const originalId = reg.participant.original_id;
        contactDetails.value = prefillParticipant(reg.participant, {
          id: originalId && String(originalId) !== String(accountOwner.value.id) ? originalId : '',
          registration_id: '',
        });
      }
    }
    registrantDetails.value = prefillRegistrant(accountOwner.value);
  }
};

const handleParticipantSelection = async (participantId) => {
  const scenario = determineRegistrationScenario(participantId);
  await initializeFormForScenario(scenario, participantId);
};

const contactFieldConfig = {
  salutation: { component: BFormSelect, props: () => ({ options: salutations.value }) },
  bday: { component: BFormInput, props: () => ({ type: 'date', max: maxBirthDate.value }) },
  adr_one_countryname: { component: BFormSelect, props: () => ({ options: countries.value }) },
};

const contactFieldOrder = [
  'salutation', 'title', 'n_given', 'n_middle', 'n_family',
  'org_name', 'bday', 'email', 'tel_cell', 'tel_home',
  'adr_one_street', 'adr_one_street2', 'adr_one_postalcode',
  'adr_one_locality', 'adr_one_region', 'adr_one_countryname'
];

const isContactFieldEnabled = (fields, fieldName) =>
  fields?.[fieldName]?.optional === true || fields?.[fieldName]?.required === true;

const getVisibleContactFields = (fields) => {
  if (!fields) return [];

  const enabledFields = Object.keys(fields).filter(
    fieldName => isContactFieldEnabled(fields, fieldName)
  );

  return enabledFields.sort((a, b) => {
    const indexA = contactFieldOrder.indexOf(a);
    const indexB = contactFieldOrder.indexOf(b);

    if (indexA === -1 && indexB === -1) return 0;
    if (indexA === -1) return 1;
    if (indexB === -1) return -1;
    return indexA - indexB;
  });
};

const ALWAYS_HIDDEN_FIELDS = ['n_fn', 'n_fileas'];

const getHiddenContactFields = (fields) => {
  if (!fields) return [];
  return Object.keys(fields).filter(fieldName =>
    ALWAYS_HIDDEN_FIELDS.includes(fieldName) || !isContactFieldEnabled(fields, fieldName)
  );
};

const stripHiddenFields = (source, fields) => {
  const result = { ...(source || {}) };
  getHiddenContactFields(fields).forEach((fieldName) => {
    result[fieldName] = '';
  });
  result.bday = formatBirthday(result.bday);
  return result;
};

const visibleParticipantContactFields = computed(() => {
  return getVisibleContactFields(registrationParticipantContactFields.value);
});

const visibleRegistrantContactFields = computed(() => {
  return getVisibleContactFields(registrationRegistrantContactFields.value);
});

const prefillParticipant = (source, extra = {}) => ({
  ...stripHiddenFields(source, registrationParticipantContactFields.value),
  ...extra,
});

const prefillRegistrant = (source, extra = {}) => ({
  ...stripHiddenFields(source, registrationRegistrantContactFields.value),
  ...extra,
});

const validateRequiredFields = () => {
  validationErrors.value = [];
  const errors = [];

  if (showParentEmailField.value) {
    const trimmedParentEmail = (parentEmail.value || '').trim();
    const participantEmail = (contactDetails.value.email || '').trim();

    if (!trimmedParentEmail || !isValidEmail(trimmedParentEmail)) {
      errors.push('parentEmail');
    } else if (trimmedParentEmail.toLowerCase() === participantEmail.toLowerCase()) {
      errors.push('parentEmail');
      errors.push('parentEmailSameAsParticipant');
    }
  }

  if (mustBeGuardian.value && !isLegalGuardian.value) {
    errors.push('legalGuardian');
  }

  const getMissingFields = (details, requiredFields) =>
    _.filter(requiredFields, field =>
      _.isEmpty((_.get(details, field) ?? '').toString().trim())
    );

  errors.push(...getMissingFields(contactDetails.value, effectiveRequiredParticipantFields.value));

  if (isRegistrant.value) {
    const registrant = { ...registrantDetails.value };
    errors.push(
      ...getMissingFields(registrant, effectiveRequiredRegistrantFields.value).map(f => `registrant.${f}`)
    );
  }

  const email = (contactDetails.value.email || '').trim();
  if (email && !isValidEmail(email) && !errors.includes('email')) {
    errors.push('email');
  }

  if (!hasConsent.value) {
    errors.push('consent');
  }

  validationErrors.value = errors;
  return errors.length === 0;
};

watch(() => contactDetails.value.email, (newEmail) => {
  if (newEmail && newEmail.trim()) {
    if (isValidEmail(newEmail.trim())) {
      validationErrors.value = validationErrors.value.filter(err => err !== 'email');
    } else {
      if (!validationErrors.value.includes('email')) {
        validationErrors.value.push('email');
      }
    }
  }
});

const checkValidationFields = async () => {
  if (checkSameEmailAsRegistrant()) {
    return false;
  }

  validationErrors.value = [];

  // the questions of the form show their errors themselves (and scroll to the first one)
  const answersValid = formFill.value ? await formFill.value.validate() : true;
  const fieldsValid = validateRequiredFields();

  if (!fieldsValid || !answersValid) {
    const email = (contactDetails.value.email || '').trim();
    const hasInvalidEmail = email && !isValidEmail(email);
    const isSameEmail = validationErrors.value.includes('parentEmailSameAsParticipant');
    const isGuardianMissing = validationErrors.value.includes('legalGuardian');

    showModal({
      title: formatMessage('Validation Error'),
      message: isGuardianMissing
        ? formatMessage('Minors must be registered by a legal guardian!')
        : isSameEmail
          ? formatMessage('The parent/guardian email must be different from the participant\'s own email address.')
          : hasInvalidEmail
            ? formatMessage('Please enter a valid email address.')
            : formatMessage('Please fill all required fields.'),
      type: 'error'
    });
    return false;
  }
  return true;
};

watch(mustBeGuardian, (must) => {
  if (must) {
    isLegalGuardian.value = true;
  }
});

const guardianCheckboxKey = ref(0);

const onLegalGuardianChange = (checked) => {
  if (!checked && mustBeGuardian.value) {
    guardianCheckboxKey.value++;
    showModal({
      title: formatMessage('Legal guardian required'),
      message: formatMessage('Minors must be registered by a legal guardian!'),
      type: 'error',
    });
    return;
  }
  isLegalGuardian.value = checked;
};

watch(isRegistrant, (onBehalf, wasOnBehalf) => {
  if (!participantPrefilledFromOwner.value || onBehalf === wasOnBehalf) {
    return;
  }
  // the participant fields still hold the account owner (including the owner's contact id).
  // Registering someone else must start from an empty participant.
  contactDetails.value = onBehalf
    ? emptyContactDetails()
    : prefillParticipant(accountOwner.value);
  validationErrors.value = [];
});

// after the watcher above: the address of the token moves with the person registering
watch(isRegistrant, () => applyVerifiedEmail());

watch([() => parentEmail.value, () => contactDetails.value.email], () => {
  if (!showParentEmailField.value) return;
  if (!isParticipantUnderage.value) return;
  const p = (parentEmail.value || '').trim().toLowerCase();
  const c = (contactDetails.value.email || '').trim().toLowerCase();
  const isDuplicate = p && c && p === c;

  validationErrors.value = validationErrors.value.filter(
    err => err !== 'parentEmailSameAsParticipant'
  );
  if (isDuplicate) {
    validationErrors.value.push('parentEmailSameAsParticipant');
    if (!validationErrors.value.includes('parentEmail')) {
      validationErrors.value.push('parentEmail');
    }
  }
});

// the file to acknowledge of a question, without leaving the page (Tinebase/js/util/download.js) - FormFill shows the
// loading state and the message of a refused file below its button
const downloadFormFile = async (item) => {
  const config = item.config || {};
  if (!config.node_id) {
    return;
  }
  const params = new URLSearchParams({ eventId: route.params.id });
  await downloadUrl(
    `/EventManager/getFile/${encodeURIComponent(config.node_id)}?${params}`,
    formatMessage('Could not download the file.'),
    {
      fallbackName: config.file_name || 'file',
      // the reasons of the virus scan (EventManager_Exception_AvScan)
      getMessage: (data) => {
        switch (data?.reason) {
          case 'quarantined':
            return formatMessage('The virus scan has blocked this file.');
          case 'avscan_pending':
            return formatMessage('The file is being scanned for viruses, please try again later.');
          default:
            return null;
        }
      },
    }
  );
};

// a file for a question is uploaded right away: its temp file is the answer, the server stores it on registration
const uploadFormFile = async (file, item) => {
  const formData = new FormData();
  formData.append('token', getToken(route));
  formData.append('file', file);

  const response = await fetch(`/EventManager/files/${encodeURIComponent(route.params.id)}/${encodeURIComponent(item.id)}`, {
    method: 'POST',
    body: formData
  });
  const data = await response.json().catch(() => ({}));
  if (!response.ok) {
    throw new Error(data?.error || formatMessage('The file could not be uploaded.'));
  }
  return data;
};

const isUnlimitedPlaces = computed(() => toBool(eventDetails.value.unlimited_places));

const checkWaitingList = async () => {
  if (isSubmitting.value || isSendingParentConsent.value) return;
  if (!(await checkValidationFields())) {
    return;
  }

  if (showParentEmailField.value) {
    requestParentConsent();
    return;
  }

  const deadline = eventDetails.value.registration_possible_until;
  isExpired.value = !!deadline && new Date(deadline).getTime() < Date.now();

  const available = eventDetails.value.available_places;
  const isFull = !isUnlimitedPlaces.value
    && available !== null && available !== '' && Number(available) <= 0;

  if (isFull || isExpired.value) {
    const expiredMessage = isExpired.value
      ? `${formatMessage('The registration date for')} "<strong>${_.escape(eventDetails.value.name)}</strong>" ${formatMessage('has expired. If you register you will be on our waiting list. Do you still want to register?')}`
      : `${formatMessage('The event')} "<strong>${_.escape(eventDetails.value.name)}</strong>" ${formatMessage('is full. If you register you will be on our waiting list. Do you still want to register?')}`;

    showModal({
      title: formatMessage('Waiting list'),
      message: expiredMessage,
      type: 'waiting-list',
      okOnly: false,
      okText: formatMessage('Yes'),
      cancelText: formatMessage('No'),
      onConfirm: postRegistration
    });
  } else {
    postRegistration();
  }
};

const handlePostRegistration = async (update = false) => {
  if (!(await checkValidationFields())) {
    return;
  }
  isUpdate.value = update;
  postRegistration();
};

const isSubmitting = ref(false);
// a file of the form is being uploaded (FormFill): its answer is the temp file, not there yet - no sending meanwhile
const formUploading = ref(false);
const postRegistration = async () => {
  if (isSubmitting.value || formUploading.value) return;
  isSubmitting.value = true;

  const eventId = route.params.id;
  registrantDetails.value.email = registrantDetails.value.email || registrantEmail.value;

  if (!eventRegistrations.value.find(reg => reg.id === contactDetails.value.registration_id)) {
    contactDetails.value.registration_id = '';
  }

  const pickFields = (details, visible) => ({
    ..._.pick(details, [...visible, 'id', 'registration_id']),
  });

  const registration = {
    token: getToken(route),
    eventId,
    contactDetails: pickFields(contactDetails.value, visibleParticipantContactFields.value),
    registrantDetails: pickFields(registrantDetails.value, visibleRegistrantContactFields.value),
    answers: answers.value,
    language: formLanguage,
    isAlreadyRegistered: isAlreadyRegistered.value,
    isOnBehalf: isRegistrant.value && isOnBehalfAllowed.value,
    isLegalGuardian: isRegistrant.value && isLegalGuardian.value,
    communicationPreference: isRegistrant.value
      ? communicationPreference.value
      : COMMUNICATION_PREFERENCE.PARTICIPANT,
  };
  const body = JSON.parse(JSON.stringify(registration));
  let localRegistrationId = '';

  const url = isGuardianConsentFlow.value
    ? `/EventManager/registration/parentConsent/confirm/${encodeURIComponent(consentToken.value)}`
    : `/EventManager/register/${eventId}`;

  try {
    const resp = await fetch(url, {
      headers: { 'Accept': 'application/json', 'Content-Type': 'application/json' },
      method: 'POST',
      body: JSON.stringify(body),
    });
    const data = await resp.json().catch(() => ({}));

    if (!resp.ok) {
      const err = new Error('Registration failed');
      if (resp.status === 422 && data?.error) {
        err.serverMessage = data.error;
      }
      if (data?.errors) {
        // answers the server didn't accept: shown at their questions
        answerErrors.value = data.errors;
        err.serverMessage = formatMessage('Please check your answers.');
      }
      throw err;
    }
    localRegistrationId = data.id;
    if (isGuardianConsentFlow.value) {
      // used up: later registrations in this tab are no consent confirmations
      clearConsentToken();
    }

    answerErrors.value = {};

    const offerAnother = canRegisterAnother.value;

    if (isUpdate.value) {
      isUpdate.value = false;
      showModal({
        title: formatMessage('Update Registration'),
        message: formatMessage('Your registration was updated successfully.'),
        type: 'success',
        okOnly: !offerAnother,
        okText: formatMessage('OK'),
        cancelText: formatMessage('Register another person'),
        onConfirm: goToAccountPage,
        onCancel: offerAnother ? startNewRegistration : null,
      });
    } else {
      showModal({
        title: formatMessage('Success'),
        message: formatMessage('Registration completed successfully! You will receive a confirmation e-mail.'),
        type: 'success',
        okOnly: !offerAnother,
        okText: formatMessage('OK'),
        cancelText: formatMessage('Register another person'),
        onConfirm: goToAccountPage,
        onCancel: offerAnother ? startNewRegistration : null,
      });
    }

  } catch (error) {
    console.error('Registration request failed:', error);
    showModal({
      title: formatMessage('Error'),
      message: error.serverMessage || formatMessage('Registration failed. Please try again.'),
      type: 'error'
    });
  } finally {
    isSubmitting.value = false;
  }
};

const goToAccountPage = () => {
  clearForm();
  const baseUrl = window.location.origin;
  // the account token stays in the tab (publicToken.js)
  window.location.href = `${baseUrl}/EventManager/view/account`;
};

const requestParentConsent = async () => {
  if (isSendingParentConsent.value || formUploading.value) return;
  isSendingParentConsent.value = true;

  const eventId = route.params.id;

  const body = {
    eventId,
    token: getToken(route),
    parentEmail: parentEmail.value.trim(),
    contactDetails: contactDetails.value,
    answers: answers.value,
    language: formLanguage,
    registrantDetails: {},
    isOnBehalf: false,
    isLegalGuardian: false,
  };

  try {
    const resp = await fetch(`/EventManager/registration/parentConsent/${eventId}`, {
      headers: { 'Accept': 'application/json', 'Content-Type': 'application/json' },
      method: 'POST',
      body: JSON.stringify(body)
    });

    if (!resp.ok) {
      const data = await resp.json().catch(() => ({}));
      if (data?.errors) {
        answerErrors.value = data.errors;
      }
      throw new Error('Request failed');
    }

    showModal({
      title: formatMessage('Parent/Guardian consent required'),
      message: formatMessage(
        'We have sent an email to the parent/guardian. They will review the details and complete the registration.'
      ),
      type: 'success',
      onConfirm: () => {
        clearForm();
        const baseUrl = window.location.origin;
        window.location.href = `${baseUrl}/EventManager/view/events`;
      }
    });
  } catch (error) {
    console.error('Failed to send parent consent request:', error);
    showModal({
      title: formatMessage('Error'),
      message: formatMessage('Could not send the parent/guardian consent request. Please try again.'),
      type: 'error'
    });
  } finally {
    isSendingParentConsent.value = false;
  }
};

const openCancelConfirmation = () => {
  showModal({
    title: formatMessage('Cancel Registration'),
    message: `${formatMessage('Do you really want to cancel your registration for')} "<strong>${_.escape(eventDetails.value.name)}</strong>"`,
    type: 'confirm',
    okOnly: false,
    okText: formatMessage('Yes'),
    cancelText: formatMessage('No'),
    onConfirm: confirmCancel
  });
};

const confirmCancel = async () => {
  const token = getToken(route);
  let eventId = route.params.id;

  try {
    const response = await fetch(`/EventManager/deregistration/${eventId}/${token}/${registrationIdRef.value}`, {
      headers: {
        'Accept': 'application/json',
        'Content-Type': 'application/json'
      },
      method: 'POST',
    });

    if (!response.ok) {
      throw new Error('Cancellation failed');
    }

    showModal({
      title: formatMessage('Registration Cancelled'),
      message: formatMessage('Your registration has been cancelled successfully.'),
      type: 'success',
      onConfirm: () => {
        const baseUrl = window.location.origin;
        window.location.href = `${baseUrl}/EventManager/view/events`;
      }
    });
  } catch (error) {
    console.error(error);
    showModal({
      title: formatMessage('Error'),
      message: formatMessage('Could not cancel your registration. Please try again later.'),
      type: 'error'
    });
  }
};

const clearForm = () => {
  contactDetails.value = emptyContactDetails();
  answers.value = [];
  answerErrors.value = {};
  hasConsent.value = false;
};

function isJwt(token) {
  if (typeof token !== 'string') return false;

  const parts = token.split('.');
  if (parts.length !== 3) return false;

  const base64UrlPattern = /^[A-Za-z0-9_-]+$/;
  if (!parts.every(p => p.length > 0 && base64UrlPattern.test(p))) return false;

  try {
    const decode = (str) => {
      const padded = str + '='.repeat((4 - (str.length % 4)) % 4);
      const base64 = padded.replace(/-/g, '+').replace(/_/g, '/');
      return JSON.parse(atob(base64));
    };
    const header = decode(parts[0]);
    decode(parts[1]);
    return typeof header === 'object' && !!header.alg;
  } catch (e) {
    return false;
  }
}

const eventRegistrations = computed(() =>
  (registrations.value || []).filter(
    reg => String(reg.event_id?.id ?? reg.event_id ?? '') === String(route.params.id)
  )
);

const fetchParentConsentData = async () => {
  const resp = await fetch(`/EventManager/registration/parentConsent/data/${encodeURIComponent(consentToken.value)}`);
  const data = await resp.json().catch(() => ({}));
  if (!resp.ok) {
    throw new Error(data?.error || formatMessage('This confirmation link is invalid or has expired.'));
  }
  return data;
};

const handleGuardianFromConsent = (pending) => {
  contactDetails.value = prefillParticipant(pending.contactDetails, { registration_id: '' });

  answers.value = pending.answers || [];

  const guardian = accountOwner.value?.email ? accountOwner.value : null;
  if (guardian) {
    const { registration_id, registration_type, ...guardianData } = guardian;
    registrantDetails.value = prefillRegistrant(guardianData);
  } else {
    registrantDetails.value = { ...emptyRegistrantDetails(), email: pending.parentEmail };
  }
  registrantEmail.value = pending.parentEmail;

  isRegistrant.value = true;
  isLegalGuardian.value = true;
  shouldShowRegistrantCheckbox.value = true;
};

const fetchEvent = async () => {
  let eventId = route.params.id;
  // the token is needed: draft events are only available in the preview
  const response = await fetch(`/EventManager/event/${eventId}/registration/${getToken(route)}`, {
    method: 'GET'
  });
  if (!response.ok) {
    eventNotFound.value = true;
    return;
  }
  const data = await response.json();
  eventDetails.value = data;
  guardianRequiredAge.value = Number(data.guardian_required_age) || 16;
  communicationPreferenceRecords.value = data.registration_communication_preference || [];
  registrationParticipantContactFields.value = data.participant_contact_fields || [];
  requiredParticipantContactFields.value = data.required_participant_contact_fields || [];
  registrationRegistrantContactFields.value = data.registrant_contact_fields || [];
  requiredRegistrantContactFields.value = data.required_registrant_contact_fields || [];
  if (data.country_list) {
    countries.value = data.country_list.map(c => ({
      value: c.shortName,
      text: c.translatedName
    }));
  }
};

const fetchAccountData = async () => {
  let token = getToken(route);

  if (!isJwt(token)) {
    isPreview.value = true;
  }

  try {
    // with the event: the data of a registration for this event comes first in the prefill
    const resp = await fetch(`/EventManager/account/${token}/event/${encodeURIComponent(route.params.id)}`, {
      method: 'GET'
    });
    if (!resp.ok && isJwt(token)) {
      // expired (or invalid) link: no account data, the form can't be submitted - offer a new link
      isPreview.value = true;
      accountOwner.value = [];
      registrations.value = [];
      dependantParticipants.value = [];
      handleExpiredLink({ token, eventId: route.params.id, showModal, formatMessage });
      return;
    }
    const data = await resp.json();
    const [accountOwnerData, registrationsData, dependants] = data;
    accountOwner.value = Array.isArray(accountOwnerData) ? accountOwnerData[0] : [];
    registrations.value = Array.isArray(registrationsData) ? registrationsData : [];
    dependantParticipants.value = Array.isArray(dependants) ? dependants : [];
  } catch (error) {
    console.error('Error fetching account details: ', error);
  }
};

onMounted(async () => {
  // no account token in this tab (e.g. a copied or shared address): the double opt-in again, on the event page
  if (!getToken(route)) {
    router.replace({ name: 'event-detail', params: { id: route.params.id }, query: { confirmEmail: '1' } });
    return;
  }

  const participantIdFromUrl = route.query.participantId && route.query.participantId !== 'null'
    ? route.query.participantId
    : null;
  const newProfileFromUrl = route.query.newProfile && route.query.newProfile !== 'null'
    ? route.query.newProfile
    : null;
  const registrationIdFromUrl = route.query.registrationId && route.query.registrationId !== 'null'
    ? route.query.registrationId
    : null;
   if (registrationIdFromUrl) {
     registrationId.value = registrationIdFromUrl;
   }

  consentToken.value = getConsentToken();

  await Promise.all([fetchEvent(), fetchAccountData()]);
  if (eventNotFound.value) {
    return;
  }

  if (consentToken.value) {
    try {
      const pending = await fetchParentConsentData();
      resetFormState();
      handleGuardianFromConsent(pending);
    } catch (error) {
      isPreview.value = true;
      showModal({ title: formatMessage('Error'), message: error.message, type: 'error' });
    }
    return;
  }

  let initialParticipantId;

   if (!newProfileFromUrl) {
     // no account owner for an email address without registrations yet
     initialParticipantId = participantIdFromUrl ?? accountOwner.value?.id;
   }

   if (participantIdFromUrl) {
     initialParticipantId = participantIdFromUrl;
   }

  // "Dependants": the account owner is the registrant, never the participant - back on the page, the newest
  // registration (of a dependant) for this event is shown with "Welcome back!", the next one is started from there
  if (registersDependants.value && accountOwner.value?.id
      && !newProfileFromUrl && !participantIdFromUrl && !registrationIdFromUrl) {
    // newest first (account endpoint), cancelled ones don't count
    const latest = eventRegistrations.value.find(reg => String(reg.status_id ?? reg.status) !== '3');
    initialParticipantId = latest?.participant?.id ?? null;
    if (latest) {
      registrationId.value = latest.id;
    }
  }


  const scenario = determineRegistrationScenario(initialParticipantId);
  await initializeFormForScenario(scenario, initialParticipantId);

  selectedParticipantId.value = initialParticipantId;
});

</script>

<style lang="scss">
.registration-container {
  background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
  min-height: 100vh;
  padding: 3rem 0;
  width: 100%;
}

.registration-wrapper {
  background: white;
  border-radius: 12px;
  padding: 2.5rem;
  box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
  max-width: 900px;
  margin: 0 auto;
}

.title {
  font-size: 2.5rem;
  font-weight: 700;
  color: #2c3e50;
  border-bottom: 3px solid #2c3e50;
  padding-bottom: 1rem;
  margin-bottom: 0.5rem;

  h1 {
    font-size: 2.5rem;
    font-weight: 700;
    color: #2c3e50;
    margin: 0;
  }

  h5 {
    color: #6c757d;
    font-weight: 400;
    margin-top: 0.5rem;
    margin-bottom: 0;
  }
}

.section-heading {
  color: #2c3e50;
  font-weight: 600;
  font-size: 1.3rem;
  padding-bottom: 0.75rem;
  border-bottom: 2px solid #e9ecef;
}

.collapsible-header {
  cursor: pointer;
  user-select: none;
  transition: all 0.3s ease;
  display: flex;
  justify-content: space-between;
  align-items: center;

  &:hover {
    color: #1a252f;
  }
}

.chevron {
  display: inline-block;
  transition: transform 0.3s ease;
  font-size: 0.9rem;
  margin-left: 0.5rem;

  &.rotated {
    transform: rotate(-90deg);
  }
}

.event-title {
  color: #2c3e50;
  font-weight: 600;
  font-size: 1.5rem;
  margin-bottom: 1rem;
  padding-bottom: 0.75rem;
}

:deep(.alert) {
  border-radius: 8px;
  border-left: 4px solid #2c3e50;
  margin-bottom: 1.5rem;

  &.alert-success {
    background-color: #d4edda;
    border-left-color: #28a745;
    color: #155724;
  }

  a {
    color: inherit;
    text-decoration: underline;
    font-weight: 600;

    &:hover {
      text-decoration: none;
    }
  }
}

:deep(.form-group) {
  margin-bottom: 1.25rem;

  label {
    font-weight: 600;
    color: #2c3e50;
    margin-bottom: 0.5rem;
  }
}

:deep(.form-control),
:deep(.custom-select) {
  border: 2px solid #e9ecef;
  border-radius: 8px;
  padding: 0.75rem;
  transition: all 0.3s ease;
  font-size: 1rem;

  &:focus {
    border-color: #2c3e50;
    box-shadow: 0 0 0 0.2rem rgba(44, 62, 80, 0.15);
  }
}

:deep(textarea.form-control) {
  min-height: 100px;
}

.form-control[readonly] {
  background-color: #f8f9fa;
  opacity: 1;
  cursor: not-allowed;
}

.required-field-error {
  border: 2px solid #dc3545 !important;
  box-shadow: 0 0 0 0.2rem rgba(220, 53, 69, 0.25) !important;
  background-color: #fff5f5;

  &:focus {
    border-color: #dc3545 !important;
  }
}

.required-field-error-container {
  border: 2px solid #dc3545;
  border-radius: 8px;
  padding: 1rem;
  background-color: rgba(220, 53, 69, 0.05);
  margin-bottom: 1rem;
}

input[type="file"] {
  border: 2px dashed #e9ecef;
  border-radius: 8px;
  padding: 1rem;
  cursor: pointer;
  transition: all 0.3s ease;

  &:hover {
    border-color: #2c3e50;
    background-color: #f8f9fa;
  }
}

.text-muted {
  font-size: 0.875rem;
  color: #6c757d;
  display: block;
  margin-top: 0.25rem;
}

input[type="date"] {
  &::-webkit-calendar-picker-indicator {
    cursor: pointer;
    filter: invert(35%) sepia(10%) saturate(1000%) hue-rotate(169deg);
  }
}

:deep(.collapse) {
  padding-top: 1rem;
}

.registrant-section {
  margin: 1.5rem 0 !important;

  :deep(.custom-control-label) {
    font-weight: 500;
    color: #2c3e50;
  }
}

.button-group {
  display: flex;
  gap: 1rem;
  flex-wrap: wrap;
  margin-top: 2rem;
  padding-top: 2rem;
  border-top: 2px solid #e9ecef;
}

.action-button {
  font-weight: 500;
  padding: 0.75rem 1.75rem;
  border-radius: 8px;
  transition: all 0.3s ease;
  color: #2c3e50 !important;
  border: 2px solid #2c3e50 !important;
  background-color: transparent !important;

  &:hover {
    transform: scale(1.05);
    background-color: #2c3e50 !important;
    border-color: #2c3e50 !important;
    color: white !important;
    box-shadow: 0 2px 6px rgba(44, 62, 80, 0.3);
  }

  &:focus {
    outline: none;
    box-shadow: 0 0 0 0.2rem rgba(44, 62, 80, 0.25);
  }

  &:active {
    transform: scale(0.98);
  }
}

.option-group {
  color: #2c3e50;
  font-weight: 600;
  margin-bottom: 1rem;
  margin-top: 1rem;
}

.modal-content {
  border-radius: 12px !important;
  border: none !important;
  box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1) !important;
}

.modal-header {
  background-color: #f8f9fa !important;
  border-bottom: 2px solid #e9ecef !important;
  border-radius: 12px 12px 0 0 !important;
  padding: 1.5rem !important;

  .modal-title {
    color: #2c3e50 !important;
    font-weight: 600 !important;
  }

  .close {
    color: #2c3e50 !important;
    opacity: 0.7 !important;
    transition: opacity 0.3s ease !important;
    &:hover {
      opacity: 1 !important;
    }
  }
}

.modal-body {
  padding: 1.5rem !important;
  color: #495057 !important;
}

.modal-footer {
  border-top: 2px solid #e9ecef !important;
  padding: 1rem 1.5rem !important;
  .btn {
    padding: 0.5rem 1.5rem !important;
    border-radius: 8px !important;
    font-weight: 500 !important;
    transition: all 0.3s ease !important;
  }

  .btn-primary {
    background-color: #2c3e50 !important;
    border-color: #2c3e50 !important;

    &:hover {
      background-color: #1a252f !important;
      border-color: #1a252f !important;
      transform: scale(1.05);
    }
  }

  .btn-secondary {
    background-color: #6c757d !important;
    border-color: #6c757d !important;

    &:hover {
      background-color: #5a6268 !important;
      border-color: #545b62 !important;
    }
  }

  .btn-danger {
    background-color: #dc3545 !important;
    border-color: #dc3545 !important;
    &:hover {
      background-color: #c82333 !important;
      border-color: #bd2130 !important;
      transform: scale(1.05);
    }
  }
}

.welcome-back {
  margin: 1.5rem 0;
  a {
    color: #2c3e50;
    font-weight: 600;
    text-decoration: underline;
  }
}

@media (max-width: 768px) {
  .registration-container {
    padding: 1.5rem 0;
  }

  .registration-wrapper {
    padding: 1.5rem;
    border-radius: 8px;
  }

  .title {
    font-size: 2rem;

    h1 {
      font-size: 2rem;
    }

    h5 {
      font-size: 1rem;
    }
  }

  .section-heading {
    font-size: 1.1rem;
  }

  .form-group {
    .col-form-label {
      margin-bottom: 0.5rem;
    }
  }

  .button-group {
    flex-direction: column;

    .action-button {
      width: 100%;
    }
  }
}
</style>
