<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Real circuits of the season (docs/season-plan.md): a key per circuit, the exam flag and a
 * step limit per track. The Nordschleife grid has 1.2 million cells, more than a TEXT column
 * holds outside SQLite.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracks', function (Blueprint $table) {
            // monaco / silverstone / spa / monza-gp / nordschleife, null for every other track.
            $table->string('circuit', 20)->nullable()->unique();
            // The exam track: no run trains, scores or drives on it before the exam.
            $table->boolean('is_exam')->default(false);
            // Null = config('neuro.max_steps'), so old tracks keep their limit.
            $table->unsignedInteger('max_steps')->nullable();
            $table->longText('cells')->change();
        });
    }

    public function down(): void
    {
        Schema::table('tracks', function (Blueprint $table) {
            $table->dropUnique(['circuit']);
            $table->dropColumn(['circuit', 'is_exam', 'max_steps']);
            // cells stays LONGTEXT: shrinking it would fail on any seeded circuit longer than 64 kB.
        });
    }
};
