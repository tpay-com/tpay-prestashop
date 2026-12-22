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
use Tpay\Util\BlikAlias;
use Tpay\Util\NotificationShop;

/**
 * BLIK One-Click alias notifications (CL-26-015).
 */
class BlikAliasTest extends TestCase
{
    /**
     * @dataProvider provideAliases
     *
     * @param mixed $alias
     */
    public function testCustomerId($alias, ?int $expected): void
    {
        $this->assertSame($expected, BlikAlias::customerId($alias));
    }

    public function provideAliases(): iterable
    {
        yield 'alias of the module' => ['user_15_aB3x9', 15];
        yield 'long random part' => ['user_7_' . str_repeat('a', 64), 7];
        yield 'no random part' => ['user_15_', null];
        yield 'no user id' => ['user__abc', null];
        yield 'zero' => ['user_0_abc', null];
        yield 'leading zero' => ['user_015_abc', null];
        yield 'out of int range' => ['user_9999999999_abc', null];
        yield 'other prefix' => ['client_15_abc', null];
        yield 'no separator (explode()[1] warning before)' => ['user', null];
        yield 'extra parts' => ['user_15_abc_def', null];
        yield 'special characters' => ['user_15_ab<c', null];
        yield 'new line' => ["user_15_abc\n", null];
        yield 'too long' => ['user_7_' . str_repeat('a', 65), null];
        yield 'not a string' => [15, null];
        yield 'null' => [null, null];
    }

    public function testExpiredRegistrationIsDetected(): void
    {
        $now = (new \DateTime('2026-12-19 12:00:00', new \DateTimeZone('Europe/Warsaw')))->getTimestamp();

        $this->assertTrue(BlikAlias::isExpired('2026-12-19 11:59:59', $now));
        $this->assertFalse(BlikAlias::isExpired('2026-12-19 12:00:01', $now));
        $this->assertFalse(BlikAlias::isExpired('2030-01-01 00:00:00', $now));
        // unknown format or no date: not treated as expired
        $this->assertFalse(BlikAlias::isExpired('19.12.2026', $now));
        $this->assertFalse(BlikAlias::isExpired('', $now));
        $this->assertFalse(BlikAlias::isExpired(null, $now));
    }

    /**
     * @dataProvider provideBodies
     */
    public function testExtractBlikAlias(string $body, ?string $expected): void
    {
        $this->assertSame($expected, NotificationShop::extractBlikAlias($body));
    }

    public function provideBodies(): iterable
    {
        yield 'json register' => ['{"id":"1010","event":"ALIAS_REGISTER","msg_value":{"value":"user_1_x","type":"UID"}}', 'user_1_x'];
        yield 'json unregister' => ['{"id":"1010","event":"ALIAS_UNREGISTER","msg_value":{"value":"user_2_y"}}', 'user_2_y'];
        yield 'form' => ['id=1010&event=ALIAS_EXPIRED&msg_value%5Bvalue%5D=user_3_z', 'user_3_z'];
        yield 'payment notification' => ['id=1010&tr_id=TR-1&tr_crc=500-abc', null];
        yield 'other event' => ['{"event":"TRANSACTION","msg_value":{"value":"user_1_x"}}', null];
        yield 'value not a string' => ['{"event":"ALIAS_REGISTER","msg_value":{"value":["x"]}}', null];
        yield 'msg_value not an object' => ['{"event":"ALIAS_REGISTER","msg_value":"user_1_x"}', null];
        yield 'empty' => ['', null];
    }
}
