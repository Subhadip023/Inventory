<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class UpdateUserActivity
{
    /** Minimum seconds between "last seen" writes for the same user. */
    private const WRITE_INTERVAL_SECONDS = 60;

    public function handle(Request $request, Closure $next)
    {
        if (Auth::check()) {
            $user = Auth::user();
            $last = $user->last_activity_at;

            // Previously this wrote to the users table on EVERY request.
            if (!$last || $last->diffInSeconds(now(), true) >= self::WRITE_INTERVAL_SECONDS) {
                // Quiet update: don't touch updated_at or fire model events.
                $user->forceFill([
                    'user_status_id' => 1,
                    'last_activity_at' => now(),
                ])->saveQuietly();
            }
        }

        return $next($request);
    }
}
