<x-mail::message>
# You're on the list

Hi {{ $attendee->name }},

Thanks for registering for **{{ $event->name ?? 'this event' }}**. We'll send you a couple of reminders as the date approaches — one **3 days before** and another **24 hours before** the event starts.

@if ($event->start_at)
**When:** {{ $event->start_at->timezone('UTC')->format('l, F j, Y \a\t g:i A') }} UTC
@endif

@if ($event->city || $event->country)
**Where:** {{ collect([$event->city, $event->country])->filter()->join(', ') }}
@endif

<x-mail::button :url="$eventUrl">
View event details
</x-mail::button>

See you there,<br>
{{ config('app.name') }}
</x-mail::message>
