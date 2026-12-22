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
 * Validation of the saved card data sent by the card form.
 */
class CardVendor
{
    public const UNKNOWN = 'unknown';

    /** Card types reported by views/js/jquery.payment.js ($.payment.cardType) */
    public const ALLOWED = [
        'visa',
        'mastercard',
        'maestro',
        'amex',
        'dinersclub',
        'discover',
        'unionpay',
        'jcb',
        'dankort',
        'forbrugsforeningen',
    ];

    /**
     * Card vendor from the allow-list (lower case) or "unknown".
     *
     * @param mixed $vendor value taken from the request
     */
    public static function normalize($vendor): string
    {
        if (!is_string($vendor)) {
            return self::UNKNOWN;
        }

        $vendor = strtolower(trim($vendor));

        return in_array($vendor, self::ALLOWED, true) ? $vendor : self::UNKNOWN;
    }

    /**
     * Last 4 digits of the card number, or null when the value is not exactly 4 digits.
     *
     * @param mixed $shortCode value taken from the request
     */
    public static function normalizeShortCode($shortCode): ?string
    {
        if (!is_string($shortCode) || 1 !== preg_match('/^\d{4}$/D', trim($shortCode))) {
            return null;
        }

        return trim($shortCode);
    }
}
