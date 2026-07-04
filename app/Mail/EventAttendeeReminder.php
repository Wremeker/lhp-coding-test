<?php

namespace App\Mail;

use App\Enums\EventAttendeeReminderKind;
use App\Models\EventAttendee;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EventAttendeeReminder extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public EventAttendee $attendee,
        public EventAttendeeReminderKind $kind,
    ) {}

    public function envelope(): Envelope
    {
        $eventName = $this->attendee->event->name ?? 'your event';

        return new Envelope(
            subject: "Reminder: {$eventName} is in {$this->kind->label()}",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.event-attendee-reminder',
            with: [
                'attendee' => $this->attendee,
                'event' => $this->attendee->event,
                'kind' => $this->kind,
                'eventUrl' => route('events.show', $this->attendee->event),
            ],
        );
    }
}
