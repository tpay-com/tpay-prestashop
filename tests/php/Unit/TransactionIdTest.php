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
use Tpay\Util\TransactionId;

/**
 * Format validation of transaction identifiers.
 */
class TransactionIdTest extends TestCase
{
    /** @dataProvider provideValid */
    public function testValid(string $id): void
    {
        $this->assertTrue(TransactionId::isValid($id));
    }

    public function provideValid(): iterable
    {
        yield ['01K5Z3Q0V2N8J4W6Y7X9A1B2C3'];
        yield ['ta_AbCdEf123'];
        yield ['TR-1A2-B3C4D5'];
        yield ['abcd'];
    }

    /**
     * @dataProvider provideInvalid
     *
     * @param mixed $id
     */
    public function testInvalid($id): void
    {
        $this->assertFalse(TransactionId::isValid($id));
    }

    public function provideInvalid(): iterable
    {
        yield 'path traversal to refunds' => ['../transactions/01K5Z3/refunds'];
        yield 'query trick' => ['01K5Z3/refunds?x='];
        yield 'query only' => ['01K5Z3?x=/cancel'];
        yield 'fragment' => ['01K5Z3#'];
        yield 'backslash' => ['..\\01K5Z3'];
        yield 'dot dot' => ['..'];
        yield 'encoded slash' => ['01K5%2Frefunds'];
        yield 'space' => ['01K5 Z3'];
        yield 'crlf' => ["01K5Z3\r\nX: y"];
        yield 'trailing newline' => ["01K5Z3\n"];
        yield 'too short' => ['abc'];
        yield 'too long' => [str_repeat('a', 65)];
        yield 'empty' => [''];
        yield 'false' => [false];
        yield 'null' => [null];
        yield 'int' => [12345];
        yield 'array' => [['01K5Z3']];
    }
}
