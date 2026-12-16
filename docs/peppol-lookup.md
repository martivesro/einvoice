# Peppol participant lookup

`Peppol\Lookup\ParticipantLookup` answers, from PHP and without Java: *can
this participant receive this document type over Peppol, and through which
access point?* It does what a sending access point does before it sends:

1. **SML (DNS):** turn the participant identifier into a DNS name and ask for
   its U-NAPTR record. The record holds the base URL of the participant's SMP.
2. **SMP (HTTPS):** ask that SMP for the participant's service group (the
   document types it lists) or for the signed service metadata of one
   document type (processes, endpoints, certificates, dates).
3. **Signature:** check the XML signature of the service metadata and, if you
   give trust anchors, that the signer chains to the Peppol SMP CA.

```php
use Martive\EInvoice\Peppol\Lookup\{LookupOptions, ParticipantLookup, PeppolNetwork};
use Martive\EInvoice\Peppol\Lookup\Signature\TrustAnchors;
use Nyholm\Psr7\Factory\Psr17Factory;
use Symfony\Component\HttpClient\{HttpClient, Psr18Client};

$lookup = new ParticipantLookup(
    new Psr18Client(HttpClient::create(['timeout' => 10, 'max_redirects' => 0])),
    new Psr17Factory(),
    PeppolNetwork::Production,           // or PeppolNetwork::Test
    options: new LookupOptions(
        trustAnchors: TrustAnchors::fromFiles('/etc/peppol/root-g3.pem', '/etc/peppol/smp-ca-g3.pem'),
        requireTrustedSignature: true,
    ),
);

$lookup->isRegistered('0245:2020798351');    // DNS only
$lookup->canReceive('0245:2020798351');      // BIS Billing 3.0 invoice, active AS4 endpoint
$endpoint = $lookup->endpoint('0245:2020798351');
$endpoint?->address;                         // the access point URL
$endpoint?->certificate?->subject;           // "CN=PDE000237, OU=PEPPOL PRODUCTION AP, O=…, C=DE"
```

## What the specifications say, and what was checked

