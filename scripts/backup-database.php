<?php

// Run only from the CLI. Backups must live outside any public document root.
if (PHP_SAPI !== 'cli' || empty($argv[1])) {
    exit(1);
}

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$connection = Illuminate\Support\Facades\DB::connection();
if ($connection->getDriverName() !== 'sqlite') {
    fwrite(STDERR, "This deployment requires a separate backup strategy for non-SQLite databases.\n");
    exit(1);
}
$pdo = $connection->getPdo();
$pdo->exec('VACUUM INTO '.$pdo->quote($argv[1]));
chmod($argv[1], 0600);
echo "Database snapshot saved.\n";
