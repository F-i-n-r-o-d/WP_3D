<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_run_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            // JSON list of genomes, one list of weights per car.
            $table->json('genomes');
            $table->float('best_fitness');
            $table->float('avg_fitness');
            $table->unsignedTinyInteger('finished_count');
            // Steps of the fastest car that reached the finish, null if none did.
            $table->unsignedSmallInteger('best_time')->nullable();
            $table->timestamps();

            $table->unique(['training_run_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generations');
    }
};
