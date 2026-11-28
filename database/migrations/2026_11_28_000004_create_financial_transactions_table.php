<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Finance module: every registered income (payment) and expense of a
     * clinic. Amounts are integer minor units of the team currency; an
     * income may point at the appointment and customer it pays for.
     */
    public function up(): void
    {
        Schema::create('financial_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);
            $table->string('status', 10);
            $table->string('category', 60);
            $table->string('description');
            $table->unsignedBigInteger('amount_minor');
            $table->date('occurred_on');
            $table->string('payment_method', 20)->nullable();
            $table->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('staff_id')->nullable()->constrained('staff')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['team_id', 'occurred_on']);
            $table->index(['team_id', 'type', 'status']);
            $table->index('appointment_id');
            $table->index('customer_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_transactions');
    }
};
