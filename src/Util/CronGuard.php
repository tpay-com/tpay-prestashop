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
 * Authenticates HTTP calls to the front auto-cancel cron controller using an HMAC-SHA256 token bound to the shop.
 */
class CronGuard
{
    public const TOKEN_PARAM = 'token';

    public static function createToken(int $shopId, ?string $secret = null): string
    {
        $secret = null === $secret ? self::getShopSecret() : $secret;
        if ('' === $secret) {
            throw new \LogicException('Missing secret for the cron token');
        }

        return hash_hmac('sha256', 'tpay|cron|' . $shopId, $secret);
    }

    /**
     * @param mixed $token
     */
    public static function isTokenValid(int $shopId, $token, ?string $secret = null): bool
    {
        if (!is_string($token) || 1 !== preg_match('/^[0-9a-f]{64}$/D', $token) || $shopId < 0) {
            return false;
        }

        $secret = null === $secret ? self::getShopSecret() : $secret;
        if ('' === $secret) {
            return false;
        }

        return hash_equals(self::createToken($shopId, $secret), $token);
    }

    private static function getShopSecret(): string
    {
        return defined('_COOKIE_KEY_') ? (string) constant('_COOKIE_KEY_') : '';
    }
}
