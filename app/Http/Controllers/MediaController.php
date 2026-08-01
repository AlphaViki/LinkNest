<?php

namespace App\Http\Controllers;

use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MediaController extends Controller
{
    private const ALLOWED_TYPES = ['image', 'video', 'file'];

    private const ALLOWED_MIMES = [
        'image' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
        'video' => ['video/mp4', 'video/webm', 'video/quicktime'],
        'file'  => [
            'application/pdf',
            'application/msword',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/vnd.ms-powerpoint',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'text/plain',
            'text/csv',
            'application/zip',
            'application/x-rar-compressed',
        ],
    ];

    private const BLOCKED_MIMES = [
        'application/x-php', 'application/x-sh', 'application/x-executable',
        'text/html', 'application/javascript', 'application/x-python',
        'application/x-perl', 'application/x-ruby',
    ];

    public function upload(Request $request)
    {
        $request->validate([
            'file' => 'required|file|max:20480',
            'type' => 'required|in:image,video,file',
        ]);

        $file     = $request->file('file');
        $type     = $request->type;
        $realMime = $this->detectMime($file->getRealPath());

        if (in_array($realMime, self::BLOCKED_MIMES)) {
            return $this->error('This file type is not allowed.', 'MIME_BLOCKED', 422);
        }

        if (!in_array($realMime, self::ALLOWED_MIMES[$type])) {
            return $this->error("File type not allowed for {$type}.", 'MIME_MISMATCH', 422);
        }

        $ext      = strtolower($file->getClientOriginalExtension()) ?: 'bin';
        $uuid     = Str::uuid();
        $year     = now()->format('Y');
        $month    = now()->format('m');
        $folder   = match($type) { 'image' => 'images', 'video' => 'videos', default => 'files' };
        $path     = "media/{$folder}/{$year}/{$month}/{$uuid}.{$ext}";

        try {
            Storage::disk(config('filesystems.disk'))->put($path, file_get_contents($file->getRealPath()));
        } catch (\Throwable) {
            return $this->error('Upload failed. Please try again.', 'UPLOAD_FAILED', 500);
        }

        $fileUrl = Storage::disk(config('filesystems.disk'))->temporaryUrl($path, now()->addHours(24));

        return $this->success([
            'file_path' => $path,
            'file_name' => $file->getClientOriginalName(),
            'file_size' => $file->getSize(),
            'file_mime' => $realMime,
            'file_url'  => $fileUrl,
        ]);
    }

    public function download(Request $request, int $messageId)
    {
        $message = Message::findOrFail($messageId);
        $me      = $request->user();
        $conv    = $message->conversation;

        if (!ConversationController::isParticipant($conv, $me->id)) {
            return $this->error('Not a participant.', 'UNAUTHORIZED', 403);
        }

        if (!$message->file_path) {
            return $this->error('This media has expired.', 'MEDIA_EXPIRED', 410);
        }

        $disk        = config('filesystems.disk');
        $disposition = 'attachment; filename="' . addslashes($message->file_name ?? 'download') . '"';

        $downloadUrl = Storage::disk($disk)->temporaryUrl(
            $message->file_path,
            now()->addMinutes(5),
            ['ResponseContentDisposition' => $disposition]
        );

        return $this->success(['download_url' => $downloadUrl]);
    }

    private function detectMime(string $path): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        return $finfo->file($path) ?: 'application/octet-stream';
    }
}
