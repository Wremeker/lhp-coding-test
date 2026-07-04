<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEventAttendeeRequest;
use App\Models\Event;
use App\Services\EventAttendees\EventAttendeeRegistrar;
use Illuminate\Http\JsonResponse;

class EventAttendeeController extends Controller
{
    public function store(
        StoreEventAttendeeRequest $request,
        Event $event,
        EventAttendeeRegistrar $registrar,
    ): JsonResponse {
        $result = $registrar->register(
            $event,
            $request->validated('name'),
            $request->validated('email'),
        );

        return response()->json([
            'id' => $result['attendee']->id,
            'already_registered' => ! $result['created'],
        ], $result['created'] ? 201 : 200);
    }
}
