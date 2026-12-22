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
if ('cli' !== PHP_SAPI) {
    header('HTTP/1.1 403 Forbidden', true, 403);
    exit;
}
// multistore: run once per shop with "php cron.php id_shop=N" (Shop::initialize() reads id_shop, otherwise the default shop is used)
foreach (array_slice($_SERVER['argv'] ?? [], 1) as $arg) {
    if (1 === preg_match('/^(?:--)?id_shop=(\d+)$/D', (string) $arg, $match)) {
        $_GET['id_shop'] = $match[1];
    }
}
$_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/';
$_GET['fc'] = 'module';
$_GET['module'] = 'tpay';
$_GET['controller'] = 'cron';

/** @psalm-suppress MissingFile */
require_once dirname(__FILE__) . '/../../index.php';
if (!defined('_PS_VERSION_')) {
    exit;
}
