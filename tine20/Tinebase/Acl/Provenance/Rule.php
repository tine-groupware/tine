<?php

declare(strict_types=1);

/**
 * Tine 2.0
 *
 * @package     Tinebase
 * @subpackage  Acl
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (http://www.metaways.de)
 */

/**
 * a permission that can't be listed per object for a user - e.g. "as attendee of an event you get read / sync /
 * export / private on that event" - declared by the applications (getAclProvenanceRules() of the application
 * controller) or generated from the model configuration (delegated acl, field grants)
 *
 * @package     Tinebase
 * @subpackage  Acl
 */
class Tinebase_Acl_Provenance_Rule
{
    /** from the data of the record, e.g. organizer / attendee, the own record */
    public const SOURCE_RECORD_DATA = 'record_data';
    /** a right gives grants, e.g. "manage timeaccounts" gives all grants on all timeaccounts */
    public const SOURCE_RIGHT_IMPLIES_GRANT = 'right_implies_grant';
    /** the grants come from another record (delegated acl) */
    public const SOURCE_DELEGATED = 'delegated';
    /** single fields need additional grants */
    public const SOURCE_FIELD_GRANT = 'field_grant';
    /** open by design, e.g. everybody may get the divisions */
    public const SOURCE_OPEN = 'open';
    /** special logic, e.g. the setup super user, the roles of public routes */
    public const SOURCE_SPECIAL = 'special';

    /**
     * the three groups of the object view ("who has access, and why"):
     * - access: the users with the required right have access to the objects ("has access")
     * - can_get_access: the users with the required right don't see the contents, but can give themselves grants
     *   ("can get access")
     * - per_record: depends on the single record, can't be resolved to people (a hint line, e.g. the attendees)
     * - none: not shown in the groups (e.g. restrictions, info)
     */
    public const EFFECT_ACCESS = 'access';
    public const EFFECT_CAN_GET_ACCESS = 'can_get_access';
    public const EFFECT_PER_RECORD = 'per_record';
    public const EFFECT_NONE = 'none';

    /**
     * @param string $id unique, e.g. 'Calendar.organizer'
     * @param string $app the application that declares it - its translations translate the texts
     * @param string $label untranslated (marked for gettext where it is declared)
     * @param string $description untranslated
     * @param string $source one of the SOURCE_* constants
     * @param string|null $appliesTo the model it applies to
     * @param string[] $permissions the grants / rights it gives (or needs, for field grants)
     * @param string|null $condition when it applies, untranslated (generated rules: not translated)
     * @param array{0: string, 1: string}|null $requiredRight [application, right]: the rule applies to the users with
     *   this right (right_implies_grant)
     * @param string|null $effect one of the EFFECT_* constants, null: derived from the source (getEffect())
     */
    public function __construct(
        public readonly string $id,
        public readonly string $app,
        public readonly string $label,
        public readonly string $description,
        public readonly string $source,
        public readonly ?string $appliesTo = null,
        public readonly array $permissions = [],
        public readonly ?string $condition = null,
        public readonly ?array $requiredRight = null,
        public readonly bool $translateCondition = true,
        public readonly ?string $effect = null
    ) {
        if (
            !in_array($source, [self::SOURCE_RECORD_DATA, self::SOURCE_RIGHT_IMPLIES_GRANT, self::SOURCE_DELEGATED,
            self::SOURCE_FIELD_GRANT, self::SOURCE_OPEN, self::SOURCE_SPECIAL], true)
        ) {
            throw new Tinebase_Exception_InvalidArgument('invalid source: ' . $source);
        }
        if (
            null !== $effect && !in_array($effect, [self::EFFECT_ACCESS, self::EFFECT_CAN_GET_ACCESS,
            self::EFFECT_PER_RECORD, self::EFFECT_NONE], true)
        ) {
            throw new Tinebase_Exception_InvalidArgument('invalid effect: ' . $effect);
        }
    }

    /**
     * the group of the object view: a right that gives rights on the objects gives access (most "manage X" rights
     * give real access to the contents), the data of the record depends on the single record
     */
    public function getEffect(): string
    {
        if (null !== $this->effect) {
            return $this->effect;
        }
        return match (true) {
            self::SOURCE_RIGHT_IMPLIES_GRANT === $this->source && null !== $this->requiredRight => self::EFFECT_ACCESS,
            self::SOURCE_RECORD_DATA === $this->source => self::EFFECT_PER_RECORD,
            default => self::EFFECT_NONE,
        };
    }

    public function toArray(bool $translate = true): array
    {
        $translation = $translate ? Tinebase_Translation::getTranslation($this->app) : null;
        $translateFn = fn (?string $text) => null === $text || null === $translation ? $text : $translation->_($text);
        return [
            'id'            => $this->id,
            'app'           => $this->app,
            'label'         => $translateFn($this->label),
            'description'   => $translateFn($this->description),
            'source'        => $this->source,
            'appliesTo'     => $this->appliesTo,
            'permissions'   => $this->permissions,
            'condition'     => $this->translateCondition ? $translateFn($this->condition) : $this->condition,
            'requiredRight' => $this->requiredRight,
            'effect'        => $this->getEffect(),
        ];
    }
}
