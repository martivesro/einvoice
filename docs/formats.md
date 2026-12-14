# Formats

What `InvoiceReader` reads from each syntax, what it leaves out, and how terms are mapped. Every reader is lenient: a term that is missing in the document is `null` (or an empty list), and nothing is computed or guessed.

| Format | `ReadResult::$format` | `ReadResult::$container` |
|---|---|---|
| UBL 2.1 Invoice | `Format::UblInvoice` | `null` |
| UBL 2.1 CreditNote | `Format::UblCreditNote` | `null` |
| UN/CEFACT CII D16B | `Format::Cii` | `null` |
| Factur-X / ZUGFeRD 2.x / XRechnung in a PDF | `Cii` or `UblInvoice` (the embedded XML) | `Container::Pdf` |
| ISDOC 6.x | `Format::Isdoc` | `null` |
| ISDOC.PDF | `Format::Isdoc` | `Container::Pdf` |
| ISDOCX archive | `Format::Isdoc` | `Container::Isdocx` |

`ReadResult::$containerEntry` names the file the XML was taken from (`factur-x.xml`, `invoice.isdoc`, ...).

## UBL 2.1

Every term of the model, as described in the README. Unchanged by the readers added for 0.5.

## UN/CEFACT CII (D16B)

Root `rsm:CrossIndustryInvoice` in `urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100`, the EN 16931 CII syntax (EN 16931-3-3). This is also the XML of Factur-X, ZUGFeRD 2.x and XRechnung CII. The terms of the model are read with the paths of the EN 16931 syntax binding, except those listed at the end of this section.

CII-specific behaviour:

- **Dates** are `udt:DateTimeString` / `udt:DateString` / `qdt:DateTimeString` with a `format` qualifier. Only `102` (CCYYMMDD) is accepted, which is the only one EN 16931 allows. A missing qualifier is read as 102 when the value has that shape. Any other qualifier, or a value that is not a real CCYYMMDD date, throws `InvalidValueException` naming the value.
- **Credit notes** have no root of their own. `Invoice::$isCreditNote` is true when the type code (BT-3) is one EN 16931 lists as a credit note: 81, 83, 261, 262, 296, 308, 381, 396, 420, 458, 532.
- **Tax registrations** are read by `schemeID`: `VA` is the VAT identifier (BT-31 / BT-48 → `vatId`), `FC` the tax number (BT-32 → `taxRegistrationId`).
- **Due date** (BT-9) is read from `SpecifiedTradePaymentTerms/DueDateDateTime` into `Invoice::$dueDate`; `PaymentMeans::$dueDate` stays null.
- **Remittance information** (BT-83, `PaymentReference`) and the **mandate reference** (BT-89, `DirectDebitMandateID`) exist once per document in CII but per payment means in the model: every `PaymentMeans` gets the same value.
- **VAT totals**: `TaxTotalAmount` appears up to twice; the one whose `currencyID` is the tax currency (BT-6) is BT-111 (`taxAmountInTaxCurrency`), the other BT-110. Without `currencyID` the first one is BT-110.
- **Attachments** (BG-24) are `AdditionalReferencedDocument` with type code `916` only. Codes `50` (tender, BT-17) and `130` (invoiced object, BT-18) are not attachments and the model has no field for them.
- **Delivery** (BG-13): `ApplicableHeaderTradeDelivery` is mandatory in CII and usually empty; it becomes a `Delivery` only when it has a ship-to party or an actual delivery date.
- **Payee and tax representative names**: the `Name` of `PayeeTradeParty` (BT-59) and `SellerTaxRepresentativeTradeParty` (BT-62) is read into `Party::$tradingName`, where the UBL reader puts `PartyName/Name` for these parties; `Party::$name` stays null. For the seller and buyer, `Name` is the registered name (`Party::$name`).
- **Contact name**: `PersonName`, else `DepartmentName`.
- **Account** (BT-84): `IBANID`, else `ProprietaryID`.
- **Notes**: `IncludedNote/Content`; the subject code is dropped (the model has no field for it).

