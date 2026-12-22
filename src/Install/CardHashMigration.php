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

use Tpay\Util\CardFingerprint;

/**
 * Rewrites stored card identifiers to the CardFingerprint format. Idempotent.
 */
class CardHashMigration
{
    /**
     * @return int number of rewritten rows
     *
     * @throws \PrestaShopDatabaseException
     */
    public static function run(): int
    {
        $db = \Db::getInstance();
        $table = _DB_PREFIX_ . 'tpay_credit_card';
        $rows = $db->executeS('SELECT `id`, `user_id`, `card_vendor`, `card_shortcode`, `card_hash` FROM `' . $table . '`');
        $changed = 0;

        foreach (is_array($rows) ? $rows : [] as $row) {
            $hash = CardFingerprint::forShop(
                (int) $row['user_id'],
                (string) $row['card_vendor'],
                (string) $row['card_shortcode']
            );

            if ($hash === (string) $row['card_hash']) {
                continue;
            }

            if ($db->update('tpay_credit_card', ['card_hash' => pSQL($hash)], '`id` = ' . (int) $row['id'])) {
                ++$changed;
            }
        }

        return $changed;
    }
}
