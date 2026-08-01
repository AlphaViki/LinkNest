<?php

namespace App\Console\Commands;

use App\Models\Message;
use Illuminate\Console\Command;

class ExpireOldMedia extends Command
{
    protected $signature   = 'app:expire-old-media';
    protected $description = 'Null out file_path on messages whose media_expires_at has passed';

    public function handle(): void
    {
        $count = 0;

        Message::whereNotNull('file_path')
            ->where('media_expires_at', '<', now())
            ->where('created_at', '<', now()->subDays(7))
            ->chunk(500, function ($messages) use (&$count) {
                foreach ($messages as $message) {
                    $message->update(['file_path' => null, 'file_name' => null]);
                    $count++;
                }
            });

        $this->info("Expired media on {$count} messages.");
    }
}
