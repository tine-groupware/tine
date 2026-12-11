<?php declare(strict_types=1);

/**
 * Tine 2.0
 *
 * @package     Tinebase
 * @subpackage  User
 * @license     http://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @copyright   Copyright (c) 2021 Metaways Infosystems GmbH (http://www.metaways.de)
 * @author      Paul Mehrer <p.mehrer@metaways.de>
 */

/**
 * User Password Policies class
 *
 * @package     Tinebase
 * @subpackage  User
 */
class Tinebase_User_PasswordPolicy
{
    /**
     * letters for readable passwords - without the easily confused i, l and o
     */
    public const READABLE_LETTERS = 'abcdefghjkmnpqrstuvwxyz';

    /**
     * digits for readable passwords - without the easily confused 0 and 1
     */
    public const READABLE_DIGITS = '23456789';

    public const READABLE_GROUP_LENGTH = 5;
    public const READABLE_MIN_GROUPS = 3;
    public const READABLE_SEPARATOR = '-';

    /**
     * fallbacks for empty values of the user password policy
     * NOTE: keep in sync with POLICY_FALLBACKS of Tinebase/js/util/passwordGenerator.js
     */
    public const GENERATOR_POLICY_FALLBACKS = [
        Tinebase_Config::PASSWORD_POLICY_MIN_LENGTH             => 16,
        Tinebase_Config::PASSWORD_POLICY_MIN_WORD_CHARS         => 5,
        Tinebase_Config::PASSWORD_POLICY_MIN_UPPERCASE_CHARS    => 1,
        Tinebase_Config::PASSWORD_POLICY_MIN_SPECIAL_CHARS      => 1,
        Tinebase_Config::PASSWORD_POLICY_MIN_NUMBERS            => 0,
    ];

    /**
     * generates a password a person reads (e.g. handed out by an admin): easy to read if configured
     * (Tinebase_Config::USER_PASSWORD_GENERATOR_READABLE)
     *
     * @param array $policies overwrites the values of the user password policy config
     * @return string
     */
    public static function generateUserPassword(array $policies = []): string
    {
        return static::generatePolicyConformPassword($policies, (bool) Tinebase_Config::getInstance()
            ->{Tinebase_Config::USER_PASSWORD_GENERATOR_READABLE});
    }

    /**
     * generates a random password that fulfills the user password policy
     *
     * @param array $policies overwrites the values of the user password policy config
     * @param bool $readable easy to read pattern like "Adgrg-hfner-hndf7" - only for passwords people read,
     *                       see generateUserPassword()
     * @return string
     */
    public static function generatePolicyConformPassword(array $policies = [], bool $readable = false): string
    {
        $policies = static::_resolveGeneratorPolicies($policies);
        if ($readable) {
            return static::_generateReadablePassword($policies);
        }

        $chars = [];
        static::_addChars($chars, 65, 90, $policies[Tinebase_Config::PASSWORD_POLICY_MIN_UPPERCASE_CHARS]);
        static::_addChars($chars, 33, 46, $policies[Tinebase_Config::PASSWORD_POLICY_MIN_SPECIAL_CHARS]);
        static::_addChars($chars, 48, 57, $policies[Tinebase_Config::PASSWORD_POLICY_MIN_NUMBERS]);

        $length = $policies[Tinebase_Config::PASSWORD_POLICY_MIN_WORD_CHARS]
            + $policies[Tinebase_Config::PASSWORD_POLICY_MIN_UPPERCASE_CHARS]
            + $policies[Tinebase_Config::PASSWORD_POLICY_MIN_SPECIAL_CHARS]
            + $policies[Tinebase_Config::PASSWORD_POLICY_MIN_NUMBERS];
        if ($length < $policies[Tinebase_Config::PASSWORD_POLICY_MIN_LENGTH]) {
            $policies[Tinebase_Config::PASSWORD_POLICY_MIN_WORD_CHARS] +=
                $policies[Tinebase_Config::PASSWORD_POLICY_MIN_LENGTH] - $length;
        }
        static::_addChars($chars, 97, 122, $policies[Tinebase_Config::PASSWORD_POLICY_MIN_WORD_CHARS]);

        shuffle($chars);
        return implode('', $chars);
    }

