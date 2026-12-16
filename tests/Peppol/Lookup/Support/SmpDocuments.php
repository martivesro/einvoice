<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Peppol\Lookup\Support;

/**
 * Builds SMP answers of our own (not copied from any specification sample)
 * and signs them the way the Peppol SMP specification 1.4.0 prescribes.
 */
final class SmpDocuments
{
    public const INVOICE = 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2::Invoice##urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0::2.1';
    public const CREDIT_NOTE = 'urn:oasis:names:specification:ubl:schema:xsd:CreditNote-2::CreditNote##urn:cen.eu:en16931:2017#compliant#urn:fdc:peppol.eu:2017:poacc:billing:3.0::2.1';
    public const BILLING = 'urn:fdc:peppol.eu:2017:poacc:billing:01:1.0';

    private const DSIG = 'http://www.w3.org/2000/09/xmldsig#';

    private function __construct() {}

    /** @param list<string> $hrefs */
    public static function serviceGroup(string $participant, array $hrefs): string
    {
        $references = '';
        foreach ($hrefs as $href) {
            $references .= '<smp:ServiceMetadataReference href="' . \htmlspecialchars($href, \ENT_XML1 | \ENT_QUOTES) . '"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<smp:ServiceGroup xmlns:smp="http://busdox.org/serviceMetadata/publishing/1.0/" xmlns:id="http://busdox.org/transport/identifiers/1.0/">'
            . '<id:ParticipantIdentifier scheme="iso6523-actorid-upis">' . $participant . '</id:ParticipantIdentifier>'
            . '<smp:ServiceMetadataReferenceCollection>' . $references . '</smp:ServiceMetadataReferenceCollection>'
            . '</smp:ServiceGroup>';
    }

    /**
     * An unsigned SignedServiceMetadata with one process and one endpoint;
     * sign it with sign().
     *
     * @param array<string, string|null> $endpoint overrides of the endpoint fields
     */
    public static function serviceMetadata(
        string $participant,
        string $documentType = self::INVOICE,
        string $process = self::BILLING,
        array $endpoint = [],
        string $documentScheme = 'busdox-docid-qns',
    ): string {
        $fields = $endpoint + [
            'transport' => 'peppol-transport-as4-v2_0',
            'address' => 'https://ap.vzorovy-bod.example/as4',
            'activation' => '2026-01-01T00:00:00Z',
            'expiration' => '2028-12-31T23:59:59+01:00',
            'certificate' => \chunk_split(\base64_encode(TestPki::der(TestPki::get()->accessPointPem)), 76, "\n"),
            'contact' => 'podpora@vzorovy-bod.example',
            'information' => 'https://vzorovy-bod.example/peppol',
        ];
        $optional = static fn(string $name, ?string $value): string => $value === null ? '' : '<smp:' . $name . '>' . \htmlspecialchars($value, \ENT_XML1) . '</smp:' . $name . '>';

        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<smp:SignedServiceMetadata xmlns:smp="http://busdox.org/serviceMetadata/publishing/1.0/" xmlns:id="http://busdox.org/transport/identifiers/1.0/" xmlns:wsa="http://www.w3.org/2005/08/addressing">' . "\n"
            . '  <smp:ServiceMetadata>' . "\n"
            . '    <smp:ServiceInformation>' . "\n"
            . '      <id:ParticipantIdentifier scheme="iso6523-actorid-upis">' . $participant . '</id:ParticipantIdentifier>' . "\n"
            . '      <id:DocumentIdentifier scheme="' . $documentScheme . '">' . $documentType . '</id:DocumentIdentifier>' . "\n"
            . '      <smp:ProcessList><smp:Process>' . "\n"
            . '        <id:ProcessIdentifier scheme="cenbii-procid-ubl">' . $process . '</id:ProcessIdentifier>' . "\n"
            . '        <smp:ServiceEndpointList><smp:Endpoint transportProfile="' . ($fields['transport'] ?? '') . '">' . "\n"
            . '          <wsa:EndpointReference><wsa:Address>' . \htmlspecialchars($fields['address'] ?? '', \ENT_XML1) . '</wsa:Address></wsa:EndpointReference>' . "\n"
            . '          <smp:RequireBusinessLevelSignature>false</smp:RequireBusinessLevelSignature>' . "\n"
            . $optional('ServiceActivationDate', $fields['activation'] ?? null)
            . $optional('ServiceExpirationDate', $fields['expiration'] ?? null)
            . '<smp:Certificate>' . ($fields['certificate'] ?? '') . '</smp:Certificate>'
            . '<smp:ServiceDescription>Vzorová služba</smp:ServiceDescription>'
            . '<smp:TechnicalContactUrl>' . ($fields['contact'] ?? '') . '</smp:TechnicalContactUrl>'
            . $optional('TechnicalInformationUrl', $fields['information'] ?? null) . "\n"
            . '        </smp:Endpoint></smp:ServiceEndpointList>' . "\n"
            . '      </smp:Process></smp:ProcessList>' . "\n"
            . '    </smp:ServiceInformation>' . "\n"
            . '  </smp:ServiceMetadata>' . "\n"
            . '</smp:SignedServiceMetadata>';
    }

    /** An unsigned SignedServiceMetadata that redirects to another SMP. */
    public static function redirect(string $href, string $certificateUid): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<SignedServiceMetadata xmlns="http://busdox.org/serviceMetadata/publishing/1.0/">'
            . '<ServiceMetadata><Redirect href="' . \htmlspecialchars($href, \ENT_XML1 | \ENT_QUOTES) . '">'
            . '<CertificateUID>' . \htmlspecialchars($certificateUid, \ENT_XML1) . '</CertificateUID>'
            . '</Redirect></ServiceMetadata></SignedServiceMetadata>';
    }

