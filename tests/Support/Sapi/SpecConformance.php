<?php

declare(strict_types=1);

namespace Martive\EInvoice\Tests\Support\Sapi;

use cebe\openapi\spec\Schema;
use League\OpenAPIValidation\PSR7\Exception\NoResponseCode;
use League\OpenAPIValidation\PSR7\OperationAddress;
use League\OpenAPIValidation\PSR7\RequestValidator;
use League\OpenAPIValidation\PSR7\ResponseValidator;
use League\OpenAPIValidation\PSR7\ValidatorBuilder;
use League\OpenAPIValidation\Schema\SchemaValidator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Checks HTTP messages against the SAPI-SK OpenAPI document.
 *
 * The schema work is done by league/openapi-psr7-validator, an independent
 * OpenAPI 3.0 implementation, so the check does not share our reading of the
 * spec. On top of it, three rules the document states in prose:
 *
 * - Statuses: an operation's documented responses are checked as documented.
 *   Any other status must be one the "HTTP status mapping" in info.description
 *   names (400, 401, 403, 404, 409, 422, 423, 429, 500, 502, 503, 504), and
 *   then its body must be an ErrorResponseEnvelope, since the spec says all
 *   error responses use it. 413 is accepted the same way as our assumption for
 *   a send payload over the 10 MB the spec states without naming a status.
 * - Error categories: an error body's "category" must be the one the status
 *   mapping gives for its status.
 * - Bearer: every operation that lists bearerAuth needs "Authorization: Bearer
 *   <token>" with a token in RFC 6750 syntax. (The library checks only that
 *   a bearer header is there, and only for server requests.)
 *
 * @internal
 */
final class SpecConformance
{
    /** Not in the spec: our assumption for a payload over the 10 MB limit of SendDocumentRequest.payload. */
    public const ASSUMED_STATUSES = [413 => 'VALIDATION'];

    private RequestValidator $requests;

    private ResponseValidator $responses;

    private Schema $errorEnvelope;

    /** @var array<int, string> status => category, from info.description */
    private array $statusCategories;

    /** @var array<string, array<string, array<string, mixed>>> path => method => operation, as decoded JSON */
    private array $operations;

    public function __construct(string $json)
    {
        $builder = (new ValidatorBuilder())->fromJson($json);
        $this->requests = $builder->getRequestValidator();
        $this->responses = $builder->getResponseValidator();

        $envelope = $this->responses->getSchema()->components->schemas['ErrorResponseEnvelope'] ?? null;
        if (!$envelope instanceof Schema) {
            throw new \RuntimeException('The SAPI-SK document has no ErrorResponseEnvelope schema.');
        }
        $this->errorEnvelope = $envelope;

        $document = \json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        if (!\is_array($document)) {
            throw new \RuntimeException('The SAPI-SK document is not a JSON object.');
        }
        $this->statusCategories = self::statusMapping($document);
        $this->operations = self::operations($document);
    }

    public static function fromDownloadedSpec(): self
    {
        return new self(SapiSpec::json());
    }

    /**
     * The category the spec's status mapping gives for a status, or our
     * assumption for a status it does not name; null for a status neither covers.
     */
    public function categoryFor(int $status): ?string
    {
        return $this->statusCategories[$status] ?? self::ASSUMED_STATUSES[$status] ?? null;
    }

    /** @return array<int, string> */
    public function statusMappingOfTheSpec(): array
    {
        return $this->statusCategories;
    }

    /**
     * @return array{?OperationAddress, list<string>} the operation (null if the request matches none) and the violations
     */
    public function checkRequest(ServerRequestInterface $request): array
    {
        try {
            $operation = $this->requests->validate($request);
        } catch (\Throwable $e) {
            return [$this->operationOf($request), ['request ' . $request->getMethod() . ' ' . $request->getUri()->getPath() . ': ' . self::messages($e)]];
        }

        $violations = [];
        $security = $this->operations[$operation->path()][$operation->method()]['security'] ?? [];
        if (\is_array($security) && $security !== []
            && \preg_match('#^Bearer [A-Za-z0-9\-._~+/]+=*$#D', $request->getHeaderLine('Authorization')) !== 1) {
            $violations[] = 'request ' . $operation . ': the operation requires "Authorization: Bearer <token>".';
        }

        return [$operation, $violations];
    }

