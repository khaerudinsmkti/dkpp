<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bapanas_holidays', function (Blueprint $table) {
            $table->id();
            $table->date('holiday_date')->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Default daftar Hari Libur Nasional Indonesia Tahun 2027 (dapat diubah/ditambah dari menu Pengaturan)
        $now = now();
        $defaults = [
            ['holiday_date' => '2027-01-01', 'name' => 'Tahun Baru 2027 Masehi'],
            ['holiday_date' => '2027-01-05', 'name' => 'Isra Mikraj Nabi Muhammad SAW'],
            ['holiday_date' => '2027-02-06', 'name' => 'Tahun Baru Imlek 2578 Kongzili'],
            ['holiday_date' => '2027-03-09', 'name' => 'Hari Suci Nyepi Tahun Baru Saka 1949'],
            ['holiday_date' => '2027-03-10', 'name' => 'Hari Raya Idul Fitri 1448 H'],
            ['holiday_date' => '2027-03-11', 'name' => 'Hari Raya Idul Fitri 1448 H'],
            ['holiday_date' => '2027-03-26', 'name' => 'Wafat Yesus Kristus'],
            ['holiday_date' => '2027-03-28', 'name' => 'Kebangkitan Yesus Kristus (Paskah)'],
            ['holiday_date' => '2027-05-01', 'name' => 'Hari Buruh Internasional'],
            ['holiday_date' => '2027-05-06', 'name' => 'Kenaikan Yesus Kristus'],
            ['holiday_date' => '2027-05-17', 'name' => 'Hari Raya Idul Adha 1448 H'],
            ['holiday_date' => '2027-05-20', 'name' => 'Hari Raya Waisak 2571 BE'],
            ['holiday_date' => '2027-06-01', 'name' => 'Hari Lahir Pancasila'],
            ['holiday_date' => '2027-06-06', 'name' => 'Tahun Baru Islam 1449 H'],
            ['holiday_date' => '2027-08-15', 'name' => 'Maulid Nabi Muhammad SAW'],
            ['holiday_date' => '2027-08-17', 'name' => 'Hari Kemerdekaan Republik Indonesia'],
            ['holiday_date' => '2027-12-25', 'name' => 'Hari Raya Natal'],
        ];

        foreach ($defaults as $row) {
            DB::table('bapanas_holidays')->insertOrIgnore([
                'holiday_date' => $row['holiday_date'],
                'name' => $row['name'],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bapanas_holidays');
    }
};
