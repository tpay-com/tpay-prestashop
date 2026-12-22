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
use Tpay\Util\NotificationShop;

/**
 * The notification is processed in the context of the shop of the paid order.
 */
class NotificationShopTest extends TestCase
{
    /**
     * @dataProvider provideBodies
     */
    public function testExtractCrc(string $body, ?string $expected): void
    {
        $this->assertSame($expected, NotificationShop::extractCrc($body));
    }

    public function provideBodies(): iterable
    {
        yield 'form' => ['id=1010&tr_id=TR-1&tr_crc=500-abc&tr_amount=10.00', '500-abc'];
        yield 'form urlencoded' => ['tr_crc=500%2Dabc%20&md5sum=x', '500-abc'];
        yield 'json' => ['{"id":"1010","tr_crc":"500-abc","tr_amount":"10.00"}', '500-abc'];
        yield 'json int' => ['{"tr_crc":500}', '500'];
        yield 'blik alias (json)' => ['{"type":"ALIAS_REGISTER","msg_value":{"value":"user_1_x"}}', null];
        yield 'no crc' => ['id=1010&tr_id=TR-1', null];
        yield 'empty crc' => ['tr_crc=', null];
        yield 'array crc' => ['tr_crc[]=1&tr_crc[]=2', null];
        yield 'json array crc' => ['{"tr_crc":["1"]}', null];
        yield 'empty body' => ['', null];
        yield 'too long crc' => ['tr_crc=' . str_repeat('a', 129), null];
    }

    public function testTooLargeBodyIsIgnored(): void
    {
        $this->assertNull(NotificationShop::extractCrc('tr_crc=1&x=' . str_repeat('a', 70000)));
    }

    public function testSameShop(): void
    {
        $this->assertTrue(NotificationShop::isSameShop(2, 2));
        $this->assertFalse(NotificationShop::isSameShop(2, 1));
        $this->assertFalse(NotificationShop::isSameShop(1, 2));
        $this->assertFalse(NotificationShop::isSameShop(0, 0));
    }
}
