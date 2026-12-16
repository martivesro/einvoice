<?php

declare(strict_types=1);

namespace Martive\EInvoice\Validation\Extra;

use Martive\EInvoice\Country\Sk\Dic;
use Martive\EInvoice\Country\Sk\IcDph;
use Martive\EInvoice\Country\Sk\Ico;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\Party;
use Martive\EInvoice\Validation\Finding;
use Martive\EInvoice\Validation\Messages\Message;
use Martive\EInvoice\Validation\RuleSet;
use Martive\EInvoice\Validation\Support\Checksums;
use Martive\EInvoice\Validation\Support\Locations;

/**
 * This library's own plausibility checks (prefix MRT-), all warnings.
 *
 * None of them is in EN 16931 or Peppol, so they are not part of
 * Validator::default(); add them with ->with(new SanityRules()). They catch
 * mistakes that pass the official rules but would still hurt: a typo in an
 * IBAN sends the money nowhere.
 */
final readonly class SanityRules implements RuleSet
{
    /** Credit transfer and SEPA credit transfer: the codes whose account the payer types in. */
    private const CREDIT_TRANSFER_CODES = ['30', '58'];

    public function __construct(
        /** How far in the future an issue date may lie before it looks like a typo. */
        private int $maxDaysAhead = 7,
        /** "Today" for the date check; the current date when null. */
        private ?\DateTimeImmutable $today = null,
    ) {}

    public function id(): string
    {
        return 'sanity';
    }

    public function validate(Invoice $invoice): iterable
    {
        yield from $this->dates($invoice);
        yield from $this->accounts($invoice);
        yield from $this->slovakIdentifiers($invoice->seller, 'seller');
        yield from $this->slovakIdentifiers($invoice->buyer, 'buyer');
    }

    /** @return iterable<Finding> */
    private function dates(Invoice $invoice): iterable
    {
        $issued = $invoice->issueDate;
        if ($issued === null) {
            return;
        }
        $today = ($this->today ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->setTime(0, 0);
        $latest = $today->modify(\sprintf('+%d days', $this->maxDaysAhead));
        if ($issued > $latest) {
            yield Finding::warning('MRT-001', Message::of('MRT-001', [
                'date' => $issued->format('Y-m-d'),
                'days' => $this->maxDaysAhead,
            ]), 'BT-2');
        }
        $due = $invoice->effectiveDueDate();
        if ($due !== null && $due < $issued) {
            yield Finding::warning('MRT-002', Message::of('MRT-002', [
                'dueDate' => $due->format('Y-m-d'),
                'issueDate' => $issued->format('Y-m-d'),
            ]), 'BT-9');
        }
    }

    /** @return iterable<Finding> */
    private function accounts(Invoice $invoice): iterable
    {
        foreach ($invoice->paymentMeans as $index => $means) {
            $account = $means->account?->id;
            if (
                $account !== null
                && \in_array($means->code, self::CREDIT_TRANSFER_CODES, true)
                && Checksums::looksLikeIban($account)
                && !Checksums::iban($account)
            ) {
                yield Finding::warning('MRT-003', Message::of('MRT-003', ['account' => $account]), 'BT-84', Locations::paymentMeans($index));
            }
        }
    }

    /** @return iterable<Finding> */
    private function slovakIdentifiers(Party $party, string $role): iterable
    {
        $roleName = Message::of('role.' . $role);
        $ico = $party->identifierOfScheme(Ico::SCHEME);
        if ($ico !== null && !Ico::isValid($ico->value)) {
            yield Finding::warning('MRT-004', Message::of('MRT-004', ['role' => $roleName, 'id' => $ico->value]), $role === 'seller' ? 'BT-30' : 'BT-47');
        }
        if ($party->vatId !== null && \str_starts_with(\strtoupper(\trim($party->vatId)), 'SK') && !IcDph::isValid($party->vatId)) {
            yield Finding::warning('MRT-005', Message::of('MRT-005', ['role' => $roleName, 'id' => $party->vatId]), $role === 'seller' ? 'BT-31' : 'BT-48');
        }
        $endpoint = $party->endpoint;
        if ($endpoint !== null && $endpoint->hasScheme(Dic::SCHEME) && !Dic::isValid($endpoint->value)) {
            yield Finding::warning('MRT-006', Message::of('MRT-006', ['role' => $roleName, 'address' => $endpoint->value]), $role === 'seller' ? 'BT-34' : 'BT-49');
        }
    }
}
