<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AlertController extends Controller
{
    /** The user's latest alerts and how many are unread */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('notifications.view');

        $mine = Alert::query()->where('user_id', $request->user()->id);

        return response()->json(['data' => [
            'unread' => (clone $mine)->whereNull('read_at')->count(),
            'alerts' => $mine->orderByDesc('id')->limit(20)->get()->map(fn (Alert $a) => [
                'id' => $a->id,
                'message' => $a->getAttribute('message'),
                'path' => $a->getAttribute('path'),
                'read' => $a->read_at !== null,
                'created_at' => $a->created_at,
            ]),
        ]]);
    }

    /** Mark all of the user's alerts read */
    public function read(Request $request): JsonResponse
    {
        Gate::authorize('notifications.view');

        Alert::query()->where('user_id', $request->user()->id)->whereNull('read_at')->get()
            ->each(fn (Alert $a) => $a->update(['read_at' => now()]));

        return $this->index($request);
    }
}
