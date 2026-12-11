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
 * an account that gets permissions: a user, a group, a role or anyone
 *
 * @package     Tinebase
 * @subpackage  Acl
 */
class Tinebase_Acl_Provenance_Subject
{
    public const TYPE_USER = Tinebase_Acl_Rights::ACCOUNT_TYPE_USER;
    public const TYPE_GROUP = Tinebase_Acl_Rights::ACCOUNT_TYPE_GROUP;
    public const TYPE_ROLE = Tinebase_Acl_Rights::ACCOUNT_TYPE_ROLE;
    public const TYPE_ANYONE = Tinebase_Acl_Rights::ACCOUNT_TYPE_ANYONE;

    public function __construct(
        public readonly string $type,
        public readonly string $id,
        public readonly ?string $name = null
    ) {
        if (!in_array($type, [self::TYPE_USER, self::TYPE_GROUP, self::TYPE_ROLE, self::TYPE_ANYONE], true)) {
            throw new Tinebase_Exception_InvalidArgument('invalid subject type: ' . $type);
        }
    }

    public static function user(string|Tinebase_Model_User $user): self
    {
        return new self(
            self::TYPE_USER,
            Tinebase_Model_User::convertUserIdToInt($user),
            $user instanceof Tinebase_Model_User ? $user->accountDisplayName : null
        );
    }

    public static function group(string|Tinebase_Model_Group $group): self
    {
        return new self(
            self::TYPE_GROUP,
            (string)Tinebase_Model_Group::convertGroupIdToInt($group),
            $group instanceof Tinebase_Model_Group ? $group->name : null
        );
    }

    public static function role(string|Tinebase_Model_Role $role): self
    {
        return new self(
            self::TYPE_ROLE,
            $role instanceof Tinebase_Model_Role ? $role->getId() : $role,
            $role instanceof Tinebase_Model_Role ? $role->name : null
        );
    }

    public static function anyone(): self
    {
        return new self(self::TYPE_ANYONE, '0');
    }

    public function equals(self $other): bool
    {
        return $this->type === $other->type && $this->id === $other->id;
    }

    public function toArray(): array
    {
        return ['type' => $this->type, 'id' => $this->id, 'name' => $this->name];
    }
}
