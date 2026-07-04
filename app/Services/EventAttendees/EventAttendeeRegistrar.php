<?php

namespace App\Services\EventAttendees;

use App\Mail\EventAttendeeConfirmation;
use App\Models\Event;
use App\Models\EventAttendee;
use Illuminate\Support\Facades\Mail;

class EventAttendeeRegistrar
{
    /**
     * @return array{attendee: EventAttendee, created: bool}
     */
    public function register(Event $event, string $name, string $email): array
    {
        $attendee = EventAttendee::query()->firstOrCreate(
            [
                'event_id' => $event->id,
                'email' => mb_strtolower($email),
            ],
            [
                'name' => $name,
            ],
        );

        if (! $attendee->wasRecentlyCreated) {
            return ['attendee' => $attendee, 'created' => false];
        }

        Mail::to($attendee->email)->queue(new EventAttendeeConfirmation($attendee->load('event')));
        $attendee->update(['confirmation_sent_at' => now()]);

        return ['attendee' => $attendee, 'created' => true];
    }
}
