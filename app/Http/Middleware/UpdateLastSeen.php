<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UpdateLastSeen
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Presence only needs ~1-minute granularity. Skip the write on every
        // request (which otherwise turns every read into a write on the hottest
        // table) and issue a targeted UPDATE that doesn't touch updated_at.
        if ($user && (!$user->last_seen_at || $user->last_seen_at->lt(now()->subSeconds(60)))) {
            $now = now();
            User::whereKey($user->id)->update(['last_seen_at' => $now]);
            $user->last_seen_at = $now;
        }

        return $next($request);
    }
}
