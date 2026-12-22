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

/**
 * Bootstrap for unit tests of pure logic classes (no PrestaShop core required).
 */
if (!defined('_PS_VERSION_')) {
    define('_PS_VERSION_', '8.2.0');
}

$root = dirname(__DIR__, 2);

// Optional: with vendor/ installed the tests that touch the Tpay SDK (e.g. SdkTransportTest) run against it.
// TPAY_TEST_SDK_AUTOLOAD points to the autoloader of another SDK copy (e.g. a local checkout of the next version).
$sdkAutoload = getenv('TPAY_TEST_SDK_AUTOLOAD') ?: $root . '/vendor/autoload.php';
if (is_file($sdkAutoload)) {
    require_once $sdkAutoload;
}

// PSR-4 autoloader for Tpay\ => src/ (vendor/ is not required to run these tests)
spl_autoload_register(static function (string $class) use ($root): void {
    if (0 !== strpos($class, 'Tpay\\') || 0 === strpos($class, 'Tpay\\Tests\\')) {
        return;
    }

    $file = $root . '/src/' . str_replace('\\', '/', substr($class, 5)) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});
