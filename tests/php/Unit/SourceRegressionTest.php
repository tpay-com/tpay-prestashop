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

/**
 * Regression guards for code paths that need a running PrestaShop (checked in the e2e tests): the source must keep
 * the fixed form.
 */
class SourceRegressionTest extends TestCase
{
    /**
     * CL-26-004: storefront, notification and API client read the Tpay configuration through
     * Helper::getMultistoreConfigurationValue() (TPAY_GLOBAL_SETTINGS), never directly.
     *
     * @dataProvider provideStorefrontFiles
     */
    public function testTpayConfigurationIsReadThroughHelper(string $file): void
    {
        $source = self::source($file);

        $this->assertSame(
            0,
            preg_match_all("/(?:Cfg|Configuration)::get\\(\\s*'TPAY_/", $source),
            $file . ' reads a TPAY_ key without Helper::getMultistoreConfigurationValue()'
        );
    }

    public function provideStorefrontFiles(): iterable
    {
        yield ['tpay.php'];
        yield ['controllers/front/notifications.php'];
        yield ['controllers/front/payment.php'];
        yield ['controllers/front/chargeBlik.php'];
        yield ['controllers/front/renewPayment.php'];
        yield ['controllers/front/cron.php'];
        yield ['src/CustomerData.php'];
        yield ['src/Handler/OrderStatusHandler.php'];
        yield ['src/Hook/Design.php'];
        yield ['src/Service/SurchargeService.php'];
        yield ['src/Service/AutoCancelService.php'];
        yield ['src/Service/PaymentOptions/Card.php'];
        yield ['src/Service/PaymentOptions/Transfer.php'];
        yield ['src/Service/PaymentOptions/PaymentOptionsService.php'];
    }

    /** B2: the module cache clean-up does not erase the shared cache directory (SDK certificates). */
    public function testClearCacheDoesNotEraseTheCacheDirectory(): void
    {
        $source = self::source('tpay.php');

        $this->assertSame(1, preg_match('/function clearCache\(\): void\s*\{(.*?)\n    \}/s', $source, $matches));
        $this->assertStringNotContainsStringCompat('Cache::erase', $matches[1]);
        $this->assertStringContainsStringCompat('PaymentOptionsService::clearChannelsCache()', $matches[1]);
    }

    /** CL-26-013: no shared "channels" cache entry. */
    public function testNoSharedChannelsCacheEntry(): void
    {
        $source = self::source('src/Service/PaymentOptions/PaymentOptionsService.php');

        $this->assertStringNotContainsStringCompat("Cache::set('channels'", $source);
        $this->assertStringNotContainsStringCompat("Cache::get('channels'", $source);
    }

    /** e2e (sandbox): a channel without groups (Click to Pay) does not raise "Undefined offset/array key 0". */
    public function testChannelWithoutGroupsDoesNotRaiseWarning(): void
    {
        $source = self::source('src/Service/PaymentOptions/PaymentOptionsService.php');

        $this->assertStringContainsStringCompat("'id' => \$channel['groups'][0]['id'] ?? null,", $source);
    }

    /**
     * e2e (upgrade 1.15.3 -> new version): PrestaShop counts getErrors() after the upgrade script
     * (ModuleManager / ModuleDataUpdater), so $_errors must default to an array like Module::$_errors.
     */
    public function testModuleErrorsDefaultToAnArray(): void
    {
        $source = self::source('tpay.php');

        $this->assertStringContainsStringCompat('public $_errors = [];', $source);
        $this->assertSame(0, preg_match('/public \$_errors;/', $source));
    }

    /** P-4: the card transaction is saved right after it is created, before the card is charged. */
    public function testCardTransactionIsSavedBeforeTheCardIsCharged(): void
    {
        $source = self::source('src/Handler/CreditCardPaymentHandler.php');

        $this->assertSame(1, preg_match('/private function createTransaction\(\)\s*\{(.*?)\n    \}/s', $source, $matches));
        $this->assertStringContainsStringCompat('$this->initTransactionProcess($result, $this->order->id);', $matches[1]);
    }

    /** B3: "Retry payment" of the transfer / card branch gets the order and its signature. */
    public function testRetryPaymentOfTransferBranchIsSigned(): void
    {
        $source = self::source('tpay.php');

        $this->assertSame(1, preg_match('/\$thankYouData = \[(.*?)\];/s', $source, $matches));
        $this->assertStringContainsStringCompat("'retry_order' => (int) \$order->id", $matches[1]);
        $this->assertStringContainsStringCompat("'retry_sig' => OrderAccess::sign(", $matches[1]);
    }

    /** CL-26-017: a fresh installation creates the unique index. */
    public function testInstallSqlHasUniqueCrc(): void
    {
        $this->assertStringContainsStringCompat('UNIQUE KEY `tpay_transaction_crc` (`crc`(191))', self::source('src/Install/install.sql'));
        $this->assertStringContainsStringCompat('Tpay\\Install\\SchemaMigration::run()', self::source('upgrade/upgrade-2.0.0.php'));
    }

    private static function source(string $file): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/' . $file);
    }

    // PHPUnit 7 (PHP 7.1) has no assertStringContainsString()
    private function assertStringContainsStringCompat(string $needle, string $haystack): void
    {
        $this->assertNotFalse(strpos($haystack, $needle), 'Missing: ' . $needle);
    }

    private function assertStringNotContainsStringCompat(string $needle, string $haystack): void
    {
        $this->assertFalse(strpos($haystack, $needle), 'Unexpected: ' . $needle);
    }
}
