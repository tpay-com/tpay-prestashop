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

use Psr\SimpleCache\CacheInterface;

class PsrCache implements CacheInterface
{
    public function get($key, $default = null)
    {
        $json = Cache::get($key);
        if (!is_string($json)) {
            return $default;
        }

        $value = json_decode($json, true);

        return null === $value ? $default : $value;
    }

    public function set($key, $value, $ttl = null)
    {
        if (null === $ttl) {
            return Cache::set($key, (string) json_encode($value));
        }

        if ($ttl instanceof \DateInterval) {
            $ttl = (new \DateTimeImmutable('@0'))->add($ttl)->getTimestamp();
        }

        $seconds = (int) $ttl;
        if ($seconds <= 0) {
            Cache::delete($key);

            return true;
        }

        return Cache::set($key, (string) json_encode($value), $seconds);
    }

    public function delete($key)
    {
        return Cache::delete($key);
    }

    public function clear()
    {
        return Cache::erase();
    }

    public function getMultiple($keys, $default = null)
    {
        $elements = [];
        foreach ($keys as $key) {
            $elements[] = $this->get($key, $default);
        }

        return $elements;
    }

    public function setMultiple($values, $ttl = null)
    {
        foreach ($values as $key => $value) {
            if (false === $this->set($key, $value, $ttl)) {
                return false;
            }
        }

        return true;
    }

    public function deleteMultiple($keys)
    {
        foreach ($keys as $key) {
            if (false === $this->delete($key)) {
                return false;
            }
        }

        return true;
    }

    public function has($key)
    {
        return null !== $this->get($key);
    }
}
