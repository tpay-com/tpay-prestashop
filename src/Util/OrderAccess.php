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
 * Access to customer-facing order actions (return pages, BLIK retry, transfer fallback): an order of this module
 * and the logged-in owner, or an HMAC signature (key: _COOKIE_KEY_) for this order and purpose.
 */
class OrderAccess
{
    /** Return URLs (payerUrls success/error, BLIK backUrl, retry link) */
    public const PURPOSE_RETURN = 'return';

    /** BLIK retry / transfer fallback actions sent from the thank-you page */
    public const PURPOSE_BLIK_RETRY = 'blik_retry';

    /** Name of the request parameter carrying the signature */
    public const SIGNATURE_PARAM = 'tpay_sig';

    /**
     * @throws \LogicException when no signing secret is available
     */
    public static function sign(string $purpose, int $orderId, int $cartId, ?string $secret = null): string
    {
        $secret = null === $secret ? self::getShopSecret() : $secret;

        if ('' === $secret) {
            throw new \LogicException('Missing secret for order access signature');
        }

        return hash_hmac('sha256', self::buildMessage($purpose, $orderId, $cartId), $secret);
    }

    /**
     * Query parameters identifying an order in a customer return URL (confirmation, ordererror, blik).
     *
     * @return array{order_id: int, tpay_sig: string}
     */
    public static function signedReturnParams(int $orderId, int $cartId): array
    {
        return [
            'order_id' => $orderId,
            self::SIGNATURE_PARAM => self::sign(self::PURPOSE_RETURN, $orderId, $cartId),
        ];
    }

    /**
     * @param mixed $signature value taken from the request
     */
    public static function verifySignature(string $purpose, int $orderId, int $cartId, $signature, ?string $secret = null): bool
    {
        if (!is_string($signature) || 1 !== preg_match('/^[0-9a-f]{64}$/D', $signature) || $orderId <= 0 || $cartId <= 0) {
            return false;
        }

        $secret = null === $secret ? self::getShopSecret() : $secret;
        if ('' === $secret) {
            return false;
        }

        return hash_equals(self::sign($purpose, $orderId, $cartId, $secret), $signature);
    }

    /**
     * Pure access decision (unit tested).
     */
    public static function isAllowed(bool $orderLoaded, string $orderModule, string $moduleName, int $orderCustomerId, int $sessionCustomerId, bool $signatureValid): bool
    {
        if (!$orderLoaded || '' === $moduleName || $orderModule !== $moduleName || $orderCustomerId <= 0) {
            return false;
        }

        if ($signatureValid) {
            return true;
        }

        return $sessionCustomerId > 0 && $sessionCustomerId === $orderCustomerId;
    }

    /**
     * @param mixed $signature value taken from the request (or null when there is none)
     */
    public static function canAccessOrder(\Order $order, \Context $context, string $moduleName, string $purpose, $signature): bool
    {
        $loaded = \Validate::isLoadedObject($order);

        return self::isAllowed(
            $loaded,
            (string) $order->module,
            $moduleName,
            (int) $order->id_customer,
            self::getSessionCustomerId($context),
            $loaded && self::verifySignature($purpose, (int) $order->id, (int) $order->id_cart, $signature)
        );
    }

    /**
     * Id of the customer (also guest) logged in the current session, 0 for anonymous visitors.
     */
    public static function getSessionCustomerId(\Context $context): int
    {
        $customer = $context->customer;

        if (!$customer instanceof \Customer || !\Validate::isLoadedObject($customer) || !$customer->isLogged(true)) {
            return 0;
        }

        return (int) $customer->id;
    }

    private static function buildMessage(string $purpose, int $orderId, int $cartId): string
    {
        return 'tpay|' . $purpose . '|' . $orderId . '|' . $cartId;
    }

    private static function getShopSecret(): string
    {
        return defined('_COOKIE_KEY_') ? (string) constant('_COOKIE_KEY_') : '';
    }
}
