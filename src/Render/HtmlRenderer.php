<?php

declare(strict_types=1);

namespace Martive\EInvoice\Render;

use Brick\Math\BigDecimal;
use Martive\EInvoice\Country\Sk\TaxIds;
use Martive\EInvoice\Country\Sk\VariableSymbol;
use Martive\EInvoice\Model\Address;
use Martive\EInvoice\Model\AllowanceCharge;
use Martive\EInvoice\Model\Attachment;
use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\InvoiceLine;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Model\PaymentMeans;
use Martive\EInvoice\Model\Period;
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\Messages\MessageTranslator;
use Martive\EInvoice\Validation\ValidationReport;

/**
 * An invoice as a page a person can read: parties, dates, references, lines,
 * VAT breakdown, totals, payment instructions, notes and the names of the
 * attachments, optionally with the findings of a validation.
 *
 * Every value is treated as hostile, because it comes from a file a stranger
 * sent: text is escaped for its context, bidirectional override characters
 * and controls are removed, only http and https URLs become links, and the
 * content of an attachment is never written. render() returns a complete
 * document with inline CSS, no JavaScript and no external resource, and a
 * Content-Security-Policy that allows nothing but its own style sheet.
 * renderFragment() returns the markup alone, to embed in a page of your own
 * together with stylesheet().
 *
 * Findings are shown in the view's language where their messages have a
 * translation (see docs/messages.md), else in English.
 *
 * The output depends only on the invoice, the report, the locale and the
 * catalogues, so the same input always gives the same bytes.
 */
