<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body'); // version éventuellement masquée
            $table->string('original_body', 4000)->nullable(); // conservé masqué si filtré
            $table->boolean('was_filtered')->default(false);
            $table->decimal('detection_score', 4, 3)->nullable();
            $table->jsonb('detection')->nullable(); // raisons du filtrage
            $table->timestamps();

            $table->index(['mission_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
