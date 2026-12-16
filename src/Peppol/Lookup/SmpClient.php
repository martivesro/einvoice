<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup;

use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Exception\MalformedXmlException;
use Martive\EInvoice\Exception\UnsafeXmlException;
use Martive\EInvoice\Peppol\Lookup\Exception\SignatureVerificationException;
use Martive\EInvoice\Peppol\Lookup\Exception\SmpResponseException;
use Martive\EInvoice\Peppol\Lookup\Exception\SmpTransportException;
use Martive\EInvoice\Peppol\Lookup\Signature\Certificate;
use Martive\EInvoice\Peppol\Lookup\Signature\SignatureCheck;
use Martive\EInvoice\Peppol\Lookup\Signature\SignatureStatus;
use Martive\EInvoice\Peppol\Lookup\Signature\SmpSignatureVerifier;
use Martive\EInvoice\Xml\SafeXml;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Reads a Peppol SMP (specification 1.4.0, the busdox SMP 1.0 REST binding)
 * whose base URL you already know: the service group of a participant and
 * the signed service metadata for one document type. ParticipantLookup finds
 * the URL through the SML and calls this.
 */
final readonly class SmpClient
{
    private const NS_SMP = 'http://busdox.org/serviceMetadata/publishing/1.0/';
    private const NS_IDS = 'http://busdox.org/transport/identifiers/1.0/';
    private const NS_WSA = 'http://www.w3.org/2005/08/addressing';

    private const NOT_FOUND = '404';

    private SmpSignatureVerifier $verifier;

    public function __construct(
        private ClientInterface $httpClient,
        private RequestFactoryInterface $requestFactory,
        private LookupOptions $options = new LookupOptions(),
        private ?LookupCache $cache = null,
    ) {
        $this->verifier = new SmpSignatureVerifier($options->trustAnchors);
    }

    /**
     * The document types the SMP lists for the participant, or null when the
     * SMP does not know the participant (HTTP 404).
     *
     * @throws SmpTransportException
     * @throws SmpResponseException
     */
    public function serviceGroup(string $smpUrl, ParticipantIdentifier $participant): ?ServiceGroup
    {
        $smpUrl = SmlLocator::checkUrl($smpUrl, $this->options->allowHttpSmp, 'The SMP URL');
        $url = $smpUrl . '/' . \rawurlencode($participant->uri());
        $context = \sprintf('The SMP service group of %s', $participant);
        $body = $this->fetch($url, $context);
        if ($body === null) {
            return null;
        }
        $document = $this->load($body, $context);
        $root = $this->root($document, 'ServiceGroup', $context);
        $xpath = self::xpath($document);

        $this->checkParticipant($xpath, $root, $participant, $context);

        $documentTypes = [];
        $unreadable = [];
        foreach (self::nodes($xpath, 'smp:ServiceMetadataReferenceCollection/smp:ServiceMetadataReference', $root) as $reference) {
            $href = $reference->getAttribute('href');
            $documentType = self::documentTypeFromHref($href);
            if ($documentType === null) {
                $unreadable[] = $href;
                continue;
            }
            $documentTypes[] = $documentType;
        }

        return new ServiceGroup($participant, $smpUrl, $documentTypes, $unreadable);
    }

    /**
     * The signed metadata of one document type, following one SMP redirect,
     * or null when the SMP has none for it (HTTP 404).
     *
     * @throws SmpTransportException
     * @throws SmpResponseException
     * @throws SignatureVerificationException
     */
    public function serviceMetadata(string $smpUrl, ParticipantIdentifier $participant, DocumentTypeIdentifier $documentType): ?ServiceMetadata
    {
        $smpUrl = SmlLocator::checkUrl($smpUrl, $this->options->allowHttpSmp, 'The SMP URL');
        $url = $smpUrl . '/' . \rawurlencode($participant->uri()) . '/services/' . \rawurlencode($documentType->uri());

        return $this->readMetadata($url, $participant, $documentType, null);
    }

    /**
     * @param array{string, string}|null $redirect the URL that redirected here and the CertificateUID it named
     *
     * @throws SmpTransportException
     * @throws SmpResponseException
     * @throws SignatureVerificationException
     */
    private function readMetadata(string $url, ParticipantIdentifier $participant, DocumentTypeIdentifier $documentType, ?array $redirect): ?ServiceMetadata
    {
        $context = \sprintf('The SMP metadata of %s for %s', $participant, $documentType->value);
        $body = $this->fetch($url, $context);
        if ($body === null) {
            return null;
        }
        $document = $this->load($body, $context);
        $root = $this->root($document, 'SignedServiceMetadata', $context);
        $signature = $this->verifier->verify($document, $context);
        if ($this->options->requireTrustedSignature && !$signature->isTrusted()) {
            throw new SignatureVerificationException(\sprintf('%s: a trusted signature is required, but %s', $context, \lcfirst($signature->note)));
        }

        $xpath = self::xpath($document);
        $redirectElement = self::nodes($xpath, 'smp:ServiceMetadata/smp:Redirect', $root)[0] ?? null;
        if ($redirectElement !== null) {
            if ($redirect !== null) {
                throw new SmpResponseException(\sprintf('%s: the SMP redirect leads to another redirect; only one is allowed.', $context));
            }
            $target = SmlLocator::checkUrl(\trim($redirectElement->getAttribute('href')), $this->options->allowHttpSmp, \sprintf('%s: the redirect target', $context));
            $uid = self::text($xpath, 'smp:CertificateUID', $redirectElement);

            return $this->readMetadata($target, $participant, $documentType, [$url, $uid]);
        }

        $information = self::nodes($xpath, 'smp:ServiceMetadata/smp:ServiceInformation', $root)[0] ?? null;
        if ($information === null) {
            throw new SmpResponseException(\sprintf('%s: the answer has neither ServiceInformation nor Redirect.', $context));
        }
        if ($redirect !== null) {
            $this->checkRedirectCertificate($signature, $redirect[1], $context);
        }
        $this->checkParticipant($xpath, $information, $participant, $context);
        $answeredType = new DocumentTypeIdentifier(
            self::text($xpath, 'ids:DocumentIdentifier/@scheme', $information),
            self::text($xpath, 'ids:DocumentIdentifier', $information),
        );
        if (!$answeredType->equals($documentType)) {
            throw new SmpResponseException(\sprintf('%s: the SMP answered for another document type, "%s".', $context, \substr($answeredType->uri(), 0, 300)));
        }

        $processes = [];
        foreach (self::nodes($xpath, 'smp:ProcessList/smp:Process', $information) as $process) {
            $endpoints = [];
            foreach (self::nodes($xpath, 'smp:ServiceEndpointList/smp:Endpoint', $process) as $endpoint) {
                $endpoints[] = $this->endpoint($xpath, $endpoint, $context);
            }
            $processes[] = new ServiceProcess(
                new ProcessIdentifier(
                    self::text($xpath, 'ids:ProcessIdentifier/@scheme', $process),
                    self::text($xpath, 'ids:ProcessIdentifier', $process),
                ),
                $endpoints,
            );
        }

        return new ServiceMetadata($participant, $documentType, $processes, $signature, $url, $redirect[0] ?? null);
    }

    /**
     * @throws SmpResponseException
     */
    private function endpoint(\DOMXPath $xpath, \DOMElement $endpoint, string $context): Endpoint
    {
        $text = static fn(string $path): string => self::text($xpath, $path, $endpoint);
        $optional = static fn(string $path): ?string => $text($path) === '' ? null : $text($path);
        try {
            $certificate = $text('smp:Certificate') === '' ? null : Certificate::fromBase64($text('smp:Certificate'));
        } catch (InvalidValueException) {
            $certificate = null; // lenient: an unreadable certificate does not hide the endpoint
        }

        return new Endpoint(
            $endpoint->getAttribute('transportProfile'),
            $text('wsa:EndpointReference/wsa:Address'),
            $certificate,
            \in_array(\strtolower($text('smp:RequireBusinessLevelSignature')), ['true', '1'], true),
            $optional('smp:MinimumAuthenticationLevel'),
            self::dateTime($optional('smp:ServiceActivationDate'), $context),
            self::dateTime($optional('smp:ServiceExpirationDate'), $context),
            $text('smp:ServiceDescription'),
            $text('smp:TechnicalContactUrl'),
            $optional('smp:TechnicalInformationUrl'),
        );
    }

    /**
     * @throws SmpResponseException
     */
    private function checkParticipant(\DOMXPath $xpath, \DOMElement $parent, ParticipantIdentifier $participant, string $context): void
    {
        $scheme = self::text($xpath, 'ids:ParticipantIdentifier/@scheme', $parent);
        $value = self::text($xpath, 'ids:ParticipantIdentifier', $parent);
        try {
            $answered = ParticipantIdentifier::from($value, lenient: true);
        } catch (InvalidValueException) {
            $answered = null;
        }
        if ($scheme !== ParticipantIdentifier::SCHEME || $answered === null || !$answered->equals($participant)) {
            throw new SmpResponseException(\sprintf('%s: the SMP answered for another participant, "%s::%s".', $context, \substr($scheme, 0, 50), \substr($value, 0, 150)));
        }
    }

    /**
     * SMP 1.4.0 section 5.5.3: the destination of a redirect must be signed by
     * the certificate the redirecting SMP named. As in the reference client
     * (phax peppol-commons), the CertificateUID is compared with the subject
     * of the signing certificate; a CN or serialNumber attribute equal to it
     * counts as well.
     *
     * @throws SmpResponseException
     */
    private function checkRedirectCertificate(SignatureCheck $signature, string $uid, string $context): void
    {
        $signer = $signature->signer;
        if ($signer === null || $signature->status === SignatureStatus::NotVerified) {
            return; // nothing to compare with; the status already says the signature was not checked
        }
        $subject = self::normalizeName($signer->subjectAttributes);
        $expected = self::normalizeName(self::parseName($uid));
        $matches = ($expected !== [] && $expected === $subject)
            || ($signer->subjectAttributes['CN'] ?? null) === $uid
            || ($signer->subjectAttributes['serialNumber'] ?? null) === $uid;
        if (!$matches) {
            throw new SmpResponseException(\sprintf('%s: the redirect named the certificate "%s", but the answer was signed by "%s".', $context, \substr($uid, 0, 200), $signer));
        }
    }

    /** @return array<string, string> */
    private static function parseName(string $name): array
    {
        $attributes = [];
        $parts = \preg_split('/(?<!\\\\),/', $name);
        foreach ($parts === false ? [] : $parts as $part) {
            $pair = \explode('=', $part, 2);
            if (\count($pair) === 2) {
                $attributes[\trim($pair[0])] = \trim(\str_replace('\\,', ',', $pair[1]));
            }
        }

        return $attributes;
    }

    /**
     * @param array<string, string> $attributes
     *
     * @return array<string, string>
     */
    private static function normalizeName(array $attributes): array
    {
        $normalized = [];
        foreach ($attributes as $key => $value) {
            $normalized[\strtoupper($key)] = $value;
        }
        \ksort($normalized);

        return $normalized;
    }

    /**
     * Reads the document type from a ServiceMetadataReference URL: the part
     * after "/services/", percent-decoded.
     */
    private static function documentTypeFromHref(string $href): ?DocumentTypeIdentifier
    {
        $position = \strrpos($href, '/services/');
        if ($position === false) {
            return null;
        }
        $encoded = \substr($href, $position + \strlen('/services/'));
        try {
            return DocumentTypeIdentifier::fromUri(\rawurldecode($encoded));
        } catch (InvalidValueException) {
            return null;
        }
    }

    /**
     * The body on HTTP 200, null on 404.
     *
     * @throws SmpTransportException
     * @throws SmpResponseException
     */
    private function fetch(string $url, string $context): ?string
    {
        $key = 'peppol_smp_' . \hash('sha256', $url);
        $cached = $this->cache?->get($key);
        if ($cached !== null) {
            return $cached === self::NOT_FOUND ? null : $cached;
        }

        $request = $this->requestFactory->createRequest('GET', $url)->withHeader('Accept', 'application/xml, text/xml');
        try {
            $response = $this->httpClient->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            throw new SmpTransportException(\sprintf('%s could not be fetched from %s: %s', $context, $url, $e->getMessage()), 0, $e);
        }
        $status = $response->getStatusCode();
        if ($status === 404) {
            $this->cache?->set($key, self::NOT_FOUND, $this->options->cacheTtlSeconds);

            return null;
        }
        if ($status >= 300 && $status < 400) {
            throw new SmpResponseException(\sprintf('%s: %s answered with an HTTP redirect (%d), which Peppol SMPs must not use.', $context, $url, $status));
        }
        if ($status !== 200) {
            throw new SmpResponseException(\sprintf('%s: %s answered HTTP %d.', $context, $url, $status));
        }
        $body = $this->read($response, $context);
        $this->cache?->set($key, $body, $this->options->cacheTtlSeconds);

        return $body;
    }

    /**
     * @throws SmpTransportException
     * @throws SmpResponseException
     */
    private function read(ResponseInterface $response, string $context): string
    {
        $limit = $this->options->maxResponseBytes;
        $stream = $response->getBody();
        try {
            $size = $stream->getSize();
            if ($size !== null && $size > $limit) {
                throw new SmpResponseException(\sprintf('%s: the answer is larger than the limit of %d bytes.', $context, $limit));
            }
            if ($stream->isSeekable()) {
                $stream->rewind();
            }
            $buffer = '';
            while (!$stream->eof()) {
                $chunk = $stream->read(65536);
                if ($chunk === '') {
                    break;
                }
                $buffer .= $chunk;
                if (\strlen($buffer) > $limit) {
                    throw new SmpResponseException(\sprintf('%s: the answer is larger than the limit of %d bytes.', $context, $limit));
                }
            }

            return $buffer;
        } catch (\RuntimeException $e) {
            if ($e instanceof SmpResponseException) {
                throw $e;
            }

            throw new SmpTransportException(\sprintf('%s: reading the answer failed: %s', $context, $e->getMessage()), 0, $e);
        }
    }

    /**
     * @throws SmpResponseException
     */
    private function load(string $body, string $context): \DOMDocument
    {
        try {
            return SafeXml::load($body, $this->options->maxResponseBytes);
        } catch (UnsafeXmlException|MalformedXmlException $e) {
            throw new SmpResponseException(\sprintf('%s: %s', $context, $e->getMessage()), 0, $e);
        }
    }

    /**
     * @throws SmpResponseException
     */
    private function root(\DOMDocument $document, string $name, string $context): \DOMElement
    {
        $root = $document->documentElement;
        if ($root === null || $root->namespaceURI !== self::NS_SMP || $root->localName !== $name) {
            throw new SmpResponseException(\sprintf('%s: expected an SMP %s, got "%s".', $context, $name, $root === null ? '' : \substr($root->nodeName, 0, 100)));
        }

        return $root;
    }

    private static function xpath(\DOMDocument $document): \DOMXPath
    {
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('smp', self::NS_SMP);
        $xpath->registerNamespace('ids', self::NS_IDS);
        $xpath->registerNamespace('wsa', self::NS_WSA);

        return $xpath;
    }

    /** The trimmed string value of an XPath relative to an element. */
    private static function text(\DOMXPath $xpath, string $path, \DOMElement $context): string
    {
        $value = $xpath->evaluate('string(' . $path . ')', $context);

        return \is_string($value) ? \trim($value) : '';
    }

    /** @return list<\DOMElement> */
    private static function nodes(\DOMXPath $xpath, string $path, \DOMElement $context): array
    {
        $found = [];
        $nodes = $xpath->query($path, $context);
        foreach ($nodes === false ? [] : $nodes as $node) {
            if ($node instanceof \DOMElement) {
                $found[] = $node;
            }
        }

        return $found;
    }

    /**
     * xs:dateTime; a value without a time zone is read as UTC.
     *
     * @throws SmpResponseException
     */
    private static function dateTime(?string $value, string $context): ?\DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }
        if (\preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:\d{2})?$/D', $value) !== 1) {
            throw new SmpResponseException(\sprintf('%s: "%s" is not an xs:dateTime.', $context, \substr($value, 0, 50)));
        }
        try {
            return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('UTC'));
        } catch (\Exception $e) {
            throw new SmpResponseException(\sprintf('%s: "%s" is not an xs:dateTime.', $context, $value), 0, $e);
        }
    }
}
