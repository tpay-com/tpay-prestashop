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
use Tpay\Util\SecretFields;

/**
 * Write-only API secrets in the module configuration.
 */
class SecretFieldsTest extends TestCase
{
    public function testSecretFields(): void
    {
        $this->assertTrue(SecretFields::isSecret('TPAY_SECRET_KEY'));
        $this->assertTrue(SecretFields::isSecret('TPAY_MERCHANT_SECRET'));
        $this->assertFalse(SecretFields::isSecret('TPAY_CLIENT_ID'));
    }

    public function testEmptySubmissionKeepsSavedSecret(): void
    {
        $this->assertTrue(SecretFields::keepSavedValue('TPAY_SECRET_KEY', ''));
        $this->assertTrue(SecretFields::keepSavedValue('TPAY_SECRET_KEY', '   '));
        $this->assertTrue(SecretFields::keepSavedValue('TPAY_MERCHANT_SECRET', false));
        $this->assertSame('saved', SecretFields::resolve('TPAY_MERCHANT_SECRET', '', 'saved'));
    }

    public function testNewSecretReplacesSavedOne(): void
    {
        $this->assertFalse(SecretFields::keepSavedValue('TPAY_SECRET_KEY', 'new'));
        $this->assertSame('new', SecretFields::resolve('TPAY_SECRET_KEY', 'new', 'saved'));
    }

    public function testOtherFieldsAreNotAffected(): void
    {
        $this->assertFalse(SecretFields::keepSavedValue('TPAY_CLIENT_ID', ''));
        $this->assertSame('', SecretFields::resolve('TPAY_CLIENT_ID', '', 'saved'));
    }

    public function testDecodeMerchantSecretDecodesSingleAndDoubleQuotesAcrossPhpVersions(): void
    {
        $rawSecret = "S3cr'et\"With&Special<Chars>żółć";
        $encodedBySafeOutput = htmlentities($rawSecret, ENT_QUOTES, 'UTF-8');

        $this->assertNotFalse(strpos($encodedBySafeOutput, '&#039;'));
        $this->assertSame($rawSecret, SecretFields::decodeMerchantSecret($encodedBySafeOutput));
        $this->assertSame("abc'def", SecretFields::decodeMerchantSecret('abc&#039;def'));
        $this->assertSame('', SecretFields::decodeMerchantSecret(''));
        $this->assertSame('', SecretFields::decodeMerchantSecret(false));
        $this->assertSame('', SecretFields::decodeMerchantSecret(null));
    }
}
