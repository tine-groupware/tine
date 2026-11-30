<!--
/*
 * Tine 2.0
 *
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.leuschel@metaways.de>
 * @copyright   Copyright (c) 2025 Metaways Infosystems GmbH (https://www.metaways.de)
 */
-->

<template>
  <div class="page-wrap">
    <div v-if="removeHeaderIfSet">
      <b-navbar class="navbar-hr">
        <b-navbar-nav class="ml-auto">
          <b-navbar-brand v-html="headerLogoHtml"></b-navbar-brand>
          <b-nav-item href="EventManager/view/events">{{formatMessage('Events')}}</b-nav-item>
        </b-navbar-nav>

        <b-navbar-nav class="ml-auto">
          <b-nav-item @click.prevent="openEmailModal" class="mx-1">{{formatMessage('My Registrations')}}</b-nav-item>
          <b-nav-form @submit.prevent="handleSearch">
            <b-form-input v-model="inputSearch" size="sm" class="mr-sm-2" :placeholder="formatMessage('Search')"></b-form-input>
            <b-button size="sm" class="search-button" type="submit">{{formatMessage('Search')}}</b-button>
          </b-nav-form>
        </b-navbar-nav>
      </b-navbar>
    </div>
    <main>
      <div>
        <SinglePage ref="singlePageRef" :show-fetch-errors="!handlesFetchErrors" />
        <b-modal
          v-model="modal.show"
          :title="modal.title"
          :ok-only="modal.okOnly"
          :ok-title="modal.okText"
          :cancel-title="modal.cancelText"
          @ok="handleModalAction"
          @cancel="handleModalCancel"
        >
          <p class="modal-message" v-html="modal.message"></p>

          <div v-if="modal.input" class="form-group">
            <b-form-input
              v-model="modal.inputValue"
              type="email"
              :placeholder="modal.inputPlaceholder"
              :state="modal.inputError ? false : null"
              required
            ></b-form-input>
            <b-form-invalid-feedback :state="!modal.inputError">
              {{ modal.inputError }}
            </b-form-invalid-feedback>
          </div>

          <div class="privacy-hint mt-2">
            {{ formatMessage('We will only use your email address to send you the link to the registration form. For further details, please see the') }}
            <a :href="privacyPolicyUrl" target="_blank" rel="noopener noreferrer">{{ formatMessage('Privacy Policy') }}</a>.
          </div>
        </b-modal>

      </div>
    </main>
    <footer class="mx-5 text-end" v-html="footerHtml"></footer>
  </div>
</template>

<script setup>

import {
  onBeforeMount,
  computed,
  ref,
  reactive,
  watch
} from 'vue';

import SinglePage from './../../../../Tinebase/js/SinglePageApplication.vue';
import { useRoute } from 'vue-router';
import { openTokenLink } from './publicToken';

// these pages load the account data themselves and offer a new link if it has expired
const route = useRoute();
// these pages load their data themselves and show their own message when it fails (expired link, event not found)
const handlesFetchErrors = computed(() => ['account-management', 'registration', 'event-detail'].includes(route.name));
import {useFormatMessage} from './index.es6';
const { formatMessage } = useFormatMessage();
import { navigateToEvents } from './searchUtils';

const inputSearch = ref("");
const singlePageRef = ref(null);
const privacyPolicyUrl = `${window.location.origin}/GDPR/view/privacy-policy`;

const headerLogoHtml = computed(() => singlePageRef.value?.initialData?.header ?? '');
const footerHtml = computed(() => singlePageRef.value?.initialData?.footer ?? '');

const removeHeaderIfSet = computed(() => {
  let urlParams = new URLSearchParams(window.location.search);
  return !(urlParams.has('header') && (urlParams.get('header') === 'false'));
});


const handleSearch = () => {
  navigateToEvents(inputSearch.value);
};

