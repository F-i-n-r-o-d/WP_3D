<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\File;
use ReflectionClass;
use Tests\TestCase;

/**
 * The database queue hands a job to a second worker once it has run for `retry_after` seconds.
 * A job allowed to run longer than that would train the same run twice at once, or be marked
 * failed by the second attempt while the first is still training.
 */
class QueueTimeoutTest extends TestCase
{
    public function test_every_job_finishes_before_the_queue_would_hand_it_out_again(): void
    {
        $retryAfter = config('queue.connections.database.retry_after');
        $jobs = File::files(app_path('Jobs'));
        $this->assertNotEmpty($jobs);

        foreach ($jobs as $file) {
            $class = 'App\\Jobs\\'.$file->getFilenameWithoutExtension();
            $timeout = (new ReflectionClass($class))->getDefaultProperties()['timeout'] ?? null;

            $this->assertIsInt($timeout, "{$class} needs a \$timeout, or the worker's default may outlast retry_after.");
            $this->assertLessThan($retryAfter, $timeout, "{$class}::\$timeout must stay under queue.connections.database.retry_after ({$retryAfter} s).");
        }
    }
}
