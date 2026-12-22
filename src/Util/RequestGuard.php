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

declare(strict_types=1);

namespace Tpay\Util;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Front payment requests: POST + session token (Tools::getToken(false)) rendered in the payment forms.
 */
class RequestGuard
{
    public const TOKEN_FIELD = 'tpay_token';

    /** @param mixed $method */
    public static function isPost($method): bool
    {
        return is_string($method) && 'POST' === strtoupper($method);
    }

    /**
     * @param mixed $expected token of the session
     * @param mixed $given token from the request
     */
    public static function isTokenValid($expected, $given): bool
    {
        return is_string($expected) && '' !== $expected && is_string($given) && hash_equals($expected, $given);
    }

    /**
     * @param mixed $method
     * @param mixed $expected
     * @param mixed $given
     */
    public static function isConfirmedPost($method, $expected, $given): bool
    {
        return self::isPost($method) && self::isTokenValid($expected, $given);
    }
}
