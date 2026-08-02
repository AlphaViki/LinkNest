<?php

namespace App\Console\Commands;

use App\Models\Message;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CleanOrphanMedia extends Command
{
    protected $signature   = 'app:clean-orphan-media';
    protected $description = 'Delete S3 media objects that have no matching DB row (orphaned uploads)';

    public function handle(): void
    {
        $disk    = config('filesystems.default');
        $objects = Storage::disk($disk)->allFiles('media');
        $deleted = 0;

        $knownPaths = Message::whereNotNull('file_path')
            ->pluck('file_path')
            ->flip(); // make it a lookup map

        foreach ($objects as $path) {
            if (isset($knownPaths[$path])) {
                continue;
            }

            // Only delete orphans older than 24 hours to avoid racing fresh uploads
            $lastModified = Storage::disk($disk)->lastModified($path);
            if ($lastModified > now()->subHours(24)->timestamp) {
                continue;
            }

            Storage::disk($disk)->delete($path);
            $deleted++;
        }

        $this->info("Deleted {$deleted} orphaned S3 media objects.");
    }
}
