<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Commercial plans (phase 4): one subscription per clinic, billed as a
     * Mercado Pago recurring "preapproval", and every charge Mercado Pago
     * reports. State changes come only from server-side API reads triggered
     * by verified webhooks, never from the browser returning from checkout.
     */
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('plan', 20);
            $table->string('pending_plan', 20)->nullable();
            $table->string('status', 20);
            $table->string('provider', 20)->default('mercadopago');
            $table->string('provider_subscription_id', 64)->nullable()->unique();
            $table->string('payer_email')->nullable();
            $table->timestampTz('trial_ends_at')->nullable();
            $table->timestampTz('current_period_end')->nullable();
            $table->timestampTz('grace_ends_at')->nullable();
            $table->timestampTz('last_payment_at')->nullable();
            $table->timestampTz('canceled_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->string('provider_payment_id', 64)->unique();
            $table->unsignedBigInteger('amount_minor');
            $table->string('status', 20);
            $table->string('provider_status', 40)->nullable();
            $table->timestampTz('paid_at')->nullable();
            $table->timestamps();

            $table->index(['team_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE public.subscriptions ENABLE ROW LEVEL SECURITY');
            DB::statement('ALTER TABLE public.subscription_payments ENABLE ROW LEVEL SECURITY');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_payments');
        Schema::dropIfExists('subscriptions');
    }
};