const modal = reactive({
  show: false,
  title: '',
  message: '',
  type: 'info',
  okOnly: true,
  okText: 'OK',
  cancelText: 'Cancel',
  input: false,
  inputValue: '',
  inputPlaceholder: '',
  inputError: '',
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
  modal.input = config.input || false;
  modal.inputValue = config.inputValue || '';
  modal.inputPlaceholder = config.inputPlaceholder || '';
  modal.onConfirm = config.onConfirm || null;
  modal.onCancel = config.onCancel || null;
  modal.show = true;
};

const handleModalAction = (bvModalEvent) => {
  if (modal.input && !isEmailValid.value) {
    bvModalEvent.preventDefault();
    modal.inputError = formatMessage('Please enter a valid email address');
    return;
  }
  modal.inputError = '';

  if (modal.onConfirm) {
    modal.onConfirm(modal.input ? modal.inputValue : undefined);
  }

  modal.show = false;
  modal.inputValue = '';
  modal.inputError = '';
};

const handleModalCancel = () => {
  if (modal.onCancel) {
    modal.onCancel();
  }
  modal.show = false;
  modal.inputValue = '';
};

const isEmailValid = computed(() => {
  const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
  return modal.inputValue.length > 0 && emailRegex.test(modal.inputValue);
});

const requestRegistrationLink = (email) =>
  fetch(`/EventManager/registration/doubleOptIn/null`, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ email }),
  });

const redirectIfLinkReturned = async (response) => {
  const data = await response.json();
  if (Array.isArray(data) && data[0]) { // logged in to tine
    openTokenLink(data[0]);
    return true;
  }
  return false;
};

const openEmailModal = async () => {
  try {
    const resp = await requestRegistrationLink('');
    if (resp.ok && await redirectIfLinkReturned(resp)) {
      return;
    }
  } catch (e) {
    console.error(e);
  }

  showModal({
    title: formatMessage('Email Address'),
    message: formatMessage('Please enter your email address to continue:'),
    type: 'confirm',
    okOnly: false,
    input: true,
    inputPlaceholder: formatMessage('Enter your email address'),
    onConfirm: handleEmailSubmit,
  });
};

// account page without account token in the tab (e.g. a copied address): the double opt-in again - the event page
// handles its own confirmEmail
watch(() => [route.name, route.query.confirmEmail], ([name, confirmEmail]) => {
  if (name === 'events' && confirmEmail) {
    openEmailModal();
  }
}, { immediate: true });

const handleEmailSubmit = async (email) => {
  try {
    const response = await requestRegistrationLink(email);
    if (!response.ok) {
      throw new Error('Registration request failed');
    }
    if (await redirectIfLinkReturned(response)) {
      return;
    }
    showModal({
      title: formatMessage('Email sent for authentication'),
      message: formatMessage('Almost there – your registration isn’t complete yet.\n' +
        'We’ve sent you an email. Please click on the link in this email to complete your registration.\n' +
        '\n' +
        'Haven’t received an email? Please check your spam folder as well.'),
      type: 'confirm',
      okOnly: true,
    });
  } catch (error) {
    console.error(error);
    showModal({
      title: formatMessage('Registration Error'),
      message: formatMessage('There was an error sending your registration request. Please try again later.'),
      type: 'confirm',
      okOnly: true,
    });
  }
};

// websocket still pending, this only hide the loading mask...
onBeforeMount(async () => {
  document.getElementsByClassName('tine-viewport-waitcycle')[0].style.display = 'none';
})
</script>

<style lang="scss">
@import 'bootstrap/scss/bootstrap.scss';
@import 'bootstrap-vue-next/dist/bootstrap-vue-next.css';

.navbar-hr {
  border-bottom: 1px solid #333333;
  align-items: center;
}

.navbar-nav {
  align-items: center;
}

.navbar-brand {
  display: flex;
  align-items: center;
  padding-top: 0;
  padding-bottom: 0;

  header,
  .m-10 {
    display: contents;
    margin: 0 !important;
  }

  img {
    max-height: 40px !important;
    width: auto;
  }
}

main {
  flex-grow: 1;
}

.page-wrap{
  display: flex;
  flex-direction: column;
  min-height: 100vh;
}

.search-button {
  font-weight: 500;
  border-radius: 8px;
  transition: all 0.3s ease;
  color: white !important;
  border: 2px solid #2c3e50 !important;
  background-color: #2c3e50 !important;

  &:hover {
    transform: scale(1.05);
    background-color: transparent !important;
    border-color: #2c3e50 !important;
    color: #2c3e50 !important;
    box-shadow: 0 2px 6px rgba(44, 62, 80, 0.3);
  }
}

.modal-message {
  white-space: pre-line;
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
    color: #2c3e50 !important; opacity: 0.7 !important;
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

.privacy-hint {
  font-size: 0.875rem;
  color: #6c757d;

  a {
    color: #2c3e50;
    text-decoration: underline;
  }
}

</style>
