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
        <b-col v-if="eventDetails.options?.length">
          <h4
            @click="isOpenEvent = !isOpenEvent"
            class="mb-4 collapsible-header section-heading"
          >
            {{ formatMessage('Event Information:') }}
            <span class="chevron" :class="{ rotated: !isOpenEvent }">▼</span>
          </h4>
          <b-collapse id="collapse-2" v-model="isOpenEvent">
            <h5 class="event-title text-center">{{eventDetails.name}}</h5>
            <div v-for="optionGroup in visibleOptionsByGroup" :key="optionGroup.group">
              <h6 class="option-group">{{optionGroup.group}}</h6>
              <div :class="{
              'required-field-error-container': optionGroup.group && optionGroup.group.trim() !== '' && hasGroupValidationError(optionGroup.group)
              }">
                <div v-for="option in optionGroup.options" :key="option.id" :style="{'margin-left' : (option.level-1) * 2 + 'em'}">
                  <div v-if="option.option_config_class === 'EventManager_Model_TextOption'">
                    <div v-if="option.name_option !== optionGroup.group" class="option-group">{{option.name_option}}</div>
                    <MarkdownRenderer :content="option.option_config.text_option" />
                  </div>
                  <div v-if="option.option_config_class === 'EventManager_Model_TextInputOption'">
                    <b-form-group
                      label-cols-sm="4"
                      label-cols-lg="3"
                      content-cols-sm
                      content-cols-lg="8"
                      :label="`${option.name_option}`"
                      class="mb-4"
                    >
                      <b-form-textarea
                        v-if="option.option_config.multiple_lines"
                        v-model="replies[option.id]"
                        :maxlength="option.option_config.max_characters || undefined"
                        :class="{'required-field-error': (!option.group || option.group.trim() === '') && validationErrors.includes(option.id)}"
                        rows="4"
                      ></b-form-textarea>
                      <b-form-input
                        v-else
                        v-model="replies[option.id]"
                        :type="option.option_config.only_numbers ? 'number' : 'text'"
                        :maxlength="!option.option_config.only_numbers && option.option_config.max_characters ? option.option_config.max_characters : undefined"
                        :class="{'required-field-error': (!option.group || option.group.trim() === '') && validationErrors.includes(option.id)}"
                        @input="handleTextInputChange(option, $event.target.value)"
                      ></b-form-input>
                      <small v-if="option.option_config.multiple_lines && option.option_config.max_characters" class="text-muted">
                        {{getCharacterCount(option.id)}} / {{option.option_config.max_characters}} {{formatMessage('characters')}}
                      </small>
                      <small v-else-if="!option.option_config.only_numbers && option.option_config.max_characters" class="text-muted">
                        {{getCharacterCount(option.id)}} / {{option.option_config.max_characters}} {{formatMessage('characters')}}
                      </small>
                    </b-form-group>
                  </div>
                  <div class="mb-3" v-if="option.option_config_class === 'EventManager_Model_CheckboxOption'"
                       :class="{ 'required-field-error-container': (!option.group || option.group.trim() === '') && validationErrors.includes(option.id)}">
                    <b-form-checkbox
                      v-model="replies[option.id]"
                      value="true"
                      unchecked-value="false"
                      @click="singleSelection(option)"
                    >
                      <MarkdownRenderer :content="option.name_option" />
                      <div v-if="option.option_config">
                        <MarkdownRenderer v-if="option.option_config.description" :content="option.option_config.description" />
                        <div v-if="option.option_config.price">{{formatMessage('Price')}} {{option.option_config.price}} €</div>
                      </div>
                    </b-form-checkbox>
                  </div>
                  <div v-if="option.option_config_class === 'EventManager_Model_FileOption'"
                       :class="{ 'required-field-error-container': (!option.group || option.group.trim() === '') && validationErrors.includes(option.id)}">
                    <div class="m-3">
                      <MarkdownRenderer :content="option.name_option" />

                      <div v-if="option.option_config?.node_id">
                        <b-button class="action-button" @click="downloadFile(option.option_config.node_id, option.option_config.file_name, option.option_config.file_type)">
                          {{formatMessage('Download file')}}
                        </b-button>
                      </div>

                      <div class="m-3" v-if="getFileOptionMode(option) === FILE_OPTION_MODE.ACKNOWLEDGE">
                        <b-form-checkbox v-model="replies[option.id]" value="true" unchecked-value="false" @click="singleSelection(option)">
                          {{formatMessage('I have read the document and accept the terms and conditions')}}
                        </b-form-checkbox>
                      </div>

                      <div v-else-if="getFileOptionMode(option) === FILE_OPTION_MODE.UPLOAD" class="m-3">
                        <input
                          :id="'file-input-' + option.id"
                          type="file"
                          class="form-control"
                          @change="(event) => handleFileChange(event, option.id)"
                          :accept="acceptedTypes"
                          :multiple="false"
                        >
                        <div v-if="uploadNotices[option.id]" class="alert alert-warning upload-notice">
                          {{ uploadNotices[option.id] }}
                        </div>
                        <div v-if="uploadedFiles[option.id] && uploadedFiles[option.id].length > 0" class="uploaded-file-info">
                          <div class="file-label">
                            {{formatMessage('Uploaded file')}}:
                          </div>
                          <div class="file-actions">
                            <span
                              class="file-download"
                              @click="downloadUploadedFile(option.id)"
                            >
                              {{uploadedFiles[option.id][0].name}}
                            </span>
                            <span
                              class="file-delete"
                              @click="deleteFile(option.id)"
                            >
                              {{formatMessage('Delete file')}}
                            </span>
                          </div>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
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
              <b-button class="action-button" :disabled="isSubmitting" @click="() => handlePostRegistration(true)">{{formatMessage('Update Registration')}}</b-button>
              <b-button class="action-button" :disabled="isSubmitting" @click="openCancelConfirmation">{{formatMessage('Cancel Registration')}}</b-button>
            </div>
          </div>

          <div v-else class="button-group">
            <b-button class="action-button" :disabled="isSubmitting || isSendingParentConsent" @click="checkWaitingList">{{formatMessage('Register')}}</b-button>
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
const { formatMessage } = useFormatMessage();

