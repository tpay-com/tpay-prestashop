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
 * BLIK One-Click alias of the module: "user_<customer id>_<random>" (see chargeBlik::getBlikAlias()).
 */
class BlikAlias
{
    private const PATTERN = '/^user_([1-9][0-9]{0,9})_[A-Za-z0-9]{1,64}$/D';

    /** Customer id of a valid alias of the module, null for any other value. */
    public static function customerId($alias): ?int
    {
        if (!is_string($alias) || 1 !== preg_match(self::PATTERN, $alias, $matches)) {
            return null;
        }

        $customerId = (int) $matches[1];

        return $customerId > 0 && $customerId <= 2147483647 ? $customerId : null;
    }

    /**
     * Expiration date of the alias from ALIAS_REGISTER ("Y-m-d H:i:s", Polish time) is in the past.
     * An empty or unknown format is not treated as expired.
     */
    public static function isExpired($expirationDate, ?int $now = null): bool
    {
        if (!is_string($expirationDate) || '' === trim($expirationDate)) {
            return false;
        }

        $date = \DateTime::createFromFormat('!Y-m-d H:i:s', trim($expirationDate), new \DateTimeZone('Europe/Warsaw'));

        if (false === $date) {
            return false;
        }

        return $date->getTimestamp() < (null === $now ? time() : $now);
    }
}
