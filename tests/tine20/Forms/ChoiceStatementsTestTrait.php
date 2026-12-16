<?php

declare(strict_types=1);

/**
 * tine Groupware
 *
 * @package     Forms
 * @subpackage  Test
 * @license     https://www.gnu.org/licenses/agpl.html AGPL Version 3
 * @author      Tonia Wulff <t.wulff@metaways.de>
 * @copyright   Copyright (c) 2026 Metaways Infosystems GmbH (https://www.metaways.de)
 */

/**
 * the statements on the rows of the choices (book / release, lock) in their order - the order of the row locks
 *
 * needs $this->_ids (key => id of the choice)
 *
 * @package     Forms
 * @subpackage  Test
 */
trait Forms_ChoiceStatementsTestTrait
{
    /**
     * the statements on single choices while $fn runs, in their order: UPDATE (book / release), LOCK (lockPlaces())
     *
     * @return array<int, array{0: string, 1: string}> [UPDATE | LOCK, choice id]
     */
    protected function _getChoiceStatements(callable $fn): array
    {
        $profiler = Tinebase_Core::getDb()->getProfiler();
        $wasEnabled = $profiler->getEnabled();
        $profiler->setEnabled(true);
        $profiler->clear();
        try {
            $fn();
            $table = '`' . SQL_TABLE_PREFIX . Forms_Model_Choice::TABLE_NAME . '`';
            $statements = [];
            foreach ($profiler->getQueryProfiles() ?: [] as $query) {
                $sql = trim($query->getQuery());
                if (!str_contains($sql, $table) || !preg_match("/`id` = '([^']+)'/", $sql, $match)) {
                    continue;
                }
                if (str_starts_with($sql, 'UPDATE')) {
                    $statements[] = ['UPDATE', $match[1]];
                } elseif (str_ends_with($sql, 'FOR UPDATE')) {
                    $statements[] = ['LOCK', $match[1]];
                }
            }
            return $statements;
        } finally {
            $profiler->clear();
            $profiler->setEnabled($wasEnabled);
        }
    }

    /**
     * the statements of the type on the choices, in the order of their ids
     *
     * @param string[] $keys keys of $this->_ids
     * @return array<int, array{0: string, 1: string}>
     */
    protected function _sortedStatements(string $type, array $keys): array
    {
        $ids = array_map(fn($key) => $this->_ids[$key], $keys);
        sort($ids, SORT_STRING);
        return array_map(fn($id) => [$type, $id], $ids);
    }
}
