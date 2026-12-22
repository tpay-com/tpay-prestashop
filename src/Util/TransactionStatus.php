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
 * Status of a row of ps_tpay_transaction and the transitions caused by payment notifications.
 * Each transition is applied atomically (UPDATE ... WHERE status IN (from)), so a repeated notification changes nothing.
 */
class TransactionStatus
{
    public const PENDING = 'pending';
    public const SUCCESS = 'success';
    public const ERROR = 'error';
    public const CHARGEBACK = 'chargeback';

    /**
     * Transition for a notification status (tr_status): ['to' => status, 'from' => allowed current statuses],
     * null when the notification does not change the transaction.
     *
     * @return array{to: string, from: string[]}|null
     */
    public static function transitionFor(string $trStatus): ?array
    {
        if ('TRUE' === $trStatus) {
            return ['to' => self::SUCCESS, 'from' => [self::PENDING]];
        }

        // a chargeback of a paid (or never confirmed) payment, processed once
        if ('CHARGEBACK' === $trStatus) {
            return ['to' => self::CHARGEBACK, 'from' => [self::PENDING, self::SUCCESS]];
        }

        return null;
    }

    /** Only a payment (TRUE) books the payment and sets the paid status of the orders. */
    public static function confirmsPayment(string $trStatus): bool
    {
        return 'TRUE' === $trStatus;
    }
}
