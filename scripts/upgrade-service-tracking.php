<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$migration = '2026_12_08_000001_create_service_tickets_table';
$columns = [
    'id', 'nomor_tiket', 'teknisi_id', 'diagnosis_history_id', 'nama_pelanggan',
    'informasi_laptop', 'keluhan', 'status', 'catatan', 'tracking_token_hash', 'created_at', 'updated_at',
];

try {
    if (! app()->environment('production') || config('app.debug') || ! config('app.key')) {
        throw new RuntimeException('Service Tracking upgrade requires production settings, APP_DEBUG=false, and the existing APP_KEY.');
    }
    $connection = DB::connection();
    $settings = $connection->getConfig();
    if (! in_array($settings['driver'], ['mysql', 'mariadb'], true)) {
        throw new RuntimeException('Service Tracking production upgrade requires MySQL/MariaDB.');
    }
    $connection->getPdo();
    $recorded = Schema::hasTable('migrations') && DB::table('migrations')->where('migration', $migration)->exists();
    if (Schema::hasTable('service_tickets')) {
        if (! $recorded || ! Schema::hasColumns('service_tickets', $columns)) {
            throw new RuntimeException('An unrecognized service_tickets schema exists. Review it before deploying; no automatic changes were made.');
        }
        echo "Service Tracking migration already applied; no database changes needed.\n";
        exit(0);
    }
    if ($recorded) {
        throw new RuntimeException('Service Tracking migration is recorded but its table is missing. Restore consistency before deploying.');
    }
    foreach (['users', 'diagnosis_histories'] as $table) {
        if (! Schema::hasTable($table)) {
            throw new RuntimeException('Service Tracking requires the existing '.$table.' table.');
        }
        $type = Schema::getColumnType($table, 'id', true);
        if (! str_contains(strtolower($type), 'bigint') || ! str_contains(strtolower($type), 'unsigned')) {
            throw new RuntimeException('Review '.$table.'.id: the Service Tracking foreign key requires an unsigned BIGINT.');
        }
    }

    // Back up the existing database outside public storage before any DDL.
    umask(0077);
    $backupDir = storage_path('app/private/database-backups');
    if (! is_dir($backupDir) && ! mkdir($backupDir, 0700, true) && ! is_dir($backupDir)) {
        throw new RuntimeException('Cannot create the private database backup directory.');
    }
    $backup = $backupDir.'/before-service-tracking-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.sql';
    $arguments = [
        'mysqldump', '--host='.$settings['host'], '--port='.($settings['port'] ?? 3306),
        '--user='.$settings['username'], '--single-transaction', '--skip-lock-tables',
        '--no-tablespaces', '--result-file='.$backup,
    ];
    if (! empty($settings['unix_socket'])) {
        $arguments[] = '--socket='.$settings['unix_socket'];
    }
    $arguments[] = '--databases';
    $arguments[] = $settings['database'];
    $process = new Process($arguments, base_path(), ['MYSQL_PWD' => $settings['password'] ?? '']);
    $process->setTimeout(300);
    $process->run();
    if (! $process->isSuccessful() || ! is_file($backup) || filesize($backup) < 100) {
        file_put_contents($backup.'.error.log', $process->getErrorOutput());
        throw new RuntimeException('Database backup failed. No Service Tracking migration was started; inspect the private backup log.');
    }
    chmod($backup, 0600);
    file_put_contents($backup.'.sha256', hash_file('sha256', $backup)."\n");
    echo 'Private database backup created: '.basename($backup)."\n";

    $exit = Artisan::call('migrate', [
        '--path' => 'database/migrations/'.$migration.'.php',
        '--force' => true, '--no-interaction' => true,
    ]);
    if ($exit !== 0 || ! Schema::hasColumns('service_tickets', $columns)) {
        file_put_contents($backup.'.migration.log', Artisan::output());
        throw new RuntimeException('Service Tracking migration failed. The previous release remains active; inspect the private migration log.');
    }
    echo "Service Tracking migration applied. Existing diagnosis data and APP_KEY were preserved.\n";
} catch (Throwable $exception) {
    // Do not print connection errors, process arguments, or production credentials.
    fwrite(STDERR, $exception instanceof RuntimeException
        && ! $exception instanceof PDOException
        && ! $exception instanceof Illuminate\Database\QueryException
        && ! $exception instanceof Symfony\Component\Process\Exception\ExceptionInterface
            ? $exception->getMessage()."\n"
            : "Service Tracking upgrade failed before release activation. Check the database and mysqldump privately.\n");
    exit(1);
}
