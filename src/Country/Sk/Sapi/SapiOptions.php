<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi;

use Martive\EInvoice\Country\Sk\Sapi\Exception\InvalidArgumentException;
use Martive\EInvoice\Xml\SafeXml;

/**
 * The few things that differ between SAPI-SK providers.
 *
 * The defaults follow the SAPI-SK 1.0.0 OpenAPI document. Timeouts, proxies
 * and TLS settings are not here: they belong to the PSR-18 client you inject.
 */
final readonly class SapiOptions
{
    /** The SAPI-SK 1.0.0 token operation, relative to the base URL. */
    public const DEFAULT_TOKEN_ENDPOINT = '/auth/token';

    /** Default of $maxDocumentBytes: the XML reader's default input limit (20 MiB). */
    public const DEFAULT_MAX_DOCUMENT_BYTES = SafeXml::DEFAULT_MAX_BYTES;

    public const DEFAULT_MAX_RESPONSE_BYTES = 64 * 1024 * 1024;

    /**
     * @param array<string, string> $extraHeaders sent with every request, token request included
     */
    public function __construct(
        /**
         * Path appended to the base URL, or an absolute https URL for a
         * provider that issues tokens from a separate host.
         */
        public string $tokenEndpoint = self::DEFAULT_TOKEN_ENDPOINT,
        /** Optional OAuth scope, e.g. "document:send document:receive". Omitted when null. */
        public ?string $scope = null,
        /**
         * Static headers a provider needs beyond the spec, such as a tenant
         * header. Do not put secrets here that the provider might echo back.
         */
        public array $extraHeaders = [],
        /** Refresh the token this many seconds before it expires, so a call never starts with a dying token. */
        public int $tokenRefreshMarginSeconds = 60,
        /** Largest received document payload accepted, in bytes. Matches the XML reader's default limit. */
        public int $maxDocumentBytes = self::DEFAULT_MAX_DOCUMENT_BYTES,
        /**
         * Largest response body read, in bytes. Larger than $maxDocumentBytes
         * because the payload arrives JSON-escaped inside a JSON object.
         */
        public int $maxResponseBytes = self::DEFAULT_MAX_RESPONSE_BYTES,
        /** Allow a plain http:// base URL. Only for a local mock server: credentials would travel unencrypted. */
        public bool $allowInsecureHttp = false,
    ) {
        if ($tokenEndpoint === '') {
            throw new InvalidArgumentException('The token endpoint must not be empty.');
        }
        if ($tokenRefreshMarginSeconds < 0) {
            throw new InvalidArgumentException('The token refresh margin must not be negative.');
        }
        if ($maxDocumentBytes < 1 || $maxResponseBytes < 1) {
            throw new InvalidArgumentException('Byte limits must be positive.');
        }
        foreach ($extraHeaders as $name => $value) {
            // RFC 9110 token characters; no CR/LF so a header cannot be smuggled.
            if (\preg_match('/^[!#$%&\'*+.^_`|~0-9A-Za-z-]+$/', $name) !== 1 || \preg_match('/[\r\n\0]/', $value) === 1) {
                throw new InvalidArgumentException(\sprintf('The extra header "%s" is not a valid HTTP header.', \substr($name, 0, 64)));
            }
        }
    }
}