// unknown id, deleted or draft event (except the preview): the public api answers with an error (404)
const eventNotFound = ref(false);
import _ from 'lodash';
import { useRoute, useRouter } from 'vue-router';
import MarkdownRenderer from './../../../../Tinebase/js/MarkdownRenderer.vue';
import { BFormInput, BFormSelect } from 'bootstrap-vue-next'; //quick fix todo: find out why createBootstrap does not find these components

const router = useRouter();
const route = useRoute();

const acceptedTypes = '.pdf, .doc, .docx, .png, .jpeg, .txt, .html, .htm, .jpg, .csv, .xlsx, .xls';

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
const replies = ref({});
const uploadedFiles = ref({});
// option id => why the previously uploaded file of the registration can't be shown (e.g. quarantined by the virus scan)
const uploadNotices = ref({});
const validationErrors = ref([]);
const isVerifyEmailRegistrant = ref(false);
const isAlreadyRegistered = ref(false);
const isExpired = ref(false);
const isUpdate = ref(false);
const hasFileChanged = ref(false);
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
  options: [],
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

const sortOptionsByGroup = computed(() => {
  const options = eventDetails.value.options;

  const groupedEntries = _.chain(options)
    .filter(option => option.group && option.group.trim() !== '')
    .groupBy(option => option.group)
    .map((groupOptions, groupName) => ({
      group: groupName,
      options: _.sortBy(groupOptions, option => option.sorting ?? -1),
      sorting: _.min(groupOptions.map(opt => opt.sorting ?? Infinity)),
      level: _.min(groupOptions.map(opt => opt.level))
    }))
    .value();

  const ungroupedEntries = options
    .filter(option => !option.group || option.group.trim() === '')
    .map(option => ({
      group: '',
      options: [option],
      sorting: option.sorting ?? -1,
      level: option.level
    }));

  return _.sortBy([...groupedEntries, ...ungroupedEntries], 'sorting');
});

const visibleOptionsByGroup = computed(() => {
  const sortedGroups = sortOptionsByGroup.value;
  return sortedGroups.map(group => ({
    ...group,
    options: group.options.filter(option => isOptionVisible(option))
  })).filter(group => group.options.length > 0);
});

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
  initializeEventOptions();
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
      await loadBookedOptions(registration);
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

