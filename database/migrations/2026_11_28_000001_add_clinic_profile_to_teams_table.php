<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Clinic profile shown on the booking page and in the app shell
     * (Belivya settings module): contact, address, logo, opening hours,
     * and the brand accent preset.
     */
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->string('phone', 32)->nullable();
            $table->string('address_line')->nullable();
            $table->string('address_city', 120)->nullable();
            $table->string('address_state', 60)->nullable();
            $table->string('address_postal_code', 20)->nullable();
            $table->string('logo_path')->nullable();
            $table->string('brand_color', 20)->default('gold');
            $table->json('opening_hours')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->dropColumn([
                'phone',
                'address_line',
                'address_city',
                'address_state',
                'address_postal_code',
                'logo_path',
                'brand_color',
                'opening_hours',
            ]);
        });
    }
};
