<?php

use Illuminate\Support\Facades\Broadcast;

// Global presence channel — all active users
Broadcast::channel('presence-online', function ($user) {
    if ($user->isActive()) {
        return ['id' => $user->id, 'name' => $user->name, 'avatar_url' => $user->avatar_url];
    }
    return false;
});

// Admin receives new pending user notifications
Broadcast::channel('admin.notifications', function ($user) {
    return $user->isAdmin();
});

// Per-user private channel for chat request and conversation events
Broadcast::channel('presence.{userId}', function ($user, $userId) {
    return $user->id === (int) $userId;
});

// Per-conversation channel — only verified participants can subscribe
Broadcast::channel('conversation.{conversationId}', function ($user, $conversationId) {
    $conv = \App\Models\Conversation::find($conversationId);
    return $conv
        && ($conv->user1_id === $user->id || $conv->user2_id === $user->id)
        && is_null($conv->disconnected_at);
});
