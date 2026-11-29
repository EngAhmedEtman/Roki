<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DesignResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'title'      => $this->title,
            'subtitle'   => $this->subtitle,
            'notes'      => $this->notes,
            'link'       => $this->link,
            'views'      => $this->views,
            'is_active'  => $this->is_active,
            // Assuming we have an accessor or media logic to get the URL
            'image_url'  => $this->media ? asset('storage/' . $this->media->path) : null,
            'created_at' => $this->created_at->format('Y-m-d H:i:s'),
        ];
    }
}
