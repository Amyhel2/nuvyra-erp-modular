<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableNames = config('permission.table_names');

        Schema::table($tableNames['roles'], function (Blueprint $table) {
            $table->string('display_name', 100)->nullable()->after('name');
            $table->string('description', 255)->nullable()->after('display_name');
            $table->boolean('is_system')->default(false)->after('guard_name');
        });

        Schema::table($tableNames['permissions'], function (Blueprint $table) {
            $table->string('display_name', 120)->nullable()->after('name');
            $table->string('module_code', 50)->nullable()->after('display_name');
            $table->string('resource', 50)->nullable()->after('module_code');
            $table->string('action', 30)->nullable()->after('resource');

            $table->index('module_code');
        });
    }

    public function down(): void
    {
        $tableNames = config('permission.table_names');

        Schema::table($tableNames['roles'], function (Blueprint $table) {
            $table->dropColumn(['display_name', 'description', 'is_system']);
        });

        Schema::table($tableNames['permissions'], function (Blueprint $table) {
            $table->dropIndex(['module_code']);
            $table->dropColumn(['display_name', 'module_code', 'resource', 'action']);
        });
    }
};
