<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Superadmin used to be identified by a hardcoded email address, which
     * anyone could claim through open registration. It is now an explicit
     * flag that can only be set from the server side (seeder / tinker).
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_super_admin')->default(false)->after('password');
        });

        // Preserve the existing superadmin account on already-deployed databases.
        DB::table('users')
            ->where('email', 'superadmin@shopessy.com')
            ->update(['is_super_admin' => true]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_super_admin');
        });
    }
};
