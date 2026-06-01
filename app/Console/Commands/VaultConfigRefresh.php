<?php

namespace App\Console\Commands;

use App\Services\Vault\VaultConfigLoader;
use Illuminate\Console\Command;

class VaultConfigRefresh extends Command
{
    protected $signature = 'vault:config-refresh';

    protected $description = 'Drop the cached secret bundle and re-fetch application secrets from Vault';

    public function handle(VaultConfigLoader $loader): int
    {
        $applied = $loader->refresh();

        $this->info("Refreshed application secrets from Vault: {$applied} config value(s) applied.");

        return self::SUCCESS;
    }
}
