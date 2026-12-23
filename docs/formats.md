# Formats

What `InvoiceReader` reads from each syntax, what it leaves out, and how terms are mapped. Every reader is lenient: a term that is missing in the document is `null` (or an empty list), and nothing is computed or guessed.

| Format | `ReadResult::$format` | `ReadResult::$container` | Writing |
|---|---|---|---|
| UBL 2.1 Invoice | `Format::UblInvoice` | `null` | `InvoiceWriter::write()`, the default for an invoice |
| UBL 2.1 CreditNote | `Format::UblCreditNote` | `null` | `InvoiceWriter::write()`, the default for a credit note |
| UN/CEFACT CII D16B | `Format::Cii` | `null` | `InvoiceWriter::write($invoice, Format::Cii)`, see [Writing CII](#writing-cii) |
| Factur-X / ZUGFeRD 2.x / XRechnung in a PDF | `Cii` or `UblInvoice` (the embedded XML) | `Container::Pdf` | Experimental: `Writer\Pdf\FacturXWriter`, see [Writing Factur-X / ZUGFeRD](#writing-factur-x--zugferd) |
| ISDOC 6.x | `Format::Isdoc` | `null` | No |
| ISDOC.PDF | `Format::Isdoc` | `Container::Pdf` | No |
| ISDOCX archive | `Format::Isdoc` | `Container::Isdocx` | No |

`ReadResult::$containerEntry` names the file the XML was taken from (`factur-x.xml`, `invoice.isdoc`, ...).

## UBL 2.1

Every term of the model, as described in the README. Two terms have no element of their own in UBL:

- **Note subject code** (BT-21) goes in front of the note text, as `#AAI#text`: the form the EN 16931 rules for UBL check (BR-CL-08), and the one XRechnung and the German rules in Peppol use. A note that starts with three capital letters between two `#` and has text after them is read as that code (`Invoice::$noteSubjectCodes`, keyed by the index of the note) and the text after it (`Invoice::$notes`); any other note is kept as written. The writer writes the code back the same way and refuses a code that is not three capital letters, which would not read back.
- **Line object identifier** (BT-128) is the line's `cac:DocumentReference` with `cbc:DocumentTypeCode` 130, the only one the official rules treat as such (BR-CL-07, PEPPOL-EN16931-R101); its `schemeID` is BT-128-1. A line document reference with another type code, or with none (as in some CEN examples), is not read. The writer writes type code 130.

**Payment terms** (BT-20) are trimmed like every text, except that a line break at the end is kept, as one `\n`: XRechnung requires one after each Skonto line (BR-DE-18). The writers write it back. The CII reader does the same with `SpecifiedTradePaymentTerms/Description`.

The receiving advice (BT-15), despatch advice (BT-16) and tender or lot reference (BT-17) are `cac:ReceiptDocumentReference`, `cac:DespatchDocumentReference` and `cac:OriginatorDocumentReference`; a CreditNote has them too, the last one after its additional document references. The version of an item classification list (BT-158-2) is the `listVersionID` of `cbc:ItemClassificationCode`.

## UN/CEFACT CII (D16B)

Root `rsm:CrossIndustryInvoice` in `urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100`, the EN 16931 CII syntax (EN 16931-3-3). This is also the XML of Factur-X, ZUGFeRD 2.x and XRechnung CII. The terms of the model are read with the paths of the EN 16931 syntax binding, except those listed at the end of this section.

CII-specific behaviour:

- **Dates** are `udt:DateTimeString` / `udt:DateString` / `qdt:DateTimeString` with a `format` qualifier. Only `102` (CCYYMMDD) is accepted, which is the only one EN 16931 allows. A missing qualifier is read as 102 when the value has that shape. Any other qualifier, or a value that is not a real CCYYMMDD date, throws `InvalidValueException` naming the value.
- **Credit notes** have no root of their own. `Invoice::$isCreditNote` is true when the type code (BT-3) is one EN 16931 lists as a credit note: 81, 83, 261, 262, 296, 308, 381, 396, 420, 458, 532.
- **Tax registrations** are read by `schemeID`: `VA` is the VAT identifier (BT-31 / BT-48 → `vatId`), `FC` the tax number (BT-32 → `taxRegistrationId`).
- **Due date** (BT-9) is read from `SpecifiedTradePaymentTerms/DueDateDateTime` into `Invoice::$dueDate`; `PaymentMeans::$dueDate` stays null.
- **Remittance information** (BT-83, `PaymentReference`) and the **mandate reference** (BT-89, `DirectDebitMandateID`) exist once per document in CII but per payment means in the model: every `PaymentMeans` gets the same value.
- **VAT totals**: `TaxTotalAmount` appears up to twice; the one whose `currencyID` is the tax currency (BT-6) is BT-111 (`taxAmountInTaxCurrency`), the other BT-110. Without `currencyID` the first one is BT-110.
- **Attachments** (BG-24) are `AdditionalReferencedDocument` with type code `916`; their `Attachment::$typeCode` stays null, as in UBL, where supporting documents carry no type code.
- **Invoiced object identifier** (BT-18) is `AdditionalReferencedDocument` with type code `130`. The model, like the UBL reader, keeps it among the attachments: `Attachment::$id` is `IssuerAssignedID`, `$typeCode` is `"130"` and `$idScheme` (BT-18-1) is `ReferenceTypeCode`. Type code `50` is the tender or lot reference (BT-17, `Invoice::$tenderOrLotReference`), not an attachment.
- **Receiving and despatch advice** (BT-15, BT-16) are `ReceivingAdviceReferencedDocument/IssuerAssignedID` and `DespatchAdviceReferencedDocument/IssuerAssignedID` of `ApplicableHeaderTradeDelivery`. They do not make a `Delivery` (BG-13) on their own.
- **Line object identifier** (BT-128) is the line's `SpecifiedLineTradeSettlement/AdditionalReferencedDocument` with type code `130`: `IssuerAssignedID` is `InvoiceLine::$objectId`, `ReferenceTypeCode` (BT-128-1) `$objectIdScheme`.
- **VAT point date code** (BT-8) is `ApplicableTradeTax/DueDateTypeCode` on the header VAT breakdown, the first one that is not empty. CII codes it in UNTDID 2475, UBL and the model in UNTDID 2005, and EN 16931 defines each pair as the same value, so it is read as the UBL code: `5` → `3` (invoice date), `29` → `35` (delivery date), `72` → `432` (payment date). Any other value is kept as written, and the code lists rules report it. It goes into `Period::$descriptionCode`, where UBL keeps it; a code without a `BillingSpecifiedPeriod` becomes a period with only the code, as UBL's `InvoicePeriod` with only `DescriptionCode` does.
- **Payment card** (BG-18): `ApplicableTradeSettlementFinancialCard/ID` is the card number (BT-87), `CardholderName` the holder (BT-88). CII has no card network, so `PaymentMeans::$cardNetworkId` stays null (it is not an EN 16931 term; the UBL writer then writes `NA`, the value Peppol gives that syntax-only element).
- **Creditor identifier** (BT-90, `CreditorReferenceID`) is a settlement term in CII. UBL carries it as a party identifier with scheme `SEPA`, of the payee when there is one, else of the seller; the reader puts it in the same place: `Identifier($id, 'SEPA')` appended to `Party::$identifiers` of the payee, else of the seller.
- **Gross price and price discount** (BT-148, BT-147): `GrossPriceProductTradePrice/ChargeAmount` and its `AppliedTradeAllowanceCharge/ActualAmount` become `InvoiceLine::$priceAllowanceCharge`, an allowance whose base amount is the gross price, as UBL's `Price/AllowanceCharge`. The charge indicator is read as written (false if missing). A gross price without a discount gives an allowance with a null amount.
- **Price base quantity** (BT-149) and its unit (BT-150) come from `NetPriceProductTradePrice/BasisQuantity` and its `unitCode`. The `BasisQuantity` of `GrossPriceProductTradePrice` is not read: EN 16931 has one base quantity for the net and the gross price, and UBL one element for it (`Price/BaseQuantity`), so a gross base quantity that differs could not be written or checked. It is not guessed from either: a line with only a gross base quantity has no BT-149.
- **Item classification** (BT-158) is `DesignatedProductClassification/ClassCode`, the scheme its `listID` (BT-158-1) and the scheme version its `listVersionID` (BT-158-2, `Identifier::$schemeVersion`); **country of origin** (BT-159) is `OriginTradeCountry/ID`; **item attributes** (BG-32) are `ApplicableProductCharacteristic`, `Description` the name (BT-160) and `Value` the value (BT-161).
- **Delivery** (BG-13): `ApplicableHeaderTradeDelivery` is mandatory in CII and usually empty; it becomes a `Delivery` only when it has a ship-to party or an actual delivery date.
- **Payee and tax representative names**: the `Name` of `PayeeTradeParty` (BT-59) and `SellerTaxRepresentativeTradeParty` (BT-62) is read into `Party::$tradingName`, where the UBL reader puts `PartyName/Name` for these parties; `Party::$name` stays null. For the seller and buyer, `Name` is the registered name (`Party::$name`).
- **Contact name**: `PersonName`, else `DepartmentName`.
- **Account** (BT-84): `IBANID`, else `ProprietaryID`.
- **Notes**: `IncludedNote/Content` is the note (BT-22) and `SubjectCode` its subject code (BT-21), kept in `Invoice::$noteSubjectCodes` under the index of the note. A note without content is skipped together with its code.

Every term of the model that EN 16931 binds to CII is read, so a CII document and its UBL equivalent read into the same model. `tests/fixtures/sk-invoice-terms.xml` and its twin `sk-invoice-terms-cii.xml` are compared property by property in `CiiReaderTermsTest`; the only difference is the card network, which CII cannot carry.

Every business term of EN 16931 has a place in the model. Not read: a gross price base quantity (see above), and anything outside EN 16931. Lines nested with `ParentLineID` (Factur-X EXTENDED) are read as flat lines.

ZUGFeRD 1.0 (`urn:ferd:CrossIndustryDocument:invoice:1p0`) is a different, older schema and is refused as unsupported.

### Writing UBL from another format

`InvoiceWriter::write($invoice)` writes every term where `UblReader` reads it from. A model read from CII, ISDOC or a PDF can need what UBL requires and the source did not give; the tests check every input format, and every invoice after a trip through CII, against the UBL 2.1 XSD (`bin/fetch-ubl-schemas`). Two values are derived, by the definitions of EN 16931, and nothing else:

- **VAT total** (BT-110), which CII may leave out when it is zero: the sum of the VAT breakdown (BR-CO-14).
- **Price discount** (BT-147) next to a gross price (BT-148): CII has a gross price without a discount, UBL requires `cbc:Amount` in the price allowance. EN 16931 defines the net price as the gross price minus the discount, so the discount written is gross − net (BT-148 − BT-146), usually `0.00`, with the scale of the larger operand; PEPPOL-EN16931-R046 holds by construction. It reads back as that discount, not as null: the one difference from the source model. A gross price below the net price would need a negative discount (a price charge, which PEPPOL-EN16931-R044 forbids), so it is refused with `UnwritableInvoiceException`. Leaving the allowance out instead would lose BT-148.

An incomplete model is written as it is, as for any missing term, and is then not valid UBL; validate it first, the validator names what is missing. No value is invented:

- **No invoice lines** (BR-16): a Factur-X MINIMUM or BASIC WL document has none. UBL requires at least one `cac:InvoiceLine`, so its UBL lacks it. Write such a document as CII, which allows it.
- **No payment means code** (BT-81, BR-49): `cbc:PaymentMeansCode` is left out. No `ZZZ` ("mutually defined") is written, since nothing was agreed. The ISDOC reader gives the code its source implies (an alternate bank account is code 42, see [ISDOC](#isdoc-6x)).
- **No net price** (BT-146, BR-26) next to a gross price: the price allowance is written without its amount.

## Writing CII

`InvoiceWriter::write($invoice, Format::Cii)` writes the model as a `rsm:CrossIndustryInvoice` (D16B, EN 16931-3-3), the mirror image of the reader above: every term goes where the reader reads it from, in the element order of the D16B schema (the SCRDM subset EN 16931 uses). Read → write → read gives the same model; the tests show it for our fixtures, the CEN CII examples and the Factur-X / ZUGFeRD samples, and that the output is valid against the D16B XSD (`bin/fetch-cii-schemas`). `bin/oracle` runs the official CEN CII Schematron on what it writes ([oracle.md](oracle.md)).

Like the UBL writer, it writes what the model holds and nothing else (an invoice without lines, such as Factur-X MINIMUM, is valid CII as it is): null and blank terms are left out and no empty element is written, except the containers the schema requires (`ExchangedDocumentContext`, `ExchangedDocument`, the three header trade groups, a line's document and settlement). Amounts are written as held, with no `currencyID` except on the VAT totals (BT-110 in the invoice currency, BT-111 in the VAT accounting currency), as EN 16931 CII has it. Dates are `CCYYMMDD` with format `102`.

Values the syntax wraps around a term:

- **Specification identifier** (BT-24): the one the caller states (`new InvoiceWriter(ciiGuidelineId: ...)`), else the invoice's own (`Invoice::$customizationId`), else `urn:cen.eu:en16931:2017` (`CiiGuideline::EN16931`). The option exists for profiles: a Factur-X level or, later, a country profile (XRechnung CII) passes its identifier. It does not affect UBL.
- `VAT` as the type code of every tax; `916` as the type code of a supporting document, `130` of an object identifier (BT-18, BT-128), `50` of the tender or lot reference (BT-17).
- `Project reference` as `SpecifiedProcuringProject/Name`, which the schema requires next to the project reference (BT-11) and EN 16931 has no term for; it is the text the CEN CII examples use.

Conversions, by the equivalences EN 16931 defines and the reader reads back:

- **VAT point date code** (BT-8): UNTDID 2005 to 2475 (`3` → `5`, `35` → `29`, `432` → `72`; other values as held). It and the **VAT point date** (BT-7) are written once, on the first VAT breakdown row: the CII rules allow one `TaxPointDate` (CII-SR-461). Without a VAT breakdown row they cannot be written.
- **Creditor identifier** (BT-90): the first party identifier with scheme `SEPA` of the payee, else of the seller, becomes `CreditorReferenceID`, and is not repeated as a party identifier. The reader appends it to that party's identifiers again, so it comes back last.
- **Party identifiers** (BT-29, BT-46, BT-60): without a scheme as `ram:ID`, with one as `ram:GlobalID`; the schema puts every `ram:ID` first. The location identifier of a delivery (BT-71) likewise.
- **Remittance information** (BT-83), **mandate reference** (BT-89) and a **due date on a payment means** (how UBL credit notes carry BT-9): CII has one place per document for each (`PaymentReference`, `SpecifiedTradePaymentTerms`). The one value is written there and read back onto every payment means, the due date onto the document.
- **Account** (BT-84): `IBANID` when it has the shape of an IBAN (spaces ignored), else `ProprietaryID`. The debited account (BT-91) is `IBANID`.
- **Payee and tax representative**: their name (BT-59, BT-62) is `ram:Name`, which the model holds, as for UBL, in `Party::$tradingName`.
- **Gross price and price discount** (BT-148, BT-147): `GrossPriceProductTradePrice/ChargeAmount` and its `AppliedTradeAllowanceCharge`. The price base quantity (BT-149) is written on the net price only, where the reader reads it.
- **Card network**: not an EN 16931 term and not in CII; not written.

Refused with `UnwritableInvoiceException`, because CII has no place for it or would read it back as something else:

| Model | Why |
|---|---|
| More than one preceding invoice (BG-3) | D16B has one `InvoiceReferencedDocument` |
| `isCreditNote` true with a type code that is not a credit note code, or false with one | CII has one root; only the type code tells them apart |
| Payment means with different remittance information, mandates or due dates, or a document due date and another on a payment means | One per document in CII |
| A payee or tax representative with `Party::$name` | They are named only by `ram:Name`, which is `Party::$tradingName` |
| More than one extra address line (`Address::$lines`) | CII has `LineThree` only |
| A document reference with a type code other than 916 or 130, or a scheme on a supporting document | Not read back as an attachment or object identifier |
| A price discount with a percentage, reason or VAT category | CII has only the gross price and the discount amount |
| BT-111 without a VAT accounting currency (BT-6) or in the invoice currency | The two VAT totals are told apart by currency |
| BT-7 or BT-8 without a VAT breakdown row; BT-8 on a line period | They live on the header VAT breakdown |
| A note subject code (BT-21) without its note | Written with its note |
| Text XML 1.0 cannot carry | As for UBL |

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

## Writing Factur-X / ZUGFeRD

> **Experimental.** `Writer\Pdf\FacturXWriter` may change in a minor release.

`fromInvoice($pdf, $invoice)` writes the invoice as CII with the guideline identifier of the Factur-X profile EN 16931 (`urn:cen.eu:en16931:2017`, in place of the invoice's own) and embeds it; `fromXml($pdf, $ciiXml, ?$profile)` embeds ready CII byte for byte, its profile being the one its BT-24 names (MINIMUM, BASIC WL, BASIC, EN 16931, EXTENDED, XRECHNUNG; the ZUGFeRD 2.0 identifiers `urn:zugferd.de:2p0:...` are not accepted). The result, `FacturXPdf`, holds the bytes, the profile, the relationship and the PDF/A level claimed.

**Incremental update.** The original bytes stay as they are; appended are the embedded file stream (`/Type /EmbeddedFile`, `/Subtype /text#2Fxml`, `/Params` with `/ModDate`, `/Size` and `/CheckSum`, FlateDecode when ext-zlib is there), its file specification (`/F` and `/UF` `factur-x.xml`, `/Desc`, `/AFRelationship`, `/EF`), a flat `EmbeddedFiles` name tree with the existing entries kept and sorted, new uncompressed XMP metadata, the catalog with all its entries plus `/AF` (existing entries kept), `/Names` and `/Metadata`, and a cross-reference section with `/Prev`: a classic table when the file ends with one, an xref stream when it ends with one. The first part of the trailer `/ID` is kept, the second is new.

**Relationship.** `/AFRelationship` is `Data` for MINIMUM and BASIC WL, `Alternative` for the other profiles (what the Mustang library writes); `new FacturXWriter(relationship: AfRelationship::...)` sets another.

**XMP.** `fx:DocumentType` `INVOICE`, `fx:DocumentFileName` `factur-x.xml`, `fx:Version` `1.0`, `fx:ConformanceLevel` from the profile (`EN 16931`, ...), in namespace `urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0#`, with the PDF/A extension schema that describes them. `pdfaid:part` becomes 3 and the conformance letter is kept; `pdfaid:amd` and `pdfaid:corr` are removed.

**PDF/A.** The input must claim PDF/A-1, -2 or -3 in its XMP. This writer cannot make a PDF conform: it adds an attachment and metadata, nothing else. PDF/A-3 allows what PDF/A-2 allows plus attachments of any kind, so a PDF/A-2 input stays conformant; a PDF/A-1 file is usually PDF/A-2 conformant but not always. A-level (accessible) input keeps its letter, but only B and U were checked. Without PDF/A, the PDF is refused unless `allowNonPdfA: true`; the hybrid then gets the Factur-X XMP but no `pdfaid`, and `FacturXPdf::$pdfA` is null.

**Refused** with `UnsupportedPdfException`: input that does not start with `%PDF-`; encrypted PDFs; signed PDFs (any `/ByteRange`) and a catalog with `/Perms`; a PDF that already embeds an invoice (`factur-x.xml`, `zugferd-invoice.xml`, `xrechnung.xml`, `*.isdoc`) or already has Factur-X XMP properties, since nothing is replaced; PDF/A-4; unreadable XMP or XMP with a DOCTYPE (it goes through `SafeXml`, 4 MB at most); objects with a generation number other than 0; an `EmbeddedFiles` tree with `/Kids`; a final `startxref` that is missing or points nowhere; in PDF/A mode, existing embedded files without `/AFRelationship`. A limit exceeded throws `UnsafeXmlException`; the limits are the extractor's above, as constructor arguments.

**Checked** by the tests (our reader gets the same XML bytes back; the original bytes are a prefix; every offset of the new cross-reference section points at its object; `qpdf --check` when qpdf is installed; the structure above; each refusal) and by `bin/check-facturx`, which generates PDF/A-1b, -2b, -2u, -3b inputs and one with an xref stream (written by the tests' own generator, no third-party file), turns our fixtures and the builder scenarios into Factur-X and runs veraPDF (pinned image) and, with `--mustang`, the Mustang validator (pinned jar, in the oracle's JRE image), both without network. On 2026-12-16: veraPDF 1.30.4 passed all 5 inputs and all 20 outputs (PDF/A-3b, 3u), no failed rule; Mustang 2.27.0 reported all 20 valid (PDF and XML), with notices only from XRechnung rules (BR-DE-*) and PEPPOL-EN16931-R008 on the empty `ApplicableHeaderTradeDelivery` the CII schema requires.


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
| `DeliveryNoteReferences/DeliveryNoteReference[1]/ID` (the delivery note) | `despatchAdviceReference` (BT-16) |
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
| `PaymentMeans/AlternateBankAccounts/AlternateBankAccount` | one more `PaymentMeans` each, with the account and payment means code `42`: ISDOC lists them as further accounts the invoice may be paid to, which is what ISDOC's own code 42 (payment to a bank account, as in UNCL 4461) says |
| `SupplementsList/Supplement/Filename` | `attachments` (BG-24): content only from an ISDOCX archive |

**Variable symbol.** ISDOC's `VariableSymbol` goes into the remittance information (BT-83), which is where `Country\Sk\VariableSymbol::fromInvoice()` looks first; it is then reported with source `Remittance`.

**Not read**, because the model has no field or no faithful equivalent: `UUID`, `IssuingSystem`, `VATApplicable`, `ElectronicPossibilityAgreementReference`, `CurrRate` / `RefCurrRate`, `SubDocumentType`, e-government fields (`EgovFlag`, `ISDS_ID`, `FileReference`, `ReferenceNumber`, `EgovClassifiers`), `SellerSupplierParty`, `BuyerCustomerParty`, the remaining order and delivery note references, `ConstantSymbol`, `SpecificSymbol`, `PaidAmount`, the bank name, the cash-payment variant of `Details` (`DocumentID`), the tax-inclusive line and unit amounts, `VATCalculationMethod`, local reverse charge, `AlreadyClaimed...` and `Difference...` amounts of corrective documents, `NonTaxedDeposits` and `TaxedDeposits` (only their total, `PaidDepositsAmount`, is read), store batches, supplement digests and the `preview` flag, extensions, digital signatures. VAT category codes (BT-118, BT-151) are left null: ISDOC has no category, and deriving one from the rate would be a guess.

**Model terms ISDOC has no element for**, which therefore stay null or empty: buyer reference (BT-10), project reference (BT-11), receiving advice and tender or lot references (BT-15, BT-17), note subject codes (BT-21), the line object identifier (BT-128), accounting references (BT-19, BT-133), VAT point date code (BT-8), invoiced object identifier (BT-18), the invoicing and line periods (BG-14, BG-26), payment terms text (BT-20), payment means text (BT-82), account name (BT-85; `Details/Name` is the bank's name), payment card (BG-18), direct debit (BG-19), payee (BG-10), tax representative (BG-11), electronic addresses (BT-34, BT-49), trading names (BT-28, BT-45), document and line allowances and charges (BG-20, BG-21, BG-27, BG-28; a document discount is a line of its own, and a line discount appears only as `LineExtensionAmountBeforeDiscount`, from which an allowance would have to be computed), the sum of line amounts (BT-106), VAT exemption reasons (BT-120, BT-121), the actual delivery date and delivery location (BT-71, BT-72), item description beside the name (BT-154), price base quantity and gross price (BT-147 to BT-150), item classification, country of origin and attributes (BT-158, BT-159, BG-32), and the type code and scheme of attachments. The one ISDOC element left that comes close to a model term is `Delivery/Party/PartyIdentification`, which identifies the delivery party rather than the location (BT-71), so it is not read.

## ISDOCX

Input that starts with a ZIP local file header is read as ISDOCX (ISDOC 6.0.2, section 3.3): `manifest.xml` (`http://isdoc.cz/namespace/2013/manifest`, `maindocument/@filename`) names the ISDOC document; without a manifest, a single `.isdoc` file at the top level is accepted. Every other file is a supplement and becomes the content of the attachment with the same file name.

The ZIP is read in memory by the library itself (`Isdoc\IsdocxArchive`), not with ext-zip, which can only open files on disk. It supports exactly what ISDOC allows: stored or deflated entries (deflate needs ext-zlib), no encryption, one volume, no ZIP64. Limits: 1000 entries, 20 MB per entry (the reader's XML limit), 50 MB in total, checked on the declared sizes first and on the actual output while inflating; an entry that inflates beyond its declared size, or whose size or CRC does not match, is refused. Entry names that are absolute, contain `..`, a drive letter or NUL reject the whole archive with `UnsafeXmlException`, since an application might later store supplements by name. Nothing is ever written to disk.
