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
use Tpay\Util\OrderGroup;
use Tpay\Util\PaymentNotificationValidator;

/**
 * A cart split into several orders is paid with one transaction of the total of the group.
 */
class OrderGroupTest extends TestCase
{
    private const SPLIT = [
        ['id_order' => '206', 'total_paid_tax_incl' => '40.000000', 'total_paid_real' => '0.000000'],
        ['id_order' => '205', 'total_paid_tax_incl' => '60.000000', 'total_paid_real' => '0.000000'],
    ];

    public function testTotalOfTheWholeGroup(): void
    {
        $group = OrderGroup::summarize(self::SPLIT);

        $this->assertNotNull($group);
        $this->assertSame([205, 206], $group['order_ids']);
        $this->assertSame('100.00', $group['total']);
        $this->assertSame(10000, $group['total_grosze']);
        $this->assertSame('0.00', $group['paid']);
        $this->assertSame(206, $group['last_order_id']);
    }

    public function testSingleOrder(): void
    {
        $group = OrderGroup::summarize([['id_order' => 7, 'total_paid_tax_incl' => '19.12', 'total_paid_real' => '0']]);

        $this->assertSame('19.12', $group['total']);
        $this->assertSame([7], $group['order_ids']);
        $this->assertSame(7, $group['last_order_id']);
    }

    public function testNoFloatErrors(): void
    {
        $rows = [];
        for ($i = 1; $i <= 10; ++$i) {
            $rows[] = ['id_order' => $i, 'total_paid_tax_incl' => 0.1, 'total_paid_real' => 0];
        }
        $rows[] = ['id_order' => 11, 'total_paid_tax_incl' => '19.125000', 'total_paid_real' => '19.125000'];

        $group = OrderGroup::summarize($rows);

        $this->assertSame('20.13', $group['total']);
        $this->assertSame('19.13', $group['paid']);
    }

    public function testPaidAmountOfTheGroup(): void
    {
        $rows = self::SPLIT;
        $rows[0]['total_paid_real'] = '100.000000';

        $group = OrderGroup::summarize($rows);

        $this->assertSame(10000, $group['paid_grosze']);
        $this->assertGreaterThanOrEqual($group['total_grosze'], $group['paid_grosze']);
    }

    /**
     * @dataProvider provideInvalid
     */
    public function testInvalidGroupIsRejected(array $rows): void
    {
        $this->assertNull(OrderGroup::summarize($rows));
    }

    public function provideInvalid(): iterable
    {
        yield 'empty' => [[]];
        yield 'no id' => [[['total_paid_tax_incl' => '1.00', 'total_paid_real' => '0']]];
        yield 'duplicated id' => [[
            ['id_order' => 1, 'total_paid_tax_incl' => '1.00', 'total_paid_real' => '0'],
            ['id_order' => 1, 'total_paid_tax_incl' => '1.00', 'total_paid_real' => '0'],
        ]];
        yield 'negative total' => [[['id_order' => 1, 'total_paid_tax_incl' => '-1.00', 'total_paid_real' => '0']]];
        yield 'missing total' => [[['id_order' => 1, 'total_paid_real' => '0']]];
        yield 'garbage total' => [[['id_order' => 1, 'total_paid_tax_incl' => 'abc', 'total_paid_real' => '0']]];
        yield 'garbage paid' => [[['id_order' => 1, 'total_paid_tax_incl' => '1.00', 'total_paid_real' => 'x']]];
    }

    public function testFormat(): void
    {
        $this->assertSame('0.00', OrderGroup::format(0));
        $this->assertSame('0.05', OrderGroup::format(5));
        $this->assertSame('54.84', OrderGroup::format(5484));
        $this->assertSame('1000000.10', OrderGroup::format(100000010));
    }

    /**
     * The notification of the transaction of a split cart must carry the total of the group.
     */
    public function testNotificationWithTheAmountOfOneOrderIsAnUnderpayment(): void
    {
        $total = OrderGroup::summarize(self::SPLIT)['total'];

        $this->assertSame(
            PaymentNotificationValidator::ERROR_AMOUNT_MISMATCH,
            PaymentNotificationValidator::validate('none', '40.00', '40.00', 'PLN', $total, 'PLN')
        );
        $this->assertSame(
            PaymentNotificationValidator::ERROR_AMOUNT_MISMATCH,
            PaymentNotificationValidator::validate('none', '60.00', '60.00', 'PLN', $total, 'PLN')
        );
        $this->assertNull(PaymentNotificationValidator::validate('none', '100.00', '100.00', 'PLN', $total, 'PLN'));
    }
}
