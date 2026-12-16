<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A campaign: one plan fixed before training, the run that trains by it, and the final test.
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('training_run_id')->unique()->constrained()->cascadeOnDelete();
            // App\Campaign\Plan::toArray(): tracks, budget split, start, method, curve.
            $table->json('plan');
            $table->string('status', 10)->default('training');
            // One row per trained generation, kept after most generations are deleted (CampaignService::finish).
            $table->json('history')->nullable();
            // The final test: the best cars on the test tracks and on the tracks they trained on.
            $table->json('exam')->nullable();
            // The two numbers the standings sort by, copied out of the exam.
            $table->unsignedTinyInteger('clean')->nullable();
            $table->float('test_progress')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        // CampaignService::start() checks for a campaign in training before it creates one, so two
        // requests at once (a double-clicked start) could both pass the check. A partial unique
        // index makes the second insert fail instead. SQLite and PostgreSQL support it.
        DB::statement("CREATE UNIQUE INDEX campaigns_one_training_per_user ON campaigns (user_id) WHERE status = 'training'");
    }

    public function down(): void
    {
        Schema::dropIfExists('campaigns');
    }
};
