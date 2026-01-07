<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PixelStreamingInstance extends Model
{
    protected $fillable = [
        'user_id',
        'signaling_port',
        'streamer_port',
        'signaling_pid',
        'ue_pid',
        'status',
        'last_activity',
    ];

    protected $casts = [
        'last_activity' => 'datetime',
    ];

    /**
     * Get the user that owns the instance.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Check if the instance is active.
     */
    public function isActive(): bool
    {
        return in_array($this->status, ['starting', 'running']);
    }

    /**
     * Update the last activity timestamp.
     */
    public function updateActivity(): void
    {
        $this->update(['last_activity' => now()]);
    }

    /**
     * Get the streaming URL for this instance.
     */
    public function getStreamingUrl(): string
    {
        // Return Laravel proxy URL instead of direct signaling server
        return route('stream.player', ['port' => $this->signaling_port]);
    }
}
