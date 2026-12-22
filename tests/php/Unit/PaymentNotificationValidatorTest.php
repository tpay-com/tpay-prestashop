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

namespace Tpay\Tests\Unit;

if (!defined('_PS_VERSION_')) {
    exit;
}

use PHPUnit\Framework\TestCase;
use Tpay\Util\PaymentNotificationValidator as V;

/**
 * Exact amount (grosze), tr_error=none, matching currency.
 * tr_currency is optional in the Tpay notification: a missing or empty field means PLN.
 */
class PaymentNotificationValidatorTest extends TestCase
{
    /**
     * @dataProvider provideCases
     *
     * @param mixed $trError
     * @param mixed $trAmount
     * @param mixed $trPaid
     * @param mixed $trCurrency
     */
    public function testValidate(?string $expected, $trError, $trAmount, $trPaid, $trCurrency, string $orderTotal = '19.120000', string $orderCurrency = 'PLN'): void
    {
        $this->assertSame($expected, V::validate($trError, $trAmount, $trPaid, $trCurrency, $orderTotal, $orderCurrency));
    }

    public function provideCases(): iterable
    {
        yield 'exact match' => [null, 'none', '19.12', '19.12', 'PLN'];
        yield 'exact match, lowercase currency, JSON floats' => [null, 'none', 19.12, 19.12, 'pln'];
        yield 'underpayment 1 grosz (tr_paid)' => [V::ERROR_PAID_MISMATCH, 'none', '19.12', '19.11', 'PLN'];
        yield 'overpayment 1 grosz (tr_paid)' => [V::ERROR_PAID_MISMATCH, 'none', '19.12', '19.13', 'PLN'];
        yield 'tr_amount 1 grosz less' => [V::ERROR_AMOUNT_MISMATCH, 'none', '19.11', '19.11', 'PLN'];
        yield 'tr_amount 1 grosz more' => [V::ERROR_AMOUNT_MISMATCH, 'none', '19.13', '19.13', 'PLN'];
        yield 'sub-grosz difference' => [V::ERROR_AMOUNT_INVALID, 'none', '19.121', '19.12', 'PLN'];
        yield 'tr_paid missing' => [V::ERROR_PAID_INVALID, 'none', '19.12', null, 'PLN'];
        yield 'tr_amount missing' => [V::ERROR_AMOUNT_INVALID, 'none', null, '19.12', 'PLN'];
        yield 'tr_error overpay' => [V::ERROR_TR_ERROR, 'overpay', '19.12', '19.13', 'PLN'];
        yield 'tr_error surcharge' => [V::ERROR_TR_ERROR, 'surcharge', '19.12', '1.00', 'PLN'];
        yield 'tr_error missing' => [V::ERROR_TR_ERROR, null, '19.12', '19.12', 'PLN'];
        yield 'tr_error NONE (case)' => [V::ERROR_TR_ERROR, 'NONE', '19.12', '19.12', 'PLN'];
        yield 'currency missing, PLN order -> PLN' => [null, 'none', '19.12', '19.12', null];
        yield 'currency empty, PLN order -> PLN' => [null, 'none', '19.12', '19.12', ''];
        yield 'currency blank, PLN order -> PLN' => [null, 'none', '19.12', '19.12', ' '];
        yield 'currency missing, lowercase PLN order' => [null, 'none', '19.12', '19.12', null, '19.120000', ' pln '];
        yield 'currency missing, EUR order' => [V::ERROR_CURRENCY_MISSING, 'none', '19.12', '19.12', null, '19.120000', 'EUR'];
        yield 'currency empty, EUR order' => [V::ERROR_CURRENCY_MISSING, 'none', '19.12', '19.12', '', '19.120000', 'EUR'];
        yield 'currency missing, order currency unknown' => [V::ERROR_CURRENCY_MISSING, 'none', '19.12', '19.12', null, '19.120000', ''];
        yield 'currency missing, PLN order, amount mismatch' => [V::ERROR_AMOUNT_MISMATCH, 'none', '19.11', '19.11', null];
        yield 'currency missing, PLN order, tr_paid mismatch' => [V::ERROR_PAID_MISMATCH, 'none', '19.12', '19.11', null];
        yield 'currency missing, PLN order, tr_error overpay' => [V::ERROR_TR_ERROR, 'overpay', '19.12', '19.13', null];
        yield 'currency EUR, EUR order' => [null, 'none', '19.12', '19.12', 'EUR', '19.120000', 'EUR'];
        yield 'currency PLN, EUR order' => [V::ERROR_CURRENCY_MISMATCH, 'none', '19.12', '19.12', 'PLN', '19.120000', 'EUR'];
        yield 'currency not a string' => [V::ERROR_CURRENCY_MISMATCH, 'none', '19.12', '19.12', ['PLN']];
        yield 'currency numeric code 985' => [V::ERROR_CURRENCY_MISMATCH, 'none', '19.12', '19.12', '985'];
        yield 'currency different' => [V::ERROR_CURRENCY_MISMATCH, 'none', '19.12', '19.12', 'EUR'];
        yield 'order currency unknown' => [V::ERROR_CURRENCY_MISMATCH, 'none', '19.12', '19.12', 'PLN', '19.120000', ''];
        yield 'order total half-up' => [null, 'none', '19.13', '19.13', 'PLN', '19.125000'];
        yield 'order total invalid' => [V::ERROR_ORDER_AMOUNT_INVALID, 'none', '19.12', '19.12', 'PLN', 'abc'];
    }
}
