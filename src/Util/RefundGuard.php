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
 * Refund form in the back office: POST + token bound to the order and employee (HMAC-SHA256, _COOKIE_KEY_).
 */
class RefundGuard
{
    /** Name of the hidden form field carrying the token */
    public const TOKEN_FIELD = 'tpay_refund_token';

    /**
     * @throws \LogicException when no signing secret is available
     */
    public static function createToken(int $orderId, int $employeeId, ?string $secret = null): string
    {
        $secret = null === $secret ? self::getShopSecret() : $secret;

        if ('' === $secret) {
            throw new \LogicException('Missing secret for the refund token');
        }

        return hash_hmac('sha256', 'tpay|refund|' . $orderId . '|' . $employeeId, $secret);
    }

    /**
     * @param mixed $token value taken from the request
     */
    public static function isTokenValid(int $orderId, int $employeeId, $token, ?string $secret = null): bool
    {
        if (!is_string($token) || 1 !== preg_match('/^[0-9a-f]{64}$/D', $token) || $orderId <= 0 || $employeeId <= 0) {
            return false;
        }

        $secret = null === $secret ? self::getShopSecret() : $secret;
        if ('' === $secret) {
            return false;
        }

        return hash_equals(self::createToken($orderId, $employeeId, $secret), $token);
    }

    /**
     * Pure decision (unit tested): may the refund submitted with this request be executed?
     */
    public static function isRefundAllowed(string $requestMethod, bool $tokenValid, bool $employeeCanEditOrders): bool
    {
        return 'POST' === strtoupper($requestMethod) && $tokenValid && $employeeCanEditOrders;
    }

    /**
     * Generates a one-time CSRF token ("<32-hex-nonce>.<64-hex-hmac>") bound to order, employee and fresh random nonce.
     *
     * @throws \LogicException when no signing secret is available
     */
    public static function createNonceToken(int $orderId, int $employeeId, ?string $secret = null, ?string $nonce = null): string
    {
        $secret = null === $secret ? self::getShopSecret() : $secret;
        if ('' === $secret) {
            throw new \LogicException('Missing secret for the refund token');
        }

        if (null === $nonce) {
            $nonce = bin2hex(random_bytes(16));
        } elseif (1 !== preg_match('/^[0-9a-f]{32}$/D', $nonce)) {
            throw new \InvalidArgumentException('Invalid refund token nonce');
        }

        $mac = hash_hmac('sha256', 'tpay|refund|' . $orderId . '|' . $employeeId . '|' . $nonce, $secret);

        return $nonce . '.' . $mac;
    }

    /**
     * Validates a one-time refund token and atomically consumes its nonce so replays/F5 resubmissions are rejected.
     *
     * @param mixed $token
     */
    public static function verifyAndConsumeNonceToken(int $orderId, int $employeeId, $token, ?callable $consumeNonce = null, ?string $secret = null): bool
    {
        if (!is_string($token) || $orderId <= 0 || $employeeId <= 0) {
            return false;
        }

        if (1 !== preg_match('/^([0-9a-f]{32})\.([0-9a-f]{64})$/D', $token, $matches)) {
            return false;
        }

        $secret = null === $secret ? self::getShopSecret() : $secret;
        if ('' === $secret) {
            return false;
        }

        $nonce = $matches[1];
        $mac = $matches[2];
        $expectedMac = hash_hmac('sha256', 'tpay|refund|' . $orderId . '|' . $employeeId . '|' . $nonce, $secret);

        if (!hash_equals($expectedMac, $mac)) {
            return false;
        }

        if (null !== $consumeNonce) {
            return (bool) $consumeNonce($nonce);
        }

        return Cache::add('refund_nonce_' . $orderId . '_' . $nonce, '1', 86400);
    }

    private static function getShopSecret(): string
    {
        return defined('_COOKIE_KEY_') ? (string) constant('_COOKIE_KEY_') : '';
    }
}
