<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('legal_name', 180);
            $table->string('trade_name', 180);
            $table->string('tax_id_type', 20)->default('NIT');
            $table->string('tax_id', 40)->nullable();
            $table->string('legal_nature', 60)->nullable();
            $table->string('economic_activity', 180)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('website', 180)->nullable();
            $table->char('country_code', 2)->default('BO');
            $table->string('state_region', 80)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('address', 255)->nullable();
            $table->foreignId('base_currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained('plans')->nullOnDelete();
            $table->string('timezone', 60)->default('America/La_Paz');
            $table->string('logo_path', 255)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamp('trial_ends_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('tax_id');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