const initializeEventOptions = () => {
  if (!eventDetails.value.options || eventDetails.value.options.length === 0) {
    return;
  }

  eventDetails.value.options.forEach((option) => {
    switch (option.option_config_class) {
      case 'EventManager_Model_CheckboxOption':
        replies.value[option.id] = 'false';
        break;
      case 'EventManager_Model_TextInputOption':
        replies.value[option.id] = '';
        break;
      case 'EventManager_Model_FileOption': {
        const mode = getFileOptionMode(option);
        if (mode === FILE_OPTION_MODE.ACKNOWLEDGE) {
          replies.value[option.id] = 'false';
        } else if (mode === FILE_OPTION_MODE.UPLOAD) {
          uploadedFiles.value[option.id] = [];
        }
        break;
      }
    }
  });
};

const loadBookedOptions = async (registration) => {
  const bookedOptions = registration.booked_options || [];
  uploadNotices.value = {};

  for(const bookedOption of bookedOptions) {
    const optionId = bookedOption.option?.id || bookedOption.option;
    if (optionId) {
      const sc = bookedOption.selection_config;

      switch (bookedOption.selection_config_class) {
        case 'EventManager_Model_Selections_Checkbox':
          replies.value[optionId] = sc.booked === true || sc.booked === 'true' ? 'true' : 'false';
          break;

        case 'EventManager_Model_Selections_TextInput':
          replies.value[optionId] = sc.response || '';
          break;

        case 'EventManager_Model_Selections_File':
          if (sc.node_id) {
            try {
              await loadPreviouslyUploadedFile(optionId, sc.node_id, sc.file_name, registration.id);
            } catch (error) {
              console.error(`Failed to load file for option ${optionId}:`, error);
              // the file isn't shown any more: the registrant is told why
              uploadNotices.value[optionId] = getUploadNotice(error.reason, sc.file_name);
            }
          } else {
            replies.value[optionId] = sc.file_acknowledgement === true || sc.file_acknowledgement === 'true' ? 'true' : 'false';
          }
          break;
      }
    }
  }
};

const loadPreviouslyUploadedFile = async (optionId, nodeId, fileName, regId) => {
  const params = new URLSearchParams({
    registrationId: regId,
    eventId: route.params.id,
    token: getToken(route),
  });
  const response = await fetch(`/EventManager/getFile/${encodeURIComponent(nodeId)}?${params}`);
  if (!response.ok) {
    const error = new Error(`Failed to fetch file: ${response.status}`);
    error.reason = await getRefusalReason(response);
    throw error;
  }
  const blob = await response.blob();
  uploadedFiles.value[optionId] = [new File([blob], fileName, { type: blob.type })];
};


const handleParticipantSelection = async (participantId) => {
  const scenario = determineRegistrationScenario(participantId);
  await initializeFormForScenario(scenario, participantId);
};

const getGroupedAndUngroupedOptions = () => {
  const optionsByGroup = new Map();
  const ungroupedOptions = [];

  visibleOptionsByGroup.value.forEach(group => {
    group.options.forEach(option => {
      if (option.group && option.group.trim() !== '') {
        if (!optionsByGroup.has(option.group)) {
          optionsByGroup.set(option.group, []);
        }
        optionsByGroup.get(option.group).push(option);
      } else {
        ungroupedOptions.push(option);
      }
    });
  });

  return { optionsByGroup, ungroupedOptions };
};

const hasOptionValue = (option) => {
  switch (option.option_config_class) {
    case 'EventManager_Model_TextInputOption':
      return replies.value[option.id] && replies.value[option.id].trim() !== '';
    case 'EventManager_Model_CheckboxOption':
      return replies.value[option.id] === 'true';
    case 'EventManager_Model_FileOption':
      switch (getFileOptionMode(option)) {
        case FILE_OPTION_MODE.ACKNOWLEDGE:
          return replies.value[option.id] === 'true';
        case FILE_OPTION_MODE.UPLOAD:
          return uploadedFiles.value[option.id]?.length > 0;
        default:
          return true;
      }
    case 'EventManager_Model_TextOption':
      return true;
    default:
      return false;
  }
};

const isOptionVisible = (option) => {
  if (!option.option_rule || option.option_rule.length === 0) {
    return true;
  }

  const ruleType = option.rule_type !== undefined ? Number(option.rule_type) : 1;

  if (ruleType === 1) {
    return option.option_rule.some(rule => evaluateRule(rule));
  } else {
    return option.option_rule.every(rule => evaluateRule(rule));
  }
};

