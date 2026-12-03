<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Analytics extends Model
{
    use HasFactory;

    protected $fillable = [
        'session_id',
        'event',
        'value',
        'ip_address',
        'visitor_id',
        'source',
        'visit_id',
        'page_id',
        'navigation_type',
    ];
}
