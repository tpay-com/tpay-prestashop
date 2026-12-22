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
use Tpay\Util\NotificationResponse;

/**
 * Responses of the notification endpoint.
 */
class NotificationResponseTest extends TestCase
{
    public function testPlainTextHeaders(): void
    {
        $headers = NotificationResponse::headers();

        $this->assertContains('Content-Type: text/plain; charset=utf-8', $headers);
        $this->assertContains('X-Content-Type-Options: nosniff', $headers);
    }

    public function testStaticBodies(): void
    {
        $this->assertSame('FALSE - Invalid notification', NotificationResponse::BODY_INVALID);
        $this->assertSame('TRUE', NotificationResponse::BODY_OK);
        $this->assertDoesNotMatchRegularExpression('/[<>]/', NotificationResponse::BODY_INVALID . NotificationResponse::BODY_INTERNAL_ERROR);
    }

    /**
     * @dataProvider providePayloads
     */
    public function testLogMessageIsSanitized(string $message): void
    {
        $clean = NotificationResponse::sanitizeForLog($message);

        $this->assertDoesNotMatchRegularExpression('/[<>\x00-\x1F\x7F]/', $clean);
        $this->assertLessThanOrEqual(NotificationResponse::LOG_MAX_LENGTH, mb_strlen($clean, 'UTF-8'));
        $this->assertSame(1, preg_match('//u', $clean));
    }

    public function providePayloads(): iterable
    {
        yield 'svg onload' => ['Not recognised or invalid notification type: <svg/onload=alert(1)>'];
        yield 'script' => ['<script>alert(document.cookie)</script>x'];
        yield 'broken tag' => ['type: <img src=x onerror=alert(1)'];
        yield 'crlf' => ["a\r\nInjected: log line"];
        yield 'nul' => ["a\0b"];
        yield 'long' => [str_repeat('A', 5000)];
        yield 'invalid utf-8' => ["type: \xC3\x28 \xFF<x>"];
    }

    public function testRegularMessageKept(): void
    {
        $this->assertSame(
            'Certificate download failed recently, retry later',
            NotificationResponse::sanitizeForLog("Certificate download failed recently, retry later\n")
        );
        $this->assertSame('Zamówienie ąę', NotificationResponse::sanitizeForLog('Zamówienie ąę'));
    }
}
