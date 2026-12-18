<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mission_steps', function (Blueprint $table) {
            // Montant du jalon (construction) : libéré partiellement au prestataire.
            $table->unsignedBigInteger('amount')->nullable()->after('occurred_at');
        });
    }

    public function down(): void
    {
        Schema::table('mission_steps', function (Blueprint $table) {
            $table->dropColumn('amount');
        });
    }
};
