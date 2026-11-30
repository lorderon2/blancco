<?php

namespace Tests\Feature;

use App\Domain\Installations\ImportAssignment;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ImageNameMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_names_are_normalized_without_changing_job_state_and_reimport_is_stable(): void
    {
        $data = ['source' => 'manual', 'external_id' => 'TEST/1', 'document_number' => 'TEST/1', 'serial' => 'TEST123', 'windows_version' => 'WINDOWS_11_PRO', 'country' => 'Niemcy', 'use_dpk' => false, 'assigned_at' => '2026-11-26T12:00:00Z'];
        $job = app(ImportAssignment::class)->import($data);
        $job->update(['image_name_snapshot' => 'GER 11 PRO', 'configuration_hash' => str_repeat('a', 64)]);
        $before = $job->refresh()->getRawOriginal();
        DB::table('images')->insert(['name' => 'GER 11 PRO', 'system' => '11', 'edition' => 'PRO', 'language' => 'GER']);
        $migration = require database_path('migrations/2026_11_27_092714_remove_spaces_from_image_names.php');

        $migration->up();

        $this->assertDatabaseHas('images', ['name' => 'GER11PRO']);
        $job->refresh();
        $this->assertSame('GER11PRO', $job->image_name_snapshot);
        $this->assertNotSame($before['configuration_hash'], $job->configuration_hash);
        $this->assertSame(array_diff_key($before, array_flip(['image_name_snapshot', 'configuration_hash'])), array_diff_key($job->getRawOriginal(), array_flip(['image_name_snapshot', 'configuration_hash'])));
        $extensionMigration = require database_path('migrations/2026_11_30_110653_append_wim_extension_to_image_names.php');
        $extensionMigration->up();
        $job->refresh();
        $this->assertSame($job->configuration_hash, app(ImportAssignment::class)->import($data)->configuration_hash);
        $after = $job->getRawOriginal();
        $migration->up();
        $this->assertSame($after, $job->refresh()->getRawOriginal());
    }

    public function test_duplicate_normalized_image_names_abort_without_partial_changes(): void
    {
        foreach (['GER 11 PRO', 'GER11PRO'] as $name) {
            DB::table('images')->insert(['name' => $name, 'system' => '11', 'edition' => 'PRO', 'language' => 'GER']);
        }
        $migration = require database_path('migrations/2026_11_27_092714_remove_spaces_from_image_names.php');

        try {
            $migration->up();
            $this->fail('Expected a duplicate image name to abort the migration.');
        } catch (QueryException) {
            $this->assertDatabaseHas('images', ['name' => 'GER 11 PRO']);
            $this->assertDatabaseCount('images', 2);
        }
    }
}
