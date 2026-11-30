<?php

use App\Domain\Installations\ImageName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::table('images')->orderBy('id')->chunkById(200, function ($images): void {
                foreach ($images as $image) {
                    $name = ImageName::withWimExtension($image->name);
                    if ($name !== $image->name) {
                        DB::table('images')->where('id', $image->id)->update(['name' => $name]);
                    }
                }
            });
            DB::table('installation_jobs')->whereNotNull('image_name_snapshot')->where('image_name_snapshot', '!=', '')->orderBy('id')->chunkById(200, function ($jobs): void {
                foreach ($jobs as $job) {
                    $name = ImageName::withWimExtension($job->image_name_snapshot);
                    if ($name === $job->image_name_snapshot) {
                        continue;
                    }
                    $fields = [
                        'image_name_snapshot' => $name,
                        'use_dpk' => (bool) $job->use_dpk,
                        'preparation_status' => $job->preparation_status,
                        'blocked_reason' => $job->blocked_reason,
                        'rule_version' => $job->rule_version,
                    ];
                    DB::table('installation_jobs')->where('id', $job->id)->update([
                        'image_name_snapshot' => $name,
                        'configuration_hash' => hash('sha256', json_encode($fields, JSON_THROW_ON_ERROR)),
                    ]);
                }
            });
        });
    }

    public function down(): void
    {
        // Existing valid extensions cannot be distinguished from added extensions.
    }
};
