<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup\Signature;

use Martive\EInvoice\Exception\InvalidValueException;

/**
 * An X.509 certificate from an SMP answer: the SMP's signing certificate or
 * an access point's certificate.
 *
 * The details (subject, issuer, serial number, validity) need ext-openssl;
 * without it they are null and only the bytes and the fingerprint are known.
 * Nothing here says the certificate is trustworthy; see SignatureCheck.
 */
final readonly class Certificate implements \Stringable
{
    private function __construct(
        /** The DER bytes. */
        public string $der,
        /** The subject as "CN=…, OU=…, O=…, C=…", or null without ext-openssl. */
        public ?string $subject,
        public ?string $issuer,
        /** Hexadecimal, upper case. */
        public ?string $serialNumber,
        public ?\DateTimeImmutable $notBefore,
        public ?\DateTimeImmutable $notAfter,
        /**
         * The subject's attributes, e.g. ["CN" => "POP000123", "C" => "SK"]; empty without ext-openssl.
         *
         * @var array<string, string>
         */
        public array $subjectAttributes,
    ) {}

    /**
     * Reads base64 DER (whitespace allowed) or PEM.
     *
     * @throws InvalidValueException
     */
    public static function fromBase64(string $base64): self
    {
        $body = \preg_replace('/-----(BEGIN|END) CERTIFICATE-----|\s+|&#13;/', '', $base64) ?? '';
        $der = \base64_decode($body, true);
        if ($der === false || $der === '' || $der[0] !== "\x30") {
            throw new InvalidValueException('The certificate is not base64-encoded DER.');
        }

        return self::fromDer($der);
    }

    /**
     * @throws InvalidValueException
     */
    public static function fromDer(string $der): self
    {
        if (!\function_exists('openssl_x509_parse')) {
            return new self($der, null, null, null, null, null, []);
        }
        $info = \openssl_x509_parse(self::toPem($der));
        if ($info === false) {
            throw new InvalidValueException('The certificate cannot be read as X.509.');
        }
        $subject = \is_array($info['subject'] ?? null) ? self::attributes($info['subject']) : [];
        $issuer = \is_array($info['issuer'] ?? null) ? self::attributes($info['issuer']) : [];
        $serial = $info['serialNumberHex'] ?? null;

        return new self(
            $der,
            self::name($subject),
            self::name($issuer),
            \is_string($serial) ? \strtoupper($serial) : null,
            self::time($info['validFrom_time_t'] ?? null),
            self::time($info['validTo_time_t'] ?? null),
            $subject,
        );
    }

    public function pem(): string
    {
        return self::toPem($this->der);
    }

    /** SHA-256 over the DER bytes, hexadecimal lower case. */
    public function sha256Fingerprint(): string
    {
        return \hash('sha256', $this->der);
    }

    public function isValidAt(\DateTimeImmutable $time): ?bool
    {
        if ($this->notBefore === null || $this->notAfter === null) {
            return null;
        }

        return $time >= $this->notBefore && $time <= $this->notAfter;
    }

    public function __toString(): string
    {
        return $this->subject ?? ('SHA-256 ' . $this->sha256Fingerprint());
    }

    /** @internal */
    public static function toPem(string $der): string
    {
        return "-----BEGIN CERTIFICATE-----\n" . \chunk_split(\base64_encode($der), 64, "\n") . "-----END CERTIFICATE-----\n";
    }

    /**
     * @param array<mixed> $name
     *
     * @return array<string, string>
     */
    private static function attributes(array $name): array
    {
        $attributes = [];
        foreach ($name as $key => $value) {
            if (\is_array($value)) {
                $value = \implode('+', \array_filter($value, 'is_string'));
            }
            if (\is_string($value)) {
                $attributes[(string) $key] = $value;
            }
        }

        return $attributes;
    }

    /** @param array<string, string> $attributes */
    private static function name(array $attributes): ?string
    {
        if ($attributes === []) {
            return null;
        }
        $parts = [];
        foreach (\array_reverse($attributes, true) as $key => $value) {
            $parts[] = $key . '=' . $value;
        }

        return \implode(', ', $parts);
    }

    private static function time(mixed $timestamp): ?\DateTimeImmutable
    {
        return \is_int($timestamp) ? (new \DateTimeImmutable('@' . $timestamp))->setTimezone(new \DateTimeZone('UTC')) : null;
    }
}
