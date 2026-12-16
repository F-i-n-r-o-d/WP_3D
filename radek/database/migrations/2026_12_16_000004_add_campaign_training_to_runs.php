<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a campaign fixes before training and a normal run leaves empty.
        Schema::table('training_runs', function (Blueprint $table) {
            // The learning curve: the mutation strength of every generation, written out as a list,
            // so the page can draw exactly the curve the training used. Null = strength x decay.
            $table->json('mutation_schedule')->nullable();
            // The mystery brain the first generation is built from (a key of brains.json). Null = random start.
            $table->string('starter', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('training_runs', function (Blueprint $table) {
            $table->dropColumn(['mutation_schedule', 'starter']);
        });
    }
};
