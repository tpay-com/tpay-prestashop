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
 * Plain text responses of the notification endpoint (no request data in the body).
 */
class NotificationResponse
{
    public const BODY_OK = 'TRUE';

    public const BODY_INVALID = 'FALSE - Invalid notification';

    public const BODY_INTERNAL_ERROR = 'FALSE - Internal error';

    public const LOG_MAX_LENGTH = 250;

    /**
     * Headers sent with every response of the endpoint.
     *
     * @return string[]
     */
    public static function headers(): array
    {
        return [
            'Content-Type: text/plain; charset=utf-8',
            'X-Content-Type-Options: nosniff',
            'Cache-Control: no-store',
        ];
    }

    /**
     * Message safe for the shop log: no markup, no control characters, at most LOG_MAX_LENGTH characters.
     */
    public static function sanitizeForLog(string $message): string
    {
        $message = strip_tags($message);

        if (1 !== preg_match('//u', $message)) {
            // invalid UTF-8: keep printable ASCII only
            $message = (string) preg_replace('/[^\x20-\x7E]/', '?', $message);
        }

        $message = (string) preg_replace('/[\x00-\x1F\x7F<>]+/u', ' ', $message);
        $message = trim((string) preg_replace('/\s{2,}/u', ' ', $message));

        if (function_exists('mb_substr')) {
            return mb_substr($message, 0, self::LOG_MAX_LENGTH, 'UTF-8');
        }

        return substr($message, 0, self::LOG_MAX_LENGTH);
    }
}
