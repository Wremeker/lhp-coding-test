<?php

namespace App\Enums;

use Illuminate\Support\Carbon;

enum EventAttendeeReminderKind: string
{
    case ThreeDays = 'three_days';
    case TwentyFourHours = 'twenty_four_hours';

    public function sentAtColumn(): string
    {
        return match ($this) {
            self::ThreeDays => 'reminder_3d_sent_at',
            self::TwentyFourHours => 'reminder_24h_sent_at',
        };
    }

    /** @return array{from: Carbon, to: Carbon} */
    public function startAtWindow(): array
    {
        $now = Carbon::now();

        return match ($this) {
            self::ThreeDays => [
                'from' => $now->copy()->addHours(71),
                'to' => $now->copy()->addHours(73),
            ],
            self::TwentyFourHours => [
                'from' => $now->copy()->addHours(23),
                'to' => $now->copy()->addHours(25),
            ],
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::ThreeDays => '3 days',
            self::TwentyFourHours => '24 hours',
        };
    }
}
