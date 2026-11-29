<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Eloquent\Model;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;

class MediaService
{
    private const MAX_WIDTH  = 600;
    private const MAX_HEIGHT = 800;
    private const QUALITY    = 85;

    /**
     * Upload and attach an image to a model
     */
    public function attachImage(Model $model, UploadedFile $file, string $collectionName = 'default', string $disk = 'public'): void
    {
        $manager = new ImageManager(new Driver());
        $image   = $manager->read($file->getRealPath());

        $origW = $image->width();
        $origH = $image->height();

        if ($origW > self::MAX_WIDTH || $origH > self::MAX_HEIGHT) {
            $image->scaleDown(self::MAX_WIDTH, self::MAX_HEIGHT);
        }

        $extension = 'webp';
        $filename  = uniqid(class_basename($model) . '_', true) . '.' . $extension;
        $path      = strtolower(class_basename($model)) . 's/' . $filename;
        $fullPath  = Storage::disk($disk)->path($path);

        $dir = dirname($fullPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $image->toWebp(self::QUALITY)->save($fullPath);

        // Delete previous media if exists for this collection
        $this->deleteMedia($model, $collectionName);

        $model->media()->create([
            'collection_name' => $collectionName,
            'file_name'       => $file->getClientOriginalName(),
            'mime_type'       => 'image/webp',
            'disk'            => $disk,
            'path'            => $path,
            'size'            => filesize($fullPath),
        ]);
    }

    /**
     * Delete media associated with a model collection
     */
    public function deleteMedia(Model $model, string $collectionName = 'default'): void
    {
        if (method_exists($model, 'media')) {
            $media = $model->media()->where('collection_name', $collectionName)->first();
            if ($media) {
                if (Storage::disk($media->disk)->exists($media->path)) {
                    Storage::disk($media->disk)->delete($media->path);
                }
                $media->delete();
            }
        }
    }
}
