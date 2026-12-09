# Module API

The REST API `/api/v1` for Digitalku apps, based on personal tokens (Laravel Sanctum).

## Features

- **Profile → API tokens**: a name, **limited abilities** (only abilities the owner has), an expiry
  (30/90/180/365 days or none). A token is shown only once; only its SHA-256 hash is stored.
- **System → API tokens** (`api.tokens.manage`): see and revoke every user's tokens.
- A token never exceeds its owner's abilities, including a Super Admin's (`Digitalku\Core\Access\AbilityLimit`),
  and still follows the owner's permissions and data scope. An inactive owner → the token is rejected.
- A rate limit per token (default 60/minute, **Settings → API**). The API can be turned off entirely (503).
- Every request that changes data (POST/PUT/PATCH/DELETE) is recorded in the audit log.
- Automatic OpenAPI 3.1 documentation at **`/admin/api-docs`** (+ `openapi.json`), for signed-in users only.
- `php artisan dk:api:prune` (scheduled daily): deletes tokens expired/revoked more than 30 days ago.

## Core endpoints

| Method | Path | Permission |
|---|---|---|
| GET | `/api/v1/me` | a valid token |
| GET | `/api/v1/users?q=&active=&per_page=` | `core.users.view` |
| GET | `/api/v1/users/{id}` | `core.users.view` |

```bash
curl -H "Authorization: Bearer 1|dk_xxx" -H "Accept: application/json" https://kampus.ac.id/api/v1/me
```

## For modules

A module's `routes/api.php` is mounted automatically at `/api/v1/{module}` (route name `dk.{module}.api.*`) with
token authentication, rate limiting and audit. Without this module, a module's API routes are not loaded at all.

```php
// routes/api.php of the payment module
Route::get('invoices', [InvoiceApi::class, 'index'])->middleware('can:payment.invoices.view')->name('invoices.index');
```

Complete the documentation (optional; the path, method, path parameters and the `can:` permission are read automatically):

```php
if (class_exists(\Digitalku\Modules\Api\Docs\ApiDocs::class)) {
    app(\Digitalku\Modules\Api\Docs\ApiDocs::class)
        ->tag('payment', 'payment::payment.api.tag')
        ->describe('dk.payment.api.invoices.index', [
            'summary' => 'payment::payment.api.invoices_index',
            'query' => ['status' => 'paid|unpaid'],
            'body' => ['amount' => 'required|integer|min:1'],   // validation rules → schema
            'example' => ['data' => [['id' => 1, 'amount' => 10000]]],
        ]);
}
```

Use `$user->can(...)`/`Gate`/`can:` to check permissions (not `hasPermissionTo()` directly) so the token's limits apply.

## Configuration

`config/api.php` → `config('dk-api.*')`: `rate_limit`, `expiry_options`, `default_expiry`,
`max_tokens_per_user`, `touch_every`, `prune_after_days`, `token_prefix`.
