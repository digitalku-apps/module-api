# Module API

REST API `/api/v1` untuk app Digitalku, berbasis token pribadi (Laravel Sanctum).

## Fitur

- **Profil → Token API**: nama, **izin terbatas** (hanya izin yang dimiliki pemilik), masa berlaku
  (30/90/180/365 hari atau tanpa batas). Token hanya ditampilkan sekali; yang disimpan hanya hash SHA-256.
- **Sistem → Token API** (`api.tokens.manage`): lihat dan cabut token semua pengguna.
- Token tidak pernah melebihi izinnya, termasuk milik Super Admin (`Digitalku\Core\Access\AbilityLimit`),
  dan tetap mengikuti izin serta cakupan data pemiliknya. Pemilik nonaktif → token ditolak.
- Rate limit per token (bawaan 60/menit, **Pengaturan → API**). API bisa dimatikan total (503).
- Setiap permintaan yang mengubah data (POST/PUT/PATCH/DELETE) dicatat di log audit.
- Dokumentasi OpenAPI 3.1 otomatis di **`/admin/api-docs`** (+ `openapi.json`), hanya untuk user login.
- `php artisan dk:api:prune` (terjadwal harian): hapus token kedaluwarsa/dicabut > 30 hari.

## Endpoint inti

| Metode | Path | Izin |
|---|---|---|
| GET | `/api/v1/me` | token valid |
| GET | `/api/v1/users?q=&active=&per_page=` | `core.users.view` |
| GET | `/api/v1/users/{id}` | `core.users.view` |

```bash
curl -H "Authorization: Bearer 1|dk_xxx" -H "Accept: application/json" https://kampus.ac.id/api/v1/me
```

## Untuk modul

`routes/api.php` modul otomatis dipasang di `/api/v1/{modul}` (nama route `dk.{modul}.api.*`) dengan
autentikasi token, rate limit dan audit. Tanpa modul ini, route API modul tidak dimuat sama sekali.

```php
// routes/api.php modul payment
Route::get('invoices', [InvoiceApi::class, 'index'])->middleware('can:payment.invoices.view')->name('invoices.index');
```

Lengkapi dokumentasi (opsional; path, metode, parameter path dan izin `can:` terbaca otomatis):

```php
if (class_exists(\Digitalku\Modules\Api\Docs\ApiDocs::class)) {
    app(\Digitalku\Modules\Api\Docs\ApiDocs::class)
        ->tag('payment', 'payment::payment.api.tag')
        ->describe('dk.payment.api.invoices.index', [
            'summary' => 'payment::payment.api.invoices_index',
            'query' => ['status' => 'paid|unpaid'],
            'body' => ['amount' => 'required|integer|min:1'],   // aturan validasi → skema
            'example' => ['data' => [['id' => 1, 'amount' => 10000]]],
        ]);
}
```

Pakai `$user->can(...)`/`Gate`/`can:` untuk cek izin (bukan `hasPermissionTo()` langsung) agar batas token berlaku.

## Konfigurasi

`config/api.php` → `config('dk-api.*')`: `rate_limit`, `expiry_options`, `default_expiry`,
`max_tokens_per_user`, `touch_every`, `prune_after_days`, `token_prefix`.
