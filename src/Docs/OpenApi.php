<?php

declare(strict_types=1);

namespace Digitalku\Modules\Api\Docs;

use Digitalku\Modules\Api\Tokens;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Str;

/** OpenAPI 3.1 document built from the /api/v1 routes plus ApiDocs descriptions. */
class OpenApi
{
    public function __construct(
        private readonly Router $router,
        private readonly ApiDocs $docs,
    ) {}

    /** @return list<array{route: string, method: string, path: string, tag: string, summary: string, description: string|null, permission: string|null, parameters: list<array<string, mixed>>, body: array<string, string>, example: mixed}> */
    public function operations(): array
    {
        $operations = [];

        foreach ($this->router->getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            $uri = $route->uri();
            $name = $route->getName();
            if (! str_starts_with($uri, 'api/v1/') || $name === null) {
                continue;
            }

            $doc = $this->docs->for($name);
            $parameters = [];
            foreach ($route->parameterNames() as $parameter) {
                $parameters[] = ['name' => $parameter, 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']];
            }
            foreach ((array) ($doc['query'] ?? []) as $query => $description) {
                $parameters[] = ['name' => (string) $query, 'in' => 'query', 'required' => false, 'description' => ApiDocs::text($description), 'schema' => ['type' => 'string']];
            }

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $operations[] = [
                    'route' => $name,
                    'method' => strtolower($method),
                    'path' => '/'.preg_replace('/\{(\w+)\?\}/', '{$1}', $uri),
                    'tag' => $this->tagFor($name),
                    'summary' => isset($doc['summary']) ? ApiDocs::text($doc['summary']) : Str::headline((string) Str::of($name)->afterLast('.api.')->afterLast('.v1.')),
                    'description' => isset($doc['description']) ? ApiDocs::text($doc['description']) : null,
                    'permission' => $this->permissionFor($route),
                    'parameters' => $parameters,
                    'body' => array_map(fn ($rules) => is_array($rules) ? implode('|', array_filter($rules, 'is_string')) : (string) $rules, (array) ($doc['body'] ?? [])),
                    'example' => $doc['example'] ?? null,
                ];
            }
        }

        usort($operations, fn ($a, $b) => [$a['tag'] === 'core' ? 0 : 1, $a['tag'], $a['path'], $a['method']] <=> [$b['tag'] === 'core' ? 0 : 1, $b['tag'], $b['path'], $b['method']]);

        return $operations;
    }

    /** @return array<string, mixed> */
    public function document(): array
    {
        $paths = [];
        $tags = [];

        foreach ($this->operations() as $op) {
            $tags[$op['tag']] = ['name' => $op['tag'], 'description' => $this->docs->tagLabel($op['tag'])];

            $operation = [
                'operationId' => $op['route'],
                'tags' => [$op['tag']],
                'summary' => $op['summary'],
                'security' => [['bearerAuth' => []]],
                'responses' => [
                    '200' => ['description' => 'OK'] + ($op['example'] !== null ? ['content' => ['application/json' => ['example' => $op['example']]]] : []),
                    '401' => ['$ref' => '#/components/responses/Unauthenticated'],
                    '403' => ['$ref' => '#/components/responses/Forbidden'],
                    '429' => ['$ref' => '#/components/responses/TooManyRequests'],
                ],
            ];
            if ($op['description'] !== null || $op['permission'] !== null) {
                $operation['description'] = trim(($op['description'] ?? '')."\n\n".($op['permission'] !== null ? __('api::api.docs.permission').': `'.$op['permission'].'`' : ''));
            }
            if ($op['parameters'] !== []) {
                $operation['parameters'] = $op['parameters'];
            }
            if ($op['body'] !== []) {
                $operation['requestBody'] = ['required' => true, 'content' => ['application/json' => ['schema' => $this->schemaFromRules($op['body'])]]];
                $operation['responses']['422'] = ['$ref' => '#/components/responses/ValidationError'];
            }

            $paths[$op['path']][$op['method']] = $operation;
        }

        $error = ['type' => 'object', 'properties' => ['message' => ['type' => 'string']]];

        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => setting('general.identity.site_name', config('app.name')).' API',
                'version' => 'v1',
                'description' => __('api::api.docs.intro', ['limit' => Tokens::rateLimit()]),
            ],
            'servers' => [['url' => rtrim(url('/'), '/')]],
            'tags' => array_values($tags),
            'paths' => $paths === [] ? new \stdClass : $paths,
            'components' => [
                'securitySchemes' => ['bearerAuth' => ['type' => 'http', 'scheme' => 'bearer']],
                'responses' => [
                    'Unauthenticated' => ['description' => __('api::api.errors.unauthenticated'), 'content' => ['application/json' => ['schema' => $error]]],
                    'Forbidden' => ['description' => __('api::api.docs.forbidden'), 'content' => ['application/json' => ['schema' => $error]]],
                    'TooManyRequests' => ['description' => __('api::api.docs.too_many'), 'content' => ['application/json' => ['schema' => $error]]],
                    'ValidationError' => ['description' => __('api::api.docs.validation'), 'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'properties' => ['message' => ['type' => 'string'], 'errors' => ['type' => 'object', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]]],
                    ]]]],
                ],
            ],
        ];
    }

    /**
     * @param  array<string, string>  $rules
     * @return array<string, mixed>
     */
    public function schemaFromRules(array $rules): array
    {
        $properties = [];
        $required = [];

        foreach ($rules as $field => $rule) {
            if (str_contains($field, '.')) {
                continue;
            }
            $parts = explode('|', $rule);
            $type = match (true) {
                in_array('integer', $parts, true) => 'integer',
                in_array('numeric', $parts, true) => 'number',
                in_array('boolean', $parts, true) => 'boolean',
                in_array('array', $parts, true) => 'array',
                default => 'string',
            };
            $schema = ['type' => $type];
            if (in_array('email', $parts, true)) {
                $schema['format'] = 'email';
            } elseif (in_array('date', $parts, true)) {
                $schema['format'] = 'date-time';
            }
            foreach ($parts as $part) {
                if (str_starts_with($part, 'in:')) {
                    $schema['enum'] = explode(',', substr($part, 3));
                } elseif (str_starts_with($part, 'max:') && $type === 'string') {
                    $schema['maxLength'] = (int) substr($part, 4);
                }
            }
            if (in_array('nullable', $parts, true)) {
                $schema['type'] = [$type, 'null'];
            }
            if (in_array('required', $parts, true)) {
                $required[] = $field;
            }
            $properties[$field] = $schema;
        }

        return ['type' => 'object', 'properties' => $properties === [] ? new \stdClass : $properties] + ($required !== [] ? ['required' => $required] : []);
    }

    private function tagFor(string $name): string
    {
        if (str_starts_with($name, 'dk.api.v1.')) {
            return 'core';
        }

        return preg_match('/^dk\.([^.]+)\.api\./', $name, $m) === 1 ? $m[1] : 'app';
    }

    private function permissionFor(Route $route): ?string
    {
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'can:')) {
                return explode(',', substr($middleware, 4))[0];
            }
        }

        return null;
    }
}
