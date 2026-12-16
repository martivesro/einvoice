<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Dk;

use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Model\BankAccount;
use Martive\EInvoice\Model\PaymentMeans;

/**
 * A Danish payment slip (indbetalingskort): an FI card (FIK, kortart 71, 73,
 * 75) or a giro card (kortart 01, 04, 15), read from or written as the
 * payment line the payer types into the bank, e.g. "+71<000000000000018+87654321<".
 *
 * In an invoice it is a payment means (BG-16), as the Danish Peppol rules
 * want it: code 93 for an FI card, 50 for a giro card; the payment ID (BT-83)
 * is "<kortart>#<payment identification>"; the creditor number (FI) or giro
 * account (BT-84) is the account.
 *
 * - 71: 15-digit payment identification, the last digit a modulus-10 check
 *   digit (PBS, "Fremstilling af indbetalingskort +71<", 2009);
 * - 75: 16-digit payment identification, the same check digit (PBS, +75<);
 * - 73: no payment identification (the payer writes a message);
 * - 04 and 15 (giro): 16-digit payment identification, as DK-R-009 wants.
 *   We found no published description of a check digit for these, so only
 *   the length is checked;
 * - 01 (giro): no payment identification.
 *
 * The creditor number of an FI card is 8 digits; a giro account 7 or 8.
 */
final readonly class PaymentSlip implements \Stringable
{
    /** Kortart => [payment means code, length of the payment identification (0: none), lengths of the account, check digit known]. */
    private const CARD_TYPES = [
        '71' => ['93', 15, [8], true],
        '73' => ['93', 0, [8], false],
        '75' => ['93', 16, [8], true],
        '01' => ['50', 0, [7, 8], false],
        '04' => ['50', 16, [7, 8], false],
        '15' => ['50', 16, [7, 8], false],
    ];

    private function __construct(
        /** The kortart: 71, 73, 75 (FI) or 01, 04, 15 (giro). */
        public string $cardType,
        /** The payment identification (betalings-ID), digits only; null for kortart 73 and 01. */
        public ?string $paymentId,
        /** The FI creditor number (8 digits) or giro account (7 or 8 digits). */
        public string $account,
    ) {}

    /**
     * A slip from its parts, with the payment identification checked (length
     * and check digit) and the account checked for its length. Null when any
     * part is wrong. For kortart 71 and 75, add the check digit to your own
     * number with withCheckDigit() first.
     */
    public static function of(string $cardType, string $account, ?string $paymentId = null): ?self
    {
        $spec = self::CARD_TYPES[$cardType] ?? null;
        $account = \preg_replace('/\s+/', '', $account) ?? '';
        $paymentId = $paymentId === null ? null : \preg_replace('/\s+/', '', $paymentId) ?? '';
        if ($spec === null || \preg_match('/^\d+$/', $account) !== 1 || !\in_array(\strlen($account), $spec[2], true)) {
            return null;
        }
        if ($spec[1] === 0) {
            return $paymentId === null || $paymentId === '' ? new self($cardType, null, $account) : null;
        }
        if ($paymentId === null || !self::isValidPaymentId($cardType, $paymentId)) {
            return null;
        }

        return new self($cardType, $paymentId, $account);
    }

    /**
     * Reads a payment line: "+71<000000000000018+87654321<", "+73<+87654321<",
     * "+04<1234567890123452+1234567<"; spaces and the leading "+" are optional,
     * and the payment identification may be omitted for kortart 73 and 01.
     * Null when it is not a slip of a known card type with valid parts.
     */
    public static function parse(string $line): ?self
    {
        $compact = \preg_replace('/\s+/', '', $line) ?? '';
        if (\preg_match('/^\+?(\d{2})<(\d*)\+(\d{7,8})<?$/', $compact, $m) !== 1) {
            return null;
        }

        return self::of($m[1], $m[3], $m[2] === '' ? null : $m[2]);
    }

    /**
     * Reads a payment line as parse() does and throws instead of returning null.
     *
     * @throws InvalidValueException the line is not a valid Danish payment slip
     */
    public static function fromString(string $line): self
    {
        return self::parse($line) ?? throw new InvalidValueException(\sprintf(
            '"%s" is not a Danish payment slip: expected a payment line such as "+71<000000000000018+87654321<" '
            . '(kortart 71, 73, 75, 01, 04 or 15, a payment identification of the right length and check digit, a 7- or 8-digit account).',
            \strlen($line) <= 64 ? $line : \substr($line, 0, 64) . '…',
        ));
    }

    /**
     * Whether the payment identification has the length of the kortart (15
     * digits for 71, 16 for 75, 04 and 15) and, for 71 and 75, a valid
     * modulus-10 check digit.
     */
    public static function isValidPaymentId(string $cardType, string $paymentId): bool
    {
        $spec = self::CARD_TYPES[$cardType] ?? null;
        if ($spec === null || $spec[1] === 0 || \preg_match('/^\d{' . $spec[1] . '}$/', $paymentId) !== 1) {
            return false;
        }

        return !$spec[3] || self::checkDigit(\substr($paymentId, 0, -1)) === (int) \substr($paymentId, -1);
    }

    /**
     * Appends the modulus-10 check digit of FI cards to the digits of a
     * payment identification, e.g. your own invoice or customer number padded
     * with zeros to 14 digits (kortart 71) or 15 (kortart 75).
     *
     * @throws InvalidValueException the value is not digits only
     */
    public static function withCheckDigit(string $digits): string
    {
        if (\preg_match('/^\d+$/', $digits) !== 1) {
            throw new InvalidValueException(\sprintf('"%s" is not a run of digits.', \strlen($digits) <= 64 ? $digits : \substr($digits, 0, 64) . '…'));
        }

        return $digits . self::checkDigit($digits);
    }

    /** The payment means (BG-16) for an invoice: code 93 or 50, the payment ID "<kortart>#<identification>", the account. */
    public function paymentMeans(): PaymentMeans
    {
        return new PaymentMeans(
            code: self::CARD_TYPES[$this->cardType][0],
            remittance: $this->cardType . '#' . ($this->paymentId ?? ''),
            account: new BankAccount($this->account),
        );
    }

    /** The payment means code (BT-81): 93 for an FI card, 50 for a giro card. */
    public function paymentMeansCode(): string
    {
        return self::CARD_TYPES[$this->cardType][0];
    }

    /** The payment line: "+71<000000000000018+87654321<". */
    public function __toString(): string
    {
        return '+' . $this->cardType . '<' . ($this->paymentId ?? '') . '+' . $this->account . '<';
    }

    /** Modulus 10 with weights 2, 1, 2, … from the rightmost digit, two-digit products added digit by digit. */
    private static function checkDigit(string $digits): int
    {
        $sum = 0;
        $length = \strlen($digits);
        for ($i = 0; $i < $length; ++$i) {
            $product = (int) $digits[$length - 1 - $i] * ($i % 2 === 0 ? 2 : 1);
            $sum += \intdiv($product, 10) + $product % 10;
        }

        return (10 - $sum % 10) % 10;
    }
}
