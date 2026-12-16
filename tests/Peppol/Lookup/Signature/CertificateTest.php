<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Peppol\Lookup\Signature;

use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Peppol\Lookup\Signature\Certificate;
use Martive\EInvoice\Peppol\Lookup\Signature\TrustAnchors;
use Martive\EInvoice\Tests\Peppol\Lookup\Support\TestPki;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('openssl')]
final class CertificateTest extends TestCase
{
    public function testReadsTheDetailsOfACertificate(): void
    {
        $pem = TestPki::get()->smpPem;
        $certificate = Certificate::fromBase64(\chunk_split(\base64_encode(TestPki::der($pem)), 76, "&#13;\n"));

        self::assertSame('CN=PSK000001, OU=INVENTED TEST SMP, O=Vzorový SMP s.r.o., C=SK', $certificate->subject);
        self::assertSame('CN=INVENTED SMP CA, O=Invented Test PKI, C=SK', $certificate->issuer);
        self::assertSame('03', $certificate->serialNumber);
        self::assertSame('PSK000001', $certificate->subjectAttributes['CN'] ?? null);
        self::assertSame(\hash('sha256', TestPki::der($pem)), $certificate->sha256Fingerprint());
        self::assertTrue($certificate->isValidAt(new \DateTimeImmutable()));
        self::assertFalse($certificate->isValidAt(new \DateTimeImmutable('+1 year')));
        self::assertSame(TestPki::der($pem), Certificate::fromBase64($certificate->pem())->der);
        self::assertSame($certificate->subject, (string) $certificate);
    }

    public function testRefusesWhatIsNotACertificate(): void
    {
        $this->expectException(InvalidValueException::class);
        Certificate::fromBase64('bm90IGEgY2VydGlmaWNhdGU=');
    }

    public function testRefusesDerThatIsNotX509(): void
    {
        $this->expectException(InvalidValueException::class);
        Certificate::fromBase64(\base64_encode("\x30\x03\x02\x01\x01"));
    }

    public function testReadsTrustAnchorsFromPemAndFiles(): void
    {
        $pki = TestPki::get();
        $file = \tempnam(\sys_get_temp_dir(), 'anchor-');
        self::assertIsString($file);
        try {
            \file_put_contents($file, TestPki::der($pki->rootPem));
            $anchors = TrustAnchors::fromFiles($file);
            $both = TrustAnchors::fromPem($pki->rootPem . "\n" . $pki->smpCaPem);
        } finally {
            \unlink($file);
        }

        self::assertCount(1, $anchors->certificates());
        self::assertSame('CN=INVENTED ROOT CA, O=Invented Test PKI, C=SK', $anchors->certificates()[0]->subject);
        self::assertCount(2, $both->pems);
    }

    public function testRefusesTrustAnchorsWithoutCertificate(): void
    {
        $this->expectException(InvalidValueException::class);
        TrustAnchors::fromPem('nothing here');
    }

    public function testRefusesAMissingTrustAnchorFile(): void
    {
        $this->expectException(InvalidValueException::class);
        TrustAnchors::fromFiles('/nonexistent/anchor.pem');
    }
}
