<?php

namespace App\Http\Controllers;

use App\Events\ConversationStarted;
use App\Jobs\SendWebPushNotification;
use App\Mail\SendApprovalEmail;
use App\Mail\SendRejectionEmail;
use App\Models\Conversation;
use App\Models\Invite;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use App\Http\Controllers\MessageController;

class AdminController extends Controller
{
    public function pending()
    {
        $users = User::where('status', User::STATUS_PENDING)
            ->with('usedInvite.inviter')
            ->latest()
            ->get()
            ->map(fn($u) => [
                'id'         => $u->id,
                'name'       => $u->name,
                'email'      => $u->email,
                'avatar_url' => $u->avatar_url,
                'created_at' => $u->created_at,
                'inviter'    => $u->usedInvite?->inviter ? [
                    'name'  => $u->usedInvite->inviter->name,
                    'email' => $u->usedInvite->inviter->email,
                ] : null,
            ]);

        return $this->success($users);
    }

    public function approve(int $id)
    {
        $user = User::where('status', User::STATUS_PENDING)->findOrFail($id);
        $user->update(['status' => User::STATUS_ACTIVE]);

        Mail::to($user->email)->queue((new SendApprovalEmail($user))->onQueue('emails'));

        $app = config('app.name');
        SendWebPushNotification::dispatch(
            $user->id,
            $app,
            "Your {$app} account is approved!",
            '/chat'
        )->onQueue('notifications');

        // Auto-connect: create conversation between inviter and new user
        $invite = Invite::where('email', $user->email)->where('status', 'used')->latest()->first();

        if ($invite?->inviter) {
            $inviter      = $invite->inviter;
            $conversation = Conversation::between($inviter->id, $user->id, 'invite');

            $this->dispatchRealtime(new ConversationStarted($conversation, $user, $inviter->id, 'invite'));
            $this->dispatchRealtime(new ConversationStarted($conversation, $inviter, $user->id, 'invite'));
        }

        return $this->success(null, 'User approved.');
    }

    public function reject(int $id)
    {
        $user = User::where('status', User::STATUS_PENDING)->findOrFail($id);
        $user->update(['status' => User::STATUS_REJECTED]);
        $user->tokens()->delete();

        Mail::to($user->email)->queue((new SendRejectionEmail($user))->onQueue('emails'));

        $app = config('app.name');
        SendWebPushNotification::dispatch(
            $user->id,
            $app,
            "Your {$app} account was not approved.",
            '/'
        )->onQueue('notifications');

        return $this->success(null, 'User rejected.');
    }

    public function users()
    {
        $users = User::where('role', 'chat_user')
            ->orderBy('status')
            ->orderBy('name')
            ->get()
            ->map(fn($u) => [
                'id'           => $u->id,
                'name'         => $u->name,
                'email'        => $u->email,
                'status'       => $u->status,
                'role'         => $u->role,
                'avatar_url'   => $u->avatar_url,
                'last_seen_at' => $u->last_seen_at,
                'created_at'   => $u->created_at,
            ]);

        return $this->success($users);
    }

    public function deactivate(int $id)
    {
        $user = User::where('role', 'chat_user')->findOrFail($id);
        $user->update(['status' => User::STATUS_DEACTIVATED]);
        $user->tokens()->delete();

        return $this->success(null, 'User deactivated.');
    }

    public function activate(int $id)
    {
        $user = User::where('role', 'chat_user')->findOrFail($id);
        $user->update(['status' => User::STATUS_ACTIVE]);

        return $this->success(null, 'User activated.');
    }

    public function adminConversations(Request $request)
    {
        $page     = max(1, (int) $request->query('page', 1));
        $perPage  = 25;

        $total = Conversation::count();

        $conversations = Conversation::with(['user1:id,name,avatar', 'user2:id,name,avatar', 'latestMessage'])
            ->latest()
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get()
            ->map(function ($conv) {
                $latest     = $conv->latestMessage;
                $latestBody = null;
                if ($latest) {
                    $latestBody = $latest->deleted_at ? null : $latest->body;
                }
                return [
                    'id'             => $conv->id,
                    'origin'         => $conv->origin,
                    'user1'          => ['id' => $conv->user1->id, 'name' => $conv->user1->name, 'avatar_url' => $conv->user1->avatar_url],
                    'user2'          => ['id' => $conv->user2->id, 'name' => $conv->user2->name, 'avatar_url' => $conv->user2->avatar_url],
                    'latest_message' => $latest ? ['body' => $latestBody, 'created_at' => $latest->created_at] : null,
                    'created_at'     => $conv->created_at,
                ];
            });

        return response()->json([
            'success' => true,
            'data'    => $conversations,
            'meta'    => ['total' => $total, 'page' => $page, 'per_page' => $perPage, 'last_page' => (int) ceil($total / $perPage)],
        ]);
    }

    public function adminMessages(Request $request, int $id)
    {
        $conv  = Conversation::findOrFail($id);
        $query = $conv->messages()->withTrashed()->with('sender:id,name,avatar');

        if ($request->filled('before')) {
            $msgs = $query->where('id', '<', (int) $request->before)->orderBy('id', 'desc')->limit(50)->get()->reverse()->values();
        } else {
            $msgs = $query->orderBy('id', 'desc')->limit(50)->get()->reverse()->values();
        }

        $firstId = $msgs->first()?->id;
        $hasMore = $firstId && $conv->messages()->withTrashed()->where('id', '<', $firstId)->exists();

        return response()->json([
            'success' => true,
            'data'    => $msgs->map(fn($m) => MessageController::formatMessage($m)),
            'meta'    => ['next_cursor' => $firstId, 'has_more' => $hasMore],
        ]);
    }

    public function invites()
    {
        $invites = Invite::with('inviter:id,name,email')
            ->latest()
            ->get()
            ->map(fn($i) => [
                'id'         => $i->id,
                'email'      => $i->email,
                'status'     => $i->status,
                'expires_at' => $i->expires_at,
                'created_at' => $i->created_at,
                'inviter'    => $i->inviter ? [
                    'name'  => $i->inviter->name,
                    'email' => $i->inviter->email,
                ] : null,
            ]);

        return $this->success($invites);
    }
}
