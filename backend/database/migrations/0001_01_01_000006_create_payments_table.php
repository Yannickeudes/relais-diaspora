<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mission_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount'); // FCFA entier
            $table->string('currency', 3)->default('XOF');
            $table->string('status', 25)->default('initie');
            $table->string('idempotency_key')->unique();
            $table->string('psp_reference')->nullable();
            $table->timestamp('escrowed_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
