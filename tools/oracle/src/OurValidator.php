<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tools\Oracle;

use Martive\EInvoice\Exception\EInvoiceException;
use Martive\EInvoice\Reader\InvoiceReader;
use Martive\EInvoice\Validation\Validator;

/** This library's side of the comparison: InvoiceReader, then Validator::default(). */
final readonly class OurValidator
{
    private InvoiceReader $reader;
    private Validator $validator;

    public function __construct()
    {
        $this->reader = new InvoiceReader();
        $this->validator = Validator::default();
    }

    /**
     * @return array{rules: array<string, string>, error: ?string} rule ID => "fatal" | "warning",
     *                                                              or the reader's exception
     */
    public function check(string $bytes): array
    {
        try {
            $invoice = $this->reader->read($bytes)->invoice;
        } catch (EInvoiceException $e) {
            return ['rules' => [], 'error' => (new \ReflectionClass($e))->getShortName() . ': ' . $e->getMessage()];
        }
        $rules = [];
        foreach ($this->validator->validate($invoice) as $finding) {
            if (!isset($rules[$finding->ruleId]) || $finding->isFatal()) {
                $rules[$finding->ruleId] = $finding->severity->value;
            }
        }
        \ksort($rules);

        return ['rules' => $rules, 'error' => null];
    }
}
