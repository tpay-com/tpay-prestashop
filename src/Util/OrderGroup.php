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

namespace Tpay\Util;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Orders created from one cart (same reference and id_cart), paid with one Tpay transaction.
 */
class OrderGroup
{
    /**
     * Pure part: summary of the rows of a group (ps_orders: id_order, total_paid_tax_incl, total_paid_real).
     * Returns null when the group is empty, an id is repeated or an amount is invalid (fail-closed).
     *
     * @param array<int, array<string, mixed>> $rows
     *
     * @return array{order_ids: int[], total: string, paid: string, total_grosze: int, paid_grosze: int, last_order_id: int}|null
     */
    public static function summarize(array $rows): ?array
    {
        $ids = [];
        $total = 0;
        $paid = 0;

        foreach ($rows as $row) {
            $id = (int) ($row['id_order'] ?? 0);
            $orderTotal = Amount::toGrosze(self::decimal($row['total_paid_tax_incl'] ?? null), true);
            $orderPaid = Amount::toGrosze(self::decimal($row['total_paid_real'] ?? '0'), true);

            if ($id <= 0 || null === $orderTotal || null === $orderPaid || in_array($id, $ids, true)) {
                return null;
            }

            $ids[] = $id;
            $total += $orderTotal;
            $paid += $orderPaid;
        }

        if ([] === $ids) {
            return null;
        }

        sort($ids);

        return [
            'order_ids' => $ids,
            'total' => self::format($total),
            'paid' => self::format($paid),
            'total_grosze' => $total,
            'paid_grosze' => $paid,
            'last_order_id' => (int) end($ids),
        ];
    }

    public static function format(int $grosze): string
    {
        return sprintf('%d.%02d', intdiv($grosze, 100), $grosze % 100);
    }

    /**
     * Orders created together with the given one (same reference and cart), ascending ids.
     *
     * @return array{order_ids: int[], total: string, paid: string, total_grosze: int, paid_grosze: int, last_order_id: int}
     *
     * @throws \PrestaShopDatabaseException
     * @throws \UnexpectedValueException when the order is not saved or its amounts are invalid
     */
    public static function load(\Order $order): array
    {
        if (!$order->id || '' === (string) $order->reference) {
            throw new \UnexpectedValueException('Order group: order not loaded');
        }

        $rows = \Db::getInstance()->executeS(
            'SELECT `id_order`, `total_paid_tax_incl`, `total_paid_real` FROM `' . _DB_PREFIX_ . 'orders`'
            . ' WHERE `reference` = \'' . pSQL((string) $order->reference) . '\' AND `id_cart` = ' . (int) $order->id_cart
            . ' ORDER BY `id_order` ASC'
        );

        $group = self::summarize(is_array($rows) ? $rows : []);

        if (null === $group || !in_array((int) $order->id, $group['order_ids'], true)) {
            throw new \UnexpectedValueException('Order group: invalid orders of reference ' . $order->reference);
        }

        return $group;
    }

    /**
     * @param mixed $value
     *
     * @return mixed
     */
    private static function decimal($value)
    {
        return is_float($value) ? sprintf('%.6F', $value) : $value;
    }
}
