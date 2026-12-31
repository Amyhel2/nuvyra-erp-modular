<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('person_id')->nullable()->after('id')->constrained('people')->nullOnDelete();
            $table->foreignId('default_company_id')->nullable()->after('person_id')->constrained('companies')->nullOnDelete();
            $table->foreignId('default_branch_id')->nullable()->after('default_company_id')->constrained('branches')->nullOnDelete();
            $table->string('status', 20)->default('active')->after('password');
            $table->boolean('is_super_admin')->default(false)->after('status');
            $table->boolean('must_change_password')->default(false)->after('is_super_admin');
            $table->timestamp('last_login_at')->nullable()->after('must_change_password');
            $table->string('last_login_ip', 45)->nullable()->after('last_login_at');
            $table->foreignId('created_by')->nullable()->after('remember_token')->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            $table->softDeletes()->after('updated_at');

            $table->index('status');
            $table->index('person_id');
            $table->index('default_company_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('person_id');
            $table->dropConstrainedForeignId('default_company_id');
            $table->dropConstrainedForeignId('default_branch_id');
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('updated_by');
            $table->dropIndex(['status']);
            $table->dropColumn([
                'status',
                'is_super_admin',
                'must_change_password',
                'last_login_at',
                'last_login_ip',
                'deleted_at',
            ]);
        });
    }
};
