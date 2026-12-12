<?php

namespace App\Http\Controllers;

use App\Events\ChatRequestAccepted;
use App\Events\ChatRequestReceived;
use App\Events\ConversationStarted;
use App\Jobs\SendWebPushNotification;
use App\Models\Block;
use App\Models\ChatRequest;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class ChatRequestController extends Controller
{
    public function availableUsers(Request $request)
    {
        $me = $request->user();

        // IDs of users already in a conversation with me
        $connectedIds = Conversation::where('user1_id', $me->id)
            ->orWhere('user2_id', $me->id)
            ->get(['user1_id', 'user2_id'])
            ->flatMap(fn($c) => [$c->user1_id, $c->user2_id])
            ->filter(fn($id) => $id !== $me->id);

        // IDs of users I have a pending outgoing request to
        $pendingIds = ChatRequest::where('sender_id', $me->id)
            ->where('status', 0)
            ->pluck('receiver_id');

        // IDs of users in 7-day cooling period (rejected my request recently)
        $coolingIds = ChatRequest::where('sender_id', $me->id)
            ->where('status', 2)
            ->where('responded_at', '>', now()->subDays(7))
            ->pluck('receiver_id');

        // IDs blocked by me or who blocked me
        $blockedByMe  = Block::where('blocker_id', $me->id)->pluck('blocked_id');
        $blockedMe    = Block::where('blocked_id', $me->id)->pluck('blocker_id');

        $excludeIds = collect([$me->id])
            ->merge($connectedIds)
            ->merge($pendingIds)
            ->merge($coolingIds)
            ->merge($blockedByMe)
            ->merge($blockedMe)
            ->unique();

        // Any active user is discoverable (admins included) — self is already in
        // $excludeIds, along with connected/pending/cooling/blocked users.
        $users = User::where('status', User::STATUS_ACTIVE)
            ->whereNotIn('id', $excludeIds)
            ->get()
            ->map(fn($u) => [
                'id'         => $u->id,
                'name'       => $u->name,
                'avatar_url' => $u->avatar_url,
            ]);

        return $this->success($users);
    }

    public function incoming(Request $request)
    {
        $requests = ChatRequest::where('receiver_id', $request->user()->id)
            ->where('status', 0)
            ->with('sender:id,name,avatar')
            ->latest()
            ->get()
            ->map(fn($r) => $this->formatRequest($r, 'sender'));

        return $this->success($requests);
    }

    public function outgoing(Request $request)
    {
        $requests = ChatRequest::where('sender_id', $request->user()->id)
            ->with('receiver:id,name,avatar')
            ->latest()
            ->get()
            ->map(fn($r) => $this->formatRequest($r, 'receiver'));

        return $this->success($requests);
    }

    public function store(Request $request)
    {
        $request->validate(['receiver_id' => 'required|integer|exists:users,id']);

        $me         = $request->user();
        $receiverId = $request->receiver_id;

        if ($receiverId === $me->id) {
            return $this->error('Cannot send a request to yourself.', 'INVALID_REQUEST', 422);
        }

        $blocked = Block::where(function ($q) use ($me, $receiverId) {
            $q->where('blocker_id', $receiverId)->where('blocked_id', $me->id);
        })->orWhere(function ($q) use ($me, $receiverId) {
            $q->where('blocker_id', $me->id)->where('blocked_id', $receiverId);
        })->exists();

        if ($blocked) {
            return $this->error('Cannot send a request to this user.', 'BLOCKED', 422);
        }

        // Already connected — a request would be meaningless and would put a
        // duplicate entry in the receiver's list. availableUsers() already hides
        // these people; enforce the same rule on the write path.
        $alreadyConnected = Conversation::where(function ($q) use ($me, $receiverId) {
            $q->where('user1_id', $me->id)->where('user2_id', $receiverId);
        })->orWhere(function ($q) use ($me, $receiverId) {
            $q->where('user1_id', $receiverId)->where('user2_id', $me->id);
        })->exists();

        if ($alreadyConnected) {
            return $this->error('You are already connected with this user.', 'ALREADY_CONNECTED', 422);
        }

        // Check for mutual pending request — auto-accept both
        $reverse = ChatRequest::where('sender_id', $receiverId)
            ->where('receiver_id', $me->id)
            ->where('status', 0)
            ->first();

        if ($reverse) {
            $reverse->update(['status' => 1, 'responded_at' => now()]);
            $conversation = Conversation::between($me->id, $receiverId, 'request');

            $this->dispatchRealtime(new ConversationStarted($conversation, $me, $receiverId, 'request'));
            $this->dispatchRealtime(new ConversationStarted($conversation, User::find($receiverId), $me->id, 'request'));

            return $this->success(['auto_accepted' => true, 'conversation_id' => $conversation->id]);
        }

        // Re-sending while a request is still pending would stack duplicate rows
        // in the receiver's list and fire another broadcast + push notification
        // each time. Return the existing request instead of creating a second one.
        $existing = ChatRequest::where('sender_id', $me->id)
            ->where('receiver_id', $receiverId)
            ->where('status', 0)
            ->first();

        if ($existing) {
            return $this->error('You already have a pending request to this user.', 'REQUEST_PENDING', 422);
        }

        $chatRequest = ChatRequest::create([
            'sender_id'   => $me->id,
            'receiver_id' => $receiverId,
            'status'      => 0,
            'expires_at'  => now()->addDays(30),
        ]);

        $chatRequest->load('sender:id,name,avatar');
        $this->dispatchRealtime(new ChatRequestReceived($chatRequest));

        $receiver = User::find($receiverId);
        if ($receiver && !$receiver->isOnline()) {
            SendWebPushNotification::dispatch(
                $receiverId,
                $me->name,
                "{$me->name} wants to chat with you",
                '/chat'
            )->onQueue('notifications');
        }

        return $this->success(['request' => $this->formatRequest($chatRequest, 'sender')]);
    }

    public function accept(Request $request, int $id)
    {
        $chatRequest = ChatRequest::where('receiver_id', $request->user()->id)
            ->where('status', 0)
            ->findOrFail($id);

        $chatRequest->update(['status' => 1, 'responded_at' => now()]);

        $chatRequest->load(['sender:id,name,avatar', 'receiver:id,name,avatar']);
        $conversation = Conversation::between($chatRequest->sender_id, $chatRequest->receiver_id, 'request');

        $this->dispatchRealtime(new ChatRequestAccepted($chatRequest, $conversation));
        $this->dispatchRealtime(new ConversationStarted($conversation, $chatRequest->receiver, $chatRequest->sender_id, 'request'));
        $this->dispatchRealtime(new ConversationStarted($conversation, $chatRequest->sender, $chatRequest->receiver_id, 'request'));

        $sender = $chatRequest->sender;
        if ($sender && !$sender->isOnline()) {
            SendWebPushNotification::dispatch(
                $sender->id,
                $chatRequest->receiver->name,
                "{$chatRequest->receiver->name} accepted your chat request",
                '/chat/' . $conversation->id
            )->onQueue('notifications');
        }

        return $this->success(['conversation_id' => $conversation->id]);
    }

    public function reject(Request $request, int $id)
    {
        $chatRequest = ChatRequest::where('receiver_id', $request->user()->id)
            ->where('status', 0)
            ->findOrFail($id);

        $chatRequest->update(['status' => 2, 'responded_at' => now()]);

        return $this->success(null);
    }

    private function formatRequest(ChatRequest $r, string $relation): array
    {
        $user = $r->$relation;
        return [
            'id'         => $r->id,
            'status'     => $r->status,
            'expires_at' => $r->expires_at,
            'created_at' => $r->created_at,
            'user'       => $user ? [
                'id'         => $user->id,
                'name'       => $user->name,
                'avatar_url' => $user->avatar_url,
            ] : null,
        ];
    }
}
