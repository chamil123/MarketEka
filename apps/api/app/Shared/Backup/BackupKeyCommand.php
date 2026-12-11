<?php

declare(strict_types=1);

namespace App\Shared\Backup;

use Illuminate\Console\Command;

/** `backup:key`: prints a new key for BACKUP_KEY (K-1-06). Never writes it anywhere itself. */
final class BackupKeyCommand extends Command
{
    protected $signature = 'backup:key';

    protected $description = 'Print a new encryption key for the backups (set it as BACKUP_KEY, and keep a copy outside the servers)';

    public function handle(): int
    {
        $this->line(BackupCrypto::newKey());
        $this->components->warn('Keep a copy of this key outside the servers: without it no backup made with it can be restored.');

        return self::SUCCESS;
    }
}
