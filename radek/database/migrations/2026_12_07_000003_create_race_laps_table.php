<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Player laps from the race against the AI, each one checked by LapCheck before it is saved. */
    public function up(): void
    {
        Schema::create('race_laps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('track_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('steps');
            $table->text('inputs'); // the keys, kept so the lap can be checked again
            $table->timestamps();
            $table->index(['track_id', 'steps']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('race_laps');
    }
};
