<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // autor
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('location');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->unsignedInteger('capacity');
            $table->unsignedInteger('min_participants')->default(1);
            $table->dateTime('deadline_at'); // uzávěrka přihlášek
            $table->unsignedInteger('deposit')->default(0); // kauce v SLV (0–50), použije se ve fázi tokenů
            $table->string('status')->default('pending'); // pending | confirmed | cancelled | finished
            $table->string('checkin_code', 8)->nullable();
            $table->boolean('is_secret')->default(false);
            $table->boolean('is_now')->default(false);
            $table->timestamps();

            $table->index(['status', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
