<?php

declare(strict_types=1);

namespace Martive\EInvoice\Model;

/**
 * BG-24: a supporting document, embedded or referenced.
 *
 * The embedded content stays base64 until content() is called, so reading an
 * invoice with a large attachment does not double its memory use.
 */
final readonly class Attachment
{
    public function __construct(
        /** BT-122 */
        public ?string $id = null,
        /** BT-123 */
        public ?string $description = null,
        /** BT-125 @filename */
        public ?string $filename = null,
        /** BT-125 @mimeCode, as claimed by the sender: sniff the bytes before trusting it. */
        public ?string $mimeCode = null,
        /** BT-124: never fetched by this library. */
        public ?string $externalUri = null,
        private ?string $base64 = null,
    ) {}

    public function isEmbedded(): bool
    {
        return $this->base64 !== null;
    }

    /** Decoded size in bytes, without decoding. */
    public function size(): int
    {
        if ($this->base64 === null) {
            return 0;
        }
        $clean = \preg_replace('/\s+/', '', $this->base64) ?? '';

        return \intdiv(\strlen($clean) * 3, 4) - \strlen($clean) + \strlen(\rtrim($clean, '='));
    }

    /** The decoded bytes; null when nothing is embedded or the content is not valid base64. */
    public function content(): ?string
    {
        if ($this->base64 === null) {
            return null;
        }
        $decoded = \base64_decode(\preg_replace('/\s+/', '', $this->base64) ?? '', true);

        return $decoded === false ? null : $decoded;
    }
}
