<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class NotificationApiController extends Controller
{
    // Full list, 20 per page, newest first. meta.unread_count is included so
    // the app's red dot can be corrected whenever the list is opened.
    public function index()
    {
        $uid = Auth::id();

        $notifications = DB::table('notifications')
            ->where('user_id', $uid)
            ->select('id', 'title', 'message', 'type', 'related_id', 'visit_id', 'read_at', 'created_at')
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(20);

        return response()->json([
            'data' => collect($notifications->items())->map(function ($n) {
                return [
                    'id'         => $n->id,
                    'title'      => $n->title   ?? 'Notification',
                    'body'       => $n->message ?? '',
                    'type'       => $n->type    ?? null,
                    'related_id' => $n->related_id ?? null,
                    // Which SPECIFIC visit a check-in notification is about,
                    // so "Review this spot" can attach the review to it.
                    'visit_id'   => $n->visit_id ?? null,
                    'read_at'    => $n->read_at,
                    'created_at' => $n->created_at,
                ];
            }),
            'meta' => [
                'current_page' => $notifications->currentPage(),
                'last_page'    => $notifications->lastPage(),
                'total'        => $notifications->total(),
                'unread_count' => $this->unreadFor($uid),
            ],
        ]);
    }

    // Tiny, fast endpoint for the app's background red-dot check. Uses the
    // (user_id, read_at) index and returns only a number - the app no longer
    // downloads the whole list every 15 seconds just to know if anything is new.
    public function unreadCount()
    {
        return response()->json(['count' => $this->unreadFor(Auth::id())]);
    }

    public function markRead($id)
    {
        DB::table('notifications')
            ->where('id', $id)
            ->where('user_id', Auth::id())
            ->whereNull('read_at')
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

    private function unreadFor($userId): int
    {
        return (int) DB::table('notifications')
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->count();
    }
}