    /**
     * Signs a document with an enveloped signature, appended as the last child
     * of the document element.
     *
     * @param array{signatureMethod?: string, digestMethod?: string, referenceUri?: string, transforms?: list<string>, c14n?: string, keyInfo?: bool} $options
     */
    public static function sign(string $xml, \OpenSSLAsymmetricKey $key, string $certificatePem, array $options = []): string
    {
        $signatureMethod = $options['signatureMethod'] ?? 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256';
        $digestMethod = $options['digestMethod'] ?? 'http://www.w3.org/2001/04/xmlenc#sha256';
        $referenceUri = $options['referenceUri'] ?? '';
        $transforms = $options['transforms'] ?? ['http://www.w3.org/2000/09/xmldsig#enveloped-signature'];
        $c14n = $options['c14n'] ?? 'http://www.w3.org/TR/2001/REC-xml-c14n-20010315';

        $document = new \DOMDocument();
        $document->loadXML($xml);
        $root = $document->documentElement ?? throw new \LogicException('Empty document.');

        $digestAlgorithm = match ($digestMethod) {
            'http://www.w3.org/2000/09/xmldsig#sha1' => 'sha1',
            'http://www.w3.org/2001/04/xmlenc#sha512' => 'sha512',
            default => 'sha256',
        };
        $canonical = $document->C14N(\in_array('http://www.w3.org/2001/10/xml-exc-c14n#', $transforms, true), false);
        if ($canonical === false) {
            throw new \LogicException('C14N failed.');
        }
        $digest = \base64_encode(\hash($digestAlgorithm, $canonical, true));

        $signature = $document->createElementNS(self::DSIG, 'ds:Signature');
        $root->appendChild($signature);
        $signedInfo = $signature->appendChild($document->createElementNS(self::DSIG, 'ds:SignedInfo'));
        $signedInfo->appendChild($document->createElementNS(self::DSIG, 'ds:CanonicalizationMethod'))->setAttribute('Algorithm', $c14n);
        $signedInfo->appendChild($document->createElementNS(self::DSIG, 'ds:SignatureMethod'))->setAttribute('Algorithm', $signatureMethod);
        $reference = $signedInfo->appendChild($document->createElementNS(self::DSIG, 'ds:Reference'));
        $reference->setAttribute('URI', $referenceUri);
        $transformsElement = $reference->appendChild($document->createElementNS(self::DSIG, 'ds:Transforms'));
        foreach ($transforms as $transform) {
            $transformsElement->appendChild($document->createElementNS(self::DSIG, 'ds:Transform'))->setAttribute('Algorithm', $transform);
        }
        $reference->appendChild($document->createElementNS(self::DSIG, 'ds:DigestMethod'))->setAttribute('Algorithm', $digestMethod);
        $reference->appendChild($document->createElementNS(self::DSIG, 'ds:DigestValue', $digest));

        $canonicalSignedInfo = $signedInfo->C14N($c14n === 'http://www.w3.org/2001/10/xml-exc-c14n#', false);
        $algorithm = match ($signatureMethod) {
            'http://www.w3.org/2000/09/xmldsig#rsa-sha1' => \OPENSSL_ALGO_SHA1,
            'http://www.w3.org/2001/04/xmldsig-more#rsa-sha512' => \OPENSSL_ALGO_SHA512,
            default => \OPENSSL_ALGO_SHA256,
        };
        if ($canonicalSignedInfo === false || !\openssl_sign($canonicalSignedInfo, $signatureValue, $key, $algorithm) || !\is_string($signatureValue)) {
            throw new \LogicException('Signing failed.');
        }
        $signature->appendChild($document->createElementNS(self::DSIG, 'ds:SignatureValue', \chunk_split(\base64_encode($signatureValue), 76, "\n")));
        if ($options['keyInfo'] ?? true) {
            $x509Data = $signature->appendChild($document->createElementNS(self::DSIG, 'ds:KeyInfo'))
                ->appendChild($document->createElementNS(self::DSIG, 'ds:X509Data'));
            $x509Data->appendChild($document->createElementNS(self::DSIG, 'ds:X509Certificate', \base64_encode(TestPki::der($certificatePem))));
        }

        $xml = $document->saveXML();
        if ($xml === false) {
            throw new \LogicException('Serialising failed.');
        }

        return $xml;
    }
}
