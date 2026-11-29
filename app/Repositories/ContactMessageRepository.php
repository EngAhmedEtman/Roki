<?php

namespace App\Repositories;

use App\Models\ContactMessage;
use Illuminate\Database\Eloquent\Collection;

class ContactMessageRepository
{
    public function countAll(): int
    {
        return ContactMessage::count();
    }

    public function countUnread(): int
    {
        return ContactMessage::where('is_read', false)->count();
    }

    public function getRecent(int $limit = 5): Collection
    {
        return ContactMessage::latest()->take($limit)->get();
    }
}
