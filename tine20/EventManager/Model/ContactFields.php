<?php

declare(strict_types=1);

/**
 * contact fields of the public registration
 *
 * @package     EventManager
 * @subpackage  Model
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * single source of truth for the contact fields of the public registration:
 * - the field picker of the event (participant_contact_fields / registrant_contact_fields, via the registry)
 * - the event save (field config of the event)
 * - the registration (what is taken over from the public request into register contacts and addressbook contacts)
 * - the public account endpoint (what is returned to prefill the registration form)
 *
 * @package     EventManager
 * @subpackage  Model
 */
final class EventManager_Model_ContactFields
{
    /**
     * contact fields a public registration may ask for - an allowlist: everything else of the contact (note, type,
     * account_id, pubkey, container, relations, custom fields, ...) is never written by or shown to the public
     */
    public const FIELDS = [
        'salutation', 'n_prefix', 'n_given', 'n_middle', 'n_family', 'n_suffix', 'n_short',
        'title', 'org_name', 'org_unit', 'role', 'industry',
        'bday', 'language', 'tz',
        'email', 'email_home',
        'tel_work', 'tel_home', 'tel_cell', 'tel_cell_private', 'tel_fax', 'tel_fax_home', 'tel_pager',
        'tel_assistent',
        'url', 'url_home',
        'adr_one_street', 'adr_one_street2', 'adr_one_postalcode', 'adr_one_locality', 'adr_one_region',
        'adr_one_countryname',
        'adr_two_street', 'adr_two_street2', 'adr_two_postalcode', 'adr_two_locality', 'adr_two_region',
        'adr_two_countryname',
        'preferred_address',
    ];

    /**
     * fields the field config of a new event has enabled
     */
    public const DEFAULT_FIELDS = [
        'n_given', 'n_middle', 'n_family', 'bday', 'email', 'tel_cell', 'tel_work',
        'adr_one_street', 'adr_one_street2', 'adr_one_postalcode', 'adr_one_locality', 'adr_one_region',
        'adr_one_countryname',
    ];

    /**
     * fields the field config of a new event requires
     */
    public const DEFAULT_REQUIRED_FIELDS = ['n_given', 'n_family'];

    /**
     * returned to the public in addition to FIELDS, never taken over from it: the id identifies a known contact,
     * the names are computed from the name fields
     */
    public const PUBLIC_READ_ONLY_FIELDS = ['id', 'n_fn', 'n_fileas'];

    public static function isAllowed(string $field): bool
    {
        return in_array($field, self::FIELDS, true);
    }

    /**
     * @return string[] fields of a contact the public gets to see (account endpoint, parent consent data)
     */
    public static function getPublicFields(): array
    {
        return array_merge(self::PUBLIC_READ_ONLY_FIELDS, self::FIELDS);
    }

    /**
     * @return array the public fields of the contact data only
     */
    public static function filterPublicData(array $contactData): array
    {
        return array_intersect_key($contactData, array_flip(self::getPublicFields()));
    }

    /**
     * field config of a new event: field => ['optional' => bool, 'required' => bool]
     */
    public static function getDefaultConfig(): array
    {
        $config = [];
        foreach (self::DEFAULT_FIELDS as $field) {
            $config[$field] = [
                'optional' => true,
                'required' => in_array($field, self::DEFAULT_REQUIRED_FIELDS, true),
            ];
        }
        return $config;
    }

    /**
     * the field config of an event without fields that are not allowed
     *
     * @param array|string|null $config field => ['optional' => bool, 'required' => bool] (or legacy field => bool)
     */
    public static function filterConfig($config): ?array
    {
        $config = self::_decodeConfig($config);
        if ($config === null) {
            return null;
        }
        return array_intersect_key($config, array_flip(self::FIELDS));
    }

    /**
     * fields the form of the event shows (optional or required): an event without field config falls back to
     * all allowed fields
     *
     * @param array|string|null $config field config of the event
     * @return string[]
     */
    public static function getEnabledFields($config): array
    {
        $config = self::_decodeConfig($config);
        if (empty($config)) {
            return self::FIELDS;
        }

        $enabled = [];
        foreach ($config as $field => $fieldConfig) {
            if (!self::isAllowed((string) $field)) {
                continue;
            }
            $isEnabled = is_array($fieldConfig)
                ? !empty($fieldConfig['optional']) || !empty($fieldConfig['required'])
                : (bool) $fieldConfig; // legacy format: field => bool
            if ($isEnabled) {
                $enabled[] = (string) $field;
            }
        }
        return $enabled;
    }

    /**
     * the contact data of a public request without the fields the form of the event doesn't show
     *
     * @param array $contactData data of the request
     * @param array|string|null $config field config of the event
     */
    public static function filterRequestData(array $contactData, $config): array
    {
        return array_intersect_key($contactData, array_flip(self::getEnabledFields($config)));
    }

    /**
     * @param array|string|null $config
     */
    private static function _decodeConfig($config): ?array
    {
        if (is_string($config)) {
            $config = json_decode($config, true);
        }
        return is_array($config) ? $config : null;
    }
}
