<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Journal d'écritures : append-only, jamais modifié ni supprimé.
        Schema::create('payment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 25)->nullable();
            $table->string('to_status', 25);
            $table->string('actor', 30); // client|provider|psp|manager|system
            $table->string('external_id')->nullable(); // event_id du webhook (idempotence)
            $table->jsonb('payload')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['payment_id', 'external_id']);
            $table->index(['payment_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_events');
    }
};
