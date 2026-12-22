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
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tpay\OpenApi\Api\TpayApi;
use Tpay\OpenApi\Http\Psr7\Response;
use Tpay\OpenApi\Http\Psr7Factory;
use Tpay\OpenApi\Http\Transport;
use Tpay\OpenApi\Utilities\Cache as SdkCache;
use Tpay\Util\Cache;
use Tpay\Util\PsrCache;

/**
 * The cache adapter of the module keeps values as JSON in files. The access token of the Tpay API has to survive
 * that, otherwise a new token is requested for every API call.
 */
class PsrCacheTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        if (!defined('_PS_CACHE_DIR_')) {
            $dir = sys_get_temp_dir() . '/tpay-cache-test-' . bin2hex(random_bytes(6)) . '/';
            mkdir($dir, 0700, true);
            define('_PS_CACHE_DIR_', $dir);
        }
    }

    protected function tearDown(): void
    {
        Cache::erase();
    }

    public function testAccessTokenIsRequestedOnceForManyApiObjects(): void
    {
        $client = $this->tpayClient();

        $this->tpayApi($client)->transactions()->getTransactions();
        $this->tpayApi($client)->transactions()->getTransactions();

        $this->assertSame(['/oauth/auth', '/transactions', '/transactions'], $client->paths);
        $this->assertSame(['Bearer token-1', 'Bearer token-1'], $client->authorizations);
    }

    public function testEntryDamagedByAnOlderVersionIsReplaced(): void
    {
        $client = $this->tpayClient();
        $this->tpayApi($client)->transactions()->getTransactions();
        $files = glob(Cache::getCacheDir() . '*');
        $this->assertCount(1, $files);
        // what the module wrote before: json_encode() of the Token object of the SDK
        $damaged = '{"strictCheck":true,"issued_at":{},"scope":{},"expires_in":{},"token_type":{},"client_id":{},"access_token":{}}';
        file_put_contents($files[0], base64_encode(json_encode(['ttl' => time() + 7100, 'data' => $damaged])));
        $client->paths = [];

        $this->tpayApi($client)->transactions()->getTransactions();
        $this->tpayApi($client)->transactions()->getTransactions();

        $this->assertSame(['/oauth/auth', '/transactions', '/transactions'], $client->paths);
    }

    public function testValuesAreReadBackAsWritten(): void
    {
        $cache = new PsrCache();
        $token = ['issued_at' => 1794507724, 'expires_in' => 7200, 'access_token' => 'abc'];

        $this->assertTrue($cache->set('token', $token, 60));
        $this->assertTrue($cache->set('text', "-----BEGIN CERTIFICATE-----\nżółć\n", 60));

        $this->assertSame($token, $cache->get('token'));
        $this->assertSame("-----BEGIN CERTIFICATE-----\nżółć\n", $cache->get('text'));
        $this->assertTrue($cache->has('token'));
    }

    public function testMissingOrExpiredEntryGivesTheDefault(): void
    {
        $cache = new PsrCache();
        $cache->set('expired', 'value', -1);

        $this->assertNull($cache->get('missing'));
        $this->assertSame('default', $cache->get('missing', 'default'));
        $this->assertSame('default', $cache->get('expired', 'default'));
        $this->assertFalse($cache->has('missing'));
    }

    public function testEntryThatIsNotJsonGivesTheDefault(): void
    {
        Cache::set('raw', 'O:8:"stdClass":0:{}', 60);

        $this->assertNull((new PsrCache())->get('raw'));
        $this->assertSame('default', (new PsrCache())->get('raw', 'default'));
    }

    private function tpayApi(ClientInterface $client): TpayApi
    {
        return new TpayApi(new SdkCache(null, new PsrCache()), '1010-abc', 'secret', false, null, null, new Transport($client));
    }

    /** @return ClientInterface client issuing token-1, token-2, ... and answering other requests with an empty list */
    private function tpayClient(): ClientInterface
    {
        return new class implements ClientInterface {
            /** @var list<string> */
            public $paths = [];

            /** @var list<string> */
            public $authorizations = [];

            /** @var int */
            private $issued = 0;

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $path = $request->getUri()->getPath();
                $this->paths[] = $path;
                $body = '[]';
                if ('/oauth/auth' === $path) {
                    $body = json_encode(['issued_at' => time(), 'expires_in' => 7200, 'access_token' => 'token-' . ++$this->issued]);
                } else {
                    $this->authorizations[] = $request->getHeaderLine('Authorization');
                }

                return new Response(200, [], (new Psr7Factory())->createStream($body));
            }
        };
    }
}
