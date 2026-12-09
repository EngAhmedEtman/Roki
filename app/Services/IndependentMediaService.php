<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class IndependentMediaService
{
    public function store(UploadedFile $file, string $directory): string
    {
        // Copy the temporary original so metadata reads and transaction retries stay valid.
        $path = Storage::disk('local')->putFileAs('orders/'.$directory, $file, Str::uuid().'.'.$file->extension());
        if (! $path) {
            throw new RuntimeException('تعذر حفظ الملف. حاول مرة أخرى.');
        }

        return $path;
    }

    public function filename(UploadedFile $file): string
    {
        $name = basename(str_replace('\\', '/', $file->getClientOriginalName()));

        return mb_substr(preg_replace('/[\x00-\x1f\x7f]/u', '', $name) ?: 'attachment.pdf', 0, 200);
    }

    public function image(?string $path)
    {
        abort_unless($path && (str_starts_with($path, 'orders/manual-stock-images/') || str_starts_with($path, 'orders/simple-order-images/')) && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=86400']);
    }
}
