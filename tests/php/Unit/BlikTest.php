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
use Tpay\Util\Blik;

/**
 * BLIK code validation and status evaluation.
 */
class BlikTest extends TestCase
{
    public function testSixDigitsAccepted(): void
    {
        $this->assertSame('123456', Blik::normalizeCode('123456'));
        $this->assertSame('000000', Blik::normalizeCode('000000'));
    }

    /**
     * @dataProvider provideInvalidCodes
     *
     * @param mixed $code
     */
    public function testInvalidCodesRejected($code): void
    {
        $this->assertNull(Blik::normalizeCode($code));
    }

    public function provideInvalidCodes(): iterable
    {
        yield 'empty' => [''];
        yield 'five digits' => ['12345'];
        yield 'seven digits' => ['1234567'];
        yield 'letters (old && bug: 6 chars of [a-z])' => ['abcdef'];
        yield 'markup' => ['<svg/>'];
        yield 'space inside' => ['123 456'];
        yield 'trailing newline' => ["123456\n"];
        yield 'signed' => ['+12345'];
        yield 'int' => [123456];
        yield 'null' => [null];
        yield 'false' => [false];
        yield 'array' => [['123456']];
    }

    /**
     * @dataProvider provideCounters
     *
     * @param mixed $counter
     */
    public function testAttemptCounterIsBounded($counter, int $expected): void
    {
        $this->assertSame($expected, Blik::normalizeAttemptCounter($counter));
    }

    public function provideCounters(): iterable
    {
        yield 'NaN from the browser' => ['NaN', 0];
        yield 'huge' => ['999', Blik::MAX_ATTEMPTS];
        yield 'negative' => ['-1', 0];
        yield 'two' => ['2', 2];
        yield 'int' => [3, 3];
        yield 'missing' => [false, 0];
        yield 'float string' => ['1.5', 0];
    }

    public function testCorrectTransaction(): void
    {
        $this->assertSame(Blik::STATUS_CORRECT, Blik::evaluate(['status' => 'correct', 'payments' => ['attempts' => []]]));
    }

    public function testPendingWithoutErrorsKeepsPolling(): void
    {
        $this->assertSame(Blik::STATUS_PENDING, Blik::evaluate(['status' => 'pending', 'payments' => ['attempts' => []]]));
        $this->assertSame(Blik::STATUS_PENDING, Blik::evaluate(['status' => 'pending']));
        $this->assertSame(
            Blik::STATUS_PENDING,
            Blik::evaluate(['status' => 'pending', 'payments' => ['attempts' => [['paymentErrorCode' => '']]]])
        );
    }

    public function testAttemptErrorFails(): void
    {
        $transaction = ['status' => 'pending', 'payments' => ['attempts' => [['paymentErrorCode' => '101']]]];

        $this->assertSame(Blik::STATUS_FAILED, Blik::evaluate($transaction));
        $this->assertSame(Blik::STATUS_PENDING, Blik::evaluate($transaction, 1));
    }

    /**
     * @dataProvider provideBrokenResponses
     *
     * @param mixed $response
     */
    public function testBrokenApiResponseFails($response): void
    {
        $this->assertSame(Blik::STATUS_FAILED, Blik::evaluate($response));
    }

    public function provideBrokenResponses(): iterable
    {
        yield 'null' => [null];
        yield 'string' => ['error'];
        yield 'no status' => [['result' => 'failed']];
        yield 'status not string' => [['status' => ['x']]];
    }
}
