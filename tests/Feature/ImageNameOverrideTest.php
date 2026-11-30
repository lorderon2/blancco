<?php

namespace Tests\Feature;

use App\Domain\Installations\ImportAssignment;
use App\Domain\Installations\ManageAttempts;
use App\Models\Image;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImageNameOverrideTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function assignment(string $document = '1056651'): array
    {
        return ['source' => 'idosell', 'external_id' => $document, 'document_number' => $document,
            'serial' => 'TEST123', 'windows_version' => 'WINDOWS_11_PRO', 'country' => 'Polska',
            'use_dpk' => true, 'assigned_at' => '2026-11-27T10:00:00Z'];
    }

    public function test_reimport_preserves_image_override_and_attempt_uses_it(): void
    {
        $this->freezeTime();
        $importer = app(ImportAssignment::class);
        $data = $this->assignment();
        $job = $importer->import($data);
        $deadline = $job->first_valid_until;
        $originalHash = $job->configuration_hash;
        $image = Image::create(['name' => 'WIN_TEST', 'system' => 'WINDOWS_11', 'edition' => 'PRO', 'language' => 'PL']);
        $job->update(['image_id' => $image->id]);

        $updated = $importer->import($data);
        $hash = $updated->configuration_hash;
        $reimported = $importer->import($data);
        $attempt = app(ManageAttempts::class)->start($job->assignment->device, 'test-image-override-request', 'order', $job->id, $hash);

        $this->assertSame('WIN_TEST.wim', $updated->image_name_snapshot);
        $this->assertNotSame($originalHash, $hash);
        $this->assertSame($hash, $reimported->configuration_hash);
        $this->assertTrue($deadline->equalTo($reimported->first_valid_until));
        $this->assertSame('WIN_TEST.wim', $attempt->config_snapshot['imageName']);
        $this->assertSame($hash, $attempt->config_snapshot['configurationVersion']);
        $this->assertDatabaseCount('installation_jobs', 1);
    }

    public function test_override_is_scoped_to_job_and_does_not_prevent_other_configuration_updates(): void
    {
        $importer = app(ImportAssignment::class);
        $data = $this->assignment();
        $job = $importer->import($data);
        $image = Image::create(['name' => 'WIN_TEST', 'system' => 'WINDOWS_11', 'edition' => 'PRO', 'language' => 'PL']);
        $job->update(['image_id' => $image->id]);

        $updated = $importer->import(array_replace($data, ['use_dpk' => false, 'blocked_reason' => 'Brak danych AIKEN.']));
        $other = $importer->import($this->assignment('1056652'));

        $this->assertSame('WIN_TEST.wim', $updated->image_name_snapshot);
        $this->assertFalse($updated->use_dpk);
        $this->assertSame('blocked', $updated->preparation_status);
        $this->assertSame('Brak danych AIKEN.', $updated->blocked_reason);
        $this->assertSame('1WIN11PROPL.wim', $other->image_name_snapshot);
        $this->assertNull($other->image_id);
    }

    public function test_removing_override_restores_generated_name_on_reimport(): void
    {
        $importer = app(ImportAssignment::class);
        $data = $this->assignment();
        $job = $importer->import($data);
        $image = Image::create(['name' => 'WIN_TEST', 'system' => 'WINDOWS_11', 'edition' => 'PRO', 'language' => 'PL']);
        $job->update(['image_id' => $image->id]);
        $importer->import($data);
        $job->update(['image_id' => null]);

        $updated = $importer->import($data);

        $this->assertSame('1WIN11PROPL.wim', $updated->image_name_snapshot);
    }
}
