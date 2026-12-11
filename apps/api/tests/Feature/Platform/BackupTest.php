<?php

declare(strict_types=1);

use App\Shared\Audit\AuditEntry;
use App\Shared\Backup\BackupCrypto;
use App\Shared\Backup\BackupHealth;
use App\Shared\Backup\Backups;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Backups (K-1-06) and the restore drill (K-L-03): a nightly dump of the whole database, gzipped and
 * encrypted before it is written, with a manifest; a drill restores it elsewhere, checks it against
 * the manifest, and times it. Run here on SQLite files: the site's database in these tests is in
 * memory, inside a transaction, where SQLite cannot copy itself.
 */
beforeEach(function (): void {
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'marketeka-backup-test-'.bin2hex(random_bytes(4));
    mkdir($dir);
    $this->dir = $dir;

    // A small database standing in for the site's.
    config(['database.connections.backup_source' => ['driver' => 'sqlite', 'database' => "{$dir}/source.sqlite", 'prefix' => '', 'foreign_key_constraints' => true]]);
    touch("{$dir}/source.sqlite");
    $source = DB::connection('backup_source');
    $source->statement('CREATE TABLE migrations (id INTEGER PRIMARY KEY, migration TEXT, batch INTEGER)');
    $source->table('migrations')->insert([['migration' => '2026_01_01_create_users', 'batch' => 1], ['migration' => '2026_12_07_create_pages', 'batch' => 2]]);
    $source->statement('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, phone TEXT)');
    $source->table('users')->insert([['name' => 'Nimal', 'phone' => '+94771234567'], ['name' => 'சீதா', 'phone' => '+94712345678']]);

    config([
        'backup.connection' => 'backup_source',
        'backup.disk' => 'backups',
        'backup.key' => BackupCrypto::newKey(),
        'backup.work_dir' => "{$dir}/work",
        'database.connections.backup_drill' => ['driver' => 'sqlite', 'database' => "{$dir}/drill.sqlite", 'prefix' => '', 'foreign_key_constraints' => true],
    ]);
    Storage::fake('backups');
});

afterEach(function (): void {
    DB::purge('backup_source');
    DB::purge('backup_drill');
    foreach ([...(glob("{$this->dir}/work/*") ?: []), ...(glob("{$this->dir}/*") ?: [])] as $file) {
        @unlink($file);
    }
    @rmdir("{$this->dir}/work");
    @rmdir($this->dir);
});

it('backs the whole database up, encrypted, with a manifest of its tables', function (): void {
    expect(Artisan::call('backup:run'))->toBe(0);

    $backup = app(Backups::class)->list()[0];
    $bytes = Storage::disk('backups')->get("backups/{$backup['file']}");

    expect($backup['file'])->toMatch('/^marketeka-\d{8}-\d{6}\.sqlite\.gz\.enc$/')
        ->and($backup['tables'])->toBe(['migrations' => 2, 'users' => 2])
        ->and($backup['last_migration'])->toBe('2026_12_07_create_pages')
        ->and($backup['sha256'])->toBe(hash('sha256', (string) $bytes))
        // Nothing readable leaves the server: not the database, not a number in it.
        ->and(str_starts_with((string) $bytes, BackupCrypto::MAGIC))->toBeTrue()
        ->and((string) $bytes)->not->toContain('SQLite format')
        ->and((string) $bytes)->not->toContain('+94771234567')
        ->and(AuditEntry::query()->where('action', 'backup.made')->sole()->after)->toMatchArray(['tables' => 2]);
});

it('writes the dump in its own folder, closed to other users, and leaves nothing there', function (): void {
    $work = "{$this->dir}/work";
    config(['backup.work_dir' => $work]);

    expect(Artisan::call('backup:run'))->toBe(0)
        ->and(is_dir($work))->toBeTrue()
        ->and(glob("{$work}/*"))->toBe([]);
    if (DIRECTORY_SEPARATOR === '/') {
        expect(fileperms($work) & 0777)->toBe(0700);
    }
});

it('makes no backup without a key', function (): void {
    config(['backup.key' => null]);

    expect(Artisan::call('backup:run'))->toBe(1)
        ->and(Artisan::output())->toContain('BACKUP_KEY')
        ->and(Storage::disk('backups')->allFiles())->toBe([]);
});

