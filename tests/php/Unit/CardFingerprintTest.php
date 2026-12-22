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
use Tpay\Util\CardFingerprint;

/**
 * Saved card identifier: keyed HMAC of customer, vendor and last 4 digits.
 */
class CardFingerprintTest extends TestCase
{
    private const KEY = 'cookie-key-of-the-shop';

    public function testDeterministicKeyedHmac(): void
    {
        $hash = CardFingerprint::compute(7, 'visa', '4242', self::KEY);

        $this->assertSame($hash, CardFingerprint::compute(7, 'VISA', '4242', self::KEY));
        $this->assertSame(CardFingerprint::PREFIX . hash_hmac('sha256', '7|visa|4242', self::KEY), $hash);
        $this->assertMatchesRegularExpression('/^h2:[0-9a-f]{64}$/D', $hash);
    }

    public function testDependsOnKeyCustomerVendorAndDigits(): void
    {
        $hash = CardFingerprint::compute(7, 'visa', '4242', self::KEY);

        $this->assertNotSame($hash, CardFingerprint::compute(7, 'visa', '4242', 'other-key'));
        $this->assertNotSame($hash, CardFingerprint::compute(8, 'visa', '4242', self::KEY));
        $this->assertNotSame($hash, CardFingerprint::compute(7, 'mastercard', '4242', self::KEY));
        $this->assertNotSame($hash, CardFingerprint::compute(7, 'visa', '4243', self::KEY));
    }

    public function testNotDerivedFromTheCardNumber(): void
    {
        $pan = '4242424242424242';
        $hash = CardFingerprint::compute(7, 'visa', '4242', self::KEY);

        $this->assertStringNotContainsString(hash('sha256', $pan), $hash);
        $this->assertStringNotContainsString(sha1(hash('sha256', $pan) . self::KEY), $hash);
        $this->assertNotSame(sha1(hash('sha256', $pan) . self::KEY), $hash);
    }

    public function testEmptyKeyIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        CardFingerprint::compute(7, 'visa', '4242', '');
    }
}