The rules below come from the documents OpenPeppol publishes at
[docs.peppol.eu/edelivery](https://docs.peppol.eu/edelivery/), read on
16 December 2026, and were checked against live DNS and live SMPs the same day.

| Document | Version | In force since |
|---|---|---|
| Peppol Policy for use of Identifiers | 4.4.0 (2025-02-06) | 2025-11-01 |
| Peppol Service Metadata Locator (SML) | 1.3.0 (2025-02-06) | 2025-11-01 |
| Peppol Service Metadata Publishing (SMP) | 1.4.0 (2025-02-06) | 2025-11-01 |
| Peppol CNAME to NAPTR Migration Process | 1.0.0 (2025-04-17) | milestones 2025-05-01, 2025-11-01, 2026-02-01 |
| Peppol Code Lists (participant identifier schemes, transport profiles) | 9.8 | 2026-11-26 |
| OpenPeppol "SML Insourcing" page (openpeppol.atlassian.net, PTPUB space) | not versioned | lookup deadline 2026-08-31 |

### The DNS name (Policy for use of Identifiers 4.4.0, POLICY 7)

```
strip-trailing(base32(sha256(lowercase("<icd>:<value>"))), "=") . ".iso6523-actorid-upis." . <SML zone>
```

- The hashed string is the identifier **with** its scheme code, e.g.
  `0088:123abc`, lower-cased (POLICY 2: participant identifier values are
  case-insensitive), UTF-8, SHA-256, Base32 of RFC 4648 without padding. The
  policy's own example (`0088:123abc` → `Y7DZFXAF3D4…TDRQ`) is a unit test.
- The older name, `"B-" + md5(...)`, is not used: the migration document makes
  the NAPTR lookup mandatory from 1 November 2025 and says "From this point on,
  the lookup via CNAME is forbidden" (section 4.2).

### The SML zones (changed in 2026)

| Network | Zone | Constant |
|---|---|---|
| Production | `participant.sml.prod.tech.peppol.org` | `PeppolNetwork::Production` |
| Test | `participant.sml.test.tech.peppol.org` | `PeppolNetwork::Test` |

OpenPeppol took the SML over from the European Commission in 2026 ("SML
Insourcing"); access points had to switch their DNS lookups by 31 August
2026. The specifications still name `edelivery.tech.ec.europa.eu` (and
`acc.edelivery.tech.ec.europa.eu` for test) in their examples, but on
16 December 2026 those zones answered NXDOMAIN for every registered
participant we tried, while the new zones answered. A private SML can be used
with `new LookupOptions(smlZone: '…')`.

### The NAPTR record (SML 1.3.0, section 2.1.1)

- Service `Meta:SMP` (case-insensitive), flag `U`; other services
  (e.g. `oasis-bdxr-smp-2`) are ignored. The record with the lowest order,
  then preference, wins.
- The regular expression is applied as RFC 3402 describes
  (`!pattern!replacement!flags`, back-references `\1`–`\9`). Live records look
  like `!.*!https://smp.elma-smp.no/!`.
- The resulting URL must use https, carry no user information, query or
  fragment. Since 1 February 2026 (milestone T3) every SMP must run on https
  only; an http URL is refused unless `LookupOptions::$allowHttpSmp` is set.
  The URL may have a path (`https://test.erechnung.gv.at/smp`).

### DNS from PHP

`SystemDnsResolver` uses `dns_get_record($name, DNS_NAPTR)`. On this
project's development machine (Linux, glibc resolver behind systemd-resolved)
PHP 8.2.36, 8.4.28 and 8.5.9 all return NAPTR records with the keys `order`,
`pref`, `flags`, `services`, `regex` and `replacement`, and an empty array for
a name that does not exist; a failing query returns `false` with a warning,
which becomes `DnsLookupException`. PHP does not validate DNSSEC.

`DnsOverHttpsResolver` asks Cloudflare (default) or Google over HTTPS through
your PSR-18 client, with the JSON API both offer, and can insist on the
DNSSEC "AD" flag (`requireDnssec: true`; the Peppol zones are signed). Use it
where `dns_get_record()` cannot query NAPTR or where you want validated
answers; the resolver learns which participants you look up.
`InMemoryDnsResolver` answers from a table, for tests.

### SMP requests (SMP 1.4.0, section 5)

- Service group: `{smp}/iso6523-actorid-upis%3A%3A{icd}%3A{value}`.
- Service metadata: `{smp}/{participant}/services/{scheme}%3A%3A{document type}`.
- Each path segment is percent-encoded on its own (RFC 3986, `rawurlencode`),
  so `:` becomes `%3A`, `#` becomes `%23`, and the slashes stay. This is the
  usual source of 404s in home-grown clients; the exact URLs are asserted in
  the tests and worked against three different SMP implementations.
- HTTP 404 means "not there" and gives `null` / `false`. An HTTP redirect
  (3xx) is refused, as the specification says SMPs should not use them;
  configure your client not to follow redirects. Other statuses, bodies over
  `maxResponseBytes` (5 MiB by default), unsafe or malformed XML (parsed only
  through `Xml\SafeXml`) and the wrong root element throw
  `SmpResponseException`. Transport failures and timeouts (set on your HTTP
  client) throw `SmpTransportException`.
- The answer must be about the participant (compared without case) and the
  document type (compared exactly, both are case-sensitive under POLICY 2)
  that were asked for; otherwise `SmpResponseException`. Without this check a
  valid, signed answer for another participant could be replayed.
- An SMP `Redirect` is followed once; a redirect to another redirect is
  refused. The destination must be signed by the certificate the redirecting
  SMP named in `CertificateUID`. Like the reference client (phax
  peppol-commons), the UID is compared with the signer's subject DN; a UID
  equal to the subject's CN or serialNumber is accepted too.
- Endpoints count only when `ServiceActivationDate <= now <
  ServiceExpirationDate` (missing dates mean "since forever" / "until
  eternity"; a date without time zone is read as UTC), using your PSR-20
  clock. `canReceive()` and `endpoint()` default to the Peppol AS4 profile
  `peppol-transport-as4-v2_0`, the only active transport profile in code list
  9.8.

### Identifiers

`ParticipantIdentifier::from()` reads `0245:2020798351`,
`iso6523-actorid-upis::0245:2020798351` and the library's Slovak
`Country\Sk\ParticipantId`. The scheme code must be in the Peppol participant
identifier scheme code list 9.8 (bundled as `ParticipantSchemes`, 106 rows,
values only) and not "removed" (POLICY 4a); `lenient: true` accepts codes
newer than the bundled list. The value must follow POLICY 1: 1 to 130
characters out of `A-Z a-z 0-9 - . _ ~`.

`DocumentTypeIdentifier::peppolBisBillingInvoice()` and
`peppolBisBillingCreditNote()` give the BIS Billing 3.0 document types;
`ProcessIdentifier::peppolBisBilling()` the process. The
`peppol-doctype-wildcard` scheme (PINT) is compared exactly; wildcard
matching ("best match") is not implemented.

## The signature: what is verified

SMP 1.4.0, section 5.5.1, prescribes one shape: an enveloped XML signature as
a child of `SignedServiceMetadata`, one `Reference` with `URI=""`, exactly the
enveloped-signature transform, C14N 1.0, RSA-SHA256 and SHA-256, and the
signer's certificate in `KeyInfo/X509Data/X509Certificate`.
`SmpSignatureVerifier` checks exactly that, with ext-dom's C14N and
ext-openssl:

1. exactly one `ds:Signature` as a child of the document element;
2. the algorithms: C14N 1.0 or exclusive C14N; RSA with SHA-256, -384 or -512;
   SHA-256, -384 or -512 digests. SHA-1, other transforms (XPath, XSLT),
   references by ID and C14N with comments are refused, not half-checked;
3. the digest: the document without that signature element, canonicalized,
   hashed, compared in constant time;
4. the signature value over the canonicalized `SignedInfo`, with the public
   key of the certificate in the answer;
5. with trust anchors: `openssl_x509_checkpurpose()` builds the path from that
   certificate to your anchors and checks validity dates (at system time,
   not your PSR-20 clock) and CA constraints.

The data is then read from the same DOM that was verified, so content outside
the signed document cannot be slipped in.

| `SignatureCheck::$status` | Meaning |
|---|---|
| `Trusted` | Signature intact, signer chains to your trust anchors. |
| `SignerNotChecked` | Signature intact, but no trust anchors were given: **anyone** could have made it. Shows integrity, not origin. |
| `NotVerified` | ext-openssl is not loaded; nothing was checked. |

A signature that is missing, malformed, uses another algorithm, does not match,
or (with trust anchors) does not chain, throws
`SignatureVerificationException`. It never turns into a weaker status. With
`requireTrustedSignature: true`, `SignerNotChecked` and `NotVerified` throw
as well. `canReceive()` and `endpoint()` return answers with
`SignerNotChecked` unless you set it, so production code that acts on the
endpoint should set it.

**Checked against:** our own signed documents (unit tests), the independent
`xmlsec1` 1.3.6 (in Docker), which verifies our test documents and rejects a
tampered one, and live answers of three SMP implementations (Norway's ELMA
SMP, the Austrian federal test SMP, the SMP of the Slovak Ministry of
Finance's provider), all of which verify as `Trusted` against the G3 chain.

### Trust anchors

The Peppol PKI G3 certificates are not in this repository: OpenPeppol
distributes them without a licence that clearly allows redistribution. Get
them from OpenPeppol (the Peppol PKI pages) or your access point provider,
check their fingerprints, and pass the **root and the SMP CA** of the network
you query:

| Network | Root | SMP CA |
|---|---|---|
| Production | PEPPOL Root CA - G3 | PEPPOL SERVICE METADATA PUBLISHER CA - G3 |
| Test | PEPPOL Root TEST CA - G3 | PEPPOL SERVICE METADATA PUBLISHER TEST CA - G3 |

Do not add the access point CA: that would let any access point sign SMP data.
The live test downloads the four certificates from the "CA Issuers" URLs in
the certificates themselves (`cacerts.one.nl.digicert.com`) into
`build/peppol-pki/` and pins the SHA-256 of their DER bytes as downloaded on
16 December 2026; those pins are our observation, not an official list.

## Not covered

- **Revocation** (CRL, OCSP) of the SMP and access point certificates is not
  checked. The access point certificate in an endpoint is returned, not
  validated.
- **The service group is not signed** (SMP 1.4.0 defines no signature for it),
  so `capabilities()` is information, not proof. `canReceive()` uses the
  signed metadata.
- **OASIS SMP 2.0 / BDXR** records (`oasis-bdxr-smp-2`) are ignored; Peppol
  uses the busdox SMP 1.0 binding.
- **Wildcard document types** (PINT, `peppol-doctype-wildcard`) are compared
  exactly.
- **DNSSEC** is validated only when you use `DnsOverHttpsResolver` with
  `requireDnssec: true` (and then by the resolver, not by this library).
- **Sending.** This is the lookup half of an access point; transport (AS4) is
  out of scope. Use a certified provider.

## Caching

Lookups cost a DNS query and one or two HTTPS requests. Pass a `LookupCache`
(two methods, `get` and `set`; implement it on your PSR-16/PSR-6 cache or use
`InMemoryLookupCache`) and set `LookupOptions::$cacheTtlSeconds` (default one
hour). The SMP URL, "not registered", SMP bodies and 404s are cached; the
signature is checked again on every read, so a cache cannot alter answers.
After a failed delivery, look up again without the cache: SMP 1.4.0
(section 2.1) expects a new lookup when the cached information is outdated.

## Peppol Directory (optional)

`Directory\PeppolDirectoryClient` searches the public Peppol Directory
(`directory.peppol.eu`, `test-directory.peppol.eu`) through its JSON search
API 1.0: `search('name or VAT number', 'SK')` and `participant('0245:…')`.
Business cards are what SMPs choose to publish: unsigned, incomplete and
possibly behind the SML. Use the directory to find an identifier, and
`ParticipantLookup` to decide where to send.

## Live test

```bash
composer test-peppol-live   # or: EINVOICE_PEPPOL_LIVE=1 vendor/bin/phpunit --group peppol-live
```

It is skipped unless `EINVOICE_PEPPOL_LIVE=1` is set, so the default run and
CI never touch the network. On 16 December 2026 it passed on PHP 8.2, 8.4 and
8.5 for `0245:2020798351` (Slovak Ministry of Finance), `0192:974761076`
(Norwegian Tax Administration) and `0192:991825827` (Norwegian
Digitalisation Agency) in production and `9915:test` (Austrian federal
e-invoicing) in the test network: NAPTR through `dns_get_record()`, the same
SMP URL through DNS over HTTPS with DNSSEC required, BIS Billing invoice and
credit note metadata with a `Trusted` signature, an active AS4 endpoint with a
production (or test) access point certificate, and the directory card.
`dig` gave the same NAPTR records. A comparison with the Java reference
client (phax peppol-commons) was not run.
