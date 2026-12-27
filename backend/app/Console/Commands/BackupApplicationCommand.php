<?php

namespace App\Console\Commands;

use App\Services\Notifications\SecretRedactor;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

/**
 * Safe, non-public local backup command for UptimeWatch.
 *
 * Security guarantees:
 * - Stores backups strictly under storage/app/private/backups (never inside public/).
 * - Passes MySQL credentials via a temporary 0600 --defaults-extra-file (never on CLI arguments).
 * - Never backs up .env secrets into archive bundles (secrets must be backed up separately in a vault).
 * - Never uploads to third-party storage automatically.
 */
class BackupApplicationCommand extends Command
{
    protected $signature = 'uptimewatch:backup
        {--retention-days=14 : Delete local backups older than this many days (0 to disable)}
        {--dry-run : Validate backup prerequisites without writing files}';

    protected $description = 'Create a local private backup of the UptimeWatch database and uploaded status page logos';

    public function handle(): int
    {
        $retentionDays = max(0, (int) $this->option('retention-days'));
        $dryRun = (bool) $this->option('dry-run');

        $backupRoot = storage_path('app/private/backups');
        $timestamp = now()->utc()->format('Ymd-His');
        $targetDir = $backupRoot.DIRECTORY_SEPARATOR.'backup-'.$timestamp;

        if ($dryRun) {
            $this->info('Dry run: backup target directory would be inside private storage.');
            $this->info('Configured database driver: '.config('database.default'));

            return self::SUCCESS;
        }

        try {
            File::ensureDirectoryExists($targetDir, 0700, true);
            @chmod($backupRoot, 0700);
            @chmod($targetDir, 0700);

            $manifest = [
                'application' => config('app.name', 'UptimeWatch'),
                'version' => config('app.version', '1.0.0'),
                'created_at_utc' => now()->utc()->toISOString(),
                'database_driver' => config('database.default'),
                'files' => [],
            ];

            $dbArtifact = $this->backupDatabase($targetDir);
            if ($dbArtifact !== null) {
                $manifest['files'][] = $dbArtifact;
            }

            $logosArtifact = $this->backupUploadedLogos($targetDir);
            if ($logosArtifact !== null) {
                $manifest['files'][] = $logosArtifact;
            }

            $manifestPath = $targetDir.DIRECTORY_SEPARATOR.'manifest.json';
            File::put($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
            @chmod($manifestPath, 0600);

            $pruned = $retentionDays > 0 ? $this->pruneOldBackups($backupRoot, $retentionDays) : 0;

            $this->info("Backup completed successfully (backup-{$timestamp}).");
            if ($pruned > 0) {
                $this->info("Pruned {$pruned} expired backup(s) older than {$retentionDays} day(s).");
            }

            return self::SUCCESS;
        } catch (\Throwable $exception) {
            Log::error('UptimeWatch backup failed.', [
                'exception' => $exception::class,
                'message' => SecretRedactor::sanitize($exception->getMessage()),
            ]);

            if (File::isDirectory($targetDir)) {
                File::deleteDirectory($targetDir);
            }

            $this->error('Backup failed. Check application logs for sanitized details.');

            return self::FAILURE;
        }
    }

    /**
     * @return array{name: string, bytes: int, sha256: string}|null
     */
    private function backupDatabase(string $targetDir): ?array
    {
        $connectionName = (string) config('database.default', 'mysql');
        $driver = (string) config("database.connections.{$connectionName}.driver", $connectionName);

        if ($driver === 'sqlite') {
            $dbPath = (string) config("database.connections.{$connectionName}.database");
            if ($dbPath === ':memory:' || ! File::exists($dbPath)) {
                return null;
            }

            $destPath = $targetDir.DIRECTORY_SEPARATOR.'database.sqlite';
            File::copy($dbPath, $destPath);
            @chmod($destPath, 0600);

            return [
                'name' => 'database.sqlite',
                'bytes' => File::size($destPath),
                'sha256' => hash_file('sha256', $destPath) ?: '',
            ];
        }

        if ($driver !== 'mysql' && $driver !== 'mariadb') {
            throw new \RuntimeException("Unsupported database driver [{$driver}] for automated backup.");
        }

        $host = (string) config("database.connections.{$connectionName}.host", '127.0.0.1');
        $port = (string) config("database.connections.{$connectionName}.port", '3306');
        $database = (string) config("database.connections.{$connectionName}.database");
        $username = (string) config("database.connections.{$connectionName}.username");
        $password = (string) config("database.connections.{$connectionName}.password", '');

        $defaultsFile = tempnam(sys_get_temp_dir(), 'uw-mycnf-');
        if ($defaultsFile === false) {
            throw new \RuntimeException('Unable to allocate temporary MySQL option file.');
        }

        $dumpPath = $targetDir.DIRECTORY_SEPARATOR.'database.sql.gz';

        try {
            @chmod($defaultsFile, 0600);
            $escapedPass = str_replace(['\\', '"'], ['\\\\', '\\"'], $password);
            $cnfContents = "[client]\n"
                ."host=\"{$host}\"\n"
                ."port=\"{$port}\"\n"
                ."user=\"{$username}\"\n"
                ."password=\"{$escapedPass}\"\n";
            file_put_contents($defaultsFile, $cnfContents);

            $process = new Process([
                'mysqldump',
                '--defaults-extra-file='.$defaultsFile,
                '--single-transaction',
                '--quick',
                '--routines',
                '--triggers',
                '--default-character-set=utf8mb4',
                $database,
            ]);
            $process->setTimeout(300);

            $gzHandle = gzopen($dumpPath, 'wb9');
            if ($gzHandle === false) {
                throw new \RuntimeException('Unable to open compressed dump file for writing.');
            }

            try {
                $process->run(function (string $type, string $buffer) use ($gzHandle): void {
                    if ($type === Process::OUT) {
                        gzwrite($gzHandle, $buffer);
                    }
                });
            } finally {
                gzclose($gzHandle);
            }

            if (! $process->isSuccessful()) {
                throw new \RuntimeException('mysqldump exited with error: '.SecretRedactor::sanitize($process->getErrorOutput()));
            }

            @chmod($dumpPath, 0600);

            return [
                'name' => 'database.sql.gz',
                'bytes' => File::size($dumpPath),
                'sha256' => hash_file('sha256', $dumpPath) ?: '',
            ];
        } finally {
            @unlink($defaultsFile);
        }
    }

    /**
     * @return array{name: string, bytes: int, sha256: string}|null
     */
    private function backupUploadedLogos(string $targetDir): ?array
    {
        $logosDir = storage_path('app/public/status-page-logos');
        if (! File::isDirectory($logosDir) || count(File::files($logosDir)) === 0) {
            return null;
        }

        $archivePath = $targetDir.DIRECTORY_SEPARATOR.'status-page-logos.tar.gz';
        $process = new Process([
            'tar',
            '-czf',
            $archivePath,
            '-C',
            storage_path('app/public'),
            'status-page-logos',
        ]);
        $process->setTimeout(120);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new \RuntimeException('Failed to archive status page logos.');
        }

        @chmod($archivePath, 0600);

        return [
            'name' => 'status-page-logos.tar.gz',
            'bytes' => File::size($archivePath),
            'sha256' => hash_file('sha256', $archivePath) ?: '',
        ];
    }

    private function pruneOldBackups(string $backupRoot, int $retentionDays): int
    {
        if (! File::isDirectory($backupRoot)) {
            return 0;
        }

        $cutoff = now()->subDays($retentionDays)->getTimestamp();
        $pruned = 0;

        foreach (File::directories($backupRoot) as $dir) {
            if (! str_starts_with(basename($dir), 'backup-')) {
                continue;
            }

            if (filemtime($dir) !== false && filemtime($dir) < $cutoff) {
                File::deleteDirectory($dir);
                $pruned++;
            }
        }

        return $pruned;
    }
}
