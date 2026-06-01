<?php

namespace App\Console\Commands;

use App\Services\Vault\VaultClient;
use App\Services\Vault\VaultConfigLoader;
use App\Services\Vault\VaultException;
use Illuminate\Console\Command;

class VaultConfigPush extends Command
{
    protected $signature = 'vault:config-push {--dry-run : Show what would be written without contacting Vault}';

    protected $description = 'Seed Vault with the application secrets currently present in config/.env';

    public function handle(VaultClient $vault, VaultConfigLoader $loader): int
    {
        $bundle = [];

        foreach ($loader->map() as $vaultKey => $configKey) {
            $value = config($configKey);

            if ($value === null || $value === '') {
                $this->warn("Skipping [{$vaultKey}] — config [{$configKey}] is empty.");

                continue;
            }

            $bundle[$vaultKey] = $value;
        }

        if ($bundle === []) {
            $this->error('Nothing to push: no mapped config values are set.');

            return self::FAILURE;
        }

        $map = $loader->map();
        $rows = [];

        foreach ($bundle as $vaultKey => $value) {
            $rows[] = [$vaultKey, $map[$vaultKey]];
        }

        $this->table(['Vault key', 'From config'], $rows);

        if ($this->option('dry-run')) {
            $this->info('Dry run — nothing written.');

            return self::SUCCESS;
        }

        try {
            $vault->writeSecret($loader->path(), $bundle);
        } catch (VaultException $e) {
            $this->error('Failed to write to Vault: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf('Pushed %d secret(s) to Vault at [%s].', count($bundle), $loader->path()));

        return self::SUCCESS;
    }
}
