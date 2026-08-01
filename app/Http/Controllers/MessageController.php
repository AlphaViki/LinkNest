<?php

namespace App\Http\Controllers;

use App\Events\MessageDelivered;
use App\Events\MessageDeleted;
use App\Events\MessageRead;
use App\Events\MessageSent;
use App\Jobs\SendWebPushNotification;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class MessageController extends Controller
{
    public function index(Request $request, int $id)
    {
        $conv = Conversation::findOrFail($id);
        $me   = $request->user();

        if (!ConversationController::isParticipant($conv, $me->id)) {
            return $this->error('Not a participant.', 'UNAUTHORIZED', 403);
        }

        $query = $conv->messages()->withTrashed()
            ->with(['sender:id,name,avatar', 'reactions', 'replyTo']);

        if ($request->filled('after')) {
            // Reconnect catch-up — all messages newer than the cursor, ascending
            $msgs = $query->where('id', '>', (int) $request->after)
                ->orderBy('id')
                ->get();

            return $this->success($msgs->map(fn($m) => $this->formatMessage($m, $me->id)));
        }

        if ($request->filled('before')) {
            $msgs = $query->where('id', '<', (int) $request->before)
                ->orderBy('id', 'desc')
                ->limit(50)
                ->get()
                ->reverse()
                ->values();
        } else {
            $msgs = $query->orderBy('id', 'desc')
                ->limit(50)
                ->get()
                ->reverse()
                ->values();
        }

        $firstId  = $msgs->first()?->id;
        $hasMore  = $firstId && $conv->messages()->withTrashed()->where('id', '<', $firstId)->exists();

        return response()->json([
            'success' => true,
            'data'    => $msgs->map(fn($m) => $this->formatMessage($m, $me->id)),
            'meta'    => ['next_cursor' => $firstId, 'has_more' => $hasMore],
        ]);
    }

    public function store(Request $request, int $id)
    {
        $conv = Conversation::findOrFail($id);
        $me   = $request->user();

        if (!ConversationController::isParticipant($conv, $me->id)) {
            return $this->error('Not a participant.', 'UNAUTHORIZED', 403);
        }

        $request->validate([
            'type'        => 'required|in:text,image,video,file',
            'body'        => 'nullable|string|max:5000',
            'reply_to_id' => 'nullable|integer|exists:messages,id',
            'file_path'   => 'nullable|string|starts_with:media/',
            'file_name'   => 'nullable|string|max:255',
            'file_size'   => 'nullable|integer',
            'file_mime'   => 'nullable|string|max:127',
        ]);

        if ($request->type === 'text' && !$request->filled('body')) {
            return $this->error('Body is required for text messages.', 'VALIDATION_ERROR', 422);
        }
        if ($request->type !== 'text' && !$request->filled('file_path')) {
            return $this->error('file_path is required for media messages.', 'VALIDATION_ERROR', 422);
        }

        if ($request->filled('reply_to_id')) {
            $replyMsg = Message::withTrashed()->find($request->reply_to_id);
            if (!$replyMsg || $replyMsg->conversation_id !== $conv->id) {
                return $this->error('Reply target not in this conversation.', 'INVALID_REPLY', 422);
            }
        }

        $message = $conv->messages()->create([
            'sender_id'   => $me->id,
            'type'        => $request->type,
            'body'        => $request->body,
            'reply_to_id' => $request->reply_to_id,
            'file_path'   => $request->file_path,
            'file_name'   => $request->file_name,
            'file_size'   => $request->file_size,
            'file_mime'   => $request->file_mime,
        ]);

        $message->load(['sender:id,name,avatar', 'reactions', 'replyTo']);

        event(new MessageSent($message));

        // Push notification to recipient if they are offline
        $recipientId = $conv->user1_id === $me->id ? $conv->user2_id : $conv->user1_id;
        $recipient   = \App\Models\User::find($recipientId);
        if ($recipient && !$recipient->isOnline()) {
            $preview = match($request->type) {
                'image' => "{$me->name} sent you a photo",
                'video' => "{$me->name} sent you a video",
                'file'  => "{$me->name} sent you a file",
                default => mb_substr($request->body ?? '', 0, 80),
            };
            SendWebPushNotification::dispatch(
                $recipientId,
                $me->name,
                $preview,
                '/chat/' . $conv->id
            )->onQueue('notifications');
        }

        return $this->success($this->formatMessage($message, $me->id), 'Message sent.');
    }

    public function destroy(Request $request, int $id)
    {
        $message = Message::findOrFail($id);
        $me      = $request->user();

        if ($message->sender_id !== $me->id) {
            return $this->error('Not your message.', 'UNAUTHORIZED', 403);
        }

        if ($message->created_at->lt(now()->subMinutes(5))) {
            return $this->error('Message can no longer be deleted.', 'TOO_LATE', 422);
        }

        $message->delete();

        event(new MessageDeleted($message->id, $message->conversation_id, $message->deleted_at->toISOString()));

        return $this->success(null);
    }

    public function markRead(Request $request, int $id)
    {
        $conv = Conversation::findOrFail($id);
        $me   = $request->user();

        if (!ConversationController::isParticipant($conv, $me->id)) {
            return $this->error('Not a participant.', 'UNAUTHORIZED', 403);
        }

        $now = now();

        $unread = $conv->messages()
            ->where('sender_id', '!=', $me->id)
            ->whereNull('read_at')
            ->get();

        $ids = $unread->pluck('id');

        Message::whereIn('id', $ids)->update(['read_at' => $now]);

        // Set media_expires_at = read_at + 7 days for media messages being read for the first time
        Message::whereIn('id', $ids)
            ->whereNotNull('file_path')
            ->whereNull('media_expires_at')
            ->update(['media_expires_at' => $now->copy()->addDays(7)]);

        event(new MessageRead($conv->id, $me->id, $now));

        return $this->success(null, 'Marked as read.');
    }

    public function markDelivered(Request $request, int $id)
    {
        $message = Message::findOrFail($id);
        $me      = $request->user();
        $conv    = $message->conversation;

        // Only the recipient can mark delivered
        $recipientId = $conv->user1_id === $message->sender_id
            ? $conv->user2_id
            : $conv->user1_id;

        if ($recipientId !== $me->id) {
            return $this->error('Forbidden.', 'UNAUTHORIZED', 403);
        }

        if (!$message->delivered_at) {
            $message->update(['delivered_at' => now()]);
            event(new MessageDelivered($message));
        }

        return $this->success(null);
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    public static function formatMessage(Message $m, ?int $myId = null): array
    {
        $replyTo = null;
        if ($m->relationLoaded('replyTo') && $m->replyTo) {
            $r = $m->replyTo;
            $replyTo = [
                'id'         => $r->id,
                'type'       => $r->type,
                'body'       => $r->deleted_at ? null : $r->body,
                'sender_id'  => $r->sender_id,
                'is_deleted' => !is_null($r->deleted_at),
            ];
        }

        $reactions = [];
        if ($m->relationLoaded('reactions')) {
            $reactions = ReactionController::formatReactions($m->reactions, $myId ?? 0);
        }

        $fileUrl = null;
        if ($m->file_path && !$m->deleted_at) {
            try {
                $fileUrl = Storage::disk(config('filesystems.disk'))
                    ->temporaryUrl($m->file_path, now()->addHours(24));
            } catch (\Throwable) {
                $fileUrl = null;
            }
        }

        return [
            'id'               => $m->id,
            'conversation_id'  => $m->conversation_id,
            'sender_id'        => $m->sender_id,
            'type'             => $m->type,
            'body'             => $m->deleted_at ? null : $m->body,
            'is_deleted'       => !is_null($m->deleted_at),
            'reply_to_id'      => $m->reply_to_id,
            'reply_to'         => $replyTo,
            'file_url'         => $fileUrl,
            'file_name'        => $m->file_name,
            'file_size'        => $m->file_size,
            'file_mime'        => $m->file_mime,
            'media_expires_at' => $m->media_expires_at,
            'delivered_at'     => $m->delivered_at,
            'read_at'          => $m->read_at,
            'reactions'        => $reactions,
            'sender'           => $m->relationLoaded('sender') && $m->sender ? [
                'id'         => $m->sender->id,
                'name'       => $m->sender->name,
                'avatar_url' => $m->sender->avatar_url,
            ] : null,
            'created_at'       => $m->created_at,
        ];
    }
}
