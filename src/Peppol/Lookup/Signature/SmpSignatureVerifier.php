<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup\Signature;

use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Peppol\Lookup\Exception\SignatureVerificationException;

/**
 * Checks the enveloped XML signature of a SignedServiceMetadata document as
 * the Peppol SMP specification 1.4.0 (section 5.5) defines it.
 *
 * Only the shape the specification prescribes is accepted: one ds:Signature
 * as a child of the document element, one Reference to the whole document
 * (URI=""), the enveloped-signature transform, RSA with SHA-256 and C14N 1.0.
 * Stronger SHA-2 variants and exclusive C14N are accepted as well; anything
 * else (SHA-1, XPath transforms, references by ID) is refused rather than
 * half-checked. The caller reads its data from the same DOM, so content
 * outside the signed document cannot be slipped in.
 *
 * @internal
 */
final readonly class SmpSignatureVerifier
{
    private const DSIG = 'http://www.w3.org/2000/09/xmldsig#';

    private const C14N = 'http://www.w3.org/TR/2001/REC-xml-c14n-20010315';
    private const EXC_C14N = 'http://www.w3.org/2001/10/xml-exc-c14n#';
    private const ENVELOPED = 'http://www.w3.org/2000/09/xmldsig#enveloped-signature';

    private const SIGNATURE_METHODS = [
        'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256' => \OPENSSL_ALGO_SHA256,
        'http://www.w3.org/2001/04/xmldsig-more#rsa-sha384' => \OPENSSL_ALGO_SHA384,
        'http://www.w3.org/2001/04/xmldsig-more#rsa-sha512' => \OPENSSL_ALGO_SHA512,
    ];

    private const DIGEST_METHODS = [
        'http://www.w3.org/2001/04/xmlenc#sha256' => 'sha256',
        'http://www.w3.org/2001/04/xmldsig-more#sha384' => 'sha384',
        'http://www.w3.org/2001/04/xmlenc#sha512' => 'sha512',
    ];

    public function __construct(
        private ?TrustAnchors $trustAnchors = null,
    ) {}

    /**
     * @throws SignatureVerificationException
     */
    public function verify(\DOMDocument $document, string $context): SignatureCheck
    {
        if (!\extension_loaded('openssl')) {
            return new SignatureCheck(SignatureStatus::NotVerified, null, 'ext-openssl is not loaded, so the signature was not checked.');
        }
        $root = $document->documentElement;
        if ($root === null) {
            throw new SignatureVerificationException(\sprintf('%s: the document is empty.', $context));
        }

        $signature = null;
        $index = 0;
        $signatureIndex = -1;
        foreach ($root->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->namespaceURI === self::DSIG && $child->localName === 'Signature') {
                if ($signature !== null) {
                    throw new SignatureVerificationException(\sprintf('%s: the answer carries more than one signature.', $context));
                }
                $signature = $child;
                $signatureIndex = $index;
            }
            ++$index;
        }
        if ($signature === null) {
            throw new SignatureVerificationException(\sprintf('%s: the answer is not signed.', $context));
        }

        $signedInfo = self::onlyChild($signature, 'SignedInfo', $context);
        $c14n = self::algorithm(self::onlyChild($signedInfo, 'CanonicalizationMethod', $context));
        if ($c14n !== self::C14N && $c14n !== self::EXC_C14N) {
            throw new SignatureVerificationException(\sprintf('%s: the canonicalization method %s is not supported.', $context, $c14n));
        }
        $signatureMethod = self::algorithm(self::onlyChild($signedInfo, 'SignatureMethod', $context));
        $opensslAlgorithm = self::SIGNATURE_METHODS[$signatureMethod] ?? null;
        if ($opensslAlgorithm === null) {
            throw new SignatureVerificationException(\sprintf('%s: the signature method %s is not allowed.', $context, $signatureMethod));
        }

        $reference = self::onlyChild($signedInfo, 'Reference', $context);
        if (!$reference->hasAttribute('URI') || $reference->getAttribute('URI') !== '') {
            throw new SignatureVerificationException(\sprintf('%s: the signature does not cover the whole document (Reference URI is not "").', $context));
        }
        $referenceC14n = $this->transforms($reference, $context);
        $digestMethod = self::algorithm(self::onlyChild($reference, 'DigestMethod', $context));
        $hash = self::DIGEST_METHODS[$digestMethod] ?? null;
        if ($hash === null) {
            throw new SignatureVerificationException(\sprintf('%s: the digest method %s is not allowed.', $context, $digestMethod));
        }
        $expectedDigest = self::base64(self::onlyChild($reference, 'DigestValue', $context)->textContent, 'DigestValue', $context);

        // The enveloped-signature transform: the document without this
        // signature element, then canonicalized (comments removed, as URI="" requires).
        $copy = $document->cloneNode(true);
        $copyRoot = $copy instanceof \DOMDocument ? $copy->documentElement : null;
        $copySignature = $copyRoot?->childNodes->item($signatureIndex);
        if ($copyRoot === null || $copySignature === null) {
            throw new SignatureVerificationException(\sprintf('%s: the document could not be copied for checking.', $context));
        }
        $copyRoot->removeChild($copySignature);
        $canonical = $copy->C14N($referenceC14n === self::EXC_C14N, false);
        if ($canonical === false || !\hash_equals($expectedDigest, \hash($hash, $canonical, true))) {
            throw new SignatureVerificationException(\sprintf('%s: the content does not match the signed digest; the answer was changed after signing.', $context));
        }

        $signatureValue = self::base64(self::onlyChild($signature, 'SignatureValue', $context)->textContent, 'SignatureValue', $context);
        $signer = $this->signer($signature, $context);
        $canonicalSignedInfo = $signedInfo->C14N($c14n === self::EXC_C14N, false);
        $publicKey = \openssl_pkey_get_public($signer->pem());
        if ($canonicalSignedInfo === false || $publicKey === false) {
            throw new SignatureVerificationException(\sprintf('%s: the signing certificate has no usable public key.', $context));
        }
        $valid = \openssl_verify($canonicalSignedInfo, $signatureValue, $publicKey, $opensslAlgorithm);
        while (\openssl_error_string() !== false) {
            // drain OpenSSL's error queue so it does not leak into later calls
        }
        if ($valid !== 1) {
            throw new SignatureVerificationException(\sprintf('%s: the signature value does not match; the answer was not signed by the certificate it carries (%s).', $context, $signer));
        }

        if ($this->trustAnchors === null) {
            return new SignatureCheck(SignatureStatus::SignerNotChecked, $signer, 'The signature is intact, but no trust anchors were given, so the signer was not checked.');
        }
        if (!$this->chainsToAnchor($signer)) {
            throw new SignatureVerificationException(\sprintf('%s: the signing certificate (%s) does not chain to the given trust anchors, or is expired.', $context, $signer));
        }

        return new SignatureCheck(SignatureStatus::Trusted, $signer, 'The signature is intact and the signer chains to the given trust anchors. Revocation was not checked.');
    }

    /**
     * Allowed: the enveloped-signature transform, optionally followed by one
     * C14N transform. Returns the canonicalization to apply afterwards.
     *
     * @throws SignatureVerificationException
     */
    private function transforms(\DOMElement $reference, string $context): string
    {
        $algorithms = [];
        foreach (self::children($reference, 'Transforms') as $transforms) {
            foreach (self::children($transforms, 'Transform') as $transform) {
                if ($transform->getElementsByTagNameNS('*', '*')->length > 0) {
                    throw new SignatureVerificationException(\sprintf('%s: transforms with parameters are not supported.', $context));
                }
                $algorithms[] = self::algorithm($transform);
            }
        }
        if ($algorithms === [self::ENVELOPED]) {
            return self::C14N;
        }
        if (\count($algorithms) === 2 && $algorithms[0] === self::ENVELOPED && \in_array($algorithms[1], [self::C14N, self::EXC_C14N], true)) {
            return $algorithms[1];
        }

        throw new SignatureVerificationException(\sprintf('%s: the reference transforms (%s) are not the enveloped signature the SMP specification requires.', $context, \implode(', ', $algorithms)));
    }

    /**
     * @throws SignatureVerificationException
     */
    private function signer(\DOMElement $signature, string $context): Certificate
    {
        foreach (self::children($signature, 'KeyInfo') as $keyInfo) {
            foreach (self::children($keyInfo, 'X509Data') as $data) {
                foreach (self::children($data, 'X509Certificate') as $certificate) {
                    try {
                        return Certificate::fromBase64($certificate->textContent);
                    } catch (InvalidValueException $e) {
                        throw new SignatureVerificationException(\sprintf('%s: the signing certificate cannot be read: %s', $context, $e->getMessage()), 0, $e);
                    }
                }
            }
        }

        throw new SignatureVerificationException(\sprintf('%s: the signature carries no X509Certificate.', $context));
    }

    private function chainsToAnchor(Certificate $signer): bool
    {
        \assert($this->trustAnchors !== null);
        $file = \tempnam(\sys_get_temp_dir(), 'peppol-anchors-');
        if ($file === false) {
            return false;
        }
        try {
            if (\file_put_contents($file, \implode('', $this->trustAnchors->pems)) === false) {
                return false;
            }
            $result = \openssl_x509_checkpurpose($signer->pem(), \X509_PURPOSE_ANY, [$file]);
            while (\openssl_error_string() !== false) {
                // drain the error queue
            }

            return $result === true;
        } finally {
            @\unlink($file);
        }
    }

    /**
     * @throws SignatureVerificationException
     */
    private static function onlyChild(\DOMElement $parent, string $name, string $context): \DOMElement
    {
        $found = self::children($parent, $name);
        if (\count($found) !== 1) {
            throw new SignatureVerificationException(\sprintf('%s: the signature must have exactly one %s in %s, found %d.', $context, $name, $parent->localName, \count($found)));
        }

        return $found[0];
    }

    /** @return list<\DOMElement> */
    private static function children(\DOMElement $parent, string $name): array
    {
        $found = [];
        foreach ($parent->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->namespaceURI === self::DSIG && $child->localName === $name) {
                $found[] = $child;
            }
        }

        return $found;
    }

    private static function algorithm(\DOMElement $element): string
    {
        return $element->getAttribute('Algorithm');
    }

    /**
     * @throws SignatureVerificationException
     */
    private static function base64(string $text, string $what, string $context): string
    {
        $bytes = \base64_decode(\preg_replace('/\s+/', '', $text) ?? '', true);
        if ($bytes === false || $bytes === '') {
            throw new SignatureVerificationException(\sprintf('%s: the %s is not base64.', $context, $what));
        }

        return $bytes;
    }
}
