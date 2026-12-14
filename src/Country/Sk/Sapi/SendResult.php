<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi;

/**
 * The provider's synchronous answer to send().
 *
 * ACCEPTED confirms technical receipt only. SAPI-SK 1.0 defines no operation
 * to follow a sent document afterwards; providers report delivery through
 * their own extensions (webhooks, status endpoints), which this client does
 * not cover.
 */
final readonly class SendResult
{
    public function __construct(
        /** The provider's id for the document; keep it for support and for provider-specific status calls. */
        public string $providerDocumentId,
        /** Null when the provider sent a status the spec does not define; see $rawStatus. */
        public ?SendStatus $status,
        public ?string $rawStatus,
        public ?\DateTimeImmutable $receivedAt,
        public ?\DateTimeImmutable $timestamp,
    ) {}

    public function isAccepted(): bool
    {
        return $this->status === SendStatus::Accepted;
    }
}
