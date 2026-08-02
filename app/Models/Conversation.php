<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;

class Conversation extends Model
{
    use HasFactory;

    protected $fillable = [
        'user1_id',
        'user2_id',
        'origin',
        'disconnected_at',
    ];

    protected function casts(): array
    {
        return [
            'disconnected_at' => 'datetime',
        ];
    }

    public function user1()
    {
        return $this->belongsTo(User::class, 'user1_id');
    }

    public function user2()
    {
        return $this->belongsTo(User::class, 'user2_id');
    }

    public function messages()
    {
        return $this->hasMany(Message::class);
    }

    /**
     * Newest message (including soft-deleted tombstones) — eager-loadable to
     * avoid an N+1 when listing conversations.
     */
    public function latestMessage()
    {
        return $this->hasOne(Message::class)->withTrashed()->latestOfMany('id');
    }

    public static function between(int $a, int $b, string $origin = 'request'): self
    {
        [$user1, $user2] = $a < $b ? [$a, $b] : [$b, $a];
        try {
            return static::firstOrCreate(
                ['user1_id' => $user1, 'user2_id' => $user2],
                ['origin' => $origin]
            );
        } catch (UniqueConstraintViolationException $e) {
            // Concurrent request already created the row — fetch and return it
            return static::where('user1_id', $user1)
                ->where('user2_id', $user2)
                ->firstOrFail();
        }
    }
}