const isOptionRequired = (option) => {
  if (!option.option_required) {
    return false;
  }

  const requiredType = Number(option.option_required);

  switch (requiredType) {
    case 1: // yes
      return true;
    case 2: // no
      return false;
    case 3: // if
      return isOptionVisible(option) && option.option_rule && option.option_rule.length > 0;
    default:
      return false;
  }
};

const evaluateRule = (rule) => {
  const ref = rule.ref_option_field;
  const refOptionField = (ref && typeof ref === 'object') ? ref.id : ref;
  const referencedOption = eventDetails.value.options.find(opt => opt.id === refOptionField);

  if (referencedOption?.option_config_class === 'EventManager_Model_FileOption') {
    const hasFiles = uploadedFiles.value[refOptionField] &&
      uploadedFiles.value[refOptionField].length > 0;

    switch (Number(rule.criteria)) {
      case 1:
        return hasFiles;
      case 2:
        return !hasFiles;
      default:
        return false;
    }
  } else {
    const requiredValue = rule.value;
    const criteria = rule.criteria !== undefined ? Number(rule.criteria) : 1;
    const currentValue = replies.value[refOptionField];
    const referencedOptionType = referencedOption?.option_config_class;
    let result;

    switch (criteria) {
      case 1: // yes
        if (referencedOptionType === 'EventManager_Model_CheckboxOption') {
          result = currentValue === 'true';
        } else {
          result = currentValue && currentValue.trim() !== '';
        }
        break;

      case 2: // no
        if (referencedOptionType === 'EventManager_Model_CheckboxOption') {
          result = currentValue === 'false' || !currentValue;
        } else {
          result = !currentValue || currentValue.trim() === '';
        }
        break;

      case 3: // is
        result = currentValue && currentValue === requiredValue;
        break;

      case 4: // is not
        result = !currentValue || currentValue !== requiredValue ;
        break;

      case 5: // greater or equal to
        const currentNum = parseFloat(String(currentValue).trim());
        const requiredNum = parseFloat(String(requiredValue).trim());
        result = !isNaN(currentNum) && !isNaN(requiredNum) && currentNum >= requiredNum;
        break;

      default:
        return currentValue === requiredValue;
    }
    return result;
  }
};

