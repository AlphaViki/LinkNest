<?php

namespace App\Http\Controllers;

use App\Events\ReactionUpdated;
use App\Models\Message;
use App\Models\Reaction;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class ReactionController extends Controller
{
    private const ALLOWED_EMOJIS = ['👍', '❤️', '😂', '😮', '😢', '🔥'];

    public function store(Request $request, int $messageId)
    {
        $request->validate([
            'emoji' => ['required', 'string', 'in:' . implode(',', self::ALLOWED_EMOJIS)],
        ]);

        $message = Message::withTrashed()->findOrFail($messageId);
        $me      = $request->user();
        $conv    = $message->conversation;

        if (!ConversationController::isParticipant($conv, $me->id)) {
            return $this->error('Not a participant.', 'UNAUTHORIZED', 403);
        }

        if ($message->deleted_at) {
            return $this->error('Cannot react to a deleted message.', 'MESSAGE_DELETED', 422);
        }

        if ($conv->disconnected_at) {
            return $this->error('This conversation is closed.', 'CONV_CLOSED', 422);
        }

        Reaction::firstOrCreate([
            'message_id' => $message->id,
            'user_id'    => $me->id,
            'emoji'      => $request->emoji,
        ]);

        $reactions = self::formatReactions($message->fresh()->reactions()->get(), $me->id);

        $this->dispatchRealtime(new ReactionUpdated($message->id, $conv->id, $reactions));

        return $this->success($reactions);
    }

    public function destroy(Request $request, int $messageId, string $emoji)
    {
        $message = Message::withTrashed()->findOrFail($messageId);
        $me      = $request->user();
        $conv    = $message->conversation;

        if (!ConversationController::isParticipant($conv, $me->id)) {
            return $this->error('Not a participant.', 'UNAUTHORIZED', 403);
        }

        Reaction::where('message_id', $message->id)
            ->where('user_id', $me->id)
            ->where('emoji', $emoji)
            ->delete();

        $reactions = self::formatReactions($message->fresh()->reactions()->get(), $me->id);

        $this->dispatchRealtime(new ReactionUpdated($message->id, $conv->id, $reactions));

        return $this->success($reactions);
    }

    public static function formatReactions(Collection $reactions, int $myId): array
    {
        return $reactions->groupBy('emoji')->map(function ($group, $emoji) use ($myId) {
            $userIds = $group->pluck('user_id')->toArray();
            return [
                'emoji'         => $emoji,
                'count'         => $group->count(),
                'reacted_by_me' => in_array($myId, $userIds),
                'user_ids'      => $userIds,
            ];
        })->values()->toArray();
    }
}
