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
use Tpay\Util\JwsRootCa;

/**
 * TPAY_JWS_ROOT_CA_FILE constant as the only override of the downloaded Tpay CA; an unusable file is an error.
 */
class JwsRootCaTest extends TestCase
{
    private const PEM = "-----BEGIN CERTIFICATE-----\nMIIBszCCAVmgAwIBAgIUJ1dGVzdA==\n-----END CERTIFICATE-----\n";

    /** @var string[] */
    private $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
    }

    public function testConstantName(): void
    {
        $this->assertSame('TPAY_JWS_ROOT_CA_FILE', JwsRootCa::CONSTANT_NAME);
    }

    public function testWithoutConstantSdkRootCaIsUsed(): void
    {
        $this->assertFalse(defined('TPAY_JWS_ROOT_CA_FILE'));
        $this->assertFalse(JwsRootCa::isCustom());
        $this->assertNull(JwsRootCa::configuredPath());
        $this->assertNull(JwsRootCa::fromDeployConfiguration());
    }

    /**
     * Request, cookies, environment and server variables must not be a source of the trust anchor.
     */
    public function testRequestAndEnvironmentAreNotASource(): void
    {
        $file = $this->file(self::PEM);
        $_GET['TPAY_JWS_ROOT_CA_FILE'] = $_POST['TPAY_JWS_ROOT_CA_FILE'] = $_COOKIE['TPAY_JWS_ROOT_CA_FILE'] = $file;
        $_REQUEST['TPAY_JWS_ROOT_CA_FILE'] = $_SERVER['TPAY_JWS_ROOT_CA_FILE'] = $_SERVER['HTTP_TPAY_JWS_ROOT_CA_FILE'] = $file;
        $_ENV['TPAY_JWS_ROOT_CA_FILE'] = $file;
        putenv('TPAY_JWS_ROOT_CA_FILE=' . $file);

        try {
            $this->assertFalse(JwsRootCa::isCustom());
            $this->assertNull(JwsRootCa::fromDeployConfiguration());
        } finally {
            putenv('TPAY_JWS_ROOT_CA_FILE');
            unset(
                $_GET['TPAY_JWS_ROOT_CA_FILE'],
                $_POST['TPAY_JWS_ROOT_CA_FILE'],
                $_COOKIE['TPAY_JWS_ROOT_CA_FILE'],
                $_REQUEST['TPAY_JWS_ROOT_CA_FILE'],
                $_SERVER['TPAY_JWS_ROOT_CA_FILE'],
                $_SERVER['HTTP_TPAY_JWS_ROOT_CA_FILE'],
                $_ENV['TPAY_JWS_ROOT_CA_FILE']
            );
        }
    }

    /**
     * @runInSeparateProcess
     *
     * @preserveGlobalState disabled
     */
    public function testConstantWithValidFile(): void
    {
        $file = $this->file(self::PEM . "\n" . self::PEM);
        define('TPAY_JWS_ROOT_CA_FILE', $file);

        $this->assertTrue(JwsRootCa::isCustom());
        $this->assertSame($file, JwsRootCa::configuredPath());
        $this->assertSame(self::PEM . "\n" . self::PEM, JwsRootCa::fromDeployConfiguration());
    }

    /**
     * @runInSeparateProcess
     *
     * @preserveGlobalState disabled
     */
    public function testConstantWithMissingFileFailsClosed(): void
    {
        define('TPAY_JWS_ROOT_CA_FILE', sys_get_temp_dir() . '/tpay-no-such-root-ca-' . uniqid('', true) . '.pem');

        $this->assertTrue(JwsRootCa::isCustom());
        $this->expectException(\UnexpectedValueException::class);
        JwsRootCa::fromDeployConfiguration();
    }

    /**
     * @runInSeparateProcess
     *
     * @preserveGlobalState disabled
     */
    public function testEmptyConstantMeansSdkRootCa(): void
    {
        define('TPAY_JWS_ROOT_CA_FILE', '');

        $this->assertFalse(JwsRootCa::isCustom());
        $this->assertNull(JwsRootCa::fromDeployConfiguration());
    }

    public function testLoadReturnsFileContent(): void
    {
        $this->assertSame(self::PEM, JwsRootCa::load($this->file(self::PEM)));
    }

    /**
     * @dataProvider provideInvalidPaths
     *
     * @param mixed $path
     */
    public function testLoadRejectsInvalidPath($path): void
    {
        $this->expectException(\UnexpectedValueException::class);
        JwsRootCa::load($path);
    }

    public function provideInvalidPaths(): iterable
    {
        yield 'true' => [true];
        yield 'int' => [1];
        yield 'array' => [['/etc/ssl/cert.pem']];
        yield 'relative path' => ['certs/root.pem'];
        yield 'relative path with dots' => ['../root.pem'];
        yield 'https url' => ['https://secure.tpay.com/x509/tpay-jws-root.pem'];
        yield 'http url' => ['http://example.com/root.pem'];
        yield 'file wrapper' => ['file:///etc/ssl/cert.pem'];
        yield 'phar wrapper' => ['phar:///tmp/x.phar/root.pem'];
        yield 'php wrapper' => ['php://input'];
        yield 'data wrapper' => ['data://text/plain;base64,LS0tLS1CRUdJTiBDRVJUSUZJQ0FURS0tLS0t'];
        yield 'null byte' => ["/tmp/root.pem\0.txt"];
        yield 'missing file' => ['/nonexistent-tpay/root.pem'];
        yield 'directory' => [sys_get_temp_dir()];
    }

    /**
     * @dataProvider provideInvalidContents
     */
    public function testLoadRejectsFileThatIsNotACertificate(string $content): void
    {
        $file = $this->file($content);

        $this->expectException(\UnexpectedValueException::class);
        JwsRootCa::load($file);
    }

    public function provideInvalidContents(): iterable
    {
        yield 'empty' => [''];
        yield 'text' => ['not a certificate'];
        yield 'php code' => ['<?php echo 1;'];
        yield 'private key only' => ["-----BEGIN PRIVATE KEY-----\nMIIB\n-----END PRIVATE KEY-----\n"];
        yield 'certificate with a private key' => [self::PEM . "-----BEGIN PRIVATE KEY-----\nMIIB\n-----END PRIVATE KEY-----\n"];
        yield 'certificate with text before' => ['x' . self::PEM];
        yield 'unterminated certificate' => ["-----BEGIN CERTIFICATE-----\nMIIB\n"];
        yield 'too large' => [str_repeat(self::PEM, 1 + (int) (JwsRootCa::MAX_FILE_SIZE / strlen(self::PEM)))];
    }

    public function testCertificateBundle(): void
    {
        $this->assertTrue(JwsRootCa::isCertificateBundle(self::PEM));
        $this->assertTrue(JwsRootCa::isCertificateBundle("\r\n" . str_replace("\n", "\r\n", self::PEM . self::PEM)));
        $this->assertFalse(JwsRootCa::isCertificateBundle(''));
        $this->assertFalse(JwsRootCa::isCertificateBundle(self::PEM . 'x'));
    }

    private function file(string $content): string
    {
        $file = tempnam(sys_get_temp_dir(), 'tpay-root-ca-');
        file_put_contents($file, $content);

        return $this->files[] = $file;
    }
}