    /** @return list<string> */
    public function checkResponse(OperationAddress $operation, ResponseInterface $response): array
    {
        $status = $response->getStatusCode();
        $where = 'response ' . $status . ' to ' . $operation;
        try {
            $this->responses->validate($operation, $response);
        } catch (NoResponseCode) {
            $category = $this->categoryFor($status);
            if ($category === null) {
                return [$where . ': the spec neither documents this status for the operation nor names it in its status mapping.'];
            }
            $violations = $this->checkErrorEnvelope($response, $where);
            if ($violations !== []) {
                return $violations;
            }
        } catch (\Throwable $e) {
            return [$where . ': ' . self::messages($e)];
        }

        if ($status < 400) {
            return [];
        }
        $category = $this->categoryFor($status);
        $body = \json_decode((string) $response->getBody(), true);
        $actual = \is_array($body) && \is_array($body['error'] ?? null) ? ($body['error']['category'] ?? null) : null;
        if ($category !== null && $actual !== $category) {
            return [\sprintf('%s: the error category is %s, but the spec maps %d to %s.', $where, \is_string($actual) ? $actual : 'missing', $status, $category)];
        }

        return [];
    }

    /** @return list<string> */
    private function checkErrorEnvelope(ResponseInterface $response, string $where): array
    {
        $type = \strtolower(\trim(\explode(';', $response->getHeaderLine('Content-Type'))[0]));
        if ($type !== 'application/json') {
            return [$where . ': an error body must be application/json, got "' . $type . '".'];
        }
        try {
            $data = \json_decode((string) $response->getBody(), true, 512, \JSON_THROW_ON_ERROR);
            (new SchemaValidator(SchemaValidator::VALIDATE_AS_RESPONSE))->validate($data, $this->errorEnvelope);
        } catch (\Throwable $e) {
            return [$where . ': the body is not an ErrorResponseEnvelope: ' . self::messages($e)];
        }

        return [];
    }

    /** The spec operation a request is aimed at, found by path template and method, for a request the validator refused. */
    private function operationOf(ServerRequestInterface $request): ?OperationAddress
    {
        $path = $request->getUri()->getPath();
        $path = \str_starts_with($path, '/sapi/') ? \substr($path, 5) : $path;
        $method = \strtolower($request->getMethod());
        foreach ($this->operations as $template => $methods) {
            $pattern = '#^' . \preg_replace('/\\\{[^}]+\\\}/', '[^/]+', \preg_quote($template, '#')) . '$#D';
            if (isset($methods[$method]) && \preg_match($pattern, $path) === 1) {
                return new OperationAddress($template, $method);
            }
        }

        return null;
    }

    /**
     * Reads "HTTP status mapping: 400=VALIDATION, 401/403=AUTH, ..." from info.description.
     *
     * @param array<mixed> $document
     *
     * @return array<int, string>
     */
    private static function statusMapping(array $document): array
    {
        $description = \is_array($document['info'] ?? null) ? ($document['info']['description'] ?? '') : '';
        if (!\is_string($description) || \preg_match('/HTTP status mapping: ([^\n]+?)\.?$/m', $description, $match) !== 1) {
            throw new \RuntimeException('The SAPI-SK document no longer states its HTTP status mapping in info.description.');
        }
        $mapping = [];
        foreach (\explode(',', $match[1]) as $entry) {
            if (\preg_match('#^\s*([\d/]+)=([A-Z]+)\s*$#', $entry, $parts) !== 1) {
                throw new \RuntimeException('Unreadable entry in the SAPI-SK status mapping: ' . $entry);
            }
            foreach (\explode('/', $parts[1]) as $status) {
                $mapping[(int) $status] = $parts[2];
            }
        }
        \ksort($mapping);

        return $mapping;
    }

    /**
     * @param array<mixed> $document
     *
     * @return array<string, array<string, array<string, mixed>>>
     */
    private static function operations(array $document): array
    {
        $operations = [];
        foreach (\is_array($document['paths'] ?? null) ? $document['paths'] : [] as $path => $methods) {
            if (!\is_array($methods)) {
                continue;
            }
            foreach ($methods as $method => $operation) {
                if (\is_array($operation)) {
                    /** @var array<string, mixed> $operation */
                    $operations[(string) $path][\strtolower((string) $method)] = $operation;
                }
            }
        }

        return $operations;
    }

    /** The message of an exception and of every exception behind it. */
    private static function messages(\Throwable $e): string
    {
        $messages = [];
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            $messages[] = $current->getMessage();
        }

        return \implode(' <- ', \array_unique($messages));
    }
}
