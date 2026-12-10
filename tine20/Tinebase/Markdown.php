<?php

/**
 * Tine 2.0
 *
 * @package     Tinebase
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Cornelius Weiss <c.weiss@metaways.de>
 */

declare(strict_types=1);

/**
 * markdown fields: the rules all renderers follow (server and client - see Tine.Tinebase.markdown in the client)
 *
 * @package     Tinebase
 */
class Tinebase_Markdown
{
    /**
     * whether a single line break in a markdown field is a line break ("breaks", like GitHub comments) or a space (the
     * commonmark standard: a line break needs two spaces or a backslash at the end of the line)
     *
     * From the most specific on:
     * 1. installation: override of the field ("<model>.<field>" in Tinebase_Config markdown.breaksOverrides)
     * 2. installation: override of the model ("<model>")
     * 3. installation: override of the application ("<app>")
     * 4. developer: the field definition of the model config (markdownBreaks)
     * 5. developer: the model config (markdownBreaks)
     * 6. installation: Tinebase_Config markdown.breaks
     * 7. true
     *
     * @param string|null $model e.g. Sales_Model_DocumentPosition_Offer
     * @param string|null $field e.g. description
     */
    public static function hasBreaks(?string $model = null, ?string $field = null): bool
    {
        $config = Tinebase_Config::getInstance()->{Tinebase_Config::MARKDOWN};
        $overrides = $config->{Tinebase_Config::MARKDOWN_BREAKS_OVERRIDES} ?: [];
        if ($overrides instanceof Tinebase_Config_Struct) {
            $overrides = $overrides->toArray();
        }

        $keys = [];
        if ($model) {
            if ($field) {
                $keys[] = $model . '.' . $field;
            }
            $keys[] = $model;
            $keys[] = explode('_', $model)[0];
        }
        foreach ($keys as $key) {
            if (isset($overrides[$key])) {
                return (bool) $overrides[$key];
            }
        }

        if (
            $model && class_exists($model) && is_subclass_of($model, Tinebase_Record_Interface::class)
            && null !== ($modelConfig = $model::getConfiguration())
        ) {
            $fieldDefinition = $field ? ($modelConfig->getFields()[$field] ?? []) : [];
            if (isset($fieldDefinition[Tinebase_ModelConfiguration_Const::MARKDOWN_BREAKS])) {
                return (bool) $fieldDefinition[Tinebase_ModelConfiguration_Const::MARKDOWN_BREAKS];
            }
            if (null !== $modelConfig->{Tinebase_ModelConfiguration_Const::MARKDOWN_BREAKS}) {
                return (bool) $modelConfig->{Tinebase_ModelConfiguration_Const::MARKDOWN_BREAKS};
            }
        }

        return (bool) ($config->{Tinebase_Config::MARKDOWN_BREAKS} ?? true);
    }
}
