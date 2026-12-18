<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone', 20)->nullable();
            $table->string('public_alias')->unique(); // pseudonyme affiché (appels, chat)
            $table->string('password');
            $table->string('role', 20)->default('client'); // client|intervenant|responsable|admin
            $table->string('status', 20)->default('pending'); // pending|active|restricted|suspended
            $table->string('id_document_path')->nullable(); // pièce fictive (intervenants)
            $table->timestamp('validated_at')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['role', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
