<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class Design extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function getImageUrlAttribute(): ?string
    {
        if ($this->media) {
            return url(\Illuminate\Support\Facades\Storage::disk($this->media->disk)->url($this->media->path));
        }

        return !empty($this->attributes['image'])
            ? url(\Illuminate\Support\Facades\Storage::disk('public')->url($this->attributes['image']))
            : null;
    }

    public function media(): MorphOne
    {
        return $this->morphOne(Media::class, 'model');
    }
}
