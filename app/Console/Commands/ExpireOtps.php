<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Otp;

class ExpireOtps extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:expire-otps';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Expire OTPs that have passed their expiration time';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $count = Otp::where('expires_at', '<', now())
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        $this->info("Expired {$count} OTPs.");
    }
}
