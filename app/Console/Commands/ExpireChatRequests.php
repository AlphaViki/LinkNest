<?php

namespace App\Console\Commands;

use App\Models\ChatRequest;
use Illuminate\Console\Command;

class ExpireChatRequests extends Command
{
    protected $signature   = 'app:expire-chat-requests';
    protected $description = 'Expire pending chat requests that have passed their 30-day window';

    public function handle(): void
    {
        $count = ChatRequest::where('status', 0)
            ->where('expires_at', '<', now())
            ->update(['status' => 3]);

        $this->info("Expired {$count} chat requests.");
    }
}
