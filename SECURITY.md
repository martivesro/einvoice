# Security policy

## Supported versions

The library is before 1.0. Only the latest release gets security fixes; a fix
comes as a new release, not as a patch to an older minor version.

| Version | Supported |
|---|---|
| Latest 0.x release | Yes |
| Older releases | No |

## Reporting a vulnerability

Please do not open a public issue for a vulnerability.

Report it privately through GitHub: open the repository's **Security** tab and
choose **Report a vulnerability** (GitHub private vulnerability reporting). Only
the maintainers see the report, and the discussion, the fix and the advisory
are prepared there.

Please include:

- the version or commit you tested,
- what an attacker can do, and under which conditions,
- a minimal input or script that shows it. Use an invented document, never a
  real invoice with personal or business data.

Martive s.r.o. maintains this library. There is no guaranteed response time;
reports are handled as soon as the maintainers can.

## What counts

Anything that makes the library unsafe to run on input from strangers, for
example:

- XML external entities (XXE), entity expansion or any other way to make the
  XML loader read files, reach the network or use unbounded memory;
- memory or time exhaustion in the XML, PDF or ZIP (ISDOCX) readers, or a way
  around their size, count and decompression limits;
- path traversal or similar through names inside an archive or PDF;
- the SAPI-SK client leaking the client secret or an access token, for
  example in an exception message, a debug dump or a request to the wrong host.

Not a vulnerability, but welcome as an ordinary issue: a wrong validation
result, a term read incorrectly, or a document the library refuses although it
is valid. See [CONTRIBUTING.md](CONTRIBUTING.md#report-a-wrong-result).
