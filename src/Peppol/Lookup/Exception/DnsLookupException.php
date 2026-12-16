<?php

declare(strict_types=1);

namespace Martive\EInvoice\Peppol\Lookup\Exception;

/**
 * The DNS query itself failed (resolver unreachable, timeout, SERVFAIL).
 * A name that does not exist is not an error: it means the participant is
 * not registered.
 */
final class DnsLookupException extends \RuntimeException implements PeppolLookupException {}
