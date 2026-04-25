<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EventApiController extends Controller
{
    public function index(Request $request)
    {
        $query = DB::table('events')
            ->where('is_archived', false)
            ->orderBy('created_at', 'desc');

        if ($request->has('barangay')) {
            $query->where('barangay', $request->barangay);
        }

        if ($request->has('search')) {
            $query->where('name', 'like', '%' . $request->search . '%');
        }

        $events = $query->paginate(15);

        return response()->json($events);
    }

    public function show($id)
    {
        $event = DB::table('events')
            ->where('id', $id)
            ->where('is_archived', false)
            ->first();

        if (!$event) {
            return response()->json(['message' => 'Event not found.'], 404);
        }

        return response()->json($event);
    }
}