Not read yet, although the model has a field for them: BT-8 (VAT point date code), BT-18 (invoiced object identifier, `AdditionalReferencedDocument` type code `130`), BG-18 (card), BT-147 / BT-148 (price discount and gross price), BT-158 (item classification), BT-159 (country of origin), BG-32 (item attributes). Not read, because the model has no field: BT-17, BT-90 (creditor identifier), line object identifier, delivery note and despatch references. Lines nested with `ParentLineID` (Factur-X EXTENDED) are read as flat lines.

ZUGFeRD 1.0 (`urn:ferd:CrossIndustryDocument:invoice:1p0`) is a different, older schema and is refused as unsupported.

## Factur-X, ZUGFeRD 2.x, XRechnung in PDF, ISDOC.PDF

`InvoiceReader::read()` treats input that has `%PDF-` within its first 1024 bytes (and does not start with `<`) as a PDF. `Pdf\EmbeddedXmlExtractor` finds the embedded invoice, and the XML is read like any other, through the same safe loader and size limit.

The embedded file is chosen by name, case-insensitively, in this order: `factur-x.xml` (Factur-X 1.0, ZUGFeRD 2.1+), `zugferd-invoice.xml` (ZUGFeRD 2.0), `xrechnung.xml`, `invoice.isdoc` (ISDOC.PDF), then any other `*.isdoc`. A PDF that carries none of these throws `UnsupportedDocumentException` listing the names it does carry. The relationship (`/AFRelationship`) and the XMP metadata are not checked: a hybrid's profile is visible in the XML itself (BT-24).

What the extractor understands, and its limits:

| | |
|---|---|
| Classic xref tables, xref streams, hybrid-reference and linearised files | Yes: objects are found by scanning the file, not through the xref table, so damaged or misleading tables do not matter |
| Object streams (`/Type /ObjStm`, PDF 1.5+) | Yes, unpacked when FlateDecode without predictor |
| Incremental updates | The last definition of an object in the file wins |
| Stream filters | None or `FlateDecode` (zlib or bare deflate). Anything else, including predictors on the embedded file, throws `UnsupportedDocumentException` |
| Encrypted PDFs (`/Encrypt` in a trailer or xref stream) | Refused with `UnsupportedDocumentException`, even with an empty user password |
| `/EF` given as an indirect object, file names as UTF-16 text strings | Yes |

Limits (constructor arguments of `EmbeddedXmlExtractor`; `InvoiceReader` passes its own `maxContainerBytes` and `maxBytes`): PDF size 50 MB, embedded file 20 MB decompressed, 100 000 objects, 1 000 000 parsed values, 100 MB decompressed in total. Nesting is capped at 32 levels and the scan never moves backwards, so time is linear in the file size. A limit exceeded throws `UnsafeXmlException`.

## ISDOC 6.x

Root `Invoice` in `http://isdoc.cz/namespace/2013` (ISDOC 6.0.x, the Czech national format, also used in Slovakia). Earlier versions (namespace `http://isdoc.cz/namespace/invoice`) are refused. The mapping was written against the official ISDOC 6.0.2 schema (`isdoc-invoice-6.0.2.xsd`) and specification text, and the test fixture validates against that schema.

ISDOC is not an EN 16931 syntax. Only terms with a clear counterpart are read; the rest stays null.

**Currency.** ISDOC writes amounts in the local currency (`LocalCurrencyCode`) and, when the invoice is in a foreign currency (`ForeignCurrencyCode`), a second time in elements ending in `Curr`. The model takes the invoice currency: with a foreign currency, `currency` is the foreign one, amounts come from the `...Curr` elements, `taxCurrency` (BT-6) is the local currency and `taxAmountInTaxCurrency` (BT-111) is the local `TaxTotal/TaxAmount`. ISDOC has a line unit price in the local currency only, so `unitPrice` is null on foreign-currency invoices.

