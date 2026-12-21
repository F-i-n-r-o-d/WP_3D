<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The best car of a finished campaign, kept by its player to start later campaigns from.
        Schema::create('saved_brains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->unsignedSmallInteger('hidden_size');
            $table->json('genome');
            // Where it came from; the brain stays when that campaign is thrown away.
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            // A double-clicked save keeps one copy; SQLite ignores the row lock in CampaignService::saveBrain.
            $table->unique(['user_id', 'campaign_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_brains');
    }
};
