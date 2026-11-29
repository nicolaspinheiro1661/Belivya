<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 5 (commercialization): plans managed by the platform owner (with
     * a one-time setup fee), setup-fee tracking and manual suspension on
     * subscriptions, the platform admin flag, demo clinics, the onboarding
     * state, sales leads (demo requests) and the admin audit log.
     */
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('key', 20)->unique();
            $table->string('name', 60);
            $table->unsignedInteger('price_minor');
            $table->unsignedInteger('setup_fee_minor')->default(0);
            $table->unsignedSmallInteger('staff_limit')->nullable();
            $table->boolean('whatsapp')->default(false);
            $table->json('features');
            $table->boolean('available')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->timestampTz('setup_fee_paid_at')->nullable();
            $table->timestampTz('setup_fee_waived_at')->nullable();
            $table->string('setup_payment_id', 64)->nullable();
            $table->string('status_before_suspension', 20)->nullable();
            $table->text('suspension_reason')->nullable();
        });

        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->string('kind', 10)->default('monthly');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_platform_admin')->default(false);
        });

        Schema::table('teams', function (Blueprint $table) {
            $table->boolean('is_demo')->default(false);
            $table->timestampTz('onboarding_completed_at')->nullable();
        });

        Schema::create('demo_requests', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('clinic_name');
            $table->string('email');
            $table->string('phone', 32);
            $table->string('city', 120)->nullable();
            $table->string('professionals', 20)->nullable();
            $table->text('message')->nullable();
            $table->string('status', 20)->default('new');
            $table->text('internal_note')->nullable();
            $table->timestampTz('contact_consent_at');
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('admin_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 60);
            $table->text('reason')->nullable();
            $table->json('details')->nullable();
            $table->timestamps();

            $table->index(['team_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (['plans', 'demo_requests', 'admin_audit_logs'] as $table) {
                DB::statement("ALTER TABLE public.{$table} ENABLE ROW LEVEL SECURITY");
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_audit_logs');
        Schema::dropIfExists('demo_requests');

        Schema::table('teams', fn (Blueprint $table) => $table->dropColumn(['is_demo', 'onboarding_completed_at']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_platform_admin'));
        Schema::table('subscription_payments', fn (Blueprint $table) => $table->dropColumn('kind'));
        Schema::table('subscriptions', fn (Blueprint $table) => $table->dropColumn(['setup_fee_paid_at', 'setup_fee_waived_at', 'setup_payment_id', 'status_before_suspension', 'suspension_reason']));

        Schema::dropIfExists('plans');
    }
};
