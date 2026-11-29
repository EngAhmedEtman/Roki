<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('designs', 'image')) {
            return;
        }

        DB::table('designs')->whereNotNull('image')->orderBy('id')->chunkById(100, function ($designs) {
            foreach ($designs as $design) {
                if (!$design->image || DB::table('media')->where('model_type', App\Models\Design::class)->where('model_id', $design->id)->exists()) {
                    continue;
                }
                $disk = Storage::disk('public');
                $exists = $disk->exists($design->image);
                DB::table('media')->insert([
                    'model_type' => App\Models\Design::class,
                    'model_id' => $design->id,
                    'collection_name' => 'designs',
                    'file_name' => basename($design->image),
                    'mime_type' => $exists ? $disk->mimeType($design->image) : null,
                    'disk' => 'public',
                    'path' => $design->image,
                    'size' => $exists ? $disk->size($design->image) : 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        // Keep the image references: rolling back must never discard customer assets.
    }
};
