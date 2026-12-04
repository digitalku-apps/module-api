<?php

return [
    // Requests per minute per token (Settings → API can change it).
    'rate_limit' => 60,

    // Lifetimes offered when creating a token, in days (0 = never expires).
    'expiry_options' => [30, 90, 180, 365, 0],
    'default_expiry' => 90,

    // Most tokens one user may hold.
    'max_tokens_per_user' => 20,

    // last_used_at is written at most this often (seconds), to spare the database.
    'touch_every' => 60,

    // Expired / revoked tokens are deleted after this many days (dk:api:prune, daily).
    'prune_after_days' => 30,

    // Plain-text prefix of new tokens (helps secret scanners recognise leaks).
    'token_prefix' => 'dk_',
];
