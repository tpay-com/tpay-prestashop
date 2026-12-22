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
use Tpay\Install\SchemaMigration;

/**
 * UNIQUE(crc) in tpay_transaction: duplicates are resolved before the index is added (CL-26-017).
 */
class SchemaMigrationTest extends TestCase
{
    public function testThePaidRowKeepsTheCrc(): void
    {
        $rows = [
            ['id' => '10', 'status' => 'pending'],
            ['id' => '11', 'status' => 'success'],
            ['id' => '12', 'status' => 'pending'],
        ];

        $this->assertSame(11, SchemaMigration::pickCanonicalRow($rows));
    }

    public function testTheNewestRowKeepsTheCrcOfPendingDuplicates(): void
    {
        // retry with TPAY_CRC_FORM = order_id: the last transaction of the order
        $rows = [
            ['id' => '10', 'status' => 'pending'],
            ['id' => '14', 'status' => 'pending'],
            ['id' => '12', 'status' => 'pending'],
        ];

        $this->assertSame(14, SchemaMigration::pickCanonicalRow($rows));
    }

    public function testUnknownStatusHasTheLowestPriority(): void
    {
        $rows = [
            ['id' => '20', 'status' => null],
            ['id' => '19', 'status' => 'pending'],
        ];

        $this->assertSame(19, SchemaMigration::pickCanonicalRow($rows));
    }

    public function testDuplicateCrcIsUniqueWithinTheIndexedPrefix(): void
    {
        $crc = str_repeat('a', 255);
        $first = SchemaMigration::duplicateCrc($crc, 1);
        $second = SchemaMigration::duplicateCrc($crc, 2);

        $this->assertSame('500#dup7', SchemaMigration::duplicateCrc('500', 7));
        $this->assertLessThanOrEqual(SchemaMigration::CRC_INDEX_LENGTH, strlen(SchemaMigration::duplicateCrc($crc, 2147483647)));
        $this->assertNotSame(
            substr($first, 0, SchemaMigration::CRC_INDEX_LENGTH),
            substr($second, 0, SchemaMigration::CRC_INDEX_LENGTH)
        );
        $this->assertNotSame(substr($crc, 0, SchemaMigration::CRC_INDEX_LENGTH), substr($first, 0, SchemaMigration::CRC_INDEX_LENGTH));
    }
}
