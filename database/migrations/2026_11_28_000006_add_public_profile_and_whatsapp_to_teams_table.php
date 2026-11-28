<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 3: the clinic's public page (description, cover photo, WhatsApp
     * contact, SEO overrides) and its WhatsApp Business Cloud API settings.
     * The access token is stored encrypted by the model cast.
     */
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table) {
            $table->text('description')->nullable();
            $table->string('whatsapp', 32)->nullable();
            $table->string('cover_photo_path')->nullable();
            $table->string('seo_title', 70)->nullable();
            $table->string('seo_description', 170)->nullable();

            $table->boolean('whatsapp_enabled')->default(false);
            $table->string('whatsapp_phone_number_id', 40)->nullable();
            $table->text('whatsapp_access_token')->nullable();
            $table->string('whatsapp_template_language', 10)->default('pt_BR');
            $table->string('whatsapp_template_confirmation', 120)->nullable();
            $table->string('whatsapp_template_reminder', 120)->nullable();
            $table->string('whatsapp_template_cancellation', 120)->nullable();
        });

        Schema::create('clinic_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('caption', 120)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['team_id', 'position']);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->timestampTz('whatsapp_opt_in_at')->nullable();
        });

        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20);
            $table->string('to_phone', 20);
            $table->string('template', 120);
            $table->string('status', 12);
            $table->string('provider_message_id', 128)->nullable()->unique();
            $table->text('error')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->timestamps();

            $table->index(['team_id', 'created_at']);
            $table->unique(['appointment_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_messages');

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('whatsapp_opt_in_at');
        });

        Schema::dropIfExists('clinic_photos');

        Schema::table('teams', function (Blueprint $table) {
            $table->dropColumn([
                'description', 'whatsapp', 'cover_photo_path', 'seo_title', 'seo_description',
                'whatsapp_enabled', 'whatsapp_phone_number_id', 'whatsapp_access_token',
                'whatsapp_template_language', 'whatsapp_template_confirmation',
                'whatsapp_template_reminder', 'whatsapp_template_cancellation',
            ]);
        });
    }
};
