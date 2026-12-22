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
use Tpay\Util\RequestGuard;

/**
 * Payment requests: POST with the session token.
 */
class RequestGuardTest extends TestCase
{
    private const TOKEN = '3f8a1c0d9e2b4a6f8c0e1d2b3a4f5c6d';

    public function testPostWithToken(): void
    {
        $this->assertTrue(RequestGuard::isConfirmedPost('POST', self::TOKEN, self::TOKEN));
        $this->assertTrue(RequestGuard::isConfirmedPost('post', self::TOKEN, self::TOKEN));
    }

    /**
     * @dataProvider provideRejected
     *
     * @param mixed $method
     * @param mixed $expected
     * @param mixed $given
     */
    public function testRejected($method, $expected, $given): void
    {
        $this->assertFalse(RequestGuard::isConfirmedPost($method, $expected, $given));
    }

    public function provideRejected(): iterable
    {
        yield 'GET link with token' => ['GET', self::TOKEN, self::TOKEN];
        yield 'HEAD' => ['HEAD', self::TOKEN, self::TOKEN];
        yield 'POST without token' => ['POST', self::TOKEN, null];
        yield 'POST empty token' => ['POST', self::TOKEN, ''];
        yield 'POST wrong token' => ['POST', self::TOKEN, 'ffffffffffffffffffffffffffffffff'];
        yield 'POST token prefix' => ['POST', self::TOKEN, substr(self::TOKEN, 0, 16)];
        yield 'POST token array' => ['POST', self::TOKEN, [self::TOKEN]];
        yield 'empty expected token' => ['POST', '', ''];
        yield 'no method' => [null, self::TOKEN, self::TOKEN];
    }

    public function testFieldName(): void
    {
        $this->assertSame('tpay_token', RequestGuard::TOKEN_FIELD);
    }
}
