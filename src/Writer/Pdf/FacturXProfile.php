<?php

declare(strict_types=1);

namespace Martive\EInvoice\Writer\Pdf;

/**
 * A Factur-X 1.0 / ZUGFeRD 2.x profile: the guideline identifier (BT-24)
 * its XML carries and the conformance level the PDF's XMP metadata names.
 *
 * Only EN16931 can be written from an Invoice; the model is EN 16931 and
 * the CII writer writes the EN 16931 syntax. The others are accepted for
 * ready XML, whose guideline identifier must name the profile.
 *
 * @experimental
 */
enum FacturXProfile: string
{
    case Minimum = 'MINIMUM';
    case BasicWl = 'BASIC WL';
    case Basic = 'BASIC';
    case En16931 = 'EN 16931';
    case Extended = 'EXTENDED';
    /** ZUGFeRD 2.1+ only: an XRechnung CII document in a ZUGFeRD PDF. */
    case XRechnung = 'XRECHNUNG';

    /** The value of fx:ConformanceLevel in the XMP metadata. */
    public function conformanceLevel(): string
    {
        return $this->value;
    }

    /** The guideline identifier (BT-24) a document of this profile carries. */
    public function guidelineId(): string
    {
        return match ($this) {
            self::Minimum => 'urn:factur-x.eu:1p0:minimum',
            self::BasicWl => 'urn:factur-x.eu:1p0:basicwl',
            self::Basic => 'urn:cen.eu:en16931:2017#compliant#urn:factur-x.eu:1p0:basic',
            self::En16931 => 'urn:cen.eu:en16931:2017',
            self::Extended => 'urn:cen.eu:en16931:2017#conformant#urn:factur-x.eu:1p0:extended',
            self::XRechnung => 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0',
        };
    }

    /**
     * The profile a guideline identifier names, or null. XRechnung is
     * recognised in every version (xrechnung_2.x, xrechnung_3.x).
     */
    public static function fromGuidelineId(string $guidelineId): ?self
    {
        $guidelineId = \trim($guidelineId);
        foreach (self::cases() as $profile) {
            if ($profile !== self::XRechnung && $profile->guidelineId() === $guidelineId) {
                return $profile;
            }
        }
        if (\str_starts_with($guidelineId, 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_')) {
            return self::XRechnung;
        }

        return null;
    }

    /**
     * The relationship written when the caller does not choose one: Data
     * for MINIMUM and BASIC WL, which do not carry a complete invoice, and
     * Alternative for the profiles whose XML is the whole invoice.
     */
    public function defaultRelationship(): AfRelationship
    {
        return match ($this) {
            self::Minimum, self::BasicWl => AfRelationship::Data,
            default => AfRelationship::Alternative,
        };
    }
}
