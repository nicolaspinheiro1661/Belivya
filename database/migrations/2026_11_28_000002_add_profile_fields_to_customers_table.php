<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Customers module: administrative notes, and email becomes optional so
     * a clinic can register clients known only by phone. The per-tenant
     * unique index on email stays (PostgreSQL allows many NULLs).
     */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->text('notes')->nullable();
            $table->index(['team_id', 'phone']);
            $table->index(['team_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex(['team_id', 'phone']);
            $table->dropIndex(['team_id', 'name']);
            $table->dropColumn('notes');
        });
    }
};
