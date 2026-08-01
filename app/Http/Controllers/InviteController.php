<?php

namespace App\Http\Controllers;

use App\Models\Invite;
use App\Models\User;
use App\Mail\SendInviteEmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class InviteController extends Controller
{
    public function store(Request $request)
    {
        $request->validate(['email' => 'required|email']);

        $email = strtolower($request->email);

        if (User::where('email', $email)->exists()) {
            return $this->error('This email address is already registered.', 'EMAIL_REGISTERED', 422);
        }

        // Cancel any existing pending invite from this inviter to the same address
        Invite::where('inviter_id', $request->user()->id)
            ->where('email', $email)
            ->where('status', 'pending')
            ->update(['status' => 'expired']);

        $invite = Invite::create([
            'inviter_id' => $request->user()->id,
            'email'      => $email,
            'token'      => Str::random(64),
            'expires_at' => now()->addHours(48),
            'status'     => 'pending',
        ]);

        Mail::to($email)->send(new SendInviteEmail($invite));

        $inviteUrl = env('APP_FRONTEND_URL', 'http://localhost:5173') . '/register?token=' . $invite->token;

        return $this->success([
            'invite'     => $invite,
            'invite_url' => app()->isLocal() ? $inviteUrl : null,
        ], 'Invite sent successfully.');
    }

    public function index(Request $request)
    {
        $invites = Invite::where('inviter_id', $request->user()->id)
            ->latest()
            ->get(['id', 'email', 'status', 'expires_at', 'created_at']);

        return $this->success($invites);
    }

    public function destroy(Request $request, int $id)
    {
        $invite = Invite::where('inviter_id', $request->user()->id)
            ->where('id', $id)
            ->firstOrFail();

        $invite->update(['status' => 'expired']);

        return $this->success(null, 'Invite cancelled.');
    }

    public function validateToken(string $token)
    {
        $invite = Invite::where('token', $token)
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->with('inviter:id,name')
            ->first();

        if (!$invite) {
            return $this->error('This invite link is invalid or has expired.', 'INVITE_INVALID', 404);
        }

        return $this->success([
            'email'        => $invite->email,
            'inviter_name' => $invite->inviter->name,
            'expires_at'   => $invite->expires_at,
        ]);
    }
}
