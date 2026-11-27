<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::table('images')->where('name', 'like', '% %')->orderBy('id')->chunkById(200, function ($images): void {
                foreach ($images as $image) {
                    DB::table('images')->where('id', $image->id)->update(['name' => str_replace(' ', '', $image->name)]);
                }
            });

            DB::table('installation_jobs')->where('image_name_snapshot', 'like', '% %')->orderBy('id')->chunkById(200, function ($jobs): void {
                foreach ($jobs as $job) {
                    $fields = [
                        'image_name_snapshot' => str_replace(' ', '', $job->image_name_snapshot),
                        'use_dpk' => (bool) $job->use_dpk,
                        'preparation_status' => $job->preparation_status,
                        'blocked_reason' => $job->blocked_reason,
                        'rule_version' => $job->rule_version,
                    ];
                    DB::table('installation_jobs')->where('id', $job->id)->update([
                        'image_name_snapshot' => $fields['image_name_snapshot'],
                        'configuration_hash' => hash('sha256', json_encode($fields, JSON_THROW_ON_ERROR)),
                    ]);
                }
            });
        });
    }

    public function down(): void
    {
        // Original spacing cannot be reconstructed reliably.
    }
};
