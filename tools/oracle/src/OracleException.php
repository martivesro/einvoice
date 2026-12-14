<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tools\Oracle;

/** Anything that stops an oracle command; bin/oracle prints the message and exits with 2. */
final class OracleException extends \RuntimeException {}
