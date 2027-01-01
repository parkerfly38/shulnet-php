<?php

namespace Tests;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\ParallelTesting;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    /**
     * Storage::fake() for this test process alone. Use it instead of Storage::fake().
     *
     * Storage::fake() keeps every fake disk in one shared folder and empties it when a
     * test starts, so two overlapping runs (an editor's test run beside a terminal run,
     * or several at once) delete each other's files mid-test. Laravel separates the
     * folders only under `php artisan test --parallel`; this does it for every run.
     */
    protected function fakeStorage(string $disk, array $config = []): void
    {
        if (ParallelTesting::token() !== false) {
            Storage::fake($disk, $config);

            return;
        }

        $token = 'pid'.getmypid();
        ParallelTesting::resolveTokenUsing(fn () => $token);
        try {
            Storage::fake($disk, $config);
        } finally {
            ParallelTesting::resolveTokenUsing(null);
        }

        $root = storage_path("framework/testing/disks/{$disk}_test_{$token}");
        $this->beforeApplicationDestroyed(fn () => (new Filesystem)->deleteDirectory($root));
    }
}
