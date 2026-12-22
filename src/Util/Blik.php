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
 * BLIK Level 0 input validation and status evaluation.
 */
class Blik
{
    /** Status returned to the browser: payment accepted */
    public const STATUS_CORRECT = 'correct';

    /** Status returned to the browser: still waiting for the acceptance in the banking app (poll again) */
    public const STATUS_PENDING = 'pending';

    /** Status returned to the browser: the attempt failed (rejected, expired, timeout...) */
    public const STATUS_FAILED = 'failed';

    /** Upper bound of the attempt counter sent by the browser */
    public const MAX_ATTEMPTS = 10;

    /**
     * Returns the BLIK code as exactly 6 digits, or null for anything else.
     *
     * @param mixed $code value taken from the request
     */
    public static function normalizeCode($code): ?string
    {
        if (!is_string($code) || 1 !== preg_match('/^\d{6}$/D', $code)) {
            return null;
        }

        return $code;
    }

    /**
     * Attempt counter sent by the browser: integer 0..MAX_ATTEMPTS (NaN, negative or garbage -> 0).
     *
     * @param mixed $counter value taken from the request
     */
    public static function normalizeAttemptCounter($counter): int
    {
        if (is_int($counter)) {
            $value = $counter;
        } elseif (is_string($counter) && 1 === preg_match('/^\d{1,3}$/D', $counter)) {
            $value = (int) $counter;
        } else {
            return 0;
        }

        return max(0, min(self::MAX_ATTEMPTS, $value));
    }

    /**
     * Single evaluation of a transaction returned by GET /transactions/{id} - no waiting on the server side,
     * the browser polls again while the result is STATUS_PENDING.
     *
     * @param mixed $transaction API response
     */
    public static function evaluate($transaction, int $attemptCounter = 0): string
    {
        if (!is_array($transaction) || !isset($transaction['status']) || !is_string($transaction['status'])) {
            return self::STATUS_FAILED;
        }

        if ('correct' === $transaction['status']) {
            return self::STATUS_CORRECT;
        }

        // same rule as the former server-side loop: any other status keeps waiting until an attempt error appears

        $errors = 0;
        $attempts = $transaction['payments']['attempts'] ?? [];

        if (is_array($attempts)) {
            foreach ($attempts as $attempt) {
                if (is_array($attempt) && '' !== (string) ($attempt['paymentErrorCode'] ?? '')) {
                    ++$errors;
                }
            }
        }

        return $errors > $attemptCounter ? self::STATUS_FAILED : self::STATUS_PENDING;
    }
}