    /**
     * fills the policy values missing in $policies from the user password policy config - empty config values
     * by GENERATOR_POLICY_FALLBACKS (also an inactive policy should give strong passwords)
     *
     * @param array $policies
     * @return array<string, int>
     */
    protected static function _resolveGeneratorPolicies(array $policies): array
    {
        $config = Tinebase_Config::getInstance()->{Tinebase_Config::USER_PASSWORD_POLICY};
        $keys = [
            Tinebase_Config::PASSWORD_POLICY_MIN_LENGTH,
            Tinebase_Config::PASSWORD_POLICY_MIN_UPPERCASE_CHARS,
            Tinebase_Config::PASSWORD_POLICY_MIN_SPECIAL_CHARS,
            Tinebase_Config::PASSWORD_POLICY_MIN_NUMBERS,
            Tinebase_Config::PASSWORD_POLICY_MIN_WORD_CHARS,
        ];
        foreach ($keys as $key) {
            if (!array_key_exists($key, $policies)) {
                $policies[$key] = $config->{$key} ?: self::GENERATOR_POLICY_FALLBACKS[$key];
            }
            $policies[$key] = (int) $policies[$key];
        }

        return $policies;
    }

    /**
     * generates an easy to read password like "Adgrg-hfner-hndf7": groups of lowercase letters separated by
     * hyphens (they count as special chars). The policy is fulfilled by capitalising letters from the start of
     * the groups, replacing letters at the end of the groups by digits and adding groups as needed.
     * NOTE: keep in sync with generateReadablePassword() of Tinebase/js/util/passwordGenerator.js
     *
     * @param array<string, int> $policies
     * @return string
     */
    protected static function _generateReadablePassword(array $policies): string
    {
        $minLength = $policies[Tinebase_Config::PASSWORD_POLICY_MIN_LENGTH];
        $minUppercase = $policies[Tinebase_Config::PASSWORD_POLICY_MIN_UPPERCASE_CHARS];
        $minSpecial = $policies[Tinebase_Config::PASSWORD_POLICY_MIN_SPECIAL_CHARS];
        $minNumbers = $policies[Tinebase_Config::PASSWORD_POLICY_MIN_NUMBERS];
        $minWordChars = $policies[Tinebase_Config::PASSWORD_POLICY_MIN_WORD_CHARS];
        $groupLength = self::READABLE_GROUP_LENGTH;

        $groupCount = max(self::READABLE_MIN_GROUPS, $minSpecial + 1);
        while (
            $groupCount * ($groupLength + 1) - 1 < $minLength
            || $groupCount * $groupLength - $minNumbers < max($minWordChars, $minUppercase)
        ) {
            ++$groupCount;
        }

        $groups = [];
        for ($g = 0; $g < $groupCount; ++$g) {
            $groups[$g] = '';
            for ($i = 0; $i < $groupLength; ++$i) {
                $groups[$g] .= static::_randomCharOf(self::READABLE_LETTERS);
            }
        }

        // digits replace the last letters of the groups, starting with the last group
        $used = [];
        for ($k = 0; $k < $minNumbers; ++$k) {
            $g = $groupCount - 1 - ($k % $groupCount);
            $i = $groupLength - 1 - intdiv($k, $groupCount);
            $groups[$g][$i] = static::_randomCharOf(self::READABLE_DIGITS);
            $used[$g][$i] = true;
        }

        // capitalise the first letters of the groups, starting with the first group
        for ($k = 0, $n = 0; $n < $minUppercase; ++$k) {
            $g = $k % $groupCount;
            $i = intdiv($k, $groupCount);
            if (!isset($used[$g][$i])) {
                $groups[$g][$i] = strtoupper($groups[$g][$i]);
                ++$n;
            }
        }

        return implode(self::READABLE_SEPARATOR, $groups);
    }

    protected static function _randomCharOf(string $chars): string
    {
        return $chars[random_int(0, strlen($chars) - 1)];
    }

    protected static function _addChars(array &$array, int $min, int $max, int $count)
    {
        for ($i = 0; $i < $count; ++$i) {
            $array[] = chr(random_int($min, $max));
        }
    }

