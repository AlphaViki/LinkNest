<?php

namespace App\Http\Controllers;

use App\Mail\PasswordChangedMail;
use App\Models\Block;
use App\Models\Conversation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProfileController extends Controller
{
    public function show(Request $request)
    {
        return $this->success($this->formatProfile($request->user()));
    }

    public function update(Request $request)
    {
        $request->validate(['name' => 'required|string|min:2|max:100']);

        $user = $request->user();
        $user->update(['name' => $request->name]);

        return $this->success($this->formatProfile($user));
    }

    public function uploadAvatar(Request $request)
    {
        $request->validate([
            'avatar' => 'required|file|mimes:jpeg,png,webp|max:2048',
        ]);

        $user = $request->user();
        $file = $request->file('avatar');

        if ($user->avatar) {
            Storage::disk(config('filesystems.default'))->delete($user->avatar);
        }

        $ext  = strtolower($file->getClientOriginalExtension());
        $path = $file->storeAs('avatars', Str::uuid() . '.' . $ext, config('filesystems.default'));

        $user->update(['avatar' => $path]);

        return $this->success(['avatar_url' => $user->fresh()->avatar_url]);
    }

    public function deleteAvatar(Request $request)
    {
        $user = $request->user();

        if ($user->avatar) {
            Storage::disk(config('filesystems.default'))->delete($user->avatar);
            $user->update(['avatar' => null]);
        }

        return $this->success(['avatar_url' => $user->fresh()->avatar_url]);
    }

    public function changePassword(Request $request)
    {
        $request->validate([
            'current_password'      => 'required|string',
            'password'              => 'required|string|min:8|confirmed',
            'password_confirmation' => 'required|string',
        ]);

        $user = $request->user();

        if (!Hash::check($request->current_password, $user->password)) {
            return $this->error('Current password is incorrect.', 'WRONG_PASSWORD', 422);
        }

        $user->update(['password' => $request->password]);

        $currentTokenId = $user->currentAccessToken()->id;
        $user->tokens()->where('id', '!=', $currentTokenId)->delete();

        Mail::to($user->email)->queue((new PasswordChangedMail($user))->onQueue('emails'));

        return $this->success(null, 'Password updated. Other devices have been logged out.');
    }

    public function blockedUsers(Request $request)
    {
        $me = $request->user();

        $blocked = Block::where('blocker_id', $me->id)
            ->with('blocked:id,name,avatar')
            ->get()
            ->map(fn($b) => [
                'id'            => $b->blocked->id,
                'name'          => $b->blocked->name,
                'avatar_url'    => $b->blocked->avatar_url,
                'blocked_since' => $b->created_at,
            ]);

        return $this->success($blocked);
    }

    public function unblockUser(Request $request, int $userId)
    {
        $me = $request->user();

        Block::where('blocker_id', $me->id)
            ->where('blocked_id', $userId)
            ->delete();

        // Blocking closes the conversation (see ConversationController::block),
        // so unblocking from the profile screen has to reopen it too — otherwise
        // the thread stays CONV_CLOSED and hidden from both sidebars for good.
        // Only reopen when neither side is blocking any more.
        $stillBlocked = Block::where('blocker_id', $userId)
            ->where('blocked_id', $me->id)
            ->exists();

        if (!$stillBlocked) {
            Conversation::where(function ($q) use ($me, $userId) {
                $q->where('user1_id', $me->id)->where('user2_id', $userId);
            })->orWhere(function ($q) use ($me, $userId) {
                $q->where('user1_id', $userId)->where('user2_id', $me->id);
            })->whereNotNull('disconnected_at')->update(['disconnected_at' => null]);
        }

        return $this->success(null);
    }

    private function formatProfile($user): array
    {
        return [
            'id'         => $user->id,
            'name'       => $user->name,
            'email'      => $user->email,
            'avatar_url' => $user->avatar_url,
            'role'       => $user->role,
            'status'     => $user->status,
            'created_at' => $user->created_at,
        ];
    }
}
