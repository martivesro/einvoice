# Testing the SAPI-SK client

The SAPI-SK client (`Country\Sk\Sapi`) is tested in two ways:

1. **Unit tests** (`tests/Country/Sk/Sapi/SapiClientTest.php`) with an
   in-process fake PSR-18 client: exact requests, header and body details,
   token caching, redaction of secrets, argument checks.
2. **HTTP tests** (`tests/Country/Sk/Sapi/Http/SapiHttpTest.php`, PHPUnit group
   `sapi-http`): the client talks real HTTP, through `symfony/http-client`, to a
   fake SAPI-SK provider running in PHP's built-in web server. Every request
   the client sends and every response the fake returns is checked against the
   published SAPI-SK 1.0.0 OpenAPI document.

No test talks to a real provider. We have no sandbox credentials yet.

## Running the HTTP tests

```bash
bin/fetch-sapi-openapi        # downloads the OpenAPI document into build/sapi-sk/
composer test-sapi-http       # or vendor/bin/phpunit --group sapi-http
```

The OpenAPI document states no licence, so it is never committed. The fetch
script pins it by SHA-256 and **fails when the published file changes**: read
the change, adapt the client and the fake, then update the hash in the script
and in `tests/Support/Sapi/SapiSpec.php`. Without the document the HTTP tests
are skipped, so `vendor/bin/phpunit` stays green offline. CI always fetches
it, so there they run.

The fake can also be started by hand, for example to try another HTTP client:

```bash
SAPI_FAKE_STATE=/tmp/sapi-fake.state php -S 127.0.0.1:8080 tests/Support/Sapi/router.php
# SAPI base URL: http://127.0.0.1:8080/sapi   (SapiOptions(allowInsecureHttp: true))
curl -X POST http://127.0.0.1:8080/__control/reset \
     -d '{"clients": {"erp": {"secret": "test-secret", "participants": ["0245:2021234567"]}}}'
```

## How spec conformance is enforced

The fake is our own code (MIT), written from the operations, schemas and
descriptions of the OpenAPI document, not from the client. To keep it honest,
the conformance check is mechanical:

