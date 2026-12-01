<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class UserStatus extends Model
{
    protected static function booted(): void
    {
        // Statuses are cached and shared with every page (HandleInertiaRequests).
        $flush = fn () => Cache::forget('user_statuses');
        static::saved($flush);
        static::deleted($flush);
    }
}