| ISDOC | Model |
|---|---|
| `DocumentType` 1 (invoice) | `typeCode` 380 |
| `DocumentType` 2 (credit note) | `typeCode` 381, `isCreditNote` true |
| `DocumentType` 3 (debit note) | `typeCode` 383 |
| `DocumentType` 4 (proforma, no VAT), 5 (advance invoice with VAT), 7 (simplified tax document) | `typeCode` null: no faithful UNTDID 1001 code |
| `DocumentType` 6 (credit note for an advance invoice) | `typeCode` 381, `isCreditNote` true |
| `ID` | `number` (BT-1) |
| `IssueDate` | `issueDate` (BT-2) |
| `TaxPointDate` (DUZP) | `taxPointDate` (BT-7) |
| `Note` | `notes` (BT-22) |
| `LocalCurrencyCode` / `ForeignCurrencyCode` | `currency`, `taxCurrency` (see above) |
| `OrderReferences/OrderReference[1]/ExternalOrderID` | `orderReference` (BT-13) |
| `OrderReferences/OrderReference[1]/SalesOrderID` | `salesOrderReference` (BT-14) |
| `ContractReferences/ContractReference[1]/ID` | `contractReference` (BT-12) |
| `OriginalDocumentReferences/OriginalDocumentReference` `ID`, `IssueDate` | `precedingInvoices` (BG-3) |
| `AccountingSupplierParty/Party` | `seller` |
| `AccountingCustomerParty/Party` | `buyer` |
| `AnonymousCustomerParty` `ID`, `IDScheme` | `buyer->identifiers`, when there is no customer party |
| `Party/PartyIdentification/ID` (IČO) | `legalId` (BT-30), without scheme |
| `Party/PartyIdentification/CatalogFirmIdentification`, `UserID` | `identifiers` (BT-29), without scheme |
| `Party/PartyName/Name` | `name` (BT-27) |
| `Party/PartyTaxScheme` with `TaxScheme` `VAT` (Czech DIČ, Slovak IČ DPH) | `vatId` (BT-31) |
| `Party/PartyTaxScheme` with another `TaxScheme`, e.g. `TIN` (Slovak DIČ) | `taxRegistrationId` (BT-32) |
| `Party/RegisterIdentification/Preformatted` | `legalForm` (BT-33) |
| `Party/PostalAddress` `StreetName` + `BuildingNumber` | `address->street`, joined with a space |
| `Party/PostalAddress` `CityName`, `PostalZone`, `Country/IdentificationCode` | `address` |
| `Party/Contact` `Name`, `Telephone`, `ElectronicMail` | `contact` |
| `Delivery/Party` `PartyName/Name`, `PostalAddress` | `delivery->partyName`, `delivery->address` |
| `InvoiceLines/InvoiceLine` `ID`, `Note` | line `id`, `note` |
| `InvoicedQuantity`, `@unitCode` | `quantity`, `unitCode` |
| `LineExtensionAmount(Curr)` | `netAmount` (BT-131) |
| `UnitPrice` | `unitPrice` (BT-146), local-currency invoices only |
| `ClassifiedTaxCategory/Percent` | `vatRate` (BT-152) |
| `Item/Description` | `itemName` (BT-153): ISDOC items have no other name |
| `Item/SellersItemIdentification/ID`, `BuyersItemIdentification/ID` | `sellerItemId`, `buyerItemId` |
| `Item/CatalogueItemIdentification/ID` | `standardItemId` (BT-157), without scheme |
| `OrderReference/LineID` on a line | `orderLineReference` (BT-132) |
| `TaxTotal/TaxSubTotal` `TaxableAmount(Curr)`, `TaxAmount(Curr)`, `TaxCategory/Percent` | `vatBreakdown` (BG-23); `category` null |
| `TaxTotal/TaxAmount(Curr)` | `totals->taxAmount` (BT-110) |
| `LegalMonetaryTotal/TaxExclusiveAmount(Curr)` | `totals->taxExclusive` (BT-109) |
| `LegalMonetaryTotal/TaxInclusiveAmount(Curr)` | `totals->taxInclusive` (BT-112) |
| `LegalMonetaryTotal/PaidDepositsAmount(Curr)` | `totals->prepaid` (BT-113) |
| `LegalMonetaryTotal/PayableRoundingAmount(Curr)` | `totals->rounding` (BT-114) |
| `LegalMonetaryTotal/PayableAmount(Curr)` | `totals->payable` (BT-115) |
| `PaymentMeans/Payment` | one `PaymentMeans` each |
| `Payment/PaymentMeansCode` | `code` (BT-81); ISDOC uses UNTDID 4461 values (10, 20, 31, 42, 48, 49, ...) |
| `Payment/Details/VariableSymbol` | `remittance` (BT-83) |
| `Payment/Details/PaymentDueDate` | `PaymentMeans::$dueDate`, so `Invoice::effectiveDueDate()` finds it |
| `Payment/Details/IBAN`, else `ID` + `/` + `BankCode` | `account->id` (BT-84) |
| `Payment/Details/BIC` | `account->institutionId` (BT-86) |
| `PaymentMeans/AlternateBankAccounts/AlternateBankAccount` | one more `PaymentMeans` each, with only the account |
| `SupplementsList/Supplement/Filename` | `attachments` (BG-24): content only from an ISDOCX archive |

