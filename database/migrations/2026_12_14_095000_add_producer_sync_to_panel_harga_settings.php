<?php

use App\Models\PanelHargaSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('panel_harga_settings', 'producer_api_url')) {
            Schema::table('panel_harga_settings', function (Blueprint $table) {
                $table->string('producer_api_url')->nullable()->after('last_auto_sync_ciayumajakuning_summary');
                $table->text('producer_encrypted_token')->nullable()->after('producer_api_url');
                $table->string('producer_token_masked', 80)->nullable()->after('producer_encrypted_token');
                $table->timestamp('producer_token_expires_at')->nullable()->after('producer_token_masked');
                $table->string('producer_token_subject', 60)->nullable()->after('producer_token_expires_at');
                $table->boolean('auto_sync_producer_enabled')->default(true)->after('producer_token_subject');
                $table->string('auto_sync_producer_time', 5)->default('16:30')->after('auto_sync_producer_enabled');
                $table->date('last_auto_sync_producer_date')->nullable()->after('auto_sync_producer_time');
                $table->timestamp('last_auto_sync_producer_at')->nullable()->after('last_auto_sync_producer_date');
                $table->text('last_auto_sync_producer_summary')->nullable()->after('last_auto_sync_producer_at');
            });
        }

        $initialToken = 'eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.eyJhdWQiOiIzIiwianRpIjoiNzg0NDdhMWIyMmFiNTZjYzJjYTdmNzJhNWE0Mzk2YTY1YTQ3MDVmYmI4OWRlYWFhNjUxNWVkODhiNmUxMzliMDQyNmY3MjA3OTBlNTI5MzgiLCJpYXQiOjE3OTcyMTU3MTEuNjU0NzcyLCJuYmYiOjE3OTcyMTU3MTEuNjU0Nzc4LCJleHAiOjE4Mjg3NTE3MTEuNjI3Mjg5LCJzdWIiOiIyMzQ0Iiwic2NvcGVzIjpbXX0.C6Sr9mOlQbqyJmAE-VFWyhIp_h6ovmD5pL0GvA29dRk7IpvLIPJC_eNUWnfILj2NP_kC3rk4OhRuA77pw5HXWHID1u8Irj3RklgPz-gyGx3lOzKMbfAM201puJxGqHSJhD7BgfXUDri9go11L64P-NAco9SGnDTxT8PsVoUDUMa9RnsQ1VUii6MWAn6E7XQwKgJdef1CtpKBD5cC80kYXFGOl4g-xkHIs7RqOIhJFkOYBY-G7KWrSBJznfR25bPY3wFoEgxYmaGaRuSpxI7CiYeuUcufXEWHKzIaHF70u6uwFdsKxZ1H39mNsm0zjlZt9Cwgfsd_2ggu4RJTSnCvZ2EVPFINtJTzzF5bap9Z-GSL6kDF1MeY4gyYV-t9NTR7652UHXTmwnnhcyx7IjL5bXSNOfKfikwWXda-bQptr4z9dMn1CUNFSOBrIvpVrHONsENGqHJ1Mc-ip1Pnr2wIyoxPau01ZO6svbOoNDYNFYmaeGAaxvYX2DF_GTtOMAMkBa7LWHVG6QkPXaNDCKCEp942hwtdq9i9NyszzX_I_F9LJIyw5ZHL9AruMkw5C1Uesuf8GUxTd_t9GuahkTzRRBKaCnDEZaI4LwW9w78mGvdth1o_GN69ZvbKF28a0VJ1Wt-RrIuEci6mlNRx3qIQtZa30vBA9nSHpmT-Fnw4uyo';

        $jwtInfo = PanelHargaSetting::parseJwtMeta($initialToken);
        $payload = [
            'producer_api_url' => PanelHargaSetting::DEFAULT_PRODUCER_REPORT_API_URL,
            'producer_encrypted_token' => Crypt::encryptString($initialToken),
            'producer_token_masked' => PanelHargaSetting::maskToken($initialToken),
            'producer_token_expires_at' => $jwtInfo['exp']
                ? Carbon::createFromTimestamp($jwtInfo['exp'])->timezone(config('app.timezone', 'UTC'))
                : null,
            'producer_token_subject' => $jwtInfo['sub'] ?? '2344',
            'auto_sync_producer_enabled' => true,
            'auto_sync_producer_time' => '16:30',
        ];

        $existing = DB::table('panel_harga_settings')->first();
        if ($existing) {
            DB::table('panel_harga_settings')->where('id', $existing->id)->update($payload);
        } else {
            DB::table('panel_harga_settings')->insert(array_merge($payload, [
                'api_url' => PanelHargaSetting::DEFAULT_API_URL,
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('panel_harga_settings', function (Blueprint $table) {
            $table->dropColumn([
                'producer_api_url',
                'producer_encrypted_token',
                'producer_token_masked',
                'producer_token_expires_at',
                'producer_token_subject',
                'auto_sync_producer_enabled',
                'auto_sync_producer_time',
                'last_auto_sync_producer_date',
                'last_auto_sync_producer_at',
                'last_auto_sync_producer_summary',
            ]);
        });
    }
};
