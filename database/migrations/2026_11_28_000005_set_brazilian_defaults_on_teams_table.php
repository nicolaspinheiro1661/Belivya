<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Belivya serves Brazilian clinics: new clinics default to the São Paulo
     * timezone, Brazilian Portuguese and the real (BRL). Existing rows keep
     * their stored values.
     */
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->string('timezone')->default('America/Sao_Paulo')->change();
            $table->string('locale', 12)->default('pt_BR')->change();
            $table->char('currency', 3)->default('BRL')->change();
        });
    }

    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->string('timezone')->default('UTC')->change();
            $table->string('locale', 12)->default('en')->change();
            $table->char('currency', 3)->default('EUR')->change();
        });
    }
};
