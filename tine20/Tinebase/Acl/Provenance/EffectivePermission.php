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
 * a permission (right or grant) of a subject on an object, with all its origins (paths) and the conditions that
 * apply - computed live, not stored
 *
 * @package     Tinebase
 * @subpackage  Acl
 */
class Tinebase_Acl_Provenance_EffectivePermission
{
    public const KIND_RIGHT = 'right';
    public const KIND_GRANT = 'grant';

    /** @var Tinebase_Acl_Provenance_Path[] */
    public array $paths = [];

    /**
     * gates that apply, e.g. a disabled application
     *
     * @var array<array{type: string, label: string, blocking: bool}>
     */
    public array $conditions = [];

    /**
     * @param Tinebase_Acl_Provenance_Subject $subject
     * @param array{type: string, id: string, name?: ?string, app?: ?string, model?: ?string} $object
     * @param array{kind: string, name: string, label?: ?string, description?: ?string} $permission
     */
    public function __construct(
        public readonly Tinebase_Acl_Provenance_Subject $subject,
        public readonly array $object,
        public readonly array $permission
    ) {
    }

    public function addPath(Tinebase_Acl_Provenance_Path $path): self
    {
        $this->paths[] = $path;
        return $this;
    }

    public function addCondition(string $type, string $label, bool $blocking): self
    {
        $this->conditions[] = ['type' => $type, 'label' => $label, 'blocking' => $blocking];
        return $this;
    }

    /**
     * the subject has the permission - for the given check of the provider, or for any check
     */
    public function isGranted(?string $check = null): bool
    {
        foreach ($this->conditions as $condition) {
            if ($condition['blocking']) {
                return false;
            }
        }
        foreach ($this->paths as $path) {
            if ($path->appliesTo($check)) {
                return true;
            }
        }
        return false;
    }

    /**
     * the same permission without the paths through the given group / role: the effect of a membership
     */
    public function without(Tinebase_Acl_Provenance_Subject $membership): self
    {
        $result = new self($this->subject, $this->object, $this->permission);
        $result->conditions = $this->conditions;
        $result->paths = array_values(array_filter(
            $this->paths,
            fn (Tinebase_Acl_Provenance_Path $path) => !$path->contains($membership)
        ));
        return $result;
    }

    /**
     * key of object and permission, e.g. to merge or compare the results of several providers
     */
    public function getKey(): string
    {
        return $this->object['type'] . ':' . $this->object['id'] . ':' . $this->permission['kind'] . ':'
            . $this->permission['name'];
    }

    public function toArray(): array
    {
        return [
            'subject'    => $this->subject->toArray(),
            'object'     => $this->object,
            'permission' => $this->permission,
            'granted'    => $this->isGranted(),
            'paths'      => array_map(fn (Tinebase_Acl_Provenance_Path $path) => $path->toArray(), $this->paths),
            'conditions' => $this->conditions,
        ];
    }
}
