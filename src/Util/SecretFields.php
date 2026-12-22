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
 * Write-only secret fields of the module configuration.
 *
 * Saved values are never sent back to the browser; an empty field on save means "keep the saved value".
 */
class SecretFields
{
    public const FIELDS = [
        'TPAY_SECRET_KEY',
        'TPAY_MERCHANT_SECRET',
    ];

    public static function isSecret(string $field): bool
    {
        return in_array($field, self::FIELDS, true);
    }

    /**
     * True when the submitted value must not overwrite the saved secret.
     *
     * @param mixed $submitted value taken from the request (false when the field was not sent)
     */
    public static function keepSavedValue(string $field, $submitted): bool
    {
        if (!self::isSecret($field)) {
            return false;
        }

        return !is_string($submitted) || '' === trim($submitted);
    }

    /**
     * Value of a secret field after the save: the submitted one, or the saved one when nothing new was entered.
     *
     * @param mixed $submitted
     * @param mixed $saved
     */
    public static function resolve(string $field, $submitted, $saved): string
    {
        if (self::keepSavedValue($field, $submitted)) {
            return is_string($saved) ? $saved : '';
        }

        return (string) $submitted;
    }

    /**
     * Decodes TPAY_MERCHANT_SECRET stored via Tools::safeOutput(..., true) (htmlentities ENT_QUOTES),
     * passing ENT_QUOTES explicitly so single quotes (&#039;) are decoded on PHP 7.1-8.0 as well as PHP 8.1+.
     *
     * @param mixed $stored
     */
    public static function decodeMerchantSecret($stored): string
    {
        if (!is_string($stored) || '' === $stored) {
            return '';
        }

        return html_entity_decode($stored, ENT_QUOTES, 'UTF-8');
    }
}
