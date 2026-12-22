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
use Tpay\Service\PaymentOptions\PaymentOptionsService;

/**
 * Channel lists are cached per environment and merchant account, never under one shared key (CL-26-013).
 */
class ChannelsCacheTest extends TestCase
{
    public function testCacheKeyDependsOnEnvironmentAndAccount(): void
    {
        $keys = [
            PaymentOptionsService::buildChannelsCacheKey(false, 'client-a'),
            PaymentOptionsService::buildChannelsCacheKey(true, 'client-a'),
            PaymentOptionsService::buildChannelsCacheKey(false, 'client-b'),
            PaymentOptionsService::buildChannelsCacheKey(true, 'client-b'),
        ];

        $this->assertCount(4, array_unique($keys));
        $this->assertNotContains('channels', $keys);
        $this->assertSame($keys[0], PaymentOptionsService::buildChannelsCacheKey(false, 'client-a'));
    }

    public function testAvailableChannelsAreIndexedById(): void
    {
        $channels = PaymentOptionsService::indexAvailableChannels([
            ['id' => '84', 'available' => true, 'name' => 'A'],
            ['id' => '85', 'available' => false, 'name' => 'B'],
            ['id' => '0', 'available' => true, 'name' => 'C'],
            ['available' => true, 'name' => 'no id'],
            'not an array',
        ]);

        $this->assertSame(['84', '0'], array_map('strval', array_keys($channels)));
        $this->assertSame('A', $channels['84']['name']);
        // a list position is not a channel id (before: index 0 and channel "0" collided)
        $this->assertSame('C', $channels['0']['name']);
    }
}
