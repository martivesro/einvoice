<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Peppol\Lookup\Support;

use Nyholm\Psr7\Response;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/** Answers by exact URL and records every request, so tests can assert the URLs the client builds. */
final class RoutingHttpClient implements ClientInterface
{
    /** @var list<string> */
    public array $requested = [];

    /** @var array<string, ResponseInterface|ClientExceptionInterface> */
    private array $routes = [];

    public function on(string $url, ResponseInterface|ClientExceptionInterface|string $answer, int $status = 200): self
    {
        $this->routes[$url] = \is_string($answer) ? new Response($status, ['Content-Type' => 'text/xml'], $answer) : $answer;

        return $this;
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $url = (string) $request->getUri();
        $this->requested[] = $url;
        $answer = $this->routes[$url] ?? new Response(404);
        if ($answer instanceof ClientExceptionInterface) {
            throw $answer;
        }

        return $answer;
    }
}
