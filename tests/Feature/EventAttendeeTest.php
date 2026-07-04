<?php

use App\Mail\EventAttendeeConfirmation;
use App\Mail\EventAttendeeReminder;
use App\Models\Event;
use App\Models\EventAttendee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

it('registers an attendee and queues a confirmation email', function () {
    Mail::fake();

    $user = User::factory()->create();
    $event = Event::factory()->for($user)->create([
        'status' => 'published',
        'start_at' => now()->addWeek(),
    ]);

    $this->postJson(route('events.attendees.store', $event), [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
    ])
        ->assertCreated()
        ->assertJsonPath('already_registered', false);

    $this->assertDatabaseHas('event_attendees', [
        'event_id' => $event->id,
        'email' => 'ada@example.com',
        'name' => 'Ada Lovelace',
    ]);

    Mail::assertQueued(EventAttendeeConfirmation::class, function (EventAttendeeConfirmation $mail) {
        return $mail->hasTo('ada@example.com');
    });
});

it('does not send a second confirmation for duplicate registrations', function () {
    Mail::fake();

    $user = User::factory()->create();
    $event = Event::factory()->for($user)->create(['status' => 'published']);

    EventAttendee::factory()->for($event)->create([
        'email' => 'ada@example.com',
        'name' => 'Ada Lovelace',
    ]);

    $this->postJson(route('events.attendees.store', $event), [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
    ])
        ->assertOk()
        ->assertJsonPath('already_registered', true);

    Mail::assertNothingQueued();
});

it('validates attendee registration input', function () {
    $user = User::factory()->create();
    $event = Event::factory()->for($user)->create();

    $response = $this->postJson(route('events.attendees.store', $event), [
        'name' => 'Ada',
        'email' => 'not-an-email',
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);
});

it('sends three-day reminder emails for events starting in 72 hours', function () {
    Mail::fake();

    $user = User::factory()->create();
    $event = Event::factory()->for($user)->create([
        'status' => 'published',
        'start_at' => now()->addHours(72),
    ]);

    EventAttendee::factory()->for($event)->create([
        'email' => 'ada@example.com',
    ]);

    Artisan::call('events:send-attendee-reminders');

    Mail::assertQueued(EventAttendeeReminder::class, function (EventAttendeeReminder $mail) {
        return $mail->hasTo('ada@example.com')
            && $mail->kind->value === 'three_days';
    });

    expect(EventAttendee::first()->reminder_3d_sent_at)->not->toBeNull();
});

it('sends twenty-four-hour reminder emails for events starting in 24 hours', function () {
    Mail::fake();

    $user = User::factory()->create();
    $event = Event::factory()->for($user)->create([
        'status' => 'published',
        'start_at' => now()->addHours(24),
    ]);

    EventAttendee::factory()->for($event)->create([
        'email' => 'grace@example.com',
    ]);

    Artisan::call('events:send-attendee-reminders');

    Mail::assertQueued(EventAttendeeReminder::class, function (EventAttendeeReminder $mail) {
        return $mail->hasTo('grace@example.com')
            && $mail->kind->value === 'twenty_four_hours';
    });

    expect(EventAttendee::first()->reminder_24h_sent_at)->not->toBeNull();
});

it('does not resend reminders that were already sent', function () {
    Mail::fake();

    $user = User::factory()->create();
    $event = Event::factory()->for($user)->create([
        'status' => 'published',
        'start_at' => now()->addHours(72),
    ]);

    EventAttendee::factory()->for($event)->create([
        'reminder_3d_sent_at' => now(),
    ]);

    Artisan::call('events:send-attendee-reminders');

    Mail::assertNothingQueued();
});
