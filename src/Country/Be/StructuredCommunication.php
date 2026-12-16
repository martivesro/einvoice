<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\Be;

use Martive\EInvoice\Exception\InvalidValueException;
use Martive\EInvoice\Model\Invoice;

/**
 * The Belgian structured communication (gestructureerde mededeling, OGM /
 * communication structurée, VCS): the payment reference Belgian bank
 * transfers are matched by. Twelve digits, the last two the first ten modulo
 * 97 (97 when that is 0), printed as "+++123/4567/89002+++".
 *
 * EN 16931 has no term of that name; it goes into the remittance information
 * (BT-83, cbc:PaymentID in UBL). See docs/countries/be.md for the form it is
 * written in there.
 */
final readonly class StructuredCommunication implements \Stringable
{
    private function __construct(
        /** The twelve digits, e.g. "123456789002". */
        public string $digits,
    ) {}

    /**
     * Reads "+++123/4567/89002+++", "***123/4567/89002***" (the form some
     * banks print), "123/4567/89002" or the twelve digits alone, with or
     * without spaces. Null when the format or the check digits are wrong.
     */
    public static function parse(string $value): ?self
    {
        $value = \trim($value);
        if (\preg_match('/^(\+{3}|\*{3})(.*)\1$/s', $value, $m) === 1) {
            $value = $m[2];
        }
        $compact = Mod97::compact($value);
        if (\preg_match('/^\d{12}$/', $compact) !== 1 || Mod97::communicationCheck(\substr($compact, 0, 10)) !== \substr($compact, 10)) {
            return null;
        }

        return new self($compact);
    }

    /**
     * Like parse(), but throws.
     *
     * @throws InvalidValueException
     */
    public static function fromString(string $value): self
    {
        return self::parse($value) ?? throw new InvalidValueException(\sprintf(
            '"%s" is not a Belgian structured communication: expected twelve digits whose last two are the first ten modulo 97, e.g. "+++123/4567/89002+++".',
            Mod97::clip($value),
        ));
    }

    public static function isValid(string $value): bool
    {
        return self::parse($value) !== null;
    }

    /**
     * The structured communication for a reference of up to ten digits (an
     * invoice or customer number, for example), padded with leading zeros,
     * with its check digits computed.
     *
     * @throws InvalidValueException the reference is not one to ten digits
     */
    public static function generate(string|int $reference): self
    {
        $reference = (string) $reference;
        if (\preg_match('/^\d{1,10}$/', $reference) !== 1) {
            throw new InvalidValueException(\sprintf('"%s" cannot be the base of a structured communication: expected one to ten digits.', Mod97::clip($reference)));
        }
        $base = \str_pad($reference, 10, '0', \STR_PAD_LEFT);

        return new self($base . Mod97::communicationCheck($base));
    }

    /**
     * The first structured communication in the remittance information (BT-83)
     * of the invoice's payment means, in any form parse() reads. Null when no
     * payment means carries one; free text elsewhere is not searched, since a
     * number there may be anything.
     */
    public static function fromInvoice(Invoice $invoice): ?self
    {
        foreach ($invoice->paymentMeans as $means) {
            if ($means->remittance !== null && ($found = self::parse($means->remittance)) !== null) {
                return $found;
            }
        }

        return null;
    }

    /** The ten digits before the check digits: the reference the creditor chose. */
    public function reference(): string
    {
        return \substr($this->digits, 0, 10);
    }

    /** "+++123/4567/89002+++", the printed form. */
    public function formatted(): string
    {
        return \sprintf('+++%s/%s/%s+++', \substr($this->digits, 0, 3), \substr($this->digits, 3, 4), \substr($this->digits, 7, 5));
    }

    public function equals(self $other): bool
    {
        return $this->digits === $other->digits;
    }

    /** The twelve digits. */
    public function __toString(): string
    {
        return $this->digits;
    }
}
