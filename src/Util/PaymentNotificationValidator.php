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
 * Business validation of a JWS-verified BasicPayment notification against the order.
 *
 * Tpay no longer supports overpayments / underpayments: the notification is accepted only when
 *  - tr_error is exactly "none",
 *  - the notification currency is equal to the order currency (ISO code); tr_currency is optional in the
 *    Tpay notification (https://docs-api.tpay.com/en/webhooks/), a missing or empty tr_currency means PLN,
 *  - tr_amount AND tr_paid are both exactly equal to the order amount, compared in integer grosze.
 * Anything else is rejected (fail-closed).
 */
class PaymentNotificationValidator
{
    public const ERROR_TR_ERROR = 'tr_error';
    public const ERROR_CURRENCY_MISSING = 'currency_missing';
    public const ERROR_CURRENCY_MISMATCH = 'currency_mismatch';
    /** Currency assumed when the notification has no (or an empty) tr_currency field. */
    public const DEFAULT_CURRENCY = 'PLN';
    public const ERROR_ORDER_AMOUNT_INVALID = 'order_amount_invalid';
    public const ERROR_AMOUNT_INVALID = 'amount_invalid';
    public const ERROR_AMOUNT_MISMATCH = 'amount_mismatch';
    public const ERROR_PAID_INVALID = 'paid_invalid';
    public const ERROR_PAID_MISMATCH = 'paid_mismatch';

    /**
     * @param mixed $trError
     * @param mixed $trAmount
     * @param mixed $trPaid
     * @param mixed $trCurrency
     * @param mixed $orderTotal amount to be paid (total of the order group, see OrderGroup; decimal string)
     *
     * @return string|null null when the notification may be accepted, otherwise one of the ERROR_* codes
     *                     (ERROR_CURRENCY_MISSING: no tr_currency, i.e. PLN, for an order in another currency)
     */
    public static function validate($trError, $trAmount, $trPaid, $trCurrency, $orderTotal, string $orderCurrencyIso): ?string
    {
        if (!self::isNoError($trError)) {
            return self::ERROR_TR_ERROR;
        }

        $orderCurrency = strtoupper(trim($orderCurrencyIso));

        if (null === $trCurrency || (is_string($trCurrency) && '' === trim($trCurrency))) {
            // tr_currency is optional in the Tpay notification: its absence means PLN.
            if (self::DEFAULT_CURRENCY !== $orderCurrency) {
                return self::ERROR_CURRENCY_MISSING;
            }
        } elseif (!is_string($trCurrency) || '' === $orderCurrency || strtoupper(trim($trCurrency)) !== $orderCurrency) {
            return self::ERROR_CURRENCY_MISMATCH;
        }

        $orderGrosze = Amount::toGrosze($orderTotal, true);
        if (null === $orderGrosze) {
            return self::ERROR_ORDER_AMOUNT_INVALID;
        }

        $amountGrosze = Amount::toGrosze($trAmount);
        if (null === $amountGrosze) {
            return self::ERROR_AMOUNT_INVALID;
        }
        if ($amountGrosze !== $orderGrosze) {
            return self::ERROR_AMOUNT_MISMATCH;
        }

        $paidGrosze = Amount::toGrosze($trPaid);
        if (null === $paidGrosze) {
            return self::ERROR_PAID_INVALID;
        }
        if ($paidGrosze !== $orderGrosze) {
            return self::ERROR_PAID_MISMATCH;
        }

        return null;
    }

    /** @param mixed $trError */
    public static function isNoError($trError): bool
    {
        return 'none' === $trError;
    }
}
