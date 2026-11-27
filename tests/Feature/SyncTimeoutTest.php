<?php

namespace Tests\Feature;

use App\Models\SyncRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\Factory as ProcessFactory;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schedule;
use Tests\TestCase;

class SyncTimeoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['blancco.sync_enabled' => true, 'blancco.bc.enabled' => true, 'blancco.import_from' => '2026-11-17']);
        Process::preventStrayProcesses();
    }

    public function test_timeout_fails_the_run_releases_the_lock_and_allows_retry(): void
    {
        Process::fake(function (PendingProcess $process) {
            $this->assertSame(900, $process->timeout);
            $this->assertSame(base_path(), $process->path);
            $this->travel(15)->minutes();
            $this->assertFalse(Cache::lock('blancco:sync:bc', 960)->get());

            return (new ProcessFactory)->timeout(1)->run([PHP_BINARY, '-r', 'sleep(30);']);
        });

        $this->artisan('blancco:sync', ['source' => 'bc'])->assertFailed();
        $run = SyncRun::sole();
        $this->assertSame('failed', $run->state);
        $this->assertNotNull($run->finished_at);
        $this->assertStringContainsString('15 minut', $run->safe_error);
        $this->assertTrue(Cache::lock('blancco:sync:bc', 1)->get());
        Cache::lock('blancco:sync:bc')->forceRelease();

        Process::fake(function () {
            SyncRun::latest('id')->first()->update(['state' => 'succeeded', 'finished_at' => now(), 'counts' => ['processed' => 1]]);

            return Process::result();
        });
        $this->artisan('blancco:sync', ['source' => 'bc'])->assertSuccessful();
        $this->assertSame('succeeded', SyncRun::latest('id')->first()->state);
        $this->assertSame('failed', $run->refresh()->state);
    }

    public function test_active_sync_is_not_replaced_or_started_again(): void
    {
        $lock = Cache::lock('blancco:sync:bc', 960);
        $lock->get();
        $run = SyncRun::create(['source' => 'bc', 'state' => 'running', 'started_at' => now()]);
        Process::fake();

        $this->artisan('blancco:sync', ['source' => 'bc'])->assertFailed();
        Process::assertNothingRan();
        $this->assertSame('running', $run->refresh()->state);
        $this->assertTrue($lock->isOwnedByCurrentProcess());
    }

    public function test_failure_to_start_worker_records_failure_and_releases_the_lock(): void
    {
        Process::fake(function () {
            throw new \RuntimeException('Process could not start');
        });

        $this->artisan('blancco:sync', ['source' => 'bc'])->assertFailed();
        $this->assertSame('failed', SyncRun::sole()->state);
        $this->assertTrue(Cache::lock('blancco:sync:bc', 1)->get());
    }

    public function test_crashed_child_and_old_orphan_runs_are_marked_failed_without_changing_other_sources(): void
    {
        $orphan = SyncRun::create(['source' => 'bc', 'state' => 'running', 'started_at' => now()->subMinutes(16)]);
        $other = SyncRun::create(['source' => 'departments', 'state' => 'running', 'started_at' => now()->subHour()]);
        Process::fake(['*' => Process::result(exitCode: 137)]);

        $this->artisan('blancco:sync', ['source' => 'bc'])->assertFailed();
        $this->assertSame('failed', $orphan->refresh()->state);
        $this->assertSame('running', $other->refresh()->state);
        $this->assertSame('failed', SyncRun::latest('id')->first()->state);
        $this->assertTrue(Cache::lock('blancco:sync:bc', 1)->get());
    }

    public function test_worker_requires_the_supervisors_lock_and_preserves_successful_sync_result(): void
    {
        $run = SyncRun::create(['source' => 'bc', 'state' => 'running', 'started_at' => now()]);
        $this->artisan('blancco:sync', ['source' => 'bc', '--run-id' => $run->id, '--lock-owner' => 'wrong-owner'])->assertFailed();
        $this->assertSame('running', $run->refresh()->state);

        $lock = Cache::lock('blancco:sync:bc', 960);
        $lock->get();
        $this->artisan('blancco:sync', ['source' => 'bc', '--run-id' => $run->id, '--lock-owner' => $lock->owner()])->assertSuccessful();
        $this->assertSame('succeeded', $run->refresh()->state);
        $this->assertSame(0, $run->counts['processed']);
        $this->assertTrue($lock->isOwnedByCurrentProcess());
        Process::assertNothingRan();
    }

    public function test_scheduler_lock_expires_after_timeout_cleanup_instead_of_blocking_for_a_day(): void
    {
        $event = collect(Schedule::events())->first(fn ($event) => str_ends_with($event->command ?? '', 'blancco:sync bc'));
        $this->assertNotNull($event);
        $this->assertSame(16, $event->expiresAt);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_real_supervisor_and_worker_share_the_run_and_release_the_database_lock(): void
    {
        $database = tempnam(sys_get_temp_dir(), 'blancco-sync-');
        try {
            $environment = [
                'APP_ENV' => 'testing', 'APP_KEY' => 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
                'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $database, 'DB_URL' => '',
                'CACHE_STORE' => 'database', 'BLANCCO_SYNC_ENABLED' => 'true',
                'BC_ENABLED' => 'true', 'BLANCCO_IMPORT_FROM' => '2026-11-17',
            ];
            $process = (new ProcessFactory)->path(base_path())->env($environment)->timeout(15);
            $migration = $process->run([PHP_BINARY, base_path('artisan'), 'migrate', '--no-interaction']);
            $this->assertTrue($migration->successful(), $migration->output().$migration->errorOutput());

            $result = $process->run([PHP_BINARY, base_path('artisan'), 'blancco:sync', 'bc', '--no-interaction']);
            $this->assertTrue($result->successful(), $result->output().$result->errorOutput());
            $connection = new \PDO('sqlite:'.$database);
            $this->assertSame(['succeeded'], $connection->query('SELECT state FROM sync_runs')->fetchAll(\PDO::FETCH_COLUMN));
            $this->assertSame(0, (int) $connection->query('SELECT COUNT(*) FROM cache_locks')->fetchColumn());
        } finally {
            unlink($database);
        }
    }
}
