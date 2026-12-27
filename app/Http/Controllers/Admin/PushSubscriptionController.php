<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\NotificationSetting;
use App\Notifications\PushNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushSubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endpoint'    => 'required|string',
            'keys.p256dh' => 'required|string',
            'keys.auth'   => 'required|string',
        ]);

        $request->user()->updatePushSubscription(
            $validated['endpoint'],
            $validated['keys']['p256dh'],
            $validated['keys']['auth'],
        );

        return response()->json(['success' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate(['endpoint' => 'required|string']);

        $request->user()->deletePushSubscription($validated['endpoint']);

        return response()->json(['success' => true]);
    }

    /** A sample message to the user's own browsers. It is not kept in the notification list. */
    public function test(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! NotificationSetting::current()->web_push_enabled) {
            return response()->json(['message' => 'Browser notifications are turned off for everyone in Notification Settings.'], 422);
        }
        if (! $user->pushSubscriptions()->exists()) {
            return response()->json(['message' => 'Turn on browser notifications first.'], 422);
        }

        $user->notifyNow(new PushNotification(new Notification([
            'title'      => 'Notifications are working',
            'body'       => 'New messages from Star Unity ERP will show here.',
            'action_url' => route('admin.dashboard'),
        ])));

        return response()->json(['success' => true]);
    }
}
