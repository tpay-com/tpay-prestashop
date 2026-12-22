<?php
/**
 * @author Krajowy Integrator Płatności S.A.
 * @copyright Krajowy Integrator Płatności S.A.
 * @license MIT
 *
 * Copyright (c) 2026 Krajowy Integrator Płatności S.A.
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software and associated documentation files (the "Software"), to deal
 * in the Software without restriction, including without limitation the rights
 * to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 * copies of the Software, and to permit persons to whom the Software is
 * furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in all
 * copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 * AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 * LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
 * OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN THE
 * SOFTWARE.
 */

declare(strict_types=1);

namespace Tpay\Install;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Idempotent schema changes (upgrade 2.0.0 and install over existing tables):
 *  - UNIQUE(crc) in tpay_transaction; existing duplicates are resolved first, so the migration does not fail on them,
 *  - `active` column in tpay_blik (an unregistered alias is kept, a repeated registration is ignored).
 */
class SchemaMigration
{
    public const CRC_INDEX = 'tpay_transaction_crc';

    /** Indexed prefix of crc (utf8mb4 fits the 767-byte index limit of older MySQL versions) */
    public const CRC_INDEX_LENGTH = 191;

    /** Status priority of the row that keeps the crc (the paid transaction first) */
    private const STATUS_PRIORITY = ['success' => 4, 'chargeback' => 3, 'error' => 2, 'pending' => 1];

    /**
     * @throws \PrestaShopDatabaseException
     */
    public static function run(): bool
    {
        $result = self::addBlikActiveColumn();

        return self::addCrcUniqueIndex() && $result;
    }

    /**
     * Pure part: id of the row that keeps the crc among rows with the same crc
     * (best status, then the newest row - the last transaction of the order).
     *
     * @param array<int, array<string, mixed>> $rows rows with `id` and `status`
     */
    public static function pickCanonicalRow(array $rows): int
    {
        $bestId = 0;
        $bestPriority = -1;

        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            $priority = self::STATUS_PRIORITY[(string) ($row['status'] ?? '')] ?? 0;

            if ($priority > $bestPriority || ($priority === $bestPriority && $id > $bestId)) {
                $bestId = $id;
                $bestPriority = $priority;
            }
        }

        return $bestId;
    }

    /**
     * Pure part: crc of a duplicate row - unique, never equal to a crc sent to Tpay, the original value stays readable.
     */
    public static function duplicateCrc(string $crc, int $id): string
    {
        return substr($crc, 0, 150) . '#dup' . $id;
    }

    /**
     * @throws \PrestaShopDatabaseException
     */
    private static function addCrcUniqueIndex(): bool
    {
        $db = \Db::getInstance();
        $table = _DB_PREFIX_ . 'tpay_transaction';

        if (self::hasIndex($table, self::CRC_INDEX)) {
            return true;
        }

        // a duplicate may be saved between the clean-up and ALTER: one more attempt
        for ($attempt = 0; $attempt < 2; ++$attempt) {
            self::resolveDuplicateCrc($table);

            if (self::execute('ALTER TABLE `' . $table . '` ADD UNIQUE KEY `' . self::CRC_INDEX . '` (`crc`(' . self::CRC_INDEX_LENGTH . '))')) {
                return true;
            }
        }

        \PrestaShopLogger::addLog('Tpay: UNIQUE(crc) not added to ' . $table . ': ' . $db->getMsgError(), 3);

        return false;
    }

    /**
     * Keeps the crc on one row of each group of duplicates (see pickCanonicalRow()), the other rows get
     * duplicateCrc() - they stay in the table (order history), but are no longer found by the crc of notifications.
     *
     * @throws \PrestaShopDatabaseException
     */
    private static function resolveDuplicateCrc(string $table): int
    {
        $db = \Db::getInstance();
        $length = self::CRC_INDEX_LENGTH;
        $groups = $db->executeS(
            'SELECT LEFT(`crc`, ' . $length . ') AS `crc_key` FROM `' . $table . '` WHERE `crc` IS NOT NULL'
            . ' GROUP BY LEFT(`crc`, ' . $length . ') HAVING COUNT(*) > 1'
        );
        $changed = 0;

        foreach (is_array($groups) ? $groups : [] as $group) {
            $rows = $db->executeS(
                'SELECT `id`, `crc`, `status` FROM `' . $table . '`'
                . ' WHERE LEFT(`crc`, ' . $length . ') = \'' . pSQL((string) $group['crc_key']) . '\''
            );
            $rows = is_array($rows) ? $rows : [];
            $keepId = self::pickCanonicalRow($rows);

            foreach ($rows as $row) {
                if ((int) $row['id'] === $keepId) {
                    continue;
                }

                $db->update(
                    'tpay_transaction',
                    ['crc' => pSQL(self::duplicateCrc((string) $row['crc'], (int) $row['id']))],
                    '`id` = ' . (int) $row['id']
                );
                ++$changed;
            }
        }

        if ($changed > 0) {
            \PrestaShopLogger::addLog(sprintf('Tpay: %d duplicate crc rows renamed before adding UNIQUE(crc)', $changed), 2);
        }

        return $changed;
    }

    /**
     * @throws \PrestaShopDatabaseException
     */
    private static function addBlikActiveColumn(): bool
    {
        $db = \Db::getInstance();
        $table = _DB_PREFIX_ . 'tpay_blik';
        $columns = $db->executeS('SHOW COLUMNS FROM `' . $table . '` LIKE \'active\'');

        if (is_array($columns) && [] !== $columns) {
            return true;
        }

        if (self::execute('ALTER TABLE `' . $table . '` ADD COLUMN `active` TINYINT(1) NOT NULL DEFAULT 1')) {
            return true;
        }

        \PrestaShopLogger::addLog('Tpay: column active not added to ' . $table . ': ' . $db->getMsgError(), 3);

        return false;
    }

    /** DDL statement; an error (also an exception in debug mode) is false */
    private static function execute(string $sql): bool
    {
        try {
            return (bool) \Db::getInstance()->execute($sql);
        } catch (\Exception $e) {
            \PrestaShopLogger::addLog('Tpay: ' . $e->getMessage(), 3);

            return false;
        }
    }

    /**
     * @throws \PrestaShopDatabaseException
     */
    private static function hasIndex(string $table, string $index): bool
    {
        $rows = \Db::getInstance()->executeS('SHOW INDEX FROM `' . $table . '` WHERE `Key_name` = \'' . pSQL($index) . '\'');

        return is_array($rows) && [] !== $rows;
    }
}
