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
use Tpay\Util\RefundGuard;

/**
 * Token and POST requirement of the refund form in the back office.
 */
class RefundGuardTest extends TestCase
{
    private const SECRET = 'test-cookie-key-0123456789';

    public function testTokenFormula(): void
    {
        $this->assertSame(
            hash_hmac('sha256', 'tpay|refund|15|3', self::SECRET),
            RefundGuard::createToken(15, 3, self::SECRET)
        );
    }

    public function testValidToken(): void
    {
        $token = RefundGuard::createToken(15, 3, self::SECRET);

        $this->assertTrue(RefundGuard::isTokenValid(15, 3, $token, self::SECRET));
    }

    /**
     * @dataProvider provideInvalidTokens
     *
     * @param mixed $token
     */
    public function testInvalidTokens(int $orderId, int $employeeId, $token, string $secret): void
    {
        $this->assertFalse(RefundGuard::isTokenValid($orderId, $employeeId, $token, $secret));
    }

    public function provideInvalidTokens(): iterable
    {
        $token = hash_hmac('sha256', 'tpay|refund|15|3', self::SECRET);

        yield 'missing' => [15, 3, false, self::SECRET];
        yield 'empty' => [15, 3, '', self::SECRET];
        yield 'null' => [15, 3, null, self::SECRET];
        yield 'array' => [15, 3, [$token], self::SECRET];
        yield 'other order' => [16, 3, $token, self::SECRET];
        yield 'other employee' => [15, 4, $token, self::SECRET];
        yield 'other shop secret' => [15, 3, $token, 'another-secret'];
        yield 'upper case' => [15, 3, strtoupper($token), self::SECRET];
        yield 'trailing newline' => [15, 3, $token . "\n", self::SECRET];
        yield 'truncated' => [15, 3, substr($token, 0, 63), self::SECRET];
        yield 'no employee' => [15, 0, hash_hmac('sha256', 'tpay|refund|15|0', self::SECRET), self::SECRET];
        yield 'empty secret' => [15, 3, hash_hmac('sha256', 'tpay|refund|15|3', ''), ''];
    }

    public function testNoTokenWithoutSecret(): void
    {
        $this->expectException(\LogicException::class);
        RefundGuard::createToken(15, 3, '');
    }

    /**
     * @dataProvider provideDecisions
     */
    public function testRefundDecision(string $method, bool $tokenValid, bool $canEdit, bool $expected): void
    {
        $this->assertSame($expected, RefundGuard::isRefundAllowed($method, $tokenValid, $canEdit));
    }

    public function provideDecisions(): iterable
    {
        yield 'GET link even with a valid token' => ['GET', true, true, false];
        yield 'HEAD' => ['HEAD', true, true, false];
        yield 'POST without token' => ['POST', false, true, false];
        yield 'POST without permission to edit orders' => ['POST', true, false, false];
        yield 'POST with token and permission' => ['POST', true, true, true];
        yield 'lower case post' => ['post', true, true, true];
    }
}
