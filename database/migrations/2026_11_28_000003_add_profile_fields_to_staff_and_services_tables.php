<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Professionals get a photo and specialties; procedures get an image.
     * Files live on the public disk, only the relative path is stored.
     */
    public function up(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->string('photo_path')->nullable();
            $table->string('specialties')->nullable();
        });

        Schema::table('services', function (Blueprint $table) {
            $table->string('image_path')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('staff', function (Blueprint $table) {
            $table->dropColumn(['photo_path', 'specialties']);
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('image_path');
        });
    }
};