it('restores the newest backup in a drill, checks it and times it', function (): void {
    app(Backups::class)->run();
    $this->travel(1)->minutes();
    DB::connection('backup_source')->table('users')->insert(['name' => 'Later', 'phone' => '+94770000000']);
    app(Backups::class)->run();

    expect(Artisan::call('backup:drill', ['--keep' => true]))->toBe(0)
        ->and(Artisan::output())->toContain('Drill passed');

    // The restored database is the newest backup, row for row.
    expect(DB::connection('backup_drill')->table('users')->pluck('name')->all())->toBe(['Nimal', 'சீதா', 'Later']);
    $entry = AuditEntry::query()->where('action', 'backup.drilled')->sole();
    expect($entry->after['ok'])->toBeTrue()
        ->and(array_keys($entry->after['seconds']))->toBe(['download', 'decrypt', 'load', 'check', 'total'])
        ->and($entry->after['rows'])->toBe(5);
});

it('fails a drill on a backup that was changed, or made with another key', function (): void {
    app(Backups::class)->run();
    $backup = app(Backups::class)->list()[0];
    $path = "backups/{$backup['file']}";
    $original = (string) Storage::disk('backups')->get($path);

    // A byte changed on the disk: the checksum says so before anything is decrypted.
    Storage::disk('backups')->put($path, substr($original, 0, -1).chr(ord(substr($original, -1)) ^ 1));
    expect(app(Backups::class)->drill()['problems'])->toBe(['The backup file does not match its checksum: it changed on the disk.']);

    // Another key: the file is intact but cannot be opened.
    Storage::disk('backups')->put($path, $original);
    config(['backup.key' => BackupCrypto::newKey()]);
    $report = app(Backups::class)->drill();
    expect($report['ok'])->toBeFalse()
        ->and($report['problems'])->toBe(['The backup was changed, or was made with another key.'])
        ->and(Artisan::call('backup:drill'))->toBe(1);
});

it('never restores over the database it backs up', function (): void {
    app(Backups::class)->run();
    config(['backup.drill.connection' => 'backup_source']);

    expect(fn () => app(Backups::class)->drill())->toThrow(RuntimeException::class, 'never restores over it');
    expect(DB::connection('backup_source')->table('users')->count())->toBe(2);
});

it('keeps 14 nightly backups and the oldest of each month before them, for a year', function (): void {
    $disk = Storage::disk('backups');
    $first = CarbonImmutable::parse('2025-09-01 20:30:00', 'UTC');
    $made = [];
    for ($day = 0; $day < 470; $day += 3) {
        $name = $made[] = 'marketeka-'.$first->addDays($day)->format('Ymd-His');
        $disk->put("backups/{$name}.sqlite.gz.enc", 'x');
        $disk->put("backups/{$name}.json", (string) json_encode(['file' => "{$name}.sqlite.gz.enc", 'created_at' => '', 'bytes' => 1, 'sha256' => '', 'engine' => 'sqlite', 'last_migration' => null, 'tables' => []]));
    }

    app(Backups::class)->prune();
    $names = array_column(app(Backups::class)->list(), 'name');

    expect($names)->toHaveCount(14 + 12 - 1)
        ->and(array_slice($names, 0, 14))->toBe(array_slice(array_reverse($made), 0, 14))
        // Each month older than the nightly ones keeps one backup: its oldest.
        ->and(array_count_values(array_map(fn (string $n): string => substr($n, strlen(Backups::PREFIX), 6), array_slice($names, 14))))->each->toBe(1)
        ->and(count($disk->allFiles('backups')))->toBe(2 * count($names));
});

it('tells the health dashboard how old the newest backup is, and how long since a drill passed', function (): void {
    expect(app(BackupHealth::class)->now())->toBe(['backup.age_hours' => null, 'backup.drill_days' => null]);

    app(Backups::class)->run();
    app(Backups::class)->drill();
    $this->travel(3)->hours();

    expect(app(BackupHealth::class)->now())->toBe(['backup.age_hours' => 3.0, 'backup.drill_days' => 0]);
});
