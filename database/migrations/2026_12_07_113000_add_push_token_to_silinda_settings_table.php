<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('silinda_settings', function (Blueprint $table) {
            $table->string('push_token', 80)->nullable()->after('sync_time');
        });

        DB::table('silinda_settings')
            ->whereNull('push_token')
            ->get()
            ->each(function ($row): void {
                DB::table('silinda_settings')
                    ->where('id', $row->id)
                    ->update(['push_token' => Str::random(48)]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('silinda_settings', function (Blueprint $table) {
            $table->dropColumn('push_token');
        });
    }
};
