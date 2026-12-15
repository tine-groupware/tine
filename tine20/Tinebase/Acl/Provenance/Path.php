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
 * one origin of a permission: how a subject gets it, e.g. user -> group -> role -> right
 *
 * @package     Tinebase
 * @subpackage  Acl
 */
class Tinebase_Acl_Provenance_Path
{
    /** a grant row / role membership of the subject itself */
    public const SOURCE_DIRECT = 'direct';
    /** a grant row of a group of the subject */
    public const SOURCE_GROUP = 'group';
    /** a role of the subject (member of the role itself) */
    public const SOURCE_ROLE = 'role';
    /** a role of a group of the subject */
    public const SOURCE_GROUP_ROLE = 'group_role';
    /** a grant row for anyone */
    public const SOURCE_ANYONE = 'anyone';
    /** implied by another right / grant, e.g. the admin right of the application */
    public const SOURCE_IMPLIED = 'implied';
    /** inherited from another object, e.g. the parent folder with the grants */
    public const SOURCE_INHERITED = 'inherited';
    /** added at runtime, not stored, e.g. the roles of a public route */
    public const SOURCE_RUNTIME = 'runtime';

    /**
     * @param string $source one of the SOURCE_* constants
     * @param array<array{type: string, id: string, name?: ?string}> $chain the steps, e.g. user, group, role, right
     * @param array{kind: string, name: string}|null $impliedBy the permission this one is implied by
     * @param array{type: string, id: string, name?: ?string}|null $inheritedFrom the object it is inherited from
     * @param array{type: string, id: string}|null $editAt where the path can be changed (e.g. the role)
     * @param string[]|null $appliedBy the checks of the provider this path counts for - null: all of them. The
     *   checks don't always agree (e.g. the admin grant implies the others only in some of them), the explanation
     *   shows exactly where a path counts.
     */
    public function __construct(
        public readonly string $source,
        public readonly array $chain,
        public readonly ?array $impliedBy = null,
        public readonly ?array $inheritedFrom = null,
        public readonly ?array $editAt = null,
        public readonly ?array $appliedBy = null
    ) {
    }

    public function appliesTo(?string $check): bool
    {
        return null === $check || null === $this->appliedBy || in_array($check, $this->appliedBy, true);
    }

    /**
     * the path contains the given group / role (e.g. to compute the effect of a membership)
     */
    public function contains(Tinebase_Acl_Provenance_Subject $subject): bool
    {
        foreach ($this->chain as $step) {
            if ($step['type'] === $subject->type && (string)$step['id'] === $subject->id) {
                return true;
            }
        }
        return false;
    }

    public function toArray(): array
    {
        return [
            'source'        => $this->source,
            'chain'         => $this->chain,
            'impliedBy'     => $this->impliedBy,
            'inheritedFrom' => $this->inheritedFrom,
            'editAt'        => $this->editAt,
            'appliedBy'     => $this->appliedBy,
        ];
    }
}
