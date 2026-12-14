<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Sk\Sapi;

use Martive\EInvoice\Country\Sk\Sapi\Exception\InvalidArgumentException;

/**
 * The routing metadata the spec requires next to an outgoing payload.
 *
 * The sender is not here: the spec requires it to equal the participant the
 * client acts for, so the client fills it in.
 */
final readonly class SendMetadata
{
    /** Peppol BIS Billing 3.0 UBL Invoice. */
    public const DOCUMENT_TYPE_INVOICE = 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2::Invoice##urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0::2.1';

    /** Peppol BIS Billing 3.0 UBL CreditNote. */
    public const DOCUMENT_TYPE_CREDIT_NOTE = 'urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2::CreditNote##urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0::2.1';

    /** Peppol BIS Billing 3.0 process. */
    public const PROCESS_BILLING = 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0';

    public function __construct(
        /** Your own unique id for the document, usually the invoice number. */
        public string $documentId,
        /** The recipient's Peppol participant id, e.g. "0245:2029876541". */
        public string $receiverParticipantId,
        public \DateTimeImmutable $creationDateTime,
        public string $documentTypeId = self::DOCUMENT_TYPE_INVOICE,
        public string $processId = self::PROCESS_BILLING,
    ) {
        foreach (['documentId' => $documentId, 'receiverParticipantId' => $receiverParticipantId, 'documentTypeId' => $documentTypeId, 'processId' => $processId] as $name => $value) {
            if (\trim($value) === '') {
                throw new InvalidArgumentException(\sprintf('%s must not be empty.', $name));
            }
        }
    }
}
