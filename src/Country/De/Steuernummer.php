<?php

declare(strict_types=1);

namespace Martive\EInvoice\Country\De;

use Martive\EInvoice\Exception\InvalidValueException;

/**
 * Steuernummer: the tax number a German tax office gives a business, which
 * an invoice may state instead of the USt-IdNr. (§ 14 (4) no. 2 UStG). It
 * goes into the seller tax registration identifier (BT-32).
 *
 * It is written differently in every federal state ("21/815/08150" in
 * Hamburg, "2181508150" without separators, "13 digits" in the nationwide
 * ELSTER format). This class reads the 13-digit ELSTER format, FFFF0BBBUUUUP
 * (NRW: FFFF0BBBBUUUP), and checks what the ELSTER interface description
 * ("Prüfung der Steuer- und Steueridentifikationsnummer", 16 November 2026)
 * calls the formal checks: 13 digits, the fifth one 0, a tax office number
 * (FFFF) of a known state, and the district (BBB) rules.
 *
 * Not checked: the check digit (each state has its own method) and whether
 * the tax office exists (that needs ELSTER's list of tax offices). A number
 * in a state's printed form cannot be converted to the ELSTER format without
 * that list; isPrintedForm() only recognises its shape.
 */
final readonly class Steuernummer implements \Stringable
{
    /** The first digits of the tax office number (Bundesfinanzamtsnummer) => the state. */
    private const STATES = [
        '28' => 'BW', '9' => 'BY', '11' => 'BE', '30' => 'BB', '24' => 'HB', '22' => 'HH', '26' => 'HE', '40' => 'MV',
        '23' => 'NI', '5' => 'NW', '27' => 'RP', '10' => 'SL', '32' => 'SN', '31' => 'ST', '21' => 'SH', '41' => 'TH',
    ];
    /** The states of the Bavarian software group, where a district is never below 100. */
    private const BAVARIAN_GROUP = ['BY', 'BB', 'MV', 'SL', 'SN', 'ST', 'TH'];

    private function __construct(
        /** 13 digits. */
        public string $value,
        /** ISO 3166-2:DE code of the state without "DE-": "HH", "NW", … */
        public string $state,
    ) {}

    /** A 13-digit Steuernummer in the ELSTER format that passes the formal checks; spaces are ignored. Null otherwise. */
    public static function parse(string $value): ?self
    {
        $digits = \preg_replace('/\s+/', '', $value) ?? '';
        if (\preg_match('/^\d{13}$/', $digits) !== 1 || $digits[4] !== '0') {
            return null;
        }
        $state = self::STATES[\substr($digits, 0, 2)] ?? self::STATES[$digits[0]] ?? null;
        if ($state === null) {
            return null;
        }
        if ($state === 'NW') {
            $district = \substr($digits, 5, 4);
            if (\in_array($district, ['0000', '0998', '0999'], true) || (int) \substr($digits, 9, 4) <= 9) {
                return null;
            }
        } else {
            $district = \substr($digits, 5, 3);
            if (\in_array($district, ['000', '998', '999'], true) || (\in_array($state, self::BAVARIAN_GROUP, true) && (int) $district < 100)) {
                return null;
            }
        }

        return new self($digits, $state);
    }

    /** @throws InvalidValueException the value is not a 13-digit Steuernummer in the ELSTER format */
    public static function fromString(string $value): self
    {
        return self::parse($value) ?? throw new InvalidValueException(\sprintf(
            '"%s" is not a Steuernummer in the 13-digit ELSTER format (FFFF0BBBUUUUP) with a known tax office.',
            Clip::of($value),
        ));
    }

    public static function isValid(string $value): bool
    {
        return self::parse($value) !== null;
    }

    /**
     * Whether the value has the shape of a Steuernummer as the states print
     * it on tax notices: "21/815/08150", "198/815/08152", "66815/08156",
     * "053 815 08158", "400/8150/8159". Shape only: nothing is checked.
     */
    public static function isPrintedForm(string $value): bool
    {
        $value = \trim($value);

        return \preg_match('#^(\d{2,3}/\d{3,4}/\d{4,5}|\d{5}/\d{5}|0?\d{2} \d{3} \d{5})$#', $value) === 1;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
