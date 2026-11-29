<?php

namespace App\Repositories;

use App\Models\Design;
use Illuminate\Database\Eloquent\Collection;

class DesignRepository
{
    public function getAll()
    {
        return Design::latest()->get();
    }

    public function countAll(): int
    {
        return Design::count();
    }

    public function countActive(): int
    {
        return Design::where('is_active', true)->count();
    }

    public function getTopViewed(int $limit = 5): Collection
    {
        return Design::orderByDesc('views')->take($limit)->get();
    }

    public function create(array $data): Design
    {
        return Design::create($data);
    }

    public function update(Design $design, array $data): bool
    {
        return $design->update($data);
    }

    public function delete(Design $design): bool|null
    {
        return $design->delete();
    }
}
