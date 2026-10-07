<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * ONE definition of "can this attraction be used right now?" so packages,
 * custom tours, the tourist spot list and the admin package form can never
 * disagree.
 *
 * An attraction is usable only when ALL of these are true:
 *   status = approved, is_active = 1, is_archived = 0, not soft-deleted.
 *
 * Reads the table directly (not the Eloquent model) so a deleted or archived
 * row is still found and can be named in the error message.
 */
class AttractionRules
{
    /** Query builder that returns ONLY usable attractions (id, name, ...). */
    public static function usableQuery()
    {
        return DB::table('tourist_attractions')
            ->where('status', 'approved')
            ->where('is_active', 1)
            ->where('is_archived', 0)
            ->whereNull('deleted_at');
    }

    /**
     * Returns the attractions in $ids that are NOT usable, keyed by id:
     *   [ id => ['name' => 'Tagpaho Cave', 'reason' => 'closed', 'message' => 'Tagpaho Cave is closed ...'] ]
     * An empty array means every attraction in the list is fine.
     */
    public static function problemsFor(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if (empty($ids)) return [];

        $rows = DB::table('tourist_attractions')
            ->whereIn('id', $ids)
            ->get(['id', 'name', 'status', 'is_active', 'is_archived', 'inactive_reason', 'deleted_at'])
            ->keyBy('id');

        $problems = [];
        foreach ($ids as $id) {
            $row = $rows->get($id);

            if (!$row || $row->deleted_at !== null) {
                $name = $row->name ?? 'An attraction';
                $reason = 'it no longer exists';
            } elseif ((int) $row->is_archived === 1) {
                $name = $row->name;
                $reason = 'it has been removed';
            } elseif ($row->status !== 'approved') {
                $name = $row->name;
                $reason = 'it is not approved yet';
            } elseif ((int) $row->is_active !== 1) {
                $name = $row->name;
                $reason = 'it is temporarily closed' . (!empty($row->inactive_reason) ? ': ' . $row->inactive_reason : '');
            } else {
                continue;
            }

            $problems[$id] = [
                'name'    => $name,
                'reason'  => $reason,
                'message' => "{$name} is unavailable ({$reason}).",
            ];
        }

        return $problems;
    }

    /** One readable sentence for a problemsFor() result, or null if none. */
    public static function summary(array $problems): ?string
    {
        if (empty($problems)) return null;
        $msgs = array_column($problems, 'message');
        return count($msgs) === 1
            ? $msgs[0]
            : 'These attractions are unavailable: ' . implode(' ', $msgs);
    }
}