<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 20); // course|service|maison|construction
            $table->string('title');
            $table->text('description');
            $table->unsignedBigInteger('budget_max')->nullable(); // FCFA, entier
            $table->string('city')->nullable();
            $table->date('deadline')->nullable();
            $table->jsonb('payload')->nullable(); // champs spécifiques au type
            $table->string('status', 20)->default('publiee');
            $table->timestamps();

            $table->index(['type', 'status']);
            $table->index('client_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demands');
    }
};
