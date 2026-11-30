<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each competition belongs to the admin who created it. Existing
 * competitions go to the first real admin account (not a demo account
 *
 * @force-occitane.test), or else the first admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('code_public')->constrained()->nullOnDelete();
        });

        $admins = DB::table('users')->where('role', 'admin')->orderBy('id');
        $owner = (clone $admins)->where('email', 'not like', '%@force-occitane.test')->value('id') ?? $admins->value('id');

        if ($owner) {
            DB::table('competitions')->whereNull('user_id')->update(['user_id' => $owner]);
        }
    }

    public function down(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
