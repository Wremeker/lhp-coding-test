<?php

namespace App\Console\Commands;

use App\Enums\EventAttendeeReminderKind;
use App\Services\EventAttendees\EventAttendeeReminderSender;
use Illuminate\Console\Command;

class SendEventAttendeeReminders extends Command
{
    protected $signature = 'events:send-attendee-reminders';

    protected $description = 'Send 3-day and 24-hour reminder emails to event attendees.';

    public function handle(EventAttendeeReminderSender $sender): int
    {
        $totals = [];

        foreach (EventAttendeeReminderKind::cases() as $kind) {
            $count = $sender->sendDue($kind);
            $totals[$kind->value] = $count;
            $this->line(sprintf('%s reminders sent: %d', $kind->label(), $count));
        }

        $this->info(sprintf(
            'Done — %d reminder(s) queued in total.',
            array_sum($totals),
        ));

        return self::SUCCESS;
    }
}
