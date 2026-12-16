<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

/**
 * Starts the web server and the queue worker together, so background training works
 * with one command (`composer dev`). Ctrl+C stops both.
 */
class DevCommand extends Command
{
    protected $signature = 'neuro:dev {--port=8000}';

    protected $description = 'Run the web server and the queue worker for background training';

    public function handle(): int
    {
        $processes = [
            new Process([PHP_BINARY, 'artisan', 'serve', '--port='.$this->option('port')], base_path()),
            new Process([PHP_BINARY, 'artisan', 'queue:work', '--tries=1', '--timeout=600', '--sleep=1'], base_path()),
        ];

        foreach ($processes as $process) {
            $process->setTimeout(null);
            $process->start(fn (string $type, string $output) => $this->output->write($output));
        }

        // Wait until one of them stops, then stop the other one too.
        while ($processes[0]->isRunning() && $processes[1]->isRunning()) {
            usleep(200_000);
        }
        foreach ($processes as $process) {
            $process->stop();
        }

        return self::SUCCESS;
    }
}
