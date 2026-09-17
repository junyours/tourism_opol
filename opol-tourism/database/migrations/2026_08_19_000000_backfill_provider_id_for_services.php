<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Backfills provider_id for every existing service using created_by —
// confirmed against the real data that these already reliably match
// (every sampled row's created_by pointed to a real, approved
// local_provider account). storeService() never set provider_id at
// all until this was fixed separately, which is why every service
// created before that fix landed still needs this one-time repair.
//
// Note: the actual accounts table is 'profiles', not 'users' — the
// User Eloquent model maps to 'profiles' under the hood, which is why
// every User::where(...) call elsewhere in this codebase already works
// correctly, but this raw SQL needed the real table name spelled out
// explicitly rather than relying on that same mapping.
//
// Deliberately NOT a blind `provider_id = created_by` for every row —
// only backfills where created_by actually belongs to a real
// local_provider account, in case any service was ever created by an
// admin on someone's behalf (created_by would then be the admin, not
// the real provider, and should be left null for manual review rather
// than silently assigned to the wrong account).
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            UPDATE services
            SET provider_id = created_by
            WHERE provider_id IS NULL
              AND created_by IN (
                  SELECT id FROM profiles WHERE role = 'local_provider'
              )
        ");
    }

    public function down(): void
    {
        // Not reversible in a meaningful way — there's no record of
        // which rows this migration actually touched versus already
        // had a value, so down() intentionally does nothing rather
        // than risk clearing provider_id that may have been set some
        // other way since.
    }
};