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
 * Identifier of a saved card (tpay_credit_card.card_hash): HMAC (key: _COOKIE_KEY_) of customer, vendor and last 4 digits.
 */
class CardFingerprint
{
    public const PREFIX = 'h2:';

    public static function compute(int $userId, string $cardVendor, string $shortCode, string $key): string
    {
        if ('' === $key) {
            throw new \InvalidArgumentException('Card fingerprint: empty key');
        }

        return self::PREFIX . hash_hmac('sha256', $userId . '|' . strtolower($cardVendor) . '|' . $shortCode, $key);
    }

    public static function forShop(int $userId, string $cardVendor, string $shortCode): string
    {
        return self::compute($userId, $cardVendor, $shortCode, (string) _COOKIE_KEY_);
    }
}
