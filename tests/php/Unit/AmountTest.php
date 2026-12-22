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
use Tpay\Util\Amount;

class AmountTest extends TestCase
{
    /**
     * @dataProvider provideStrict
     *
     * @param mixed $value
     */
    public function testStrict($value, ?int $expected): void
    {
        $this->assertSame($expected, Amount::toGrosze($value));
    }

    public function provideStrict(): iterable
    {
        yield ['19.12', 1912];
        yield ['19.1', 1910];
        yield ['19', 1900];
        yield ['19.120000', 1912];
        yield [' 19.12 ', 1912];
        yield ['0.01', 1];
        yield ['0.00', 0];
        yield [19, 1900];
        yield [19.12, 1912];
        yield [0.1 + 0.2, 30];
        yield ['19.125', null];
        yield ['19.121', null];
        yield [19.125, null];
        yield ['-1.00', null];
        yield [-1, null];
        yield ['19,12', null];
        yield ['1e3', null];
        yield ['', null];
        yield [null, null];
        yield [false, null];
        yield [[], null];
        yield ["19.12\n", 1912];
        yield ['19.12abc', null];
        yield [INF, null];
        yield [NAN, null];
    }

    /**
     * @dataProvider provideRounded
     */
    public function testHalfUpForShopAmounts(string $value, int $expected): void
    {
        $this->assertSame($expected, Amount::toGrosze($value, true));
    }

    public function provideRounded(): iterable
    {
        yield ['19.120000', 1912];
        yield ['19.124999', 1912];
        yield ['19.125000', 1913];
        yield ['19.995000', 2000];
        yield ['0.004999', 0];
    }
}
