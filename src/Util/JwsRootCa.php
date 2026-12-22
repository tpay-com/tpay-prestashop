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
 * Custom root CA used to verify the certificate that signs Tpay notifications (JWS, "x5u").
 *
 * By default the SDK downloads the Tpay CA. It can be replaced only with the PHP constant TPAY_JWS_ROOT_CA_FILE
 * (absolute path of a PEM file, e.g. in config/defines_custom.inc.php), not from the configuration or the request.
 */
class JwsRootCa
{
    public const CONSTANT_NAME = 'TPAY_JWS_ROOT_CA_FILE';

    public const MAX_FILE_SIZE = 65536;

    /** Is the deploy-level override set (even to an invalid value)? */
    public static function isCustom(): bool
    {
        return null !== self::configuredPath();
    }

    /**
     * @return string|null PEM with the trusted root CA, null = Tpay CA downloaded from Tpay
     *
     * @throws \UnexpectedValueException when the constant is set but the file cannot be used (fail-closed:
     *                                   it never falls back to the downloaded Tpay CA)
     */
    public static function fromDeployConfiguration(): ?string
    {
        $path = self::configuredPath();

        return null === $path ? null : self::load($path);
    }

    /**
     * @return mixed|null value of the constant, null when it is not defined or empty
     */
    public static function configuredPath()
    {
        if (!defined(self::CONSTANT_NAME)) {
            return null;
        }
        $path = constant(self::CONSTANT_NAME);

        return null === $path || false === $path || '' === $path ? null : $path;
    }

    /**
     * @param mixed $path absolute path of a local PEM file with one or more CA certificates
     *
     * @throws \UnexpectedValueException
     */
    public static function load($path): string
    {
        if (!is_string($path) || false !== strpos($path, "\0")) {
            throw new \UnexpectedValueException(self::CONSTANT_NAME . ' must be a path of a PEM file');
        }
        // local absolute path only: no stream wrappers (http://, phar://, php://...), no relative paths
        if (false !== strpos($path, '://') || 1 !== preg_match('#^(/|[A-Za-z]:[\\\\/])#', $path)) {
            throw new \UnexpectedValueException(self::CONSTANT_NAME . ' must be an absolute path of a local file');
        }
        if (!is_file($path) || !is_readable($path)) {
            throw new \UnexpectedValueException(self::CONSTANT_NAME . ': file does not exist or is not readable');
        }
        $size = filesize($path);
        if (false === $size || $size > self::MAX_FILE_SIZE) {
            throw new \UnexpectedValueException(self::CONSTANT_NAME . ': file is too large');
        }
        $pem = file_get_contents($path);
        if (!is_string($pem) || !self::isCertificateBundle($pem)) {
            throw new \UnexpectedValueException(self::CONSTANT_NAME . ': file is not a PEM certificate');
        }

        return $pem;
    }

    /**
     * Only certificates are accepted: a file with anything else between or around them (e.g. a private key
     * or a certificate request) is rejected as a whole.
     */
    public static function isCertificateBundle(string $pem): bool
    {
        $block = '-----BEGIN CERTIFICATE-----[A-Za-z0-9+/=\s]+-----END CERTIFICATE-----';

        return 1 === preg_match('#^\s*(?:' . $block . '\s*)+$#D', $pem);
    }
}