**Variable symbol.** ISDOC's `VariableSymbol` goes into the remittance information (BT-83), which is where `Country\Sk\VariableSymbol::fromInvoice()` looks first; it is then reported with source `Remittance`.

**Not read**, because the model has no field or no faithful equivalent: `UUID`, `IssuingSystem`, `VATApplicable`, `ElectronicPossibilityAgreementReference`, `CurrRate` / `RefCurrRate`, `SubDocumentType`, e-government fields (`EgovFlag`, `ISDS_ID`, `FileReference`, `ReferenceNumber`, `EgovClassifiers`), `SellerSupplierParty`, `BuyerCustomerParty`, `DeliveryNoteReferences`, the remaining order references, `ConstantSymbol`, `SpecificSymbol`, `PaidAmount`, the bank name, the cash-payment variant of `Details` (`DocumentID`), the tax-inclusive line and unit amounts, `VATCalculationMethod`, local reverse charge, `AlreadyClaimed...` and `Difference...` amounts of corrective documents, `NonTaxedDeposits` and `TaxedDeposits` (only their total, `PaidDepositsAmount`, is read), store batches, supplement digests and the `preview` flag, extensions, digital signatures. VAT category codes (BT-118, BT-151) are left null: ISDOC has no category, and deriving one from the rate would be a guess.

## ISDOCX

Input that starts with a ZIP local file header is read as ISDOCX (ISDOC 6.0.2, section 3.3): `manifest.xml` (`http://isdoc.cz/namespace/2013/manifest`, `maindocument/@filename`) names the ISDOC document; without a manifest, a single `.isdoc` file at the top level is accepted. Every other file is a supplement and becomes the content of the attachment with the same file name.

The ZIP is read in memory by the library itself (`Isdoc\IsdocxArchive`), not with ext-zip, which can only open files on disk. It supports exactly what ISDOC allows: stored or deflated entries (deflate needs ext-zlib), no encryption, one volume, no ZIP64. Limits: 1000 entries, 20 MB per entry (the reader's XML limit), 50 MB in total, checked on the declared sizes first and on the actual output while inflating; an entry that inflates beyond its declared size, or whose size or CRC does not match, is refused. Entry names that are absolute, contain `..`, a drive letter or NUL reject the whole archive with `UnsafeXmlException`, since an application might later store supplements by name. Nothing is ever written to disk.
