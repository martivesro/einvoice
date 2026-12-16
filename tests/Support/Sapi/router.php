<?php

declare(strict_types=1);

/*
 * Router script of the fake SAPI-SK provider for PHP's built-in web server:
 *
 *     SAPI_FAKE_STATE=/tmp/sapi-fake.state php -S 127.0.0.1:8080 tests/Support/Sapi/router.php
 *
 * The SAPI base URL is then http://127.0.0.1:8080/sapi. Requests and
 * responses are checked against build/sapi-sk/openapi.json when it is there
 * (bin/fetch-sapi-openapi). See docs/sapi-testing.md.
 */

use Martive\EInvoice\Tests\Support\Sapi\FakeSapiApp;
use Martive\EInvoice\Tests\Support\Sapi\FakeSapiState;
use Martive\EInvoice\Tests\Support\Sapi\FakeSapiStore;
use Martive\EInvoice\Tests\Support\Sapi\SapiSpec;
use Martive\EInvoice\Tests\Support\Sapi\SpecConformance;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Message\ResponseInterface;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

$statePath = getenv('SAPI_FAKE_STATE');
if (!is_string($statePath) || $statePath === '') {
    $statePath = sys_get_temp_dir() . '/einvoice-sapi-fake.state';
}

$factory = new Psr17Factory();
$method = is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : 'GET';
$host = is_string($_SERVER['HTTP_HOST'] ?? null) ? $_SERVER['HTTP_HOST'] : '127.0.0.1';
$target = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
$request = $factory->createServerRequest($method, 'http://' . $host . $target, $_SERVER);
foreach (getallheaders() as $name => $value) {
    if (is_string($name) && is_string($value)) {
        $request = $request->withHeader($name, $value);
    }
}
parse_str($request->getUri()->getQuery(), $query);
$request = $request
    ->withQueryParams($query)
    ->withBody($factory->createStream((string) file_get_contents('php://input')));

$spec = SapiSpec::unavailableReason() === null ? SpecConformance::fromDownloadedSpec() : null;
$app = new FakeSapiApp($spec);

/** @var array{ResponseInterface, int} $reply */
$reply = (new FakeSapiStore($statePath))->update(static fn(FakeSapiState $state): array => $app->handle($request, $state));
[$response, $delayMs] = $reply;

if ($delayMs > 0) {
    usleep($delayMs * 1000);
}
http_response_code($response->getStatusCode());
foreach ($response->getHeaders() as $name => $values) {
    foreach ($values as $value) {
        header($name . ': ' . $value, false);
    }
}
echo $response->getBody();
