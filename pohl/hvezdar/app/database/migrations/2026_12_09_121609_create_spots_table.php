<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
        {
            Schema::create('spots', function (Blueprint $table) {
                $table->id();
                // Cizí klíč na uživatele, který místo přidal (nullable pro systémové body)
                $table->foreignId('user_id')->nullable()->constrained()->onDelete('cascade');
                
                $table->string('name');
                $table->decimal('latitude', 10, 7);
                $table->decimal('longitude', 10, 7);
                $table->unsignedTinyInteger('bortle_scale'); // 1 (nejtmavší) až 9 (město)
                $table->integer('elevation')->nullable(); // Nadmořská výška v metrech
                $table->text('description')->nullable();
                $table->boolean('is_verified')->default(true); // Schválení adminem
                
                $table->timestamps();
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('spots');
    }
};
