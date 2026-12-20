<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The pedal now eases towards the wanted speed and moves at most pedal_rate per step
 * (Simulation::pedal), so every stored brain drives a different line than its saved results
 * say: an exam table could show a finish while its replay crashes. Deletes every training
 * run, its generations, campaigns, saved brains and queued training jobs. Accounts, tracks
 * and the race laps players drove stay: a player's lap never went through a network.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['campaigns', 'saved_brains', 'generations', 'jobs'] as $table) {
            DB::table($table)->delete();
        }
        DB::table('training_runs')->update(['parent_run_id' => null]);
        DB::table('training_runs')->delete();
    }

    public function down(): void
    {
        // The deleted brains drove with the old pedal, so there is nothing to bring back.
    }
};
