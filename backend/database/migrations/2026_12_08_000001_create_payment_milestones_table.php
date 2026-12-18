<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mission_step_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount'); // FCFA entier
            $table->string('label')->nullable();
            $table->string('status', 20)->default('en_attente'); // en_attente|libere|annule
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->unique(['payment_id', 'mission_step_id']);
            $table->index(['payment_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_milestones');
    }
};
