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
use Tpay\Util\OrderAccess;

/**
 * Access to customer-facing order actions.
 */
class OrderAccessTest extends TestCase
{
    private const SECRET = 'unit-test-cookie-key';

    public function testSignatureIsDeterministicHexSha256(): void
    {
        $sig = OrderAccess::sign(OrderAccess::PURPOSE_RETURN, 12, 34, self::SECRET);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $sig);
        $this->assertSame($sig, OrderAccess::sign(OrderAccess::PURPOSE_RETURN, 12, 34, self::SECRET));
        $this->assertSame(hash_hmac('sha256', 'tpay|return|12|34', self::SECRET), $sig);
    }

    public function testValidSignatureIsAccepted(): void
    {
        $sig = OrderAccess::sign(OrderAccess::PURPOSE_RETURN, 12, 34, self::SECRET);

        $this->assertTrue(OrderAccess::verifySignature(OrderAccess::PURPOSE_RETURN, 12, 34, $sig, self::SECRET));
    }

    /**
     * @dataProvider provideTamperedSignatures
     *
     * @param mixed $signature
     */
    public function testTamperedOrForeignSignatureIsRejected(string $purpose, int $orderId, int $cartId, $signature, string $secret): void
    {
        $this->assertFalse(OrderAccess::verifySignature($purpose, $orderId, $cartId, $signature, $secret));
    }

    public function provideTamperedSignatures(): iterable
    {
        $valid = OrderAccess::sign(OrderAccess::PURPOSE_RETURN, 12, 34, self::SECRET);

        yield 'other order id (enumeration)' => [OrderAccess::PURPOSE_RETURN, 13, 34, $valid, self::SECRET];
        yield 'other cart id' => [OrderAccess::PURPOSE_RETURN, 12, 35, $valid, self::SECRET];
        yield 'other purpose' => [OrderAccess::PURPOSE_BLIK_RETRY, 12, 34, $valid, self::SECRET];
        yield 'other shop secret' => [OrderAccess::PURPOSE_RETURN, 12, 34, $valid, 'other-shop'];
        yield 'missing' => [OrderAccess::PURPOSE_RETURN, 12, 34, null, self::SECRET];
        yield 'false (Tools::getValue default)' => [OrderAccess::PURPOSE_RETURN, 12, 34, false, self::SECRET];
        yield 'empty' => [OrderAccess::PURPOSE_RETURN, 12, 34, '', self::SECRET];
        yield 'array' => [OrderAccess::PURPOSE_RETURN, 12, 34, [$valid], self::SECRET];
        yield 'uppercase' => [OrderAccess::PURPOSE_RETURN, 12, 34, strtoupper($valid), self::SECRET];
        yield 'trailing newline' => [OrderAccess::PURPOSE_RETURN, 12, 34, $valid . "\n", self::SECRET];
        yield 'truncated' => [OrderAccess::PURPOSE_RETURN, 12, 34, substr($valid, 0, 63), self::SECRET];
        yield 'one char changed' => [OrderAccess::PURPOSE_RETURN, 12, 34, substr($valid, 0, 63) . ('0' === substr($valid, -1) ? '1' : '0'), self::SECRET];
        yield 'order 0' => [OrderAccess::PURPOSE_RETURN, 0, 34, OrderAccess::sign(OrderAccess::PURPOSE_RETURN, 0, 34, self::SECRET), self::SECRET];
        yield 'empty secret' => [OrderAccess::PURPOSE_RETURN, 12, 34, hash_hmac('sha256', 'tpay|return|12|34', ''), ''];
    }

    public function testSigningWithoutSecretFails(): void
    {
        $this->expectException(\LogicException::class);
        OrderAccess::sign(OrderAccess::PURPOSE_RETURN, 1, 1, '');
    }

    /**
     * @dataProvider provideAccessDecisions
     */
    public function testAccessDecision(bool $expected, bool $loaded, string $orderModule, int $orderCustomer, int $sessionCustomer, bool $sigValid): void
    {
        $this->assertSame($expected, OrderAccess::isAllowed($loaded, $orderModule, 'tpay', $orderCustomer, $sessionCustomer, $sigValid));
    }

    public function provideAccessDecisions(): iterable
    {
        yield 'anonymous, no signature (U-01 enumeration)' => [false, true, 'tpay', 5, 0, false];
        yield 'other logged customer, no signature' => [false, true, 'tpay', 5, 6, false];
        yield 'owner session' => [true, true, 'tpay', 5, 5, false];
        yield 'anonymous with valid signature (guest return from Tpay)' => [true, true, 'tpay', 5, 0, true];
        yield 'other customer with valid signature' => [true, true, 'tpay', 5, 6, true];
        yield 'order of other payment module, owner' => [false, true, 'ps_wirepayment', 5, 5, false];
        yield 'order of other payment module, valid signature' => [false, true, 'ps_wirepayment', 5, 0, true];
        yield 'not existing order' => [false, false, '', 0, 0, false];
        yield 'not existing order, session id 0 vs customer 0' => [false, true, 'tpay', 0, 0, false];
    }
}
