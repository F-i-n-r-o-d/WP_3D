<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('wallet_address', 20)->nullable()->unique();
            // Zůstatek je jen rychlá kopie; pravda je vždy součet bloků.
            $table->unsignedInteger('balance')->default(0);
        });

        // Řetězec transakcí. Do tabulky se jen přidává, nic se neupravuje ani nemaže.
        // Sloupce s id nemají cizí klíče schválně: smazání uživatele nebo akce
        // nesmí změnit starý blok, jinak by přestal sedět jeho hash.
        Schema::create('blocks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('index')->unique();
            $table->unsignedBigInteger('from_user_id')->nullable()->index(); // null = systém / úschova
            $table->unsignedBigInteger('to_user_id')->nullable()->index();   // null = systém / úschova
            $table->unsignedInteger('amount');
            $table->string('type', 30);
            $table->unsignedBigInteger('event_id')->nullable()->index();
            $table->char('prev_hash', 64);
            $table->char('hash', 64)->unique();
            $table->dateTime('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blocks');
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['wallet_address']);
            $table->dropColumn(['wallet_address', 'balance']);
        });
    }
};
