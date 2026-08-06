<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class NotificationApiController extends Controller
{
    public function index()
    {
        $notifications = DB::table('notifications')
            ->where('user_id', Auth::id())
            ->select('id', 'title', 'message', 'type', 'related_id', 'visit_id', 'read_at', 'created_at')
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return response()->json([
            'data' => collect($notifications->items())->map(function ($n) {
                return [
                    'id'         => $n->id,
                    'title'      => $n->title   ?? 'Notification',
                    'body'       => $n->message ?? '',
                    'type'       => $n->type    ?? null,
                    'related_id' => $n->related_id ?? null,
                    // Carries which SPECIFIC visit a check-in notification
                    // is about — without this, tapping "Review this spot"
                    // has no visit to attach the review to, even though the
                    // column is correctly populated in the database. Was
                    // missing from both the select() above and this map(),
                    // silently stripped before ever reaching the app.
                    'visit_id'   => $n->visit_id ?? null,
                    'read_at'    => $n->read_at,
                    'created_at' => $n->created_at,
                ];
            }),
            'meta' => [
                'current_page' => $notifications->currentPage(),
                'last_page'    => $notifications->lastPage(),
                'total'        => $notifications->total(),
            ],
        ]);
    }

    public function markRead($id)
    {
        DB::table('notifications')
            ->where('id', $id)
            ->where('user_id', Auth::id())
            ->update(['read_at' => now(), 'is_read' => true]);

        return response()->json(['message' => 'Notification marked as read.']);
    }

    public function markAllRead()
    {
        DB::table('notifications')
            ->where('user_id', Auth::id())
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'is_read' => true]);

        return response()->json(['message' => 'All notifications marked as read.']);
    }

    public function destroy($id)
    {
        DB::table('notifications')
            ->where('id', $id)
            ->where('user_id', Auth::id())
            ->delete();

        return response()->json(['message' => 'Notification deleted.']);
    }

    public function destroyAll()
    {
        DB::table('notifications')
            ->where('user_id', Auth::id())
            ->delete();

        return response()->json(['message' => 'All notifications deleted.']);
    }
}