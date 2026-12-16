<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup\Exception;

/**
 * An SMP, the SML record or the Peppol Directory answered with something the
 * specification does not allow: an unexpected HTTP status, an HTTP redirect,
 * a body that is too large, unsafe or not well-formed, the wrong document,
 * identifiers that differ from the request, a second SMP redirect, or an SMP
 * address that is not an https URL.
 */
final class SmpResponseException extends \RuntimeException implements PeppolLookupException {}