    /**
     * ensure password policy
     *
     * @param string $password
     * @param Tinebase_Model_FullUser $user
     * @throws Tinebase_Exception_PasswordPolicyViolation
     * @throws Tinebase_Exception_InvalidArgument
     */
    public static function checkPasswordPolicy($password, Tinebase_Model_FullUser $user)
    {
        if (! Tinebase_Config::getInstance()->get(Tinebase_Config::USER_PASSWORD_POLICY)->{Tinebase_Config::PASSWORD_POLICY_ACTIVE}) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                . ' No password policy enabled');
            return;
        }

        if (! is_scalar($password)) {
            throw new Tinebase_Exception_InvalidArgument('Password must be a scalar');
        } else if (! is_string($password)) {
            $password = (string) $password;
        }

        // we don't count underscores as word chars but as special chars (therefore we can't use \w and \W)
        // TODO make word char / special char regexes configurable?
        $policy = array(
            Tinebase_Config::PASSWORD_POLICY_ONLYASCII              => '/[^\x00-\x7F]/',
            Tinebase_Config::PASSWORD_POLICY_MIN_LENGTH             => null,
            Tinebase_Config::PASSWORD_POLICY_MIN_WORD_CHARS         => '/[^a-z]*/i',
            Tinebase_Config::PASSWORD_POLICY_MIN_UPPERCASE_CHARS    => '/[^A-Z]*/',
            Tinebase_Config::PASSWORD_POLICY_MIN_SPECIAL_CHARS      => '/[a-z0-9äüöß]*/i',
            Tinebase_Config::PASSWORD_POLICY_MIN_NUMBERS            => '/[^0-9]*/',
            Tinebase_Config::PASSWORD_POLICY_FORBID_USERNAME        => $user->accountLoginName,
        );

        $failedTests = array();
        foreach ($policy as $key => $regex) {
            $result = static::_testPolicy($password, $key, $regex);
            if ($result !== true) {
                $failedTests[$key] = $result;
            }
        }

        if (! empty($failedTests)) {
            if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                . ' ' . print_r($failedTests, true));

            $translation = Tinebase_Translation::getTranslation();
            $msg = $translation->_('Password failed to match the following policy requirements: ');
            foreach($failedTests as $key => $result) {
                $msg .= "\n- " . $result;
            }

            throw new Tinebase_Exception_PasswordPolicyViolation($msg);
        }
    }

    /**
     * test password policy
     *
     * @param string $password
     * @param string $configKey
     * @param string $regex
     * @return mixed
     */
    protected static function _testPolicy($password, $configKey, $regex = null)
    {
        $result = true;

        $configValue = Tinebase_Config::getInstance()->get(Tinebase_Config::USER_PASSWORD_POLICY)->{$configKey};

        $translation = Tinebase_Translation::getTranslation();
        $configDefinition = Tinebase_Config::getInstance()->getDefinition(Tinebase_Config::USER_PASSWORD_POLICY);
        $description = $translation->translate($configDefinition['content'][$configKey]['description']);
        $description = preg_replace("/\.$/", "", $description);

        switch ($configKey) {
            case Tinebase_Config::PASSWORD_POLICY_ONLYASCII:
                if ($configValue && $regex !== null) {
                    $nonAsciiFound = preg_match($regex, $password, $matches);

                    if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(
                        __METHOD__ . '::' . __LINE__ . ' ' . print_r($matches, true));

                    $result = ($nonAsciiFound) ? $description : true;
                }

                break;

            case Tinebase_Config::PASSWORD_POLICY_FORBID_USERNAME:
                if ($configValue) {
                    if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(
                        __METHOD__ . '::' . __LINE__ . ' Testing if password is part of username "' . $regex . '"');

                    if (! empty($password)) {
                        $result = preg_match('/' . preg_quote($password, '/') . '/i', (string) $regex) ?
                            $description :
                            true;
                    }
                }

                break;

            default:
                // check min length restriction
                $minLength = $configValue;
                if ($minLength > 0) {
                    $reduced = ($regex) ? preg_replace($regex, '', $password) : $password;
                    $charCount = strlen(Tinebase_Helper::mbConvertTo((string)$reduced));
                    if (Tinebase_Core::isLogLevel(Zend_Log::DEBUG)) Tinebase_Core::getLogger()->debug(__METHOD__ . '::' . __LINE__
                        . ' Found ' . $charCount . '/' . $minLength . ' chars for ' . $configKey /*. ': ' . $reduced */);

                    if ($charCount < $minLength) {
                        $result = $description . ': ' . $minLength;
                    }
                }

                break;
        }

        return $result;
    }
}
