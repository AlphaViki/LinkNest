<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class DeveloperCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'developer:check';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        // dd(User::first());
        
    }
}
