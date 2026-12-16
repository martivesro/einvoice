<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Peppol\Lookup\Support;

/**
 * An invented certificate hierarchy, generated once per test run: a root CA,
 * an SMP CA under it, an SMP signing certificate under that, an access point
 * certificate, and a self-signed "rogue" certificate that chains to nothing.
 */
final class TestPki
{
    private static ?self $instance = null;

    private function __construct(
        public readonly string $rootPem,
        public readonly string $smpCaPem,
        public readonly string $smpPem,
        public readonly \OpenSSLAsymmetricKey $smpKey,
        public readonly string $otherSmpPem,
        public readonly \OpenSSLAsymmetricKey $otherSmpKey,
        public readonly string $roguePem,
        public readonly \OpenSSLAsymmetricKey $rogueKey,
        public readonly string $accessPointPem,
    ) {}

    public static function get(): self
    {
        return self::$instance ??= self::generate();
    }

    public static function der(string $pem): string
    {
        $body = \preg_replace('/-----(BEGIN|END) CERTIFICATE-----|\s+/', '', $pem) ?? '';

        $der = \base64_decode($body, true);
        if ($der === false || $der === '') {
            throw new \LogicException('Not a PEM certificate.');
        }

        return $der;
    }

    private static function generate(): self
    {
        $config = \tempnam(\sys_get_temp_dir(), 'einvoice-pki-');
        if ($config === false) {
            throw new \LogicException('No temporary file for the OpenSSL configuration.');
        }
        \file_put_contents($config, <<<'CNF'
            [req]
            distinguished_name = dn
            [dn]
            [ca]
            basicConstraints = critical, CA:TRUE
            keyUsage = critical, keyCertSign, cRLSign
            subjectKeyIdentifier = hash
            [leaf]
            basicConstraints = critical, CA:FALSE
            keyUsage = critical, digitalSignature, keyEncipherment
            subjectKeyIdentifier = hash
            authorityKeyIdentifier = keyid
            CNF);

        try {
            $rootKey = self::key($config);
            $root = self::certificate(['C' => 'SK', 'O' => 'Invented Test PKI', 'CN' => 'INVENTED ROOT CA'], $rootKey, null, $rootKey, 'ca', $config, 1);
            $smpCaKey = self::key($config);
            $smpCa = self::certificate(['C' => 'SK', 'O' => 'Invented Test PKI', 'CN' => 'INVENTED SMP CA'], $smpCaKey, $root, $rootKey, 'ca', $config, 2);
            $smpKey = self::key($config);
            $smp = self::certificate(['C' => 'SK', 'O' => 'Vzorový SMP s.r.o.', 'OU' => 'INVENTED TEST SMP', 'CN' => 'PSK000001'], $smpKey, $smpCa, $smpCaKey, 'leaf', $config, 3);
            $otherSmpKey = self::key($config);
            $otherSmp = self::certificate(['C' => 'SK', 'O' => 'Iný SMP a.s.', 'OU' => 'INVENTED TEST SMP', 'CN' => 'PSK000002'], $otherSmpKey, $smpCa, $smpCaKey, 'leaf', $config, 4);
            $apKey = self::key($config);
            $accessPoint = self::certificate(['C' => 'SK', 'O' => 'Vzorový prístupový bod s.r.o.', 'OU' => 'INVENTED TEST AP', 'CN' => 'PSK000100'], $apKey, $smpCa, $smpCaKey, 'leaf', $config, 5);
            $rogueKey = self::key($config);
            $rogue = self::certificate(['C' => 'SK', 'O' => 'Vzorový SMP s.r.o.', 'OU' => 'INVENTED TEST SMP', 'CN' => 'PSK000001'], $rogueKey, null, $rogueKey, 'leaf', $config, 6);
        } finally {
            @\unlink($config);
            while (\openssl_error_string() !== false) {
                // OpenSSL queues harmless warnings about its default configuration
            }
        }

        return new self($root, $smpCa, $smp, $smpKey, $otherSmp, $otherSmpKey, $rogue, $rogueKey, $accessPoint);
    }

    private static function key(string $config): \OpenSSLAsymmetricKey
    {
        $key = \openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA, 'config' => $config]);
        if ($key === false) {
            throw new \LogicException('OpenSSL could not generate a test key.');
        }

        return $key;
    }

    /** @param array<string, string> $subject */
    private static function certificate(array $subject, \OpenSSLAsymmetricKey $key, ?string $issuerPem, \OpenSSLAsymmetricKey $issuerKey, string $section, string $config, int $serial): string
    {
        $options = ['digest_alg' => 'sha256', 'config' => $config, 'x509_extensions' => $section];
        $csr = \openssl_csr_new($subject, $key, $options);
        if ($csr === false || $csr === true) {
            throw new \LogicException('OpenSSL could not create a test CSR.');
        }
        $certificate = \openssl_csr_sign($csr, $issuerPem, $issuerKey, 30, $options, $serial);
        if ($certificate === false || !\openssl_x509_export($certificate, $pem) || !\is_string($pem)) {
            throw new \LogicException('OpenSSL could not sign a test certificate.');
        }

        return $pem;
    }
}
