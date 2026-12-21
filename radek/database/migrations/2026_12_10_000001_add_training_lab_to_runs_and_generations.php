<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The training lab: what a run can set besides population, hidden layer and mutation.
        // The defaults are the values that were fixed in the code until now.
        Schema::table('training_runs', function (Blueprint $table) {
            $table->string('activation', 10)->default('tanh');
            $table->string('optimizer', 10)->default('genetic');
            $table->string('crossover', 10)->default('uniform');
            $table->string('scoring', 15)->default('distance_time');
            $table->unsignedTinyInteger('elite_count')->default(2);
            $table->unsignedTinyInteger('tournament_size')->default(3);
            // Mutation strength is multiplied by this after every generation (1 = no decay).
            $table->float('mutation_decay')->default(1.0);
            // The budget: how many generations (epochs) the run may train in total.
            $table->unsignedSmallInteger('epochs')->default(100);
        });

        // A run can move between tracks, so every generation remembers where it was trained,
        // and how its best car did on each track of the score table. When that track is deleted
        // the generation stays and only forgets the track: a run that trained there for a while
        // and moved on keeps its whole history.
        Schema::table('generations', function (Blueprint $table) {
            $table->foreignId('track_id')->nullable()->constrained()->nullOnDelete();
            $table->json('scores')->nullable();
            $table->float('score')->nullable();
        });

        // Generations saved before this change were trained on their run's only track,
        // and a run keeps everything it has: its budget is at least what it already trained.
        foreach (DB::table('training_runs')->pluck('track_id', 'id') as $runId => $trackId) {
            DB::table('generations')->where('training_run_id', $runId)->update(['track_id' => $trackId]);

            $trained = (int) DB::table('generations')->where('training_run_id', $runId)->max('number');
            DB::table('training_runs')->where('id', $runId)->update(['epochs' => max(100, $trained)]);
        }
    }

    public function down(): void
    {
        Schema::table('generations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('track_id');
            $table->dropColumn(['scores', 'score']);
        });

        Schema::table('training_runs', function (Blueprint $table) {
            $table->dropColumn(['activation', 'optimizer', 'crossover', 'scoring', 'elite_count', 'tournament_size', 'mutation_decay', 'epochs']);
        });
    }
};
