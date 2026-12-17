# SAPI-SK client

> **Status: built from the public specification only.** Implements SAPI-SK 1.0.0 as published in the official OpenAPI document ([sapi-sk.sk/openapi.json](https://www.sapi-sk.sk/openapi.json), read 14 December 2026). Tested with in-process fakes and, over real HTTP, against our own fake provider, with every request and response checked against that OpenAPI document ([sapi-testing.md](sapi-testing.md)). That shows the client speaks the spec; it does not show how real providers read the spec where it is vague. **Not yet tested against any real provider.** Reports from real use are welcome.

SAPI-SK is the Slovak standard API between business software and a Peppol provider ("digitálny poštár"). `Country\Sk\Sapi\SapiClient` lists, fetches and acknowledges received documents and sends UBL documents. Why it is built the way it is: [decisions.md](decisions.md#2026-12-14-sapi-sk-client).

## HTTP client

The client speaks HTTP through PSR-18 and PSR-17 interfaces, so you bring the HTTP client you already use, for example `symfony/http-client` (plus `nyholm/psr7`) or `guzzlehttp/guzzle`:

```bash
composer require symfony/http-client nyholm/psr7
```

## Receive

```php
use Martive\EInvoice\Country\Sk\ParticipantId;
use Martive\EInvoice\Country\Sk\Sapi\{ClientCredentials, ReceivedDocumentStatus, SapiClient};
use Martive\EInvoice\Reader\InvoiceReader;
use Nyholm\Psr7\Factory\Psr17Factory;
use Symfony\Component\HttpClient\Psr18Client;

$factory = new Psr17Factory();
$sapi = new SapiClient(
    'https://your-provider.example/sapi',              // the provider's SAPI base URL
    new ClientCredentials($clientId, $clientSecret),
    ParticipantId::fromString('0245:2021234567'),      // the company you act for
    new Psr18Client(),
    $factory,
    $factory,
);

foreach ($sapi->listReceived(ReceivedDocumentStatus::Received) as $summary) {
    $document = $sapi->fetchDocument($summary->documentId); // raw bytes: $document->payload
    $invoice  = (new InvoiceReader())->read($document->payload)->invoice;
    // or in one step: $invoice = $sapi->fetchInvoice($summary->documentId)->invoice;
    // ... store it safely, then:
    $sapi->acknowledge($summary->documentId);
}
```

**Reading does not acknowledge.** Listing and fetching leave the document untouched; only `acknowledge()` tells the provider the document was handed over to software. Acknowledge after you have stored it. If two systems read the same inbox, let only one of them acknowledge.

`ParticipantId::fromString()` reads `0245:<DIČ>`, `iso6523-actorid-upis::0245:<DIČ>` or a bare DIČ and throws `InvalidValueException` for anything else; `parse()` and `fromDic()` return null instead.

## Send

Send a UBL document written by `InvoiceWriter`:

```php
use Martive\EInvoice\Country\Sk\Sapi\SendMetadata;

$result = $sapi->send($xml, new SendMetadata(
    documentId: (string) $invoice->number,
    receiverParticipantId: '0245:2029876541', // the buyer's endpoint (BT-49)
    creationDateTime: new DateTimeImmutable(),
), $idempotencyKey); // a UUID you keep, so a retry cannot send twice
$result->isAccepted();
```

Sending is implemented as far as SAPI-SK 1.0 defines it: `send()` returns the provider's synchronous answer (technical receipt only). `SendMetadata` defaults to the Peppol BIS Billing 3.0 invoice document type and process; pass `documentTypeId: SendMetadata::DOCUMENT_TYPE_CREDIT_NOTE` for a credit note.

The idempotency key must be a UUID, as the spec requires. To retry a send safely (after a timeout, a `TransportException` or a retryable error), repeat it with the same key **and the same document and metadata**: store the key and the `creationDateTime` together with the invoice, because a provider may treat the same key with a different request as a conflict (409). The client does not retry by itself, apart from one retry with a fresh token after a 401; the spec asks for exponential backoff, and only when `isRetryable()` is true.

**Not implemented**, because the specification does not define them: status lookup of sent documents, PDF or attachment downloads, webhooks and other provider extensions. The token renew and revoke operations exist in the spec but are not used.

## Many companies: `SapiClientFactory`

For applications that keep provider credentials per customer, `SapiClientFactory` builds clients at run time from the base URL, the credentials and the participant, sharing one HTTP client, clock and token store:

```php
use Martive\EInvoice\Country\Sk\Sapi\{ClientCredentials, SapiClientFactory};

$clients = new SapiClientFactory(new Psr18Client(), $factory, $factory); // optional: clock, TokenStore, default SapiOptions
$sapi = $clients->createWithSecret($baseUrl, $clientId, $clientSecret, '0245:2021234567'); // or a bare DIČ, or a ParticipantId
$sapi = $clients->create($baseUrl, new ClientCredentials($clientId, $clientSecret), '2021234567');
```

The Symfony and Laravel bridges register this factory as a service, with the HTTP client, clock and token store taken from the container.

## Tokens, options and errors

Tokens are fetched on demand, reused until shortly before they expire and refreshed once on a 401. By default they live in memory, per PHP process. To share them between processes, implement `TokenStore` on your cache. An access token is a credential: keep it where only your application can read it.

Provider differences go into `SapiOptions`: the token endpoint (a path below the base URL, or an absolute https URL), a scope, extra headers such as a tenant id, the refresh margin and the size limits (20 MB per document, 64 MB per response by default). Plain http is refused unless `allowInsecureHttp: true`, which is meant for a local mock server only.

Errors are typed: `AuthenticationFailedException`, `AccessDeniedException`, `NotFoundException`, `RateLimitedException` (with `retryAfterSeconds`), `ProviderRejectedException` (with the provider's error code and details), `ProviderServerException`, `TransportException`, `UnexpectedResponseException`, `ResponseTooLargeException`, all in `Country\Sk\Sapi\Exception`; all implement `EInvoiceException`. Messages never contain the client secret or a token, and `ClientCredentials` hides the secret from `var_dump()`.
