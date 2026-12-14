<?php

declare(strict_types=1);

namespace Martive\EInvoice\Xml;

use Martive\EInvoice\Exception\MalformedXmlException;
use Martive\EInvoice\Exception\UnsafeXmlException;

/**
 * The only place this library turns bytes into a DOM.
 *
 * E-invoices arrive from strangers, so the loader refuses what an invoice
 * never needs: a DOCTYPE (the vehicle of XXE and entity-expansion attacks),
 * network access and oversized input. libxml's own depth and size limits stay
 * on (LIBXML_PARSEHUGE is never set).
 */
final class SafeXml
{
    public const DEFAULT_MAX_BYTES = 20 * 1024 * 1024;

    private function __construct() {}

    /**
     * @throws UnsafeXmlException
     * @throws MalformedXmlException
     */
    public static function load(string $bytes, int $maxBytes = self::DEFAULT_MAX_BYTES): \DOMDocument
    {
        if ($bytes === '') {
            throw new MalformedXmlException('The document is empty.');
        }
        if (\strlen($bytes) > $maxBytes) {
            throw new UnsafeXmlException(\sprintf('The document is larger than the limit of %d bytes.', $maxBytes));
        }
        // Cheap refusal before libxml sees the bytes. Encodings where this
        // pattern cannot match (UTF-16) are caught by the doctype check below.
        if (\preg_match('/<!DOCTYPE/i', $bytes) === 1) {
            throw new UnsafeXmlException('The document declares a DOCTYPE.');
        }

        $document = new \DOMDocument();
        $previous = \libxml_use_internal_errors(true);
        \libxml_clear_errors();

        try {
            // No LIBXML_NOENT, no LIBXML_DTDLOAD: entities are never substituted
            // and no external subset is ever fetched.
            $loaded = $document->loadXML($bytes, \LIBXML_NONET | \LIBXML_COMPACT);
            $error = \libxml_get_last_error();
        } finally {
            \libxml_clear_errors();
            \libxml_use_internal_errors($previous);
        }

        if (!$loaded || $document->documentElement === null) {
            throw new MalformedXmlException(
                $error === false
                    ? 'The document is not well-formed XML.'
                    : \sprintf('The document is not well-formed XML: %s (line %d).', \trim($error->message), $error->line),
            );
        }
        if ($document->doctype !== null) {
            throw new UnsafeXmlException('The document declares a DOCTYPE.');
        }

        return $document;
    }
}
