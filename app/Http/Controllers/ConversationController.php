<?php

namespace App\Http\Controllers;

use App\Events\UserTyping;
use App\Models\Block;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Http\Request;

class ConversationController extends Controller
{
    public function index(Request $request)
    {
        $me = $request->user();

        $conversations = Conversation::where(function ($q) use ($me) {
            $q->where('user1_id', $me->id)->orWhere('user2_id', $me->id);
        })
            ->whereNull('disconnected_at')
            ->with(['user1', 'user2', 'latestMessage'])
            ->withCount(['messages as unread_count' => function ($q) use ($me) {
                $q->where('sender_id', '!=', $me->id)->whereNull('read_at');
            }])
            ->get()
            ->map(fn($c) => $this->formatConversation($c, $me->id))
            ->sortByDesc(fn($c) => $c['latest_message']['created_at'] ?? $c['created_at'])
            ->values();

        return $this->success($conversations);
    }

    public function show(Request $request, int $id)
    {
        $conv = Conversation::with(['user1', 'user2'])->findOrFail($id);
        $me   = $request->user();

        if (!$this->isParticipant($conv, $me->id)) {
            return $this->error('Not a participant.', 'UNAUTHORIZED', 403);
        }

        return $this->success($this->formatConversation($conv, $me->id));
    }

    public function typing(Request $request, int $id)
    {
        $conv = Conversation::findOrFail($id);
        $me   = $request->user();

        if (!$this->isParticipant($conv, $me->id)) {
            return $this->error('Not a participant.', 'UNAUTHORIZED', 403);
        }

        $this->dispatchRealtime(new UserTyping($me->id, $id));

        return $this->success(null);
    }

    public function disconnect(Request $request, int $id)
    {
        $conv = Conversation::findOrFail($id);
        $me   = $request->user();

        if (!$this->isParticipant($conv, $me->id)) {
            return $this->error('Not a participant.', 'UNAUTHORIZED', 403);
        }

        $conv->update(['disconnected_at' => now()]);

        return $this->success(null);
    }

    public function block(Request $request, int $id)
    {
        $conv = Conversation::findOrFail($id);
        $me   = $request->user();

        if (!$this->isParticipant($conv, $me->id)) {
            return $this->error('Not a participant.', 'UNAUTHORIZED', 403);
        }

        $otherId = $conv->user1_id === $me->id ? $conv->user2_id : $conv->user1_id;

        Block::firstOrCreate(['blocker_id' => $me->id, 'blocked_id' => $otherId]);
        $conv->update(['disconnected_at' => now()]);

        return $this->success(null);
    }

    public function unblock(Request $request, int $id)
    {
        $conv = Conversation::findOrFail($id);
        $me   = $request->user();

        if (!$this->isParticipant($conv, $me->id)) {
            return $this->error('Not a participant.', 'UNAUTHORIZED', 403);
        }

        $otherId = $conv->user1_id === $me->id ? $conv->user2_id : $conv->user1_id;

        Block::where('blocker_id', $me->id)->where('blocked_id', $otherId)->delete();

        // block() closes the conversation alongside creating the Block row, so
        // unblocking has to reopen it — otherwise the thread stays CONV_CLOSED
        // and disappears from both sidebars permanently, with no way back.
        // Only reopen once nobody is blocking: if the other side still has a
        // block on us, the conversation must stay closed.
        $stillBlocked = Block::where('blocker_id', $otherId)->where('blocked_id', $me->id)->exists();

        if (!$stillBlocked && $conv->disconnected_at) {
            $conv->update(['disconnected_at' => null]);
        }

        return $this->success(null);
    }

    public function isBlocked(Request $request, int $id)
    {
        $conv = Conversation::findOrFail($id);
        $me   = $request->user();

        if (!$this->isParticipant($conv, $me->id)) {
            return $this->error('Not a participant.', 'UNAUTHORIZED', 403);
        }

        $otherId  = $conv->user1_id === $me->id ? $conv->user2_id : $conv->user1_id;
        $iBlocked = Block::where('blocker_id', $me->id)->where('blocked_id', $otherId)->exists();
        $theyBlocked = Block::where('blocker_id', $otherId)->where('blocked_id', $me->id)->exists();

        return $this->success([
            'i_blocked'    => $iBlocked,
            'they_blocked' => $theyBlocked,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate(['user_id' => 'required|integer|exists:users,id']);

        $conv = Conversation::between($request->user()->id, $request->user_id, 'admin');

        return $this->success($this->formatConversation($conv->load(['user1', 'user2']), $request->user()->id));
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    public static function isParticipant(Conversation $conv, int $userId): bool
    {
        return $conv->user1_id === $userId || $conv->user2_id === $userId;
    }

    private function formatConversation(Conversation $conv, int $meId): array
    {
        $other = $conv->user1_id === $meId ? $conv->user2 : $conv->user1;

        // Prefer eager-loaded data (list view); fall back to a query for single
        // conversation calls (show/store) that don't preload these.
        $latest = $conv->relationLoaded('latestMessage')
            ? $conv->latestMessage
            : $conv->messages()->withTrashed()->latest('id')->first();

        $unread = $conv->unread_count
            ?? $conv->messages()->where('sender_id', '!=', $meId)->whereNull('read_at')->count();

        return [
            'id'             => $conv->id,
            'origin'         => $conv->origin,
            'other_user'     => $this->formatUser($other),
            'latest_message' => $latest ? $this->formatLatestMessage($latest) : null,
            'unread_count'   => $unread,
            'created_at'     => $conv->created_at,
        ];
    }

    private function formatUser(User $user): array
    {
        return [
            'id'           => $user->id,
            'name'         => $user->name,
            'avatar_url'   => $user->avatar_url,
            'last_seen_at' => $user->last_seen_at,
            'is_online'    => $user->is_online,
            'status'       => $user->status,
        ];
    }

    private function formatLatestMessage($msg): array
    {
        return [
            'id'         => $msg->id,
            'type'       => $msg->type,
            'body'       => $msg->deleted_at ? null : $msg->body,
            'is_deleted' => !is_null($msg->deleted_at),
            'sender_id'  => $msg->sender_id,
            'created_at' => $msg->created_at,
        ];
    }
}
