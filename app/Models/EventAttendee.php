<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class EventAttendee extends Model
{
    use HasFactory, HasUuids;

    protected $guarded = [];

    protected $casts = [
        'confirmation_sent_at' => 'datetime',
        'reminder_3d_sent_at' => 'datetime',
        'reminder_24h_sent_at' => 'datetime',
    ];

    public function newUniqueId(): string
    {
        return (string) Str::uuid();
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
