<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('treasury_capital_commitments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('partner_id')->constrained('partners')->restrictOnDelete();
            $table->foreignId('currency_id')->constrained('currencies')->restrictOnDelete();
            $table->string('title', 150);
            $table->decimal('target_amount', 14, 2);
            $table->decimal('installment_amount', 14, 2)->nullable();
            $table->string('frequency', 20)->default('monthly');
            $table->date('start_date');
            $table->date('due_date')->nullable();
            $table->string('status', 20)->default('active'); // 'active' | 'completed' | 'cancelled'
            $table->string('notes', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'partner_id', 'status'], 'tcc_company_partner_status_idx');
        });

        Schema::create('treasury_capital_contributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('commitment_id')->constrained('treasury_capital_commitments')->cascadeOnDelete();
            $table->foreignId('partner_id')->constrained('partners')->restrictOnDelete();
            $table->foreignId('movement_id')->nullable()->constrained('treasury_movements')->nullOnDelete();
            $table->date('contribution_date');
            $table->string('period_label', 20)->nullable();
            $table->decimal('amount', 14, 2);
            $table->string('reference', 80)->nullable();
            $table->string('notes', 255)->nullable();
            $table->string('status', 20)->default('posted'); // 'posted' | 'voided'
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'commitment_id', 'status'], 'tcontrib_company_commit_status_idx');
            $table->index(['company_id', 'partner_id', 'contribution_date'], 'tcontrib_company_partner_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('treasury_capital_contributions');
        Schema::dropIfExists('treasury_capital_commitments');
    }
};
