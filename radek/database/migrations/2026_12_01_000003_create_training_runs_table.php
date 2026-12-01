<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('training_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('track_id')->constrained()->cascadeOnDelete();
            // The run whose best genome this run started from (transfer, F16).
            $table->foreignId('parent_run_id')->nullable()->constrained('training_runs')->nullOnDelete();
            $table->unsignedTinyInteger('population_size');
            $table->unsignedTinyInteger('hidden_size');
            $table->float('mutation_rate');
            $table->float('mutation_strength');
            $table->unsignedInteger('seed');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('training_runs');
    }
};
