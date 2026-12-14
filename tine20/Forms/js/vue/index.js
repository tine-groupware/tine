/*
 * tine Groupware
 *
 * @package     Forms
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * the public form for single page applications of the owners (e.g. the registration of EventManager):
 *
 *   import { FormFill } from 'Forms/js/vue'
 *   <FormFill ref="formFill" v-model="answers" :form="form" :item-types="itemTypes" :language="lang"
 *             :errors="serverErrors" :upload-file="upload" :download-file="download" />
 *   await formFill.value.validate() before sending, serverErrors = response.errors of Forms_Exception_Validation
 *
 * The page has to load the translations of Forms (Tinebase.getJsTranslations with app=Forms).
 */

import { initComponent } from '../../../Tinebase/js/SinglePageApplication'
import FormFillComponent from './FormFill.vue'

export const FormFill = initComponent(FormFillComponent, 'Forms')

export default FormFill
