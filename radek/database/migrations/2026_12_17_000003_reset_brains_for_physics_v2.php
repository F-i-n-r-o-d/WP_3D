<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Physics v2 gives every network eight inputs instead of six (grip and slope), so no stored
 * brain fits any more. Deletes every training run, its generations, campaigns, saved brains,
 * race laps and queued training jobs, and the hand-drawn preset tracks the real circuits
 * replace. Accounts and the tracks players drew stay.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['campaigns', 'saved_brains', 'generations', 'race_laps', 'jobs'] as $table) {
            DB::table($table)->delete();
        }
        DB::table('training_runs')->update(['parent_run_id' => null]);
        DB::table('training_runs')->delete();
        DB::table('tracks')->whereNull('user_id')->whereNull('circuit')->delete();
    }

    public function down(): void
    {
        // The deleted brains do not fit physics v2, so there is nothing to bring back.
    }
};