- `tests/Support/Sapi/SpecConformance.php` checks each request and response
  with [league/openapi-psr7-validator](https://github.com/thephpleague/openapi-psr7-validator),
  an independent OpenAPI 3.0 validator, against the downloaded document:
  path and method, path, query and header parameters (types, formats such as
  `uuid`, enums, bounds), the bearer security requirement, request content
  type and body schema, response status, content type and body schema.
- On top of it, three rules the document states in prose:
  - **Statuses.** An operation's documented responses are checked as
    documented. Another status is accepted only if the "HTTP status mapping"
    in `info.description` names it (400, 401, 403, 404, 409, 422, 423, 429,
    500, 502, 503, 504), and then its body must be an `ErrorResponseEnvelope`,
    because the spec says every error uses it. 413 is accepted the same way as
    our assumption (see below).
  - **Error categories.** The `category` of an error must be the one the
    mapping gives for its status (409 → PROCESSING, 404 → VALIDATION, ...).
  - **Bearer tokens** must be in RFC 6750 syntax.
- The check runs inside the fake, on the request as it arrived over the
  socket and on the response just before it is sent. A request that breaks
  the spec is answered 400, as a strict provider would, and every violation is
  recorded. Each HTTP test then asserts that no violation was recorded
  (`assertPostConditions()`), so **a request that breaks the spec fails the
  test even if the client coped with the answer**.
- Two tests prove the check bites: they send hand-made requests that break the
  spec (a `limit` of 500, no participant header, a form-encoded token request,
  an idempotency key that is not a UUID) and force a response status the spec
  does not know (418), and expect each to be reported.

The published file is not valid JSON: it has a trailing comma after the last
schema in `components`. `SapiSpec::json()` removes commas directly before a
closing bracket (outside strings) and changes nothing else.

## What the fake does

| Operation | Behaviour |
|---|---|
| `POST /auth/token` | Client-credentials grant as JSON. Known client and secret → `access_token`, `token_type: Bearer`, `expires_in` (900 s by default). Wrong secret → 401 AUTH. Five wrong secrets in a row lock the client for 15 minutes → 423 AUTH. |
| Every document operation | Bearer token required: unknown → 401, expired (by the fake's clock) → 401. `X-Peppol-Participant-Id` must be a participant of the token's client → else 403. |
| `GET /document/receive` | The participant's inbox, oldest first (by time received), filtered by `status`, `limit` 1–100 (default 20). Opaque `nextPageToken` (base64 with `+`, `/` and `=`, like the spec's example), absent on the last page. The cursor is keyset-based, so acknowledging while paging through `RECEIVED` skips nothing. A cursor that is not the fake's, or from another filter or participant → 400. |
| `GET /document/receive/{id}` | `metadata`, `payload` byte for byte, `payloadFormat: XML`. Unknown id → 404; another company's document → 403. |
| `POST /document/receive/{id}/acknowledge` | Marks it ACKNOWLEDGED; repeating it succeeds and returns the first `acknowledgedDateTime`. 404 / 403 as above. |
| `POST /document/send` | 202 with `providerDocumentId`, `status`, `receivedAt`, `timestamp`. Same `Idempotency-Key` and same request → the original answer, nothing sent again; same key and a different request → 409 PROCESSING; keys expire after 24 hours. Sender not equal to the participant header → 400; wrong checksum → 400; payload not well-formed XML → 400; payload root not matching `documentTypeId` → 422; payload over 10,000,000 bytes → 413. A document sent to a participant of the fake lands in that participant's inbox. |

The error `code`s (`SAPI-AUTH-001`, `SAPI-VAL-003`, ...) follow the pattern of
the spec's examples but are our own; the spec defines no list of codes.

The control channel, under `/__control/` and never checked against the spec:
`reset` (clients and token lifetime), `documents` (seed an inbox), `fail`
(force the next response of an operation to an error status, with
`Retry-After`, a delay, or for send a 202 REJECTED), `clock` (move the fake's
clock for token and key expiry), `state` (request log, violations, sent
documents, inbox statuses) and `violations/clear`. `FakeSapiServer` wraps it
for the tests.

## What the HTTP tests cover

Tokens fetched once and reused, refreshed early by the client's own clock,
refreshed and retried once when the provider says a token expired, shared
between clients of one `SapiClientFactory`; wrong secret, locked account.
Receive, fetch and acknowledge with exact payload bytes; pagination while
acknowledging; resuming from a saved cursor; idempotent acknowledge; document
ids that need encoding in the path. Send, the receiver fetching the sent
document, retry with the same key, a send whose answer was lost to a timeout
and is recovered with the same key, 401 during a send, key conflict, key
expiry, invalid and oversized payloads, a REJECTED answer. Every error status
of the mapping (plus 413) on the operation where it fits, mapped to its
exception, category, `isRetryable()` and `Retry-After` (seconds and HTTP
date). Read timeouts, refused connections, and the client's document and
response size limits.

## Where the spec left a choice

These are the fake's guesses. They are the questions to settle with a real
provider:

1. **Which id do fetch and acknowledge take?** The list returns only
   `DocumentMetadata`, whose `documentId` is described as "Client-assigned",
   that is the sender's own number, while the acknowledge path parameter is
   "The provider document ID". The client and the fake use `documentId` from
   the list. Two senders can use the same number for one receiver.
2. **Ids with a slash in the path.** Slovak invoice numbers often contain "/"
   (`FV-2026/000123`). The client sends it as `%2F`; many web servers and
   proxies reject or decode encoded slashes. The fake accepts them.
3. **"Same key + same payload".** Is "payload" the `payload` field or the
   whole request, including `metadata.creationDateTime`? The fake compares the
   whole request body, the stricter reading; so a retry must repeat the
   metadata exactly (keep the creation time with the key).
4. **The 10 MB limit.** 10,000,000 or 10,485,760 bytes, of the payload or of
   the request, and with which status? The spec names none. The fake refuses a
   payload over 10,000,000 bytes with 413 (category VALIDATION).
5. **Statuses an operation does not list.** The spec's status mapping implies
   429, 5xx, 400 or 422 can come from any operation; the operations list only
   a few. The fake and the check accept them with an `ErrorResponseEnvelope`.
6. **REJECTED in a 202 versus a 4xx.** The spec does not say when a provider
   answers 202 with `status: REJECTED` instead of an error status. The fake
   does it only when forced.
7. **Cursor stability.** Whether acknowledging during paging through
   `status=RECEIVED` can skip documents depends on how the provider builds the
   cursor; the fake's cursor is keyset-based. With an offset-based provider,
   list again from the start until the page is empty.
8. **A repeated acknowledge** returns the original `acknowledgedDateTime` in
   the fake; the spec only says it succeeds.
9. **Missing participant header** is answered 400 by the fake (it breaks the
   spec), a participant outside the account 403.
10. **Account lock** threshold and duration for 423 are not specified (fake:
    5 failures, 15 minutes), nor whether 423 carries `Retry-After`.
11. **Retry-After** format (seconds or HTTP date) is not specified; the client
    reads both.
12. **Refresh tokens.** The token operation's description mentions a refresh
    token valid for 30 days, but `TokenResponse` has no such field. The client
    does not use refresh tokens.
13. **retryable for 500** ("PROCESSING ... may be retryable"): the fake sends
    `false` unless told otherwise.

## What the fake cannot prove

- That a real provider behaves like this. Each item in the list above may be
  answered differently, and real providers add their own fields, headers,
  limits and error codes.
- Real authentication: token formats and lifetimes, IP allow-lists, scopes,
  clock skew, revocation.
- Real Peppol delivery: SMP lookup, AS4 transport, the receiver's access point,
  delivery receipts and the time all that takes. SAPI-SK 1.0 has no operation
  to follow a sent document after the 202.
- TLS, proxies, HTTP/2, load balancers, and the PSR-18 clients other than
  `symfony/http-client` (the tests use that one).
- Throughput and real rate limits.
