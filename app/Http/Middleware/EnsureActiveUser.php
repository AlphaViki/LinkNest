<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Models\User;

class EnsureActiveUser
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user) {
            if ($user->status === User::STATUS_PENDING) {
                return response()->json([
                    'success' => false,
                    'message' => 'Account is waiting for admin approval.',
                    'code' => 'ACCOUNT_PENDING'
                ], 403);
            }

            if ($user->status === User::STATUS_DEACTIVATED || $user->status === User::STATUS_REJECTED) {
                return response()->json([
                    'success' => false,
                    'message' => 'Account has been deactivated or rejected.',
                    'code' => 'ACCOUNT_DEACTIVATED'
                ], 403);
            }
        }

        return $next($request);
    }
}
