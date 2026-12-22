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

namespace Tpay\Util;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class Cache
{
    public const SUBDIR = 'tpay';

    public static function set(string $key, string $value, int $ttl = 3600): bool
    {
        $dir = self::ensureCacheDir();
        if ('' === $dir) {
            return false;
        }

        $file = $dir . md5($key);
        $expiresAt = time() + $ttl;
        $data = base64_encode((string) json_encode(['ttl' => $expiresAt, 'data' => $value]));

        return false !== @file_put_contents($file, $data, LOCK_EX);
    }

    /**
     * Atomically stores $value only when $key does not exist or has already expired.
     * Used for one-time nonces and cron execution locks.
     */
    public static function add(string $key, string $value, int $ttl = 3600): bool
    {
        $dir = self::ensureCacheDir();
        if ('' === $dir || $ttl <= 0) {
            return false;
        }

        $file = $dir . md5($key);
        $now = time();
        $payload = base64_encode((string) json_encode(['ttl' => $now + $ttl, 'data' => $value]));

        $fp = @fopen($file, 'c+');
        if (false === $fp) {
            return false;
        }

        try {
            if (!flock($fp, LOCK_EX)) {
                return false;
            }

            $existingRaw = stream_get_contents($fp);
            if (is_string($existingRaw) && '' !== $existingRaw) {
                $decoded = base64_decode($existingRaw, true);
                $existing = is_string($decoded) ? json_decode($decoded, true) : null;
                if (is_array($existing) && isset($existing['ttl']) && (int) $existing['ttl'] > $now) {
                    return false;
                }
            }

            ftruncate($fp, 0);
            rewind($fp);

            return false !== fwrite($fp, $payload) && fflush($fp);
        } finally {
            @flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    public static function get(string $key, $default = null)
    {
        $file = self::getCacheDir() . md5($key);

        if (is_file($file)) {
            $raw = @file_get_contents($file);
            $decoded = is_string($raw) ? base64_decode($raw, true) : false;
            $data = is_string($decoded) ? json_decode($decoded, true) : null;

            if (is_array($data) && isset($data['ttl']) && (int) $data['ttl'] > time() && array_key_exists('data', $data)) {
                return $data['data'];
            }

            @unlink($file);
        }

        return $default;
    }

    public static function delete(string $key): bool
    {
        $file = self::getCacheDir() . md5($key);
        if (is_file($file)) {
            return @unlink($file);
        }

        return true;
    }

    public static function erase()
    {
        $dir = self::getCacheDir();
        if (!is_dir($dir)) {
            return true;
        }

        $files = glob($dir . '*');
        if (!is_array($files)) {
            return true;
        }

        foreach ($files as $file) {
            if ($file === $dir) {
                continue;
            }

            if (is_file($file)) {
                @unlink($file);
            }
        }

        return true;
    }

    public static function getCacheDir(): string
    {
        if (defined('_PS_CACHE_DIR_')) {
            $base = rtrim((string) _PS_CACHE_DIR_, '/\\');
        } else {
            $base = rtrim((string) _PS_ROOT_DIR_, '/\\') . '/var/cache/' . _PS_ENV_;
        }

        return $base . '/' . self::SUBDIR . '/';
    }

    private static function ensureCacheDir(): string
    {
        $dir = self::getCacheDir();
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            return '';
        }

        return $dir;
    }
}
