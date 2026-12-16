<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Writer\Cii;

use Martive\EInvoice\Model\Identifier;
use Martive\EInvoice\Model\Invoice;
use Martive\EInvoice\Model\PaymentMeans;
use Martive\EInvoice\Tests\Validation\Copy;
use Martive\EInvoice\Tests\Writer\Samples;

/**
 * Invented documents for the CII writer tests. Every company, number and
 * account here is made up.
 */
final class CiiSamples
{
    private function __construct() {}

    /**
     * The writer's every-term sample (Samples::everyTerm), in the form CII
     * holds it, so that writing and reading must give it back unchanged: one
     * remittance information, mandate and due date for the whole document, no
     * card network, the creditor identifier (BT-90) last among the payee's
     * identifiers.
     */
    public static function everyTerm(bool $creditNote): Invoice
    {
        $base = Samples::everyTerm($creditNote);
        $remittance = $base->paymentMeans[0]->remittance;
        $dueDate = $base->dueDate ?? $base->paymentMeans[0]->dueDate;
        $payee = $base->payee;
        self::assertNotNull($payee);

        return Copy::with($base, [
            'dueDate' => $dueDate,
            'paymentMeans' => \array_map(static fn(PaymentMeans $means): PaymentMeans => Copy::with($means, [
                'remittance' => $remittance,
                'mandateId' => 'MANDATE-1',
                'dueDate' => null,
                'cardNetworkId' => null,
            ]), $base->paymentMeans),
            'seller' => Copy::with($base->seller, ['identifiers' => [new Identifier('SK-SELLER-7'), new Identifier('8588000000012', '0088')]]),
            'payee' => Copy::with($payee, ['identifiers' => [...$payee->identifiers, new Identifier('SK-SEPA-1', 'SEPA')]]),
        ]);
    }

    /** @phpstan-assert !null $value */
    private static function assertNotNull(mixed $value): void
    {
        if ($value === null) {
            throw new \LogicException('The every-term sample has a payee.');
        }
    }
}