final readonly class HtmlRenderer
{
    /** Type codes that mark the invoiced object identifier (BT-18) rather than a supporting document. */
    private const OBJECT_REFERENCE_TYPE = '130';

    /** Countries whose bank transfers are matched by a variable symbol. */
    private const VARIABLE_SYMBOL_COUNTRIES = ['SK', 'CZ'];

    private Locale $locale;

    private MessageTranslator $translator;

    /**
     * @param ?Locale            $locale     the labels; English when null
     * @param ?MessageTranslator $translator puts the findings of a report into the locale's language
     *                                       (Locale::$code); the built-in catalogues when null. Pass
     *                                       your own to add catalogues (MessageTranslator::with())
     */
    public function __construct(?Locale $locale = null, ?MessageTranslator $translator = null)
    {
        $this->locale = $locale ?? Locale::load(Locale::DEFAULT);
        $this->translator = $translator ?? new MessageTranslator();
    }

    /**
     * A view in a language: its labels (Locale::load(), English when there is
     * no translation) and its findings (MessageTranslator, English where a
     * message has no translation).
     *
     * @throws UnknownLocaleException a translation file for the code is not a translation file
     */
    public static function forLocale(string $code, ?MessageTranslator $translator = null): self
    {
        return new self(Locale::load($code), $translator);
    }

    /** A complete, self-contained HTML document. */
    public function render(Invoice $invoice, ?ValidationReport $report = null): string
    {
        $css = self::stylesheet() . self::PAGE_CSS;
        $hash = \base64_encode(\hash('sha256', $css, true));

        return '<!DOCTYPE html>' . "\n"
            . '<html lang="' . Html::attr($this->locale->htmlLang()) . '">' . "\n"
            . '<head>' . "\n"
            . '<meta charset="utf-8" />' . "\n"
            . '<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'sha256-' . $hash . '\'; img-src \'none\'; font-src \'none\'; base-uri \'none\'; form-action \'none\'" />' . "\n"
            . '<meta name="referrer" content="no-referrer" />' . "\n"
            . '<meta name="viewport" content="width=device-width, initial-scale=1" />' . "\n"
            . '<meta name="color-scheme" content="light dark" />' . "\n"
            . '<title>' . Html::text($this->title($invoice)) . '</title>' . "\n"
            . '<style>' . $css . '</style>' . "\n"
            . '</head>' . "\n"
            . '<body>' . "\n"
            . $this->renderFragment($invoice, $report)
            . '</body>' . "\n"
            . '</html>' . "\n";
    }

    /**
     * The invoice as one <article class="einvoice"> element, without a
     * document around it, for embedding. Add stylesheet() to the page (it is
     * scoped to .einvoice) or style the classes yourself.
     */
    public function renderFragment(Invoice $invoice, ?ValidationReport $report = null): string
    {
        $parts = [
            $this->header($invoice),
            $report === null ? '' : $this->validation($report),
            $this->parties($invoice),
            $this->details($invoice),
            $this->delivery($invoice),
            $this->lines($invoice),
            $this->documentAllowancesCharges($invoice),
            $this->vatBreakdown($invoice),
            $this->totals($invoice),
            $this->payment($invoice),
            $this->notes($invoice),
            $this->precedingInvoices($invoice),
            $this->attachments($invoice),
            '<footer class="ei-footer"><p>' . $this->t('footer') . '</p></footer>' . "\n",
        ];

        return '<article class="einvoice' . ($invoice->isCreditNote ? ' ei-credit-note' : '') . '" lang="' . Html::attr($this->locale->htmlLang()) . '">' . "\n"
            . \implode('', $parts)
            . '</article>' . "\n";
    }

    /** The CSS of the view, scoped to .einvoice; light and dark by prefers-color-scheme, A4 when printed. */
    public static function stylesheet(): string
    {
        return self::CSS;
    }

    private function title(Invoice $invoice): string
    {
        return $this->locale->text('document.title', [
            'type' => $this->documentType($invoice),
            'number' => Html::clean($invoice->number ?? $this->locale->text('document.number_missing')),
        ]);
    }

    private function documentType(Invoice $invoice): string
    {
        return $this->locale->text($invoice->isCreditNote ? 'document.credit_note' : 'document.invoice');
    }

    private function header(Invoice $invoice): string
    {
        $html = '<header class="ei-head">' . "\n"
            . '<h1>' . Html::text($this->documentType($invoice)) . ' ' . ($invoice->number === null
                ? '<span class="ei-muted">' . $this->t('document.number_missing') . '</span>'
                : Html::value($invoice->number)) . '</h1>' . "\n";

        $sub = [];
        if ($invoice->typeCode !== null) {
            $name = $this->locale->optional('document.type.' . $invoice->typeCode);
            if ($name !== null && $name !== $this->documentType($invoice)) {
                $sub[] = Html::text($name);
            }
            $sub[] = $this->t('document.type_code', ['code' => $invoice->typeCode]);
        }
        $seller = $invoice->seller->displayName();
        if ($seller !== null) {
            $sub[] = Html::value($seller);
        }
        if ($sub !== []) {
            $html .= '<p class="ei-sub">' . \implode(' · ', $sub) . '</p>' . "\n";
        }
        if ($invoice->isCreditNote) {
            $html .= '<p class="ei-notice">' . $this->t('document.credit_note_notice') . '</p>' . "\n";
        }

        $html .= $this->definitions([
            ['field.issue_date', $this->date($invoice->issueDate)],
            ['field.due_date', $this->date($invoice->effectiveDueDate())],
            ['total.payable', $this->money($invoice->totals->payable, $invoice->currency)],
        ], 'ei-key');

        return $html . '</header>' . "\n";
    }

    private function validation(ValidationReport $report): string
    {
        $fatals = \count($report->fatals());
        $html = '<section class="ei-validation ' . ($report->isValid() ? 'ei-valid' : 'ei-invalid') . '">' . "\n"
            . '<h2>' . $this->t('section.validation') . '</h2>' . "\n"
            . '<p class="ei-verdict">' . ($report->isValid() ? $this->t('validation.valid') : $this->t('validation.invalid', ['count' => $fatals]))
            . ' <span class="ei-muted">(' . $this->t('validation.counts', ['fatal' => $fatals, 'warning' => \count($report->warnings())]) . ')</span></p>' . "\n";
        if (\count($report) === 0) {
            return $html . '<p>' . $this->t('validation.none') . '</p>' . "\n" . '</section>' . "\n";
        }

        $rows = [];
        foreach ($report->findings as $finding) {
            $rows[] = $this->findingRow($finding);
        }

        return $html . $this->table(
            ['validation.rule', 'validation.severity', 'validation.where', 'validation.message'],
            $rows,
            'ei-findings',
        ) . '</section>' . "\n";
    }

    /** @return list<array{string, string, string}> */
    private function findingRow(Finding $finding): array
    {
        $severity = $finding->isFatal() ? 'fatal' : 'warning';
        $location = $this->translator->translateLocation($finding->location, $this->locale->code);

        return [
            ['validation.rule', '<code>' . Html::text($finding->ruleId) . '</code>', 'ei-' . $severity],
            ['validation.severity', $this->t('validation.' . $severity), 'ei-' . $severity],
            ['validation.where', \implode(', ', \array_map(Html::value(...), \array_values(\array_filter([$location, $finding->term], static fn(?string $v): bool => $v !== null)))), ''],
            ['validation.message', Html::value($this->translator->translate($finding, $this->locale->code)), ''],
        ];
    }

    private function parties(Invoice $invoice): string
    {
        $html = '<section class="ei-parties">' . "\n" . '<h2 class="ei-hidden-heading">' . $this->t('section.parties') . '</h2>' . "\n";
        $html .= $this->party('section.seller', $invoice->seller) . $this->party('section.buyer', $invoice->buyer);
        if ($invoice->payee !== null) {
            $html .= $this->party('section.payee', $invoice->payee);
        }
        if ($invoice->taxRepresentative !== null) {
            $html .= $this->party('section.tax_representative', $invoice->taxRepresentative);
        }

        return $html . '</section>' . "\n";
    }

    private function party(string $heading, Party $party): string
    {
        $html = '<div class="ei-party">' . "\n" . '<h2>' . $this->t($heading) . '</h2>' . "\n";
        $name = $party->displayName();
        $html .= '<p class="ei-party-name">' . ($name === null ? '<span class="ei-muted">' . $this->t('party.missing') . '</span>' : Html::value($name)) . '</p>' . "\n";
        if ($party->tradingName !== null && $party->name !== null && $party->tradingName !== $party->name) {
            $html .= '<p class="ei-muted">' . Html::value($party->tradingName) . '</p>' . "\n";
        }
        if ($party->address !== null) {
            $html .= '<p class="ei-address">' . $this->address($party->address) . '</p>' . "\n";
        }

        $rows = [];
        $slovak = self::country($party) === 'SK' ? TaxIds::fromParty($party) : null;
        if ($slovak !== null && !$slovak->isEmpty()) {
            $rows[] = ['party.sk_ico', $slovak->ico === null ? null : Html::value($slovak->ico)];
            $rows[] = ['party.sk_dic', $slovak->dic === null ? null : Html::value($slovak->dic)];
            $rows[] = ['party.sk_ic_dph', $slovak->icDph === null ? null : Html::value($slovak->icDph)];
        }
        $shown = $slovak === null ? [] : \array_filter([$slovak->ico, $slovak->dic, $slovak->icDph], static fn(?string $v): bool => $v !== null);
        if ($party->vatId !== null && !self::isShown($party->vatId, $shown)) {
            $rows[] = ['party.vat_id', Html::value($party->vatId)];
        }
        if ($party->taxRegistrationId !== null && !self::isShown($party->taxRegistrationId, $shown)) {
            $rows[] = ['party.tax_registration_id', Html::value($party->taxRegistrationId)];
        }
        if ($party->legalId !== null && !self::isShown($party->legalId->value, $shown)) {
            $rows[] = ['party.legal_id', $this->identifier($party->legalId)];
        }
        $rows[] = ['party.endpoint', $party->endpoint === null ? null : $this->identifier($party->endpoint)];
        foreach ($party->identifiers as $identifier) {
            if (!self::isShown($identifier->value, $shown) && !self::sameIdentifier($identifier, $party->legalId)) {
                $rows[] = ['party.identifier', $this->identifier($identifier)];
            }
        }
        $rows[] = ['party.legal_form', $party->legalForm === null ? null : Html::value($party->legalForm)];
        if ($party->contact !== null) {
            $contact = [];
            foreach ([$party->contact->name, $party->contact->phone] as $value) {
                if ($value !== null) {
                    $contact[] = Html::value($value);
                }
            }
            if ($party->contact->email !== null) {
                $href = Html::mailto($party->contact->email);
                $contact[] = $href === null
                    ? Html::value($party->contact->email)
                    : '<a href="' . Html::attr($href) . '">' . Html::value($party->contact->email) . '</a>';
            }
            $rows[] = ['party.contact', $contact === [] ? null : \implode('<br />', $contact)];
        }

        return $html . $this->definitions($rows) . '</div>' . "\n";
    }

    /** @param array<string> $shown */
    private static function isShown(string $value, array $shown): bool
    {
        $compact = \strtoupper(\preg_replace('/\s+/', '', $value) ?? $value);
        foreach ($shown as $known) {
            if ($compact === $known || $compact === 'SK' . $known) {
                return true;
            }
        }

        return false;
    }

    private static function sameIdentifier(Identifier $a, ?Identifier $b): bool
    {
        return $b !== null && $a->value === $b->value && $a->scheme === $b->scheme;
    }

    private function details(Invoice $invoice): string
    {
        $objects = [];
        foreach ($invoice->attachments as $attachment) {
            if ($attachment->typeCode === self::OBJECT_REFERENCE_TYPE && $attachment->id !== null) {
                $objects[] = $this->identifier(new Identifier($attachment->id, $attachment->idScheme));
            }
        }

        $rows = [
            ['field.issue_date', $this->date($invoice->issueDate)],
            ['field.due_date', $this->date($invoice->effectiveDueDate())],
            ['field.tax_point_date', $this->date($invoice->taxPointDate)],
            ['field.vat_date_code', $invoice->period?->descriptionCode === null ? null : Html::value($invoice->period->descriptionCode)],
            ['field.period', $this->period($invoice->period)],
            ['field.currency', $invoice->currency === null ? null : Html::value($invoice->currency)],
            ['field.tax_currency', $invoice->taxCurrency === null ? null : Html::value($invoice->taxCurrency)],
            ['field.buyer_reference', $this->plain($invoice->buyerReference)],
            ['field.order_reference', $this->plain($invoice->orderReference)],
            ['field.sales_order_reference', $this->plain($invoice->salesOrderReference)],
            ['field.contract_reference', $this->plain($invoice->contractReference)],
            ['field.project_reference', $this->plain($invoice->projectReference)],
            ['field.receiving_advice_reference', $this->plain($invoice->receivingAdviceReference)],
            ['field.despatch_advice_reference', $this->plain($invoice->despatchAdviceReference)],
            ['field.tender_or_lot_reference', $this->plain($invoice->tenderOrLotReference)],
            ['field.invoiced_object', $objects === [] ? null : \implode('<br />', $objects)],
            ['field.accounting_cost', $this->plain($invoice->accountingCost)],
            ['field.specification', $this->plain($invoice->customizationId)],
            ['field.process', $this->plain($invoice->profileId)],
        ];

        return $this->section('section.details', $this->definitions($rows), 'ei-details');
    }

    private function delivery(Invoice $invoice): string
    {
        $delivery = $invoice->delivery;
        if ($delivery === null) {
            return '';
        }
        $body = $this->definitions([
            ['field.delivery_date', $this->date($delivery->date)],
            ['field.delivery_party', $this->plain($delivery->partyName)],
            ['field.delivery_location', $delivery->locationId === null ? null : $this->identifier($delivery->locationId)],
            ['field.delivery_address', $delivery->address === null ? null : $this->address($delivery->address)],
        ]);

        return $body === '' ? '' : $this->section('section.delivery', $body);
    }

    private function lines(Invoice $invoice): string
    {
        if ($invoice->lines === []) {
            return $this->section('section.lines', '<p class="ei-muted">' . $this->t('line.none') . '</p>' . "\n");
        }
        $rows = [];
        foreach ($invoice->lines as $index => $line) {
            $rows[] = $this->lineRow($index, $line);
        }

        return $this->section(
            'section.lines',
            '<p class="ei-muted ei-count">' . $this->t('line.count', ['count' => \count($invoice->lines)]) . '</p>' . "\n"
            . $this->table(['line.number', 'line.item', 'line.quantity', 'line.unit_price', 'line.vat', 'line.net_amount'], $rows, 'ei-lines'),
            'ei-lines-section',
        );
    }

    /** @return list<array{string, string, string}> */
    private function lineRow(int $index, InvoiceLine $line): array
    {
        $item = '<div class="ei-item-name">' . ($line->itemName === null ? '<span class="ei-muted">-</span>' : Html::value($line->itemName)) . '</div>';
        $details = [
            ['line.description', $this->plain($line->itemDescription)],
            ['line.seller_item_id', $this->plain($line->sellerItemId)],
            ['line.buyer_item_id', $this->plain($line->buyerItemId)],
            ['line.standard_item_id', $line->standardItemId === null ? null : $this->identifier($line->standardItemId)],
        ];
        foreach ($line->classifications as $classification) {
            $details[] = ['line.classification', $this->identifier($classification)];
        }
        foreach ($line->attributes as $attribute) {
            $details[] = [
                null,
                Html::value($attribute->name ?? '-') . ': ' . Html::value($attribute->value ?? '-'),
            ];
        }
        $details[] = ['line.origin', $this->plain($line->originCountry)];
        $details[] = ['line.period', $this->period($line->period)];
        $details[] = ['line.order_line', $this->plain($line->orderLineReference)];
        $details[] = ['line.object_id', $line->objectId === null ? null : $this->identifier(new Identifier($line->objectId, $line->objectIdScheme))];
        $details[] = ['line.accounting_cost', $this->plain($line->accountingCost)];
        $details[] = ['line.note', $this->plain($line->note)];
        $list = '';
        foreach ($details as [$label, $value]) {
            if ($value !== null) {
                $list .= '<li>' . ($label === null ? '' : '<span class="ei-label">' . $this->t($label) . ':</span> ') . $value . '</li>';
            }
        }
        if ($list !== '') {
            $item .= '<ul class="ei-item-details">' . $list . '</ul>';
        }
        if ($line->allowancesCharges !== []) {
            $item .= '<ul class="ei-line-ac">';
            foreach ($line->allowancesCharges as $allowanceCharge) {
                $item .= '<li>' . $this->allowanceChargeText($allowanceCharge) . '</li>';
            }
            $item .= '</ul>';
        }

        $price = $this->number($line->unitPrice);
        if ($line->priceBaseQuantity !== null && $line->priceBaseQuantity->compareTo(1) !== 0) {
            $price .= '<div class="ei-muted">' . $this->t('line.per_base_quantity', [
                'quantity' => $this->locale->number($line->priceBaseQuantity) . ' ' . $this->unitText($line->priceBaseQuantityUnitCode ?? $line->unitCode),
            ]) . '</div>';
        }
        $discount = $line->priceAllowanceCharge;
        if ($discount !== null && $discount->amount !== null && !$discount->amount->isZero()) {
            $price .= '<div class="ei-muted">' . $this->t('line.gross_price', [
                'amount' => $discount->baseAmount === null ? '-' : $this->locale->number($discount->baseAmount),
                'discount' => $this->locale->number($discount->amount),
            ]) . '</div>';
        }

        $quantity = $this->number($line->quantity);
        if ($line->unitCode !== null) {
            $quantity .= ' ' . Html::text($this->unitText($line->unitCode));
        }

        return [
            ['line.number', $line->id === null ? (string) ($index + 1) : Html::value($line->id), 'ei-num'],
            ['line.item', $item, 'ei-item'],
            ['line.quantity', $quantity, 'ei-amount'],
            ['line.unit_price', $price, 'ei-amount'],
            ['line.vat', $this->vatText($line->vatCategory, $line->vatRate), 'ei-vat'],
            ['line.net_amount', $this->number($line->netAmount), 'ei-amount'],
        ];
    }

    private function documentAllowancesCharges(Invoice $invoice): string
    {
        if ($invoice->allowancesCharges === []) {
            return '';
        }
        $rows = [];
        foreach ($invoice->allowancesCharges as $allowanceCharge) {
            $rows[] = [
                ['allowance', $this->t($allowanceCharge->isCharge ? 'charge' : 'allowance'), ''],
                ['allowance_charge.reason', $this->reason($allowanceCharge->reason, $allowanceCharge->reasonCode) ?? '', 'ei-item'],
                ['line.vat', $this->vatText($allowanceCharge->vatCategory, $allowanceCharge->vatRate), 'ei-vat'],
                ['allowance_charge.amount', $this->signedAmount($allowanceCharge) . $this->percentageOfBase($allowanceCharge), 'ei-amount'],
            ];
        }

        return $this->section('section.allowances_charges', $this->table(
            ['allowance', 'allowance_charge.reason', 'line.vat', 'allowance_charge.amount'],
            $rows,
            'ei-allowances',
        ));
    }

    private function vatBreakdown(Invoice $invoice): string
    {
        if ($invoice->vatBreakdown === []) {
            return '';
        }
        $rows = [];
        foreach ($invoice->vatBreakdown as $subtotal) {
            $category = $subtotal->category === null ? '-' : Html::value($subtotal->category);
            $name = $subtotal->category === null ? null : $this->locale->optional('vat.category.' . $subtotal->category);
            $rows[] = [
                ['vat.category', $category . ($name === null ? '' : ' <span class="ei-muted">' . Html::text($name) . '</span>'), ''],
                ['vat.rate', $subtotal->rate === null ? '' : $this->locale->number($subtotal->rate) . "\u{00A0}%", 'ei-amount'],
                ['vat.taxable', $this->number($subtotal->taxableAmount), 'ei-amount'],
                ['vat.tax', $this->number($subtotal->taxAmount), 'ei-amount'],
                ['vat.exemption', $this->reason($subtotal->exemptionReason, $subtotal->exemptionReasonCode) ?? '', 'ei-item'],
            ];
        }

        return $this->section('section.vat', $this->table(
            ['vat.category', 'vat.rate', 'vat.taxable', 'vat.tax', 'vat.exemption'],
            $rows,
            'ei-vat-table',
        ));
    }

    private function totals(Invoice $invoice): string
    {
        $totals = $invoice->totals;
        $currency = $invoice->currency;
        $rows = '';
        foreach ([
            ['total.line_net', $totals->lineNetAmount, $currency, ''],
            ['total.allowances', $totals->allowances, $currency, ''],
            ['total.charges', $totals->charges, $currency, ''],
            ['total.tax_exclusive', $totals->taxExclusive, $currency, 'ei-strong'],
            ['total.tax', $totals->taxAmount, $currency, ''],
            ['total.tax_in_tax_currency', $totals->taxAmountInTaxCurrency, $invoice->taxCurrency, ''],
            ['total.tax_inclusive', $totals->taxInclusive, $currency, 'ei-strong'],
            ['total.prepaid', $totals->prepaid, $currency, ''],
            ['total.rounding', $totals->rounding, $currency, ''],
            ['total.payable', $totals->payable, $currency, 'ei-payable'],
        ] as [$label, $amount, $amountCurrency, $class]) {
            if ($amount !== null) {
                $rows .= '<tr' . ($class === '' ? '' : ' class="' . $class . '"') . '><th scope="row">' . $this->t($label) . '</th><td class="ei-amount">' . $this->money($amount, $amountCurrency) . '</td></tr>' . "\n";
            }
        }

        return $rows === '' ? '' : $this->section('section.totals', '<table class="ei-totals">' . "\n" . '<tbody>' . "\n" . $rows . '</tbody>' . "\n" . '</table>' . "\n");
    }

    private function payment(Invoice $invoice): string
    {
        $body = $this->definitions([
            ['total.payable', $this->money($invoice->totals->payable, $invoice->currency)],
            ['field.due_date', $this->date($invoice->effectiveDueDate())],
            ['field.payment_terms', $this->plain($invoice->paymentTerms)],
        ]);

        if (\in_array(self::country($invoice->seller), self::VARIABLE_SYMBOL_COUNTRIES, true)) {
            $symbol = VariableSymbol::fromInvoice($invoice);
            if ($symbol !== null) {
                $body .= $this->definitions([[
                    'payment.variable_symbol',
                    '<strong>' . Html::value($symbol->value) . '</strong> <span class="ei-muted">(' . $this->t('payment.variable_symbol.' . $symbol->source->value) . ')</span>',
                ]], 'ei-vs');
            }
        }

        foreach ($invoice->paymentMeans as $means) {
            $body .= $this->paymentMeans($means);
        }
        if ($invoice->paymentMeans === []) {
            $body .= '<p class="ei-muted">' . $this->t('payment.none') . '</p>' . "\n";
        }

        return $this->section('section.payment', $body, 'ei-payment');
    }

    private function paymentMeans(PaymentMeans $means): string
    {
        $name = $means->code === null ? null : $this->locale->optional('payment.means.' . $means->code);
        $how = \implode(' ', \array_filter([
            $name === null ? null : Html::text($name),
            $means->code === null ? null : '<span class="ei-muted">(' . Html::text($means->code) . ')</span>',
            $means->description === null ? null : '– ' . Html::value($means->description),
        ], static fn(?string $v): bool => $v !== null));
        $account = $means->account;
        $card = $means->cardNumber === null ? null : Html::value(\trim(($means->cardNetworkId ?? '') . ' ' . $means->cardNumber));

        return $this->definitions([
            ['payment.means', $how === '' ? null : $how],
            ['payment.account', $account === null ? null : '<strong class="ei-iban">' . Html::value(self::iban($account->id)) . '</strong>'],
            ['payment.account_name', $account?->name === null ? null : Html::value($account->name)],
            ['payment.bic', $account?->institutionId === null ? null : Html::value($account->institutionId)],
            ['payment.remittance', $this->plain($means->remittance)],
            ['payment.mandate', $this->plain($means->mandateId)],
            ['payment.debited_account', $this->plain($means->debitedAccountId)],
            ['payment.card', $card],
            ['payment.card_holder', $this->plain($means->cardHolderName)],
            ['payment.due_date', $this->date($means->dueDate)],
        ], 'ei-means');
    }

    private function notes(Invoice $invoice): string
    {
        if ($invoice->notes === []) {
            return '';
        }
        $html = '<ul class="ei-notes">' . "\n";
        foreach ($invoice->notes as $index => $note) {
            $code = $invoice->noteSubjectCode($index);
            $html .= '<li>' . ($code === null ? '' : '<span class="ei-label">' . $this->t('note.subject', ['code' => $code]) . ':</span> ') . Html::value($note) . '</li>' . "\n";
        }

        return $this->section('section.notes', $html . '</ul>' . "\n");
    }

    private function precedingInvoices(Invoice $invoice): string
    {
        if ($invoice->precedingInvoices === []) {
            return '';
        }
        $rows = [];
        foreach ($invoice->precedingInvoices as $reference) {
            $rows[] = [
                ['preceding.number', Html::value($reference->number), ''],
                ['preceding.date', $this->date($reference->issueDate) ?? '', ''],
            ];
        }

        return $this->section('section.preceding', $this->table(['preceding.number', 'preceding.date'], $rows, 'ei-preceding'));
    }

    private function attachments(Invoice $invoice): string
    {
        $rows = [];
        foreach ($invoice->attachments as $attachment) {
            if ($attachment->typeCode === self::OBJECT_REFERENCE_TYPE) {
                continue;
            }
            $rows[] = $this->attachmentRow($attachment);
        }
        if ($rows === []) {
            return '';
        }

        return $this->section(
            'section.attachments',
            '<p class="ei-muted">' . $this->t('attachment.notice') . '</p>' . "\n"
            . $this->table(['attachment.name', 'attachment.id', 'attachment.description', 'attachment.type', 'attachment.size', 'attachment.link'], $rows, 'ei-attachments'),
        );
    }

    /** @return list<array{string, string, string}> */
    private function attachmentRow(Attachment $attachment): array
    {
        $link = '';
        if ($attachment->externalUri !== null) {
            $href = Html::safeUrl($attachment->externalUri);
            $link = $href === null
                ? Html::value($attachment->externalUri)
                : '<a href="' . Html::attr($href) . '" rel="noopener noreferrer nofollow">' . Html::value($attachment->externalUri) . '</a>';
        }

        return [
            ['attachment.name', $attachment->filename === null ? '' : Html::value($attachment->filename), 'ei-item'],
            ['attachment.id', $attachment->id === null ? '' : Html::value($attachment->id), ''],
            ['attachment.description', $attachment->description === null ? '' : Html::value($attachment->description), 'ei-item'],
            ['attachment.type', $attachment->mimeCode === null ? '' : Html::value($attachment->mimeCode), ''],
            ['attachment.size', $attachment->isEmbedded() ? $this->t('attachment.bytes', ['size' => $this->locale->number(BigDecimal::of($attachment->size()))]) : '', 'ei-amount'],
            ['attachment.link', $link, 'ei-item'],
        ];
    }

    // ---------------------------------------------------------------- pieces

    private function section(string $heading, string $body, string $class = ''): string
    {
        return '<section' . ($class === '' ? '' : ' class="' . $class . '"') . '>' . "\n"
            . '<h2>' . $this->t($heading) . '</h2>' . "\n"
            . $body
            . '</section>' . "\n";
    }

    /**
     * A definition list of label keys and escaped HTML values; rows whose value is null are left out.
     *
     * @param list<array{string, ?string}> $rows
     */
    private function definitions(array $rows, string $class = ''): string
    {
        $html = '';
        foreach ($rows as [$label, $value]) {
            if ($value !== null) {
                $html .= '<div><dt>' . $this->t($label) . '</dt><dd>' . $value . '</dd></div>' . "\n";
            }
        }

        return $html === '' ? '' : '<dl' . ($class === '' ? '' : ' class="' . $class . '"') . '>' . "\n" . $html . '</dl>' . "\n";
    }

    /**
     * A table that stacks into label: value pairs on a narrow screen.
     *
     * @param list<string>                             $headings label keys
     * @param list<list<array{string, string, string}>> $rows     per cell: label key, escaped HTML, CSS class
     */
    private function table(array $headings, array $rows, string $class): string
    {
        $html = '<table class="ei-table ' . $class . '">' . "\n" . '<thead><tr>';
        foreach ($rows[0] ?? [] as $index => [, , $cellClass]) {
            $html .= '<th scope="col"' . ($cellClass === '' ? '' : ' class="' . $cellClass . '"') . '>' . $this->t($headings[$index] ?? '') . '</th>';
        }
        $html .= '</tr></thead>' . "\n" . '<tbody>' . "\n";
        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($row as [$label, $value, $cellClass]) {
                $html .= '<td data-label="' . Html::attr($this->locale->text($label)) . '"' . ($cellClass === '' ? '' : ' class="' . $cellClass . '"') . '>' . ($value === '' ? '' : '<div>' . $value . '</div>') . '</td>';
            }
            $html .= '</tr>' . "\n";
        }

        return $html . '</tbody>' . "\n" . '</table>' . "\n";
    }

    /**
     * An escaped label.
     *
     * @param array<string, scalar|\Stringable> $params raw values; the result is escaped as a whole
     */
    private function t(string $key, array $params = []): string
    {
        return Html::text($this->locale->text($key, $params));
    }

    private function plain(?string $value): ?string
    {
        return $value === null ? null : Html::value($value);
    }

    private function date(?\DateTimeInterface $date): ?string
    {
        return $date === null ? null : Html::text($this->locale->date($date));
    }

    private function period(?Period $period): ?string
    {
        if ($period === null || ($period->start === null && $period->end === null)) {
            return null;
        }

        return ($this->date($period->start) ?? '…') . ' – ' . ($this->date($period->end) ?? '…');
    }

    private function number(?BigDecimal $number): string
    {
        return $number === null ? '' : Html::text($this->locale->number($number));
    }

    private function money(?BigDecimal $amount, ?string $currency): ?string
    {
        if ($amount === null) {
            return null;
        }

        return Html::text($this->locale->number($amount)) . ($currency === null ? '' : "\u{00A0}" . Html::text($currency));
    }

    private function identifier(Identifier $identifier): string
    {
        $scheme = $identifier->scheme === null ? '' : ' <span class="ei-muted">(' . $this->t('field.scheme', [
            'scheme' => $identifier->scheme . ($identifier->schemeVersion === null ? '' : ' ' . $identifier->schemeVersion),
        ]) . ')</span>';

        return Html::value($identifier->value) . $scheme;
    }

    private function address(Address $address): string
    {
        $lines = [];
        foreach ([$address->street, $address->additionalStreet, ...$address->lines] as $line) {
            if ($line !== null && $line !== '') {
                $lines[] = Html::value($line);
            }
        }
        $city = \trim(($address->postalCode ?? '') . ' ' . ($address->city ?? ''));
        if ($city !== '') {
            $lines[] = Html::value($city);
        }
        foreach ([$address->subdivision, $address->countryCode] as $line) {
            if ($line !== null && $line !== '') {
                $lines[] = Html::value($line);
            }
        }

        return \implode('<br />', $lines);
    }

    private function vatText(?string $category, ?BigDecimal $rate): string
    {
        $parts = [];
        if ($category !== null) {
            $parts[] = Html::value($category);
        }
        if ($rate !== null) {
            $parts[] = Html::text($this->locale->number($rate)) . "\u{00A0}%";
        }

        return \implode(' ', $parts);
    }

    private function allowanceChargeText(AllowanceCharge $allowanceCharge): string
    {
        $reason = $this->reason($allowanceCharge->reason, $allowanceCharge->reasonCode);

        return '<span class="ei-label">' . $this->t($allowanceCharge->isCharge ? 'charge' : 'allowance') . ':</span> '
            . $this->signedAmount($allowanceCharge)
            . $this->percentageOfBase($allowanceCharge)
            . ($reason === null ? '' : ' – ' . $reason);
    }

    private function signedAmount(AllowanceCharge $allowanceCharge): string
    {
        if ($allowanceCharge->amount === null) {
            return '';
        }

        return ($allowanceCharge->isCharge ? '+' : '-') . $this->number($allowanceCharge->amount->abs());
    }

    private function percentageOfBase(AllowanceCharge $allowanceCharge): string
    {
        if ($allowanceCharge->percentage === null || $allowanceCharge->baseAmount === null) {
            return '';
        }

        return ' <span class="ei-muted">(' . $this->t('allowance_charge.of_base', [
            'percentage' => $this->locale->number($allowanceCharge->percentage),
            'base' => $this->locale->number($allowanceCharge->baseAmount),
        ]) . ')</span>';
    }

    private function reason(?string $text, ?string $code): ?string
    {
        if ($text === null && $code === null) {
            return null;
        }

        return \trim(($text === null ? '' : Html::value($text)) . ($code === null ? '' : ' <span class="ei-muted">(' . Html::text($code) . ')</span>'));
    }

    private function unitText(?string $code): string
    {
        if ($code === null) {
            return '';
        }

        return $this->locale->optional('unit.' . $code) ?? Html::clean($code);
    }

    private static function country(Party $party): ?string
    {
        $code = $party->address?->countryCode;

        return $code === null ? null : \strtoupper(\trim($code));
    }

    /** An IBAN in groups of four for reading aloud; anything else as given. */
    private static function iban(string $account): string
    {
        $compact = \strtoupper(\preg_replace('/\s+/', '', $account) ?? $account);
        if (\preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$/', $compact) !== 1) {
            return $account;
        }

        return \implode(' ', \str_split($compact, 4));
    }

    private const CSS = <<<'CSS'
        .einvoice{--ei-bg:#fff;--ei-fg:#1c2127;--ei-muted:#5a6570;--ei-line:#d8dde2;--ei-soft:#f3f5f7;--ei-accent:#1d5b94;--ei-fatal:#a4221b;--ei-fatal-bg:#fdecea;--ei-warn:#7d5200;--ei-warn-bg:#fff3d6;--ei-ok:#1b6636;--ei-ok-bg:#e6f4ea;color:var(--ei-fg);background:var(--ei-bg);font:15px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;max-width:64rem;margin:0 auto;padding:1.5rem;box-sizing:border-box;overflow-wrap:anywhere;word-break:break-word}
        @media (prefers-color-scheme:dark){.einvoice{--ei-bg:#14181c;--ei-fg:#e5e8eb;--ei-muted:#9aa5af;--ei-line:#333b43;--ei-soft:#1d2329;--ei-accent:#7fb4e6;--ei-fatal:#ff9b93;--ei-fatal-bg:#3a1a18;--ei-warn:#f0c46b;--ei-warn-bg:#352a12;--ei-ok:#8fd6a5;--ei-ok-bg:#16301f}}
        .einvoice *{box-sizing:border-box}
        .einvoice h1{font-size:1.6rem;line-height:1.2;margin:0 0 .25rem}
        .einvoice h2{font-size:1.05rem;margin:1.75rem 0 .5rem;padding-bottom:.25rem;border-bottom:1px solid var(--ei-line)}
        .einvoice p{margin:.25rem 0}
        .einvoice a{color:var(--ei-accent)}
        .einvoice code{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:.9em}
        .einvoice .ei-muted{color:var(--ei-muted)}
        .einvoice .ei-sub{color:var(--ei-muted);margin-bottom:.75rem}
        .einvoice .ei-notice{background:var(--ei-warn-bg);color:var(--ei-warn);padding:.5rem .75rem;border-radius:.25rem;font-weight:600}
        .einvoice .ei-hidden-heading{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap;border:0;margin:0;padding:0}
        .einvoice dl{margin:.25rem 0 .75rem;display:grid;grid-template-columns:minmax(8rem,max-content) 1fr;gap:.2rem 1rem}
        .einvoice dl>div{display:contents}
        .einvoice dt{color:var(--ei-muted)}
        .einvoice dd{margin:0}
        .einvoice .ei-key{display:flex;flex-wrap:wrap;gap:.5rem 2rem;margin-top:.75rem}
        .einvoice .ei-key>div{display:block}
        .einvoice .ei-key dt{font-size:.85rem}
        .einvoice .ei-key dd{font-size:1.15rem;font-weight:600}
        .einvoice .ei-parties{display:grid;grid-template-columns:repeat(auto-fit,minmax(16rem,1fr));gap:0 2rem}
        .einvoice .ei-party h2{margin-top:1.25rem}
        .einvoice .ei-party-name{font-weight:600;font-size:1.05rem}
        .einvoice .ei-address{margin-bottom:.5rem}
        .einvoice table{width:100%;border-collapse:collapse;margin:.25rem 0 .75rem}
        .einvoice th,.einvoice td{text-align:left;vertical-align:top;padding:.35rem .5rem;border-bottom:1px solid var(--ei-line)}
        .einvoice thead th{overflow-wrap:normal;word-break:normal;hyphens:auto;font-size:.85rem;color:var(--ei-muted);font-weight:600;background:var(--ei-soft)}
        .einvoice .ei-amount,.einvoice .ei-num{text-align:right;font-variant-numeric:tabular-nums}
        .einvoice .ei-vat{white-space:nowrap}
        .einvoice .ei-item-name{font-weight:600}
        .einvoice .ei-item-details,.einvoice .ei-line-ac{list-style:none;margin:.15rem 0 0;padding:0;font-size:.9rem}
        .einvoice .ei-line-ac{color:var(--ei-accent)}
        .einvoice .ei-label{color:var(--ei-muted)}
        .einvoice .ei-totals{width:auto;min-width:min(100%,24rem);margin-left:auto}
        .einvoice .ei-totals th{font-weight:normal;color:var(--ei-muted)}
        .einvoice .ei-totals .ei-strong th,.einvoice .ei-totals .ei-strong td{font-weight:600;color:var(--ei-fg)}
        .einvoice .ei-totals .ei-payable th,.einvoice .ei-totals .ei-payable td{font-weight:700;font-size:1.15rem;color:var(--ei-fg);border-bottom:2px solid var(--ei-fg)}
        .einvoice .ei-means{border-left:3px solid var(--ei-line);padding-left:.75rem}
        .einvoice .ei-iban{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;letter-spacing:.02em}
        .einvoice .ei-notes{padding-left:1.25rem}
        .einvoice .ei-notes li{white-space:pre-line;margin-bottom:.35rem}
        .einvoice .ei-validation{border-radius:.35rem;padding:.25rem 1rem .5rem;margin-top:1rem}
        .einvoice .ei-validation h2{border:0;margin-top:.5rem}
        .einvoice .ei-valid{background:var(--ei-ok-bg)}
        .einvoice .ei-valid .ei-verdict{color:var(--ei-ok);font-weight:600}
        .einvoice .ei-invalid{background:var(--ei-fatal-bg)}
        .einvoice .ei-invalid .ei-verdict{color:var(--ei-fatal);font-weight:600}
        .einvoice .ei-findings thead th{background:transparent}
        .einvoice td.ei-fatal{color:var(--ei-fatal);font-weight:600}
        .einvoice td.ei-warning{color:var(--ei-warn);font-weight:600}
        .einvoice .ei-footer{margin-top:2rem;font-size:.8rem;color:var(--ei-muted)}
        @media (max-width:40rem){.einvoice{padding:1rem;font-size:14px}.einvoice dl{grid-template-columns:1fr;gap:0}.einvoice dd{margin-bottom:.35rem}.einvoice .ei-table thead{display:none}.einvoice .ei-table tr{display:block;padding:.4rem 0;border-bottom:1px solid var(--ei-line)}.einvoice .ei-table td{display:flex;justify-content:space-between;gap:1rem;border:0;padding:.1rem 0;text-align:right}.einvoice .ei-table td::before{content:attr(data-label);color:var(--ei-muted);text-align:left;flex:0 0 auto}.einvoice .ei-table td.ei-item{display:block;text-align:left}.einvoice .ei-table td.ei-item::before{display:block}.einvoice .ei-table td:empty{display:none}.einvoice .ei-totals{width:100%}}
        @media print{.einvoice{--ei-bg:#fff;--ei-fg:#000;--ei-muted:#444;--ei-line:#bbb;--ei-soft:#eee;--ei-accent:#000;--ei-fatal:#000;--ei-fatal-bg:#fff;--ei-warn:#000;--ei-warn-bg:#fff;--ei-ok:#000;--ei-ok-bg:#fff;max-width:none;padding:0;font-size:10pt}.einvoice tr,.einvoice .ei-party,.einvoice .ei-means{break-inside:avoid}.einvoice thead{display:table-header-group}.einvoice .ei-validation{border:1px solid #000}}

        CSS;

    /** Added in render() only: the page around the fragment. */
    private const PAGE_CSS = <<<'CSS'
        html{color-scheme:light dark}
        body{margin:0;background:#fff}
        @media (prefers-color-scheme:dark){body{background:#14181c}}
        @page{size:A4;margin:14mm}
        @media print{body{background:#fff}}

        CSS;
}
