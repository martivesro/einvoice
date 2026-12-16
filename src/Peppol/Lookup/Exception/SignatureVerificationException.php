<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup\Exception;

/**
 * The XML signature of an SMP answer is missing, malformed, uses an algorithm
 * the Peppol SMP specification does not allow, does not match the content,
 * or was made by a certificate that does not chain to the trust anchors you
 * gave. With LookupOptions::$requireTrustedSignature, also thrown when the
 * signature could not be checked against trust anchors at all.
 */
final class SignatureVerificationException extends \RuntimeException implements PeppolLookupException {}
