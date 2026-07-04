<?php

namespace App\Services\EventAttendees;

use App\Enums\EventAttendeeReminderKind;
use App\Mail\EventAttendeeReminder;
use App\Models\Event;
use App\Models\EventAttendee;
use Illuminate\Support\Facades\Mail;

class EventAttendeeReminderSender
{
    public function sendDue(EventAttendeeReminderKind $kind): int
    {
        $window = $kind->startAtWindow();
        $sentAtColumn = $kind->sentAtColumn();
        $sent = 0;

        EventAttendee::query()
            ->with('event')
            ->whereNull($sentAtColumn)
            ->whereHas('event', function ($query) use ($window) {
                $query->whereNotNull('start_at')
                    ->where('start_at', '>', now())
                    ->whereBetween('start_at', [$window['from'], $window['to']])
                    ->whereIn('status', Event::PUBLIC_STATUSES);
            })
            ->orderBy('id')
            ->chunkById(100, function ($attendees) use ($kind, $sentAtColumn, &$sent) {
                foreach ($attendees as $attendee) {
                    Mail::to($attendee->email)->queue(
                        new EventAttendeeReminder($attendee, $kind),
                    );

                    $attendee->update([$sentAtColumn => now()]);
                    $sent++;
                }
            });

        return $sent;
    }
}
