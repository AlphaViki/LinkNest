<?php

namespace App\Http\Controllers;

use App\Traits\ApiResponse;

abstract class Controller
{
    use ApiResponse;

    /**
     * Dispatch a (broadcast) event as best-effort: realtime fan-out must never
     * fail an already-committed write. If the broadcaster (e.g. Pusher) is
     * unavailable the error is reported and the request still succeeds — clients
     * reconcile via the reconnect catch-up path.
     */
    protected function dispatchRealtime(object $event): void
    {
        try {
            event($event);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
