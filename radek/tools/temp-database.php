<?php

declare(strict_types=1);

// Shared start of the tools in this folder: boots Laravel on a temporary SQLite file with the
// four preset tracks, so a tool never touches the real database. The file is removed at exit.

use Database\Seeders\PresetTrackSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Use a separate connection name even when the app has cached its database configuration.
$file = tempnam(sys_get_temp_dir(), 'neuro-tool-');
if ($file === false) {
    throw new RuntimeException('Cannot create temporary SQLite database.');
}
register_shutdown_function(static function () use ($file) {
    DB::disconnect('tool');
    unlink($file);
});
config([
    'database.default' => 'tool',
    'database.connections.tool' => [
        'driver' => 'sqlite',
        'database' => $file,
        'foreign_key_constraints' => true,
        'transaction_mode' => 'IMMEDIATE',
    ],
    // Replays are not needed here, and the real cache must stay as it is.
    'cache.default' => 'array',
]);
if (Artisan::call('migrate', ['--database' => 'tool', '--force' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}
(new PresetTrackSeeder)->run();
