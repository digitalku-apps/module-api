<?php

declare(strict_types=1);

namespace Digitalku\Modules\Api\Docs;

/**
 * Optional descriptions for API routes; everything else (paths, methods,
 * path parameters, required permission, auth) is read from the routes.
 *
 *   app(ApiDocs::class)->describe('dk.payment.api.invoices.index', [
 *       'summary' => 'List invoices',
 *       'query' => ['status' => 'paid|unpaid'],
 *       'body' => ['amount' => 'required|integer|min:1'],   // validation rules
 *       'example' => ['data' => [['id' => 1, 'amount' => 10000]]],
 *   ]);
 *
 * Text may be a translation key or an array per locale.
 */
class ApiDocs
{
    /** @var array<string, array<string, mixed>> */
    private array $routes = [];

    /** @var array<string, string|array<string, string>> */
    private array $tags = [];

    /** @param  array<string, mixed>  $doc */
    public function describe(string $routeName, array $doc): self
    {
        $this->routes[$routeName] = array_replace($this->routes[$routeName] ?? [], $doc);

        return $this;
    }

    /** @param  string|array<string, string>  $label */
    public function tag(string $key, string|array $label): self
    {
        $this->tags[$key] = $label;

        return $this;
    }

    /** @return array<string, mixed> */
    public function for(string $routeName): array
    {
        return $this->routes[$routeName] ?? [];
    }

    public function tagLabel(string $key): string
    {
        $label = $this->tags[$key] ?? null;
        if ($label === null) {
            return ucfirst(str_replace('-', ' ', $key));
        }

        return self::text($label);
    }

    /** @param  string|array<string, string>  $text */
    public static function text(string|array $text): string
    {
        if (is_array($text)) {
            return (string) ($text[app()->getLocale()] ?? $text[(string) config('app.fallback_locale')] ?? reset($text));
        }

        $translated = __($text);

        return is_string($translated) ? $translated : $text;
    }
}
