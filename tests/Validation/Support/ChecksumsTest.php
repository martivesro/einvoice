<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Validation\Support;

use Martive\EInvoice\Validation\Support\Checksums;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ChecksumsTest extends TestCase
{
    /** @return iterable<string, array{string, string, bool}> */
    public static function identifiers(): iterable
    {
        yield 'GLN' => ['gln', '4006381333931', true];
        yield 'GLN with wrong check digit' => ['gln', '4006381333932', false];
        yield 'GLN too short' => ['gln', '400638133393', false];
        yield 'GTIN-13' => ['gtin', '4006381333931', true];
        yield 'GTIN-8' => ['gtin', '96385074', true];
        yield 'GTIN-8 with wrong check digit' => ['gtin', '96385075', false];
        yield 'GTIN of 9 digits' => ['gtin', '963850741', false];
        yield 'Norwegian organisation number' => ['norwegianOrganisationNumber', '123456785', true];
        yield 'Norwegian, wrong check digit' => ['norwegianOrganisationNumber', '123456784', false];
        yield 'Norwegian, remainder 1 has no check digit' => ['norwegianOrganisationNumber', '000000010', false];
        yield 'Norwegian, remainder 0 gives check digit 0' => ['norwegianOrganisationNumber', '100000040', true];
        yield 'Norwegian, all zeros is no number' => ['norwegianOrganisationNumber', '000000000', false];
        yield 'Italian IPA code' => ['italianIpaCode', 'UFY9MH', true];
        yield 'Italian IPA code too short' => ['italianIpaCode', 'UFY9M', false];
        yield 'Italian IPA code with a symbol' => ['italianIpaCode', 'UFY-MH', false];
        yield 'codice fiscale of a person' => ['italianCodiceFiscale', 'RSSMRA85T10A562S', true];
        yield 'codice fiscale of an organisation' => ['italianCodiceFiscale', '12345678901', true];
        yield 'codice fiscale with a letter where a digit belongs' => ['italianCodiceFiscale', 'RSSMRA8XT10A562S', false];
        yield 'codice fiscale of ten digits' => ['italianCodiceFiscale', '1234567890', false];
        yield 'partita IVA with prefix and valid check digit' => ['italianPartitaIva', 'IT01234567897', true];
        yield 'partita IVA with a wrong check digit' => ['italianPartitaIva', 'IT01234567890', false];
        yield 'partita IVA with prefix and ten digits' => ['italianPartitaIva', 'IT0123456789', false];
        yield 'partita IVA without prefix is not checked' => ['italianPartitaIva', '01234567890', true];
        yield 'Luxembourg matricule' => ['luxembourgMatricule', '19902212348', true];
        yield 'Luxembourg matricule with a wrong check digit' => ['luxembourgMatricule', '19902212340', false];
        yield 'Luxembourg matricule with an entity type below 20' => ['luxembourgMatricule', '19901912340', false];
        yield 'Luxembourg matricule of type 24, usual check digit' => ['luxembourgMatricule', '20012412348', true];
        yield 'Luxembourg matricule of type 24, alternative check digit' => ['luxembourgMatricule', '20012412349', true];
        yield 'Luxembourg matricule of ten digits' => ['luxembourgMatricule', '1990221234', false];
        yield 'Belgian enterprise number' => ['belgianEnterpriseNumber', '0123456749', true];
        yield 'Belgian, wrong check' => ['belgianEnterpriseNumber', '0123456748', false];
        yield 'Belgian, starting with 2' => ['belgianEnterpriseNumber', '2123456749', false];
        yield 'Swedish organisation number' => ['swedishOrganisationNumber', '1234567897', true];
        yield 'Swedish, wrong Luhn digit' => ['swedishOrganisationNumber', '1234567890', false];
        yield 'Swedish, with a hyphen' => ['swedishOrganisationNumber', '123456-7897', false];
        yield 'Australian Business Number' => ['australianBusinessNumber', '51824753556', true];
        yield 'ABN, wrong check' => ['australianBusinessNumber', '51824753557', false];
        yield 'Luxembourg VAT' => ['luxembourgVatNumber', 'LU12345613', true];
        yield 'Luxembourg VAT, lower case' => ['luxembourgVatNumber', 'lu12345613', true];
        yield 'Luxembourg VAT, wrong check' => ['luxembourgVatNumber', 'LU12345614', false];
        yield 'IBAN' => ['iban', 'SK3112000000198742637541', true];
        yield 'IBAN with spaces' => ['iban', 'SK31 1200 0000 1987 4263 7541', true];
        yield 'German IBAN' => ['iban', 'DE89370400440532013000', true];
        yield 'IBAN with one digit changed' => ['iban', 'SK3112000000198742637542', false];
        yield 'IBAN with swapped digits' => ['iban', 'SK3112000000198742637514', false];
        yield 'not an IBAN' => ['iban', '2600000001/1100', false];
    }

    #[DataProvider('identifiers')]
    public function testChecksTheFormatAndCheckDigits(string $method, string $value, bool $valid): void
    {
        $check = match ($method) {
            'gln' => Checksums::gln(...),
            'gtin' => Checksums::gtin(...),
            'norwegianOrganisationNumber' => Checksums::norwegianOrganisationNumber(...),
            'belgianEnterpriseNumber' => Checksums::belgianEnterpriseNumber(...),
            'swedishOrganisationNumber' => Checksums::swedishOrganisationNumber(...),
            'australianBusinessNumber' => Checksums::australianBusinessNumber(...),
            'luxembourgVatNumber' => Checksums::luxembourgVatNumber(...),
            'italianIpaCode' => Checksums::italianIpaCode(...),
            'italianCodiceFiscale' => Checksums::italianCodiceFiscale(...),
            'italianPartitaIva' => Checksums::italianPartitaIva(...),
            'luxembourgMatricule' => Checksums::luxembourgMatricule(...),
            default => Checksums::iban(...),
        };

        self::assertSame($valid, $check($value));
    }

    public function testRecognisesTheShapeOfAnIbanWhateverItsCheckDigits(): void
    {
        self::assertTrue(Checksums::looksLikeIban('SK00 0000 0000 0000 0000 0000'));
        self::assertFalse(Checksums::looksLikeIban('0000000000'));
    }
}
