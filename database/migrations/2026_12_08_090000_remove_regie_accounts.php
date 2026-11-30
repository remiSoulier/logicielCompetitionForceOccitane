<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The « regie » accounts are replaced by the access codes: every account is
 * now an organiser (admin). The former régie accounts are removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = DB::table('users')->where('role', '!=', 'admin')->pluck('id');

        DB::table('sessions')->whereIn('user_id', $ids)->delete();
        DB::table('users')->whereIn('id', $ids)->delete();
    }

    public function down(): void
    {
        // Removed accounts cannot be brought back.
    }
};
