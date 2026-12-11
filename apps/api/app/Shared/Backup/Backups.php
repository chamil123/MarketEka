<?php

declare(strict_types=1);

namespace App\Shared\Backup;

use App\Shared\Audit\Actor;
use App\Shared\Audit\AuditEntry;
use App\Shared\Audit\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Independent backups of the database (K-1-06) and the restore drill (K-L-03). See config/backup.php.
 *
 * A backup is the whole database (mysqldump in one transaction, or SQLite's VACUUM INTO), gzipped,
 * then encrypted (BackupCrypto) before it is written to the backup disk, with a manifest beside it:
 * when, the file's checksum, and every table with its number of rows, which the drill checks the
 * restored database against.
 */
final class Backups
{
    /** Every backup's name: this, then its time (YYYYmmdd-HHiiss, UTC). */
    public const string PREFIX = 'marketeka-';

    public function __construct(private readonly AuditLog $audit) {}

    /**
     * Makes a backup now, then drops those no longer kept.
     *
     * @return array{name: string, bytes: int, seconds: float, tables: int, pruned: int}
     */
    public function run(): array
    {
        $started = microtime(true);
        $key = BackupCrypto::key((string) config('backup.key'));
        $connection = self::source();
        $at = CarbonImmutable::now('UTC');
        $name = self::PREFIX.$at->format('Ymd-His');
        $engine = $connection->getDriverName() === 'mysql' ? 'mysql' : 'sqlite';

        $dump = self::temp('dump');
        $packed = self::temp('enc');
        try {
            $tables = $this->counts($connection);
            $engine === 'mysql' ? $this->dumpMysql($connection, $dump) : $this->dumpSqlite($connection, $dump);
            self::gzipAndEncrypt($dump, $packed, $key);

            $file = "{$name}.{$engine}.gz.enc";
            $stream = fopen($packed, 'rb') ?: throw new RuntimeException('Could not read the backup.');
            $this->disk()->writeStream($this->path($file), $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
            $bytes = (int) filesize($packed);
            $manifest = [
                'file' => $file,
                'created_at' => $at->toIso8601ZuluString(),
                'engine' => $engine,
                'environment' => (string) config('app.env'),
                'bytes' => $bytes,
                'sha256' => (string) hash_file('sha256', $packed),
                'last_migration' => self::lastMigration($connection),
                'tables' => $tables,
            ];
            $this->disk()->put($this->path("{$name}.json"), (string) json_encode($manifest, JSON_PRETTY_PRINT));
        } finally {
            @unlink($dump);
            @unlink($packed);
        }

        $pruned = $this->prune();
        $seconds = round(microtime(true) - $started, 2);
        $this->audit->record('backup.made', 'backup', $name, after: ['bytes' => $bytes, 'tables' => count($tables), 'seconds' => $seconds, 'pruned' => $pruned], actor: Actor::system());

        return ['name' => $name, 'bytes' => $bytes, 'seconds' => $seconds, 'tables' => count($tables), 'pruned' => $pruned];
    }

    /**
     * The backups on the disk, newest first, by their manifests.
     *
     * @return list<array{name: string, file: string, created_at: string, bytes: int, sha256: string, engine: string, last_migration: string|null, tables: array<string, int>}>
     */
    public function list(): array
    {
        $backups = [];
        foreach ($this->disk()->files((string) config('backup.path')) as $path) {
            if (preg_match('/('.preg_quote(self::PREFIX, '/').'\d{8}-\d{6})\.json$/', $path, $m) !== 1) {
                continue;
            }
            $manifest = json_decode((string) $this->disk()->get($path), true);
            if (is_array($manifest) && is_string($manifest['file'] ?? null)) {
                $backups[] = ['name' => $m[1], ...$manifest];
            }
        }
        usort($backups, static fn (array $a, array $b): int => strcmp($b['name'], $a['name']));

        /** @var list<array{name: string, file: string, created_at: string, bytes: int, sha256: string, engine: string, last_migration: string|null, tables: array<string, int>}> */
        return $backups;
    }

    /**
     * Keeps the newest nightly backups and, beyond them, the first of each month for a year
     * (config `backup.keep`); deletes the rest with their manifests. Returns how many went.
     */
    public function prune(): int
    {
        $backups = $this->list();
        $keep = [];
        foreach (array_slice($backups, 0, max(1, (int) config('backup.keep.nightly', 14))) as $backup) {
            $keep[$backup['name']] = true;
        }
        // The oldest backup of each month (PREFIX, then YYYYmm...), for the newest months.
        $oldestOfMonth = [];
        foreach ($backups as $backup) {
            $oldestOfMonth[substr($backup['name'], strlen(self::PREFIX), 6)] = $backup['name'];
        }
        krsort($oldestOfMonth);
        foreach (array_slice($oldestOfMonth, 0, max(0, (int) config('backup.keep.monthly', 12))) as $name) {
            $keep[$name] = true;
        }

        $removed = 0;
        foreach ($backups as $backup) {
            if (! isset($keep[$backup['name']])) {
                $this->disk()->delete([$this->path($backup['file']), $this->path("{$backup['name']}.json")]);
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * The restore drill (K-L-03): the newest backup (or the one named) is fetched, checked against
     * its checksum, decrypted, loaded into the drill database (emptied first) and checked against its
     * manifest: every table there, with its rows, and the same last migration. Each step is timed;
     * slower than `backup.drill.target_minutes` fails. The result goes to the audit log.
     *
     * @return array{name: string, ok: bool, problems: list<string>, warnings: list<string>, seconds: array<string, float>, tables: int, rows: int}
     */
    public function drill(?string $name = null, bool $keep = false): array
    {
        $times = [];
        $problems = [];
        $warnings = [];
        $started = microtime(true);
        $lap = static function (string $step) use (&$times, &$started): void {
            $now = microtime(true);
            $times[$step] = round($now - $started, 2);
            $started = $now;
        };

        $backup = $name === null ? ($this->list()[0] ?? null) : collect($this->list())->firstWhere('name', $name);
        if ($backup === null) {
            throw new RuntimeException($name === null ? 'There is no backup to restore.' : "There is no backup {$name}.");
        }
        $connectionName = (string) config('backup.drill.connection');
        $source = self::source()->getName();
        if ($connectionName === $source || config("database.connections.{$connectionName}.database") === config("database.connections.{$source}.database")) {
            throw new RuntimeException('The drill database is the one the site runs on: a drill never restores over it.');
        }

        $encrypted = self::temp('enc');
        $plain = self::temp('plain');
        $tables = 0;
        $rows = 0;
        try {
            $in = $this->disk()->readStream($this->path($backup['file'])) ?? throw new RuntimeException("The backup file {$backup['file']} is missing.");
            $out = fopen($encrypted, 'wb') ?: throw new RuntimeException('Could not write a temporary file.');
            stream_copy_to_stream($in, $out);
            fclose($out);
            $lap('download');
            if (! hash_equals($backup['sha256'], (string) hash_file('sha256', $encrypted))) {
                throw new RuntimeException('The backup file does not match its checksum: it changed on the disk.');
            }

            self::decryptAndGunzip($encrypted, $plain, BackupCrypto::key((string) config('backup.key')));
            $lap('decrypt');

            $drill = $this->load($backup['engine'], $plain, $connectionName);
            $lap('load');

            $restored = $this->counts($drill);
            foreach ($backup['tables'] as $table => $count) {
                if (! array_key_exists($table, $restored)) {
                    $problems[] = "Table {$table} is missing from the restored database.";
                } elseif ($restored[$table] !== $count) {
                    // A dump is one consistent moment; the counts were taken just before it.
                    $warnings[] = "Table {$table}: {$restored[$table]} rows restored, {$count} counted when the backup was made.";
                }
            }
            if (self::lastMigration($drill) !== $backup['last_migration']) {
                $problems[] = 'The restored database is not at the same migration as the backup.';
            }
            $tables = count($restored);
            $rows = array_sum($restored);
            $lap('check');
        } catch (Throwable $e) {
            $problems[] = $e->getMessage();
        } finally {
            @unlink($encrypted);
            @unlink($plain);
            if (! $keep) {
                $this->empty($connectionName);
            }
        }

        $times['total'] = round(array_sum($times), 2);
        $target = (int) config('backup.drill.target_minutes', 60) * 60;
        if ($times['total'] > $target) {
            $problems[] = sprintf('The restore took %d minutes, over the target of %d.', (int) ceil($times['total'] / 60), $target / 60);
        }
        $ok = $problems === [];
        $this->audit->record('backup.drilled', 'backup', $backup['name'], after: ['ok' => $ok, 'seconds' => $times, 'tables' => $tables, 'rows' => $rows, 'problems' => $problems, 'warnings' => count($warnings)], actor: Actor::system());

        return ['name' => $backup['name'], 'ok' => $ok, 'problems' => $problems, 'warnings' => $warnings, 'seconds' => $times, 'tables' => $tables, 'rows' => $rows];
    }

    /** When the last drill that passed ran, or null. */
    public function lastDrill(): ?CarbonImmutable
    {
        $entry = AuditEntry::query()->where('action', 'backup.drilled')->orderByDesc('id')->get()
            ->first(static fn (AuditEntry $e): bool => ($e->after['ok'] ?? false) === true);

        return $entry?->created_at === null ? null : CarbonImmutable::parse($entry->created_at);
    }

    /**
     * Every table and its number of rows.
     *
     * @return array<string, int>
     */
    private function counts(Connection $connection): array
    {
        $counts = [];
        foreach (Schema::connection($connection->getName())->getTables() as $table) {
            $name = (string) $table['name'];
            if (str_starts_with($name, 'sqlite_')) {
                continue;
            }
            $counts[$name] = (int) $connection->table($name)->count();
        }
        ksort($counts);

        return $counts;
    }

    private static function lastMigration(Connection $connection): ?string
    {
        if (! Schema::connection($connection->getName())->hasTable('migrations')) {
            return null;
        }
        $last = $connection->table('migrations')->orderByDesc('id')->value('migration');

        return is_string($last) ? $last : null;
    }

    private function dumpSqlite(Connection $connection, string $file): void
    {
        @unlink($file);
        $connection->statement('VACUUM INTO '.$connection->getPdo()->quote($file));
    }

    private function dumpMysql(Connection $connection, string $file): void
    {
        $config = $connection->getConfig();
        $process = new Process([
            (string) config('backup.mysqldump'), '--single-transaction', '--quick', '--routines', '--triggers', '--no-tablespaces', '--hex-blob',
            '--default-character-set=utf8mb4', '--host='.$config['host'], '--port='.$config['port'], '--user='.$config['username'],
            '--result-file='.$file, (string) $config['database'],
        ], env: ['MYSQL_PWD' => (string) $config['password']], timeout: 3600);
        $process->mustRun();
    }

    /** Loads a plain backup into the drill database, emptied first; returns its connection. */
    private function load(string $engine, string $plain, string $connectionName): Connection
    {
        $this->empty($connectionName);
        $config = (array) config("database.connections.{$connectionName}");

        if ($engine === 'sqlite') {
            if (($config['driver'] ?? null) !== 'sqlite') {
                throw new RuntimeException('A SQLite backup is restored into a SQLite drill database.');
            }
            if (! copy($plain, (string) $config['database'])) {
                throw new RuntimeException('Could not write the drill database.');
            }
        } else {
            $sql = fopen($plain, 'rb') ?: throw new RuntimeException('Could not read the backup.');
            $process = new Process([
                (string) config('backup.mysql'), '--host='.$config['host'], '--port='.$config['port'], '--user='.$config['username'],
                '--default-character-set=utf8mb4', (string) $config['database'],
            ], env: ['MYSQL_PWD' => (string) $config['password']], input: $sql, timeout: 3600);
            $process->mustRun();
        }
        DB::purge($connectionName);

        return DB::connection($connectionName);
    }

    /** Empties the drill database. */
    private function empty(string $connectionName): void
    {
        DB::purge($connectionName);
        $config = (array) config("database.connections.{$connectionName}");
        if (($config['driver'] ?? null) === 'sqlite') {
            $file = (string) $config['database'];
            if ($file !== ':memory:' && is_file($file)) {
                @unlink($file);
            }
            if ($file !== ':memory:') {
                touch($file);
            }

            return;
        }
        Schema::connection($connectionName)->dropAllTables();
    }

    private static function gzipAndEncrypt(string $from, string $to, string $key): void
    {
        $gz = self::temp('gz');
        try {
            $in = fopen($from, 'rb') ?: throw new RuntimeException('Could not read the dump.');
            $zipped = gzopen($gz, 'wb6') ?: throw new RuntimeException('Could not compress the dump.');
            while (! feof($in)) {
                gzwrite($zipped, (string) fread($in, 1 << 20));
            }
            fclose($in);
            gzclose($zipped);

            $plain = fopen($gz, 'rb') ?: throw new RuntimeException('Could not read the compressed dump.');
            $out = fopen($to, 'wb') ?: throw new RuntimeException('Could not write the backup.');
            BackupCrypto::encrypt($plain, $out, $key);
            fclose($plain);
            fclose($out);
        } finally {
            @unlink($gz);
        }
    }

    private static function decryptAndGunzip(string $from, string $to, string $key): void
    {
        $gz = self::temp('gz');
        try {
            $in = fopen($from, 'rb') ?: throw new RuntimeException('Could not read the backup.');
            $out = fopen($gz, 'wb') ?: throw new RuntimeException('Could not write a temporary file.');
            BackupCrypto::decrypt($in, $out, $key);
            fclose($in);
            fclose($out);

            $zipped = gzopen($gz, 'rb') ?: throw new RuntimeException('The backup is not compressed as expected.');
            $plain = fopen($to, 'wb') ?: throw new RuntimeException('Could not write a temporary file.');
            while (! gzeof($zipped)) {
                fwrite($plain, (string) gzread($zipped, 1 << 20));
            }
            gzclose($zipped);
            fclose($plain);
        } finally {
            @unlink($gz);
        }
    }

    /** The database backed up: config `backup.connection`, or the site's. */
    private static function source(): Connection
    {
        $name = config('backup.connection');

        return DB::connection(is_string($name) && $name !== '' ? $name : null);
    }

    /**
     * A new empty file in the backup work folder (config `backup.work_dir`): the folder 0700, the
     * file 0600, made before anything is written to it, so the plain dump is never readable by
     * other users of the server. Removed by its caller once used.
     */
    private static function temp(string $suffix): string
    {
        $dir = rtrim((string) config('backup.work_dir'), '/\\');
        if ($dir === '') {
            throw new RuntimeException('No backup work folder (backup.work_dir).');
        }
        if (! is_dir($dir) && ! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException("The backup work folder {$dir} cannot be made.");
        }
        @chmod($dir, 0700);

        $file = $dir.DIRECTORY_SEPARATOR.'marketeka-backup-'.bin2hex(random_bytes(8)).'.'.$suffix;
        if (@touch($file) === false) {
            throw new RuntimeException("The backup work folder {$dir} cannot be written.");
        }
        @chmod($file, 0600);

        return $file;
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('backup.disk'));
    }

    private function path(string $file): string
    {
        return trim((string) config('backup.path'), '/').'/'.$file;
    }
}
