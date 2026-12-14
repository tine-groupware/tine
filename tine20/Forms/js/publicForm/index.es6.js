/*
 * tine Groupware
 *
 * @package     Forms
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * the public pages of Forms (single page application like the other public pages):
 * /Forms/view/form/{id} - fill in a form (see Forms_Controller_PublicApi)
 */
import { createTineApp } from '../../../Tinebase/js/SinglePageApplication'
import App from './App.vue'
import FormPage from './FormPage.vue'

const routes = [
  { path: '/form/:id', name: 'form', component: FormPage, props: true }
]

const { mount } = createTineApp(App, {
  textdomain: 'Forms',
  basePath: '/Forms/view',
  routes
})

mount()
