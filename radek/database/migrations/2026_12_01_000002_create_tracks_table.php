<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tracks', function (Blueprint $table) {
            $table->id();
            // Null for the preset tracks that ship with the app.
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            // easy / medium / hard / monza for presets, null for user tracks.
            $table->string('difficulty', 10)->nullable();
            $table->boolean('is_public')->default(false);
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            // One character per cell, row by row (see App\Neuro\TrackGrid).
            $table->text('cells');
            $table->unsignedSmallInteger('start_x');
            $table->unsignedSmallInteger('start_y');
            $table->float('start_angle');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tracks');
    }
};
