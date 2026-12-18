<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('demand_id')->constrained()->cascadeOnDelete();
            $table->foreignId('provider_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('price'); // FCFA entier
            $table->unsignedSmallInteger('delay_days')->nullable();
            $table->text('message')->nullable();
            $table->string('status', 20)->default('en_attente');
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['demand_id', 'provider_id']);
            $table->index(['demand_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offers');
    }
};
