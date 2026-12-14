/*
 * tine Groupware
 *
 * @package     Forms
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * the text of a localized property (array of {language, text}) in the language, falls back to the default
 * language and then to the first text (like Forms_Controller::getLocalizedText())
 *
 * no dependencies: used by the ExtJS panels and the Vue component of the public form
 */
export const getText = (localizations, language, defaultLanguage) => {
  const texts = {}
  for (const localization of localizations || []) {
    if (localization?.language && localization.text) {
      texts[localization.language] = texts[localization.language] || String(localization.text)
    }
  }
  for (const lang of [language, defaultLanguage]) {
    if (lang && texts[lang]) {
      return texts[lang]
    }
  }
  return Object.values(texts)[0] || ''
}