const hasGroupValidationError = (groupName) => {
  if (!groupName || groupName.trim() === '') return false;

  const { optionsByGroup } = getGroupedAndUngroupedOptions();
  const groupOptions = optionsByGroup.get(groupName);

  if (!groupOptions) return false;

  return groupOptions.some(option => validationErrors.value.includes(option.id));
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

const isAnswerableOption = (option) => {
  switch (option.option_config_class) {
    case 'EventManager_Model_TextOption':
      return false;
    case 'EventManager_Model_FileOption':
      return getFileOptionMode(option) !== FILE_OPTION_MODE.DOWNLOAD_ONLY;
    default:
      return true;
  }
};

const isAcknowledgementOption = (option) =>
  option.option_config_class === 'EventManager_Model_FileOption'
  && getFileOptionMode(option) === FILE_OPTION_MODE.ACKNOWLEDGE;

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

  // Check grouped options (only one needs to be filled per group if option is required)
  const { optionsByGroup, ungroupedOptions } = getGroupedAndUngroupedOptions();
  optionsByGroup.forEach((groupOptions) => {
    const answerable = groupOptions.filter(isAnswerableOption);

    answerable
      .filter(option => isAcknowledgementOption(option) && isOptionRequired(option) && !hasOptionValue(option))
      .forEach(option => errors.push(option.id));

    const choiceOptions = answerable.filter(option => !isAcknowledgementOption(option));
    const requiredChoices = choiceOptions.filter(option => isOptionRequired(option));

    if (requiredChoices.length > 0 && !choiceOptions.some(option => hasOptionValue(option))) {
      requiredChoices.forEach(option => errors.push(option.id));
    }
  });

  // Validate ungrouped options (each must be filled individually)
  ungroupedOptions.forEach(option => {
    if (isOptionRequired(option) && !hasOptionValue(option)) {
      errors.push(option.id);
    }
  });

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

const checkValidationFields = () => {
  if (checkSameEmailAsRegistrant()) {
    return false;
  }

  validationErrors.value = [];

  if (!validateRequiredFields()) {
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

const getCharacterCount = (optionId) => {
  return replies.value[optionId] ? replies.value[optionId].length : 0;
};

const handleTextInputChange = (option, value) => {
  if (option.option_config.only_numbers) {
    replies.value[option.id] = value;
  } else {
    if (option.option_config.max_characters && value.length > option.option_config.max_characters) {
      replies.value[option.id] = value.substring(0, option.option_config.max_characters);
    } else {
      replies.value[option.id] = value;
    }
  }
};

const singleSelection = (option) => {
  if (option.group && option.group.trim() !== "") {
    if (replies.value[option.id] !== 'true') {
      visibleOptionsByGroup.value.forEach((group) => {
        if (group.group === option.group) {
          group.options.forEach((o) => {
            if (o.id !== option.id && o.option_config_class === 'EventManager_Model_CheckboxOption') {
              replies.value[o.id] = "false";
            }
          });
        }
      });
    }
  }
};

const FILE_OPTION_MODE = {
  ACKNOWLEDGE: 'acknowledge',
  UPLOAD: 'upload',
  DOWNLOAD_ONLY: 'download_only',
};

const getFileOptionMode = (option) => {
  const cfg = option.option_config || {};
  if (toBool(cfg.file_acknowledgement) && cfg.node_id) {
    return FILE_OPTION_MODE.ACKNOWLEDGE;
  }
  if (toBool(cfg.file_upload)) {
    return FILE_OPTION_MODE.UPLOAD;
  }
  return FILE_OPTION_MODE.DOWNLOAD_ONLY;
};

const handleFileChange = (event, optionId) => {
  hasFileChanged.value = true;
  const files = event.target.files;
  if (files.length > 0) {
    uploadedFiles.value[optionId] = files;
    // a new file replaces the one that couldn't be shown
    delete uploadNotices.value[optionId];
  } else {
    delete uploadedFiles.value[optionId];
  }
};

const deleteFile = (optionId) => {
  hasFileChanged.value = true;
  delete uploadedFiles.value[optionId];
  const fileInput = document.getElementById('file-input-' + optionId);
  if (fileInput) {
    fileInput.value = '';
  }
};

const download = (data, name, type) => {
  const url = window.URL.createObjectURL(new Blob([data], { type }));
  const link = document.createElement('a');
  link.href = url;
  link.setAttribute('download', name);
  document.body.appendChild(link);
  link.click();
  setTimeout(() => {
    document.body.removeChild(link);
    window.URL.revokeObjectURL(url);
  }, 200);
};

/**
 * the reason of a file refused by the virus scan (answer of EventManager_Controller_Registration::publicApiGetFile()):
 * 'quarantined', 'avscan_pending' - null for other refusals
 */
const getRefusalReason = async (response) => {
  try {
    const reason = (await response.json())?.reason;
    return typeof reason === 'string' ? reason : null;
  } catch (e) {
    return null;
  }
};

/**
 * why the previously uploaded file of the registration isn't shown
 */
const getUploadNotice = (reason, name) => {
  switch (reason) {
    case 'quarantined':
      return formatMessage('The virus scan has blocked your uploaded file "{name}". Please upload another file.', { name });
    case 'avscan_pending':
      return formatMessage('Your uploaded file "{name}" is still being scanned for viruses. Please try again later.', { name });
    default:
      return formatMessage('Your uploaded file "{name}" could not be loaded.', { name });
  }
};

const downloadFile = async (nodeId, name, type) => {
  const params = new URLSearchParams({ eventId: route.params.id });
  const res = await fetch(`/EventManager/getFile/${encodeURIComponent(nodeId)}?${params}`);
  if (!res.ok) {
    const reason = await getRefusalReason(res);
    const message = reason === 'quarantined'
      ? formatMessage('The virus scan has blocked this file.')
      : reason === 'avscan_pending'
        ? formatMessage('The file is being scanned for viruses, please try again later.')
        : formatMessage('Could not download the file.');
    showModal({ title: formatMessage('Error'), message, type: 'error' });
    return;
  }
  download(await res.blob(), name, type);
};

const downloadUploadedFile = (optionId) => {
  const file = uploadedFiles.value[optionId]?.[0];
  if (file) {
    download(file, file.name, file.type);
  }
};

const uploadFileForOption = async (eventId, registrationId, optionId, files) => {
  const formData = new FormData();
  formData.append('eventId', eventId);
  formData.append('token', getToken(route));

  Array.from(files).forEach(file => {
    formData.append('files[]', file);
  });

  const response = await fetch(`/EventManager/files/${eventId}/${optionId}/${registrationId}`, {
    method: 'POST',
    body: formData
  });

  if (!response.ok) {
    throw new Error(`Failed to upload files for option ${optionId}`);
  }
};

const uploadFiles = async (eventId, registrationId) => {
  const uploadPromises = Object.entries(uploadedFiles.value)
    .filter(([optionId, files]) => files && files.length > 0)
    .map(([optionId, files]) => uploadFileForOption(eventId, registrationId, optionId, files));

  try {
    await Promise.all(uploadPromises);
  } catch (error) {
    console.error('File upload failed:', error);
  }
};

const isUnlimitedPlaces = computed(() => toBool(eventDetails.value.unlimited_places));

const checkWaitingList = () => {
  if (isSubmitting.value || isSendingParentConsent.value) return;
  if (!checkValidationFields()) {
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

const handlePostRegistration = (update = false) => {
  if (!checkValidationFields()) {
    return;
  }
  isUpdate.value = update;
  postRegistration();
};

const buildFilteredReplies = () => {
  const filteredReplies = {};
  const { optionsByGroup, ungroupedOptions } = getGroupedAndUngroupedOptions();
  const allOptions = [...[...optionsByGroup.values()].flat(), ...ungroupedOptions];

  allOptions.forEach(option => {
    if (option.option_config_class === 'EventManager_Model_TextOption') return;
    if (option.option_config_class === 'EventManager_Model_FileOption'
      && getFileOptionMode(option) !== FILE_OPTION_MODE.ACKNOWLEDGE) return;
    if (hasOptionValue(option)) {
      filteredReplies[option.id] = replies.value[option.id];
    }
  });
  return filteredReplies;
};

const isSubmitting = ref(false);
const postRegistration = async () => {
  if (isSubmitting.value) return;
  isSubmitting.value = true;

  const filteredReplies = buildFilteredReplies();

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
    replies: filteredReplies,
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
      throw err;
    }
    localRegistrationId = data.id;
    if (isGuardianConsentFlow.value) {
      // used up: later registrations in this tab are no consent confirmations
      clearConsentToken();
    }

    if (hasFileChanged.value) {
      await uploadFiles(eventId, localRegistrationId);
    }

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
  if (isSendingParentConsent.value) return;
  isSendingParentConsent.value = true;

  const eventId = route.params.id;

  const body = {
    eventId,
    token: getToken(route),
    parentEmail: parentEmail.value.trim(),
    contactDetails: contactDetails.value,
    replies: buildFilteredReplies(),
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

    if (!resp.ok) throw new Error('Request failed');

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
  replies.value = {};
  hasConsent.value = false;

  const fileInputs = document.querySelectorAll('input[type="file"]');
  fileInputs.forEach(input => {
    input.value = '';
  });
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

  Object.entries(pending.replies || {}).forEach(([optionId, value]) => {
    replies.value[optionId] = value;
  });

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
  initializeEventOptions();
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

.upload-notice {
  margin-top: 0.75rem;
  margin-bottom: 0;
}

.uploaded-file-info {
  margin-top: 0.75rem;
  padding: 0.75rem;
  background-color: #f8f9fa;
  border-radius: 8px;
  border-left: 3px solid #2c3e50;

  .file-label {
    color: #6c757d;
    font-size: 0.875rem;
    display: block;
    margin-bottom: 0.5rem;
  }

  .file-actions {
    display: flex;
    gap: 1.5rem;
    align-items: center;
  }

  .file-download {
    color: #2c3e50;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
    text-decoration: none;
    font-size: 0.9rem;

    &:hover {
      color: #1a252f;
      text-decoration: underline;
    }
  }

  .file-delete {
    color: #6c757d;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.3s ease;
    font-size: 0.875rem;

    &:hover {
      color: #dc3545;
      text-decoration: underline;
    }
  }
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
