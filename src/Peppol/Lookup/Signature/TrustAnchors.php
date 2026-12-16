<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup\Signature;

use Martive\EInvoice\Exception\InvalidValueException;

/**
 * The certificates an SMP signing certificate must chain to.
 *
 * For Peppol, give the root CA and the SMP CA of the network you query (for
 * production in December 2026: "PEPPOL Root CA - G3" and "PEPPOL SERVICE
 * METADATA PUBLISHER CA - G3"), obtained from OpenPeppol, and nothing else:
 * an access point CA in this set would let any access point sign SMP data.
 * This library does not ship them; see docs/peppol-lookup.md.
 */
final readonly class TrustAnchors
{
    /** @param non-empty-list<string> $pems */
    private function __construct(
        public array $pems,
    ) {}

    /**
     * One or more PEM blocks, possibly several in one string.
     *
     * @throws InvalidValueException
     */
    public static function fromPem(string ...$pem): self
    {
        $blocks = [];
        foreach ($pem as $text) {
            if (\preg_match_all('/-----BEGIN CERTIFICATE-----[A-Za-z0-9+\/=\s]+-----END CERTIFICATE-----/', $text, $matches) > 0) {
                foreach ($matches[0] as $block) {
                    Certificate::fromBase64($block); // refuses what is not a certificate
                    $blocks[] = $block . "\n";
                }
            }
        }
        if ($blocks === []) {
            throw new InvalidValueException('No PEM certificate was given as a trust anchor.');
        }

        return new self($blocks);
    }

    /**
     * Reads PEM files (DER files are accepted too).
     *
     * @throws InvalidValueException
     */
    public static function fromFiles(string ...$paths): self
    {
        $pems = [];
        foreach ($paths as $path) {
            $content = \is_file($path) ? \file_get_contents($path) : false;
            if ($content === false) {
                throw new InvalidValueException(\sprintf('The trust anchor file "%s" cannot be read.', $path));
            }
            $pems[] = \str_contains($content, '-----BEGIN CERTIFICATE-----') ? $content : Certificate::fromDer($content)->pem();
        }

        return self::fromPem(...$pems);
    }

    /** @return list<Certificate> */
    public function certificates(): array
    {
        return \array_map(Certificate::fromBase64(...), $this->pems);
    }
}
