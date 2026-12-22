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
use Tpay\Util\TransactionStatus;

/**
 * Transitions of ps_tpay_transaction.status caused by notifications (CL-26-014).
 */
class TransactionStatusTest extends TestCase
{
    public function testPaymentConfirmsOnlyAPendingTransaction(): void
    {
        $this->assertSame(['to' => 'success', 'from' => ['pending']], TransactionStatus::transitionFor('TRUE'));
        $this->assertTrue(TransactionStatus::confirmsPayment('TRUE'));
    }

    public function testChargebackIsProcessedOnceAndNeverConfirmsThePayment(): void
    {
        $transition = TransactionStatus::transitionFor('CHARGEBACK');

        $this->assertNotNull($transition);
        $this->assertSame('chargeback', $transition['to']);
        $this->assertSame(['pending', 'success'], $transition['from']);
        // a repeated CHARGEBACK finds the row in "chargeback", which is not a source status
        $this->assertNotContains($transition['to'], $transition['from']);
        $this->assertFalse(TransactionStatus::confirmsPayment('CHARGEBACK'));
    }

    /**
     * @dataProvider provideIgnoredStatuses
     */
    public function testOtherStatusesDoNotChangeTheTransaction(string $status): void
    {
        $this->assertNull(TransactionStatus::transitionFor($status));
        $this->assertFalse(TransactionStatus::confirmsPayment($status));
    }

    public function provideIgnoredStatuses(): iterable
    {
        yield ['FALSE'];
        yield ['PAID'];
        yield ['true'];
        yield [''];
    }
}
