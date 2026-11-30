<?php

use App\Models\Competition;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Public code of a competition: the screens of each competition have their
 * own addresses (/c/{code}/live…), so that several competitions can run at
 * the same time once the app is published.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->string('code_public', 12)->nullable()->after('id');
        });

        foreach (DB::table('competitions')->pluck('id') as $id) {
            DB::table('competitions')->where('id', $id)->update(['code_public' => Competition::newPublicCode()]);
        }

        Schema::table('competitions', function (Blueprint $table) {
            $table->unique('code_public');
        });
    }

    public function down(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->dropUnique(['code_public']);
            $table->dropColumn('code_public');
        });
    }
};
