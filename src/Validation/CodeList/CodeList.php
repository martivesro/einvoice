<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\CodeList;

/**
 * The code lists EN 16931 and Peppol BIS Billing 3.0 check coded values against.
 *
 * Codes are facts published by ISO, UN/CEFACT and the CEF/Peppol code list
 * maintainers; the values are embedded so validation needs no network and no
 * data files. They follow the Peppol BIS Billing 3.0 code lists of 2026-09-11.
 */
enum CodeList: string
{
    case DocumentType = 'DOCUMENT_TYPES';
    case Currency = 'CURRENCIES';
    case Country = 'COUNTRIES';
    case PeppolInvoiceType = 'PEPPOL_INVOICE_TYPES';
    case PeppolCreditNoteType = 'PEPPOL_CREDIT_NOTE_TYPES';
    case PaymentMeans = 'PAYMENT_MEANS';
    case VatCategory = 'VAT_CATEGORIES';
    case AllowanceReason = 'ALLOWANCE_REASONS';
    case ChargeReason = 'CHARGE_REASONS';
    case ItemClassificationScheme = 'ITEM_CLASSIFICATION_SCHEMES';
    case VatDateCode = 'VAT_DATE_CODES';
    case ElectronicAddressScheme = 'ELECTRONIC_ADDRESS_SCHEMES';
    case IcdScheme = 'ICD_SCHEMES';
    case VatExemptionReason = 'VAT_EXEMPTION_REASONS';
    case MimeCode = 'MIME_CODES';
    case UnitCode = 'UNIT_CODES';

    /** Exact, case-sensitive match, as the standard compares codes. */
    public function contains(string $code): bool
    {
        return isset(CodeListData::codes($this)[$code]);
    }
}
