<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Support\Facades\Storage;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    public const STATUS_INVITED = 0;
    public const STATUS_PENDING = 1;
    public const STATUS_ACTIVE = 2;
    public const STATUS_DEACTIVATED = 3;
    public const STATUS_REJECTED = 4;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'status',
        'avatar',
        'last_seen_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $appends = [
        'avatar_url',
        'is_online',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'last_seen_at' => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isOnline(): bool
    {
        return $this->last_seen_at && $this->last_seen_at->gt(now()->subMinutes(2));
    }

    public function getAvatarUrlAttribute(): string
    {
        if ($this->avatar) {
            $disk = Storage::disk(config('filesystems.default'));
            try {
                // Signed URL valid for 1 hour (S3). Falls back to a plain URL on
                // drivers (e.g. local) that don't support temporary URLs.
                return $disk->temporaryUrl($this->avatar, now()->addHour());
            } catch (\Throwable) {
                return $disk->url($this->avatar);
            }
        }

        return 'https://ui-avatars.com/api/?name=' . urlencode($this->name) . '&color=7F9CF5&background=EBF4FF';
    }

    public function getIsOnlineAttribute(): bool
    {
        return $this->isOnline();
    }

    // Relationships
    public function usedInvite()
    {
        return $this->hasOne(Invite::class, 'email', 'email')->where('status', 'used');
    }

    public function otps()
    {
        return $this->hasMany(Otp::class);
    }

    public function deviceTrusts()
    {
        return $this->hasMany(DeviceTrust::class);
    }

    public function sentInvites()
    {
        return $this->hasMany(Invite::class, 'inviter_id');
    }

    public function sentChatRequests()
    {
        return $this->hasMany(ChatRequest::class, 'sender_id');
    }

    public function receivedChatRequests()
    {
        return $this->hasMany(ChatRequest::class, 'receiver_id');
    }

    public function messages()
    {
        return $this->hasMany(Message::class, 'sender_id');
    }

    public function reactions()
    {
        return $this->hasMany(Reaction::class);
    }

    public function blocks()
    {
        return $this->hasMany(Block::class, 'blocker_id');
    }

    public function pushSubscriptions()
    {
        return $this->hasMany(PushSubscription::class);
    }
}
