<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('treasury_obligations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('treasury_categories')->restrictOnDelete();
            $table->string('creditor_name', 150);
            $table->string('title', 150);
            $table->string('obligation_type', 30)->default('bank_loan'); // 'bank_loan' | 'recurring_expense' | 'debt' | 'other'
            $table->decimal('total_amount', 14, 2)->nullable();
            $table->decimal('installment_amount', 14, 2);
            $table->unsignedTinyInteger('due_day')->nullable();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('status', 20)->default('active'); // 'active' | 'paid' | 'paused'
            $table->string('notes', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'status', 'obligation_type'], 'tobl_company_status_type_idx');
        });

        Schema::create('treasury_obligation_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('obligation_id')->constrained('treasury_obligations')->cascadeOnDelete();
            $table->foreignId('movement_id')->nullable()->constrained('treasury_movements')->nullOnDelete();
            $table->date('payment_date');
            $table->string('period_label', 20)->nullable();
            $table->decimal('amount', 14, 2);
            $table->string('reference', 80)->nullable();
            $table->string('notes', 255)->nullable();
            $table->string('status', 20)->default('posted'); // 'posted' | 'voided'
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'obligation_id', 'status'], 'toblpay_company_obl_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('treasury_obligation_payments');
        Schema::dropIfExists('treasury_obligations');
    }
};
