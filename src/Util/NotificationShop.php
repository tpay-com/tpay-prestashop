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
 * Multistore: a payment notification is verified and processed with the configuration of the shop of its order
 * (found by tr_crc).
 */
class NotificationShop
{
    /**
     * tr_crc of a payment notification read from the raw body (JSON object or application/x-www-form-urlencoded),
     * null when there is none.
     */
    public static function extractCrc(string $rawBody): ?string
    {
        $data = self::decode($rawBody);
        $crc = $data['tr_crc'] ?? null;

        if (!is_string($crc) && !is_int($crc)) {
            return null;
        }

        $crc = trim((string) $crc);

        return '' === $crc || strlen($crc) > 128 ? null : $crc;
    }

    /**
     * Alias value of a BLIK alias notification (event ALIAS_*, msg_value.value) read from the raw body,
     * null when there is none.
     */
    public static function extractBlikAlias(string $rawBody): ?string
    {
        $data = self::decode($rawBody);
        $event = $data['event'] ?? null;
        $alias = $data['msg_value']['value'] ?? null;

        if (!is_string($event) || 0 !== strpos($event, 'ALIAS_') || !is_string($alias)) {
            return null;
        }

        $alias = trim($alias);

        return '' === $alias || strlen($alias) > 128 ? null : $alias;
    }

    public static function isSameShop(int $orderShopId, int $contextShopId): bool
    {
        return $orderShopId > 0 && $orderShopId === $contextShopId;
    }

    /** Body as JSON object or application/x-www-form-urlencoded (empty array for an empty or too long body). */
    private static function decode(string $rawBody): array
    {
        $rawBody = trim($rawBody);

        if ('' === $rawBody || strlen($rawBody) > 65536) {
            return [];
        }

        $data = json_decode($rawBody, true);

        if (!is_array($data)) {
            $data = [];
            parse_str($rawBody, $data);
        }

        return $data;
    }
}
