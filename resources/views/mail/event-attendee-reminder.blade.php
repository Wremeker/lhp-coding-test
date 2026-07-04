<x-mail::message>
# {{ $kind->label() }} to go

Hi {{ $attendee->name }},

This is a friendly reminder that **{{ $event->name ?? 'your event' }}** is coming up in about **{{ $kind->label() }}**.

@if ($event->start_at)
**When:** {{ $event->start_at->timezone('UTC')->format('l, F j, Y \a\t g:i A') }} UTC
@endif

@if ($event->city || $event->country)
**Where:** {{ collect([$event->city, $event->country])->filter()->join(', ') }}
@endif

<x-mail::button :url="$eventUrl">
View event details
</x-mail::button>

See you soon,<br>
{{ config('app.name') }}
</x-mail::message>
