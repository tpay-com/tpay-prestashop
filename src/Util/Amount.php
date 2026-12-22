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
 * Money amounts as integer grosze (1/100), without float arithmetic on decimal strings.
 */
class Amount
{
    /**
     * @param mixed $value decimal string ("19.12", "19.120000"), int or float (JSON payloads)
     * @param bool $roundHalfUp true: round digits beyond grosze half-up (amounts stored by the shop, e.g. decimal(20,6));
     *                          false: any non-zero digit beyond grosze makes the value invalid (notification amounts)
     *
     * @return int|null amount in grosze, null when the value is not a valid non-negative amount
     */
    public static function toGrosze($value, bool $roundHalfUp = false): ?int
    {
        if (is_int($value)) {
            return $value >= 0 ? $value * 100 : null;
        }

        if (is_float($value)) {
            if (!is_finite($value) || $value < 0 || $value > 1e13) {
                return null;
            }
            $value = sprintf('%.6F', $value);
        }

        if (!is_string($value) || 1 !== preg_match('/^(\d{1,13})(?:\.(\d{1,12}))?$/D', trim($value), $m)) {
            return null;
        }

        $fraction = isset($m[2]) ? $m[2] : '';
        $grosze = (int) $m[1] * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
        $rest = (string) substr($fraction, 2);

        if ('' !== $rest && '' !== rtrim($rest, '0')) {
            if (!$roundHalfUp) {
                return null;
            }
            if ((int) $rest[0] >= 5) {
                ++$grosze;
            }
        }

        return $grosze;
    }
}
