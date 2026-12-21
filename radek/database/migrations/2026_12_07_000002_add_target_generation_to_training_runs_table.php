<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The generation number the user asked the run to reach. The queue job trains
     * until the run's last generation has this number (TrainRunJob).
     */
    public function up(): void
    {
        Schema::table('training_runs', function (Blueprint $table) {
            $table->unsignedInteger('target_generation')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('training_runs', function (Blueprint $table) {
            $table->dropColumn('target_generation');
        });
    }
};
