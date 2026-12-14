<?php

declare(strict_types=1);

namespace Martive\EInvoice\Reader\Pdf;

/**
 * An object the lexer cannot read. Never leaves the extractor: a broken
 * object is skipped, and only the overall outcome is reported.
 *
 * @internal
 */
final class PdfSyntaxException extends \RuntimeException {}
