<?php

namespace Tests\Feature;

use App\Domain\Installations\ImportAssignment;
use App\Domain\Installations\ManageAttempts;
use App\Models\Image;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ImageWimExtensionTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('imageNames')]
    public function test_catalog_names_have_one_wim_extension(string $input, string $expected): void
    {
        $image = Image::create(['name' => $input, 'system' => 'WINDOWS_11', 'edition' => 'PRO', 'language' => 'PL']);

        $this->assertSame($expected, $image->fresh()->name);
    }

    /** @return array<string, array{string, string}> */
    public static function imageNames(): array
    {
        return [
            'missing extension' => ['1WIN11PROPL', '1WIN11PROPL.wim'],
            'existing extension' => ['1WIN11PROPL.wim', '1WIN11PROPL.wim'],
            'uppercase extension' => ['Win_test.WIM', 'Win_test.wim'],
            'custom case' => ['Win_test', 'Win_test.wim'],
        ];
    }

    public function test_migration_updates_completed_jobs_and_catalog_without_changing_history_or_other_fields(): void
    {
        $this->freezeTime();
        $data = ['source' => 'manual', 'external_id' => 'TEST/WIM', 'document_number' => 'TEST/WIM', 'serial' => 'TEST123', 'windows_version' => 'WINDOWS_11_PRO', 'country' => 'Polska', 'use_dpk' => false, 'assigned_at' => now()];
        $job = app(ImportAssignment::class)->import($data);
        $job->update(['image_name_snapshot' => 'Win_test']);
        $attempt = app(ManageAttempts::class)->start($job->assignment->device, 'wim-extension-test-attempt', 'order', $job->id, $job->configuration_hash);
        app(ManageAttempts::class)->finish($attempt, true);
        $before = $job->refresh()->getRawOriginal();
        $attemptBefore = $attempt->refresh()->getRawOriginal();
        DB::table('images')->insert(['name' => 'Win_test', 'system' => 'WINDOWS_11', 'edition' => 'PRO', 'language' => 'PL']);
        $migration = require database_path('migrations/2026_11_30_110653_append_wim_extension_to_image_names.php');

        $migration->up();

        $job->refresh();
        $this->assertSame('Win_test.wim', $job->image_name_snapshot);
        $this->assertNotSame($before['configuration_hash'], $job->configuration_hash);
        $this->assertSame(array_diff_key($before, array_flip(['image_name_snapshot', 'configuration_hash'])), array_diff_key($job->getRawOriginal(), array_flip(['image_name_snapshot', 'configuration_hash'])));
        $this->assertSame($attemptBefore, $attempt->refresh()->getRawOriginal());
        $this->assertDatabaseHas('images', ['name' => 'Win_test.wim']);
        $after = $job->getRawOriginal();
        $migration->up();
        $this->assertSame($after, $job->refresh()->getRawOriginal());
        $this->assertDatabaseHas('images', ['name' => 'Win_test.wim']);
    }

    public function test_catalog_collision_rolls_back_all_changes(): void
    {
        foreach (['OTHER', 'Win_test', 'Win_test.wim'] as $name) {
            DB::table('images')->insert(['name' => $name, 'system' => 'WINDOWS_11', 'edition' => 'PRO', 'language' => 'PL']);
        }
        $migration = require database_path('migrations/2026_11_30_110653_append_wim_extension_to_image_names.php');

        try {
            $migration->up();
            $this->fail('Expected conflicting catalog names to abort the migration.');
        } catch (QueryException) {
            $this->assertDatabaseHas('images', ['name' => 'OTHER']);
            $this->assertDatabaseHas('images', ['name' => 'Win_test']);
            $this->assertDatabaseCount('images', 3);
        }
    }
}
