<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\DeviceTrust;

class ExpireDeviceTrusts extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:expire-device-trusts';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete device trusts that have expired';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $count = DeviceTrust::where('expires_at', '<', now())->delete();
        
        $this->info("Deleted {$count} expired device trusts.");
    }
}
