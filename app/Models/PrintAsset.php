<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PrintAsset extends Model
{
    use HasUuids;

    protected $guarded = [];

    public function editorData(): array
    {
        return ['id' => $this->id, 'url' => route('admin.print-studio.assets.show', $this),
            'name' => $this->name, 'width' => $this->width, 'height' => $this->height];
    }
}
