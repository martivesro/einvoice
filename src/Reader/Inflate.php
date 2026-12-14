<?php

declare(strict_types=1);

namespace Martive\EInvoice\Reader;

use Martive\EInvoice\Exception\UnsafeXmlException;
use Martive\EInvoice\Exception\UnsupportedDocumentException;

/**
 * Deflate decompression with a hard output limit, for PDF streams and ZIP entries.
 *
 * The input is fed in small chunks and the output measured after each one,
 * so a decompression bomb is stopped at the limit plus one chunk's worth
 * (deflate expands at most about 1:1032), never at its full size.
 *
 * @internal
 */
final class Inflate
{
    private const CHUNK = 8192;

    private function __construct() {}

    /**
     * @param int    $encoding ZLIB_ENCODING_DEFLATE (zlib header, PDF) or ZLIB_ENCODING_RAW (ZIP)
     * @param string $what     names the data in exception messages
     *
     * @throws UnsafeXmlException           the output would exceed $maxBytes
     * @throws UnsupportedDocumentException ext-zlib is missing or the data is not valid deflate
     */
    public static function decode(string $data, int $encoding, int $maxBytes, string $what): string
    {
        if (!\function_exists('inflate_init')) {
            throw new UnsupportedDocumentException(\sprintf('Reading %s needs the zlib extension (ext-zlib).', $what));
        }
        if ($data === '') {
            return '';
        }

        // zlib reports corrupt input as a PHP warning next to the false return
        // value; the return value is what is acted on, the warning is noise.
        \set_error_handler(static fn(): bool => true);

        try {
            $context = \inflate_init($encoding);
            if ($context === false) {
                throw new UnsupportedDocumentException(\sprintf('Cannot decompress %s.', $what));
            }
            $output = '';
            $length = \strlen($data);
            for ($offset = 0; $offset < $length; $offset += self::CHUNK) {
                $last = $offset + self::CHUNK >= $length;
                $part = \inflate_add($context, \substr($data, $offset, self::CHUNK), $last ? \ZLIB_FINISH : \ZLIB_SYNC_FLUSH);
                if ($part === false) {
                    throw new UnsupportedDocumentException(\sprintf('The compressed data of %s is corrupt.', $what));
                }
                $output .= $part;
                if (\strlen($output) > $maxBytes) {
                    throw new UnsafeXmlException(\sprintf(
                        '%s is larger than the limit of %d bytes once decompressed.',
                        \ucfirst($what),
                        $maxBytes,
                    ));
                }
                if (\inflate_get_status($context) === \ZLIB_STREAM_END) {
                    break;
                }
            }

            return $output;
        } finally {
            \restore_error_handler();
        }
    }
}
