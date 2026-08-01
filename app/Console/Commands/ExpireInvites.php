<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Invite;

class ExpireInvites extends Command
{
    protected $signature = 'app:expire-invites';
    protected $description = 'Expire pending invites that have passed their expiration time';

    public function handle()
    {
        $count = Invite::where('status', 'pending')
            ->where('expires_at', '<', now())
            ->update(['status' => 'expired']);

        $this->info("Expired {$count} invites.");
    }
}
