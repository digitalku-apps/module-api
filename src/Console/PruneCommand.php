<?php

declare(strict_types=1);

namespace Digitalku\Modules\Api\Console;

use Digitalku\Modules\Api\Tokens;
use Illuminate\Console\Command;

class PruneCommand extends Command
{
    protected $signature = 'dk:api:prune {--days= : Keep expired/revoked tokens this many days}';

    protected $description = 'Delete API tokens that expired or were revoked long ago';

    public function handle(Tokens $tokens): int
    {
        $days = (int) ($this->option('days') ?? config('dk-api.prune_after_days', 30));
        $this->info(__('api::api.prune.done', ['count' => $tokens->prune(max(0, $days))]));

        return self::SUCCESS;
    }
}
