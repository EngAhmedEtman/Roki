<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Design extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(function (Design $design) {
            if ($design->sort_order === null) {
                $design->sort_order = (int) static::withTrashed()->max('sort_order') + 1;
            }
        });
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderByDesc('id');
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function getImageUrlAttribute(): ?string
    {
        if ($this->media) {
            return url(Storage::disk($this->media->disk)->url($this->media->path));
        }

        return ! empty($this->attributes['image'])
            ? url(Storage::disk('public')->url($this->attributes['image']))
            : null;
    }

    public function media(): MorphOne
    {
        return $this->morphOne(Media::class, 'model');
    }

    public function getImageDimensionsAttribute(): array
    {
        $path = $this->media?->path ?? ($this->attributes['image'] ?? null);
        $disk = $this->media?->disk ?? 'public';
        if ($path && config('filesystems.disks.'.$disk.'.driver') === 'local') {
            $dimensions = @getimagesize(Storage::disk($disk)->path($path));
            if ($dimensions && $dimensions[0] > 0 && $dimensions[1] > 0) {
                return [$dimensions[0], $dimensions[1]];
            }
        }

        return [600, 800];
    }
}
