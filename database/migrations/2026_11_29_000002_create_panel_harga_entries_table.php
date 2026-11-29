<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('panel_harga_entries', function (Blueprint $table) {
            $table->id();
            $table->date('entry_date')->index();
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('status_kirim', 30)->default('Belum')->index(); // Belum | Terkirim | Gagal
            $table->string('nama_usaha', 255);
            $table->string('location_name', 255)->default('Pasar Indramayu');
            $table->string('location', 500)->nullable();
            $table->string('responden_name', 255)->nullable();
            $table->string('responden_phone', 100)->nullable();
            $table->string('alasan_laporan', 500)->nullable();
            $table->json('prices')->nullable(); // map: komoditas_id => string numeric price
            $table->unsignedSmallInteger('last_http_status')->nullable();
            $table->text('last_response_message')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Seed 21 data pedagang awal dari lampiran untuk tanggal hari ini
        $today = now()->toDateString();
        $now = now();

        $seedRows = [
            [
                'nama_usaha' => 'Uut Beef',
                'location_name' => 'Pasar Indramayu',
                'location' => 'M85J+53X, Jl. Ps. Baru, Karangmalang, Kec. Indramayu, Kabupaten Indramayu, Jawa Barat 45213',
                'responden_name' => 'Uut',
                'responden_phone' => '85224521065',
                'prices' => ['34' => '150000'],
            ],
            [
                'nama_usaha' => 'Sembako Sisi',
                'location_name' => 'Pasar Indramayu',
                'location' => 'Jl. Ps. Baru No.45, RT.1, Karangmalang, Kec. Indramayu, Kabupaten Indramayu, Jawa Barat 45213, Indonesia',
                'responden_name' => 'Sisi',
                'responden_phone' => '',
                'prices' => ['36' => '24500', '37' => '18500', '38' => '23750', '101' => '16800', '40' => '9500', '108' => '12500', '107' => '12000'],
            ],
            [
                'nama_usaha' => 'Kedelai - Bojong',
                'location_name' => 'Pengrajin Tahu/Tempe Bojong',
                'location' => 'Bojongsari, Kec. Sindang, Kab. Indramayu',
                'responden_name' => 'Firman',
                'responden_phone' => '89608945333',
                'prices' => ['29' => '11800'],
            ],
            [
                'nama_usaha' => 'Ikan - Carsinih',
                'location_name' => 'Pasar Indramayu',
                'location' => 'Jl. Ps. Baru, Karangmalang, Kec. Indramayu, Kabupaten Indramayu, Jawa Barat 45213',
                'responden_name' => 'Carsinih',
                'responden_phone' => '',
                'prices' => ['104' => '50000', '105' => '33000', '106' => '33000'],
            ],
            [
                'nama_usaha' => 'SPHP - Maria',
                'location_name' => 'Pasar Indramayu',
                'location' => 'Jl. Ps. Baru, Karangmalang, Kec. Indramayu, Kabupaten Indramayu, Jawa Barat 45213',
                'responden_name' => 'Munadi',
                'responden_phone' => '85150821378',
                'prices' => ['28' => '12000', '109' => '12000', '31' => '30000', '127' => '15700'],
            ],
            [
                'nama_usaha' => 'Beras - Campur Jaya',
                'location_name' => 'Pasar Indramayu',
                'location' => 'Jl. Ps. Baru, Karangmalang, Kec. Indramayu, Kabupaten Indramayu, Jawa Barat 45213',
                'responden_name' => 'Wawan',
                'responden_phone' => '87828886722',
                'prices' => ['27' => '14700', '28' => '13500', '165' => '13500'],
            ],
            [
                'nama_usaha' => 'Sembako Barokah',
                'location_name' => 'Pasar Indramayu',
                'location' => 'Jl. Ps. Baru, Karangmalang, Kec. Indramayu, Kabupaten Indramayu, Jawa Barat 45213',
                'responden_name' => 'Rusdi',
                'responden_phone' => '83839580006',
                'prices' => ['36' => '24500', '37' => '18500', '38' => '23125', '101' => '16800', '40' => '10000', '108' => '12500', '107' => '12000'],
            ],
            [
                'nama_usaha' => 'Ikan - Acas',
                'location_name' => 'Pasar Indramayu',
                'location' => 'Jl. Ps. Baru, Karangmalang, Kec. Indramayu, Kabupaten Indramayu, Jawa Barat 45213',
                'responden_name' => 'Acas',
                'responden_phone' => '87878391118',
                'prices' => ['104' => '50000', '105' => '33000', '106' => '33000'],
            ],
            [
                'nama_usaha' => 'Sembako Hj. Tuti',
                'location_name' => 'Pasar Indramayu',
                'location' => 'M85J+788, Jl. Ps. Baru, Karangmalang, Kec. Indramayu, Kabupaten Indramayu, Jawa Barat 45213, Indonesia',
                'responden_name' => 'Hj. Tuti',
                'responden_phone' => '87870225369',
                'prices' => ['37' => '18500', '38' => '23125', '101' => '16800', '40' => '10000', '108' => '12500', '107' => '12000'],
            ],
            [
                'nama_usaha' => 'Daging Sapi Udin',
                'location_name' => 'Pasar Indramayu',
                'location' => 'Jl. Ps. Baru, Karangmalang, Kec. Indramayu, Kabupaten Indramayu, Jawa Barat 45213',
                'responden_name' => 'H. Udin',
                'responden_phone' => '87781264971',
                'prices' => ['34' => '150000'],
            ],
            [
                'nama_usaha' => 'Daging Sapi Berkah Putra',
                'location_name' => 'Pasar Indramayu',
                'location' => 'Jl. Ps. Baru, Karangmalang, Kec. Indramayu, Kabupaten Indramayu, Jawa Barat 45213',
                'responden_name' => 'Farhan',
                'responden_phone' => '81910778848',
                'prices' => ['34' => '150000'],
            ],
            [
                'nama_usaha' => 'Ikan - Fitri',
                'location_name' => 'Pasar Indramayu',
                'location' => 'Jl. Ps. Baru, Karangmalang, Kec. Indramayu, Kabupaten Indramayu, Jawa Barat 45213',
                'responden_name' => 'Fitri',
                'responden_phone' => '81221859936',
                'prices' => ['104' => '50000', '105' => '35000', '106' => '35000'],
            ],
            [
                'nama_usaha' => 'Kopti',
                'location_name' => 'Pasar Indramayu',
                'location' => 'M83M+Q46, Karangmalang, Indramayu, Indramayu Regency, West Java 45213, Indonesia',
                'responden_name' => 'Ino',
                'responden_phone' => '81912942882',
                'prices' => ['29' => '11800'],
            ],
            [
                'nama_usaha' => 'Beras Mulya Jaya',
                'location_name' => 'Pasar Indramayu',
                'location' => 'Jl. Ps. Baru Jl. Tj. Pura No.40, RT 1, Karangmalang, Kec. Indramayu, Kabupaten Indramayu, Jawa Barat 45213, Indonesia',
                'responden_name' => 'Nana',
                'responden_phone' => '89605196668',
                'prices' => ['27' => '15000', '28' => '13500', '165' => '13500'],
            ],
            [
                'nama_usaha' => 'Daging Ayam Sunda Broiler',
                'location_name' => 'Pasar Indramayu',
                'location' => 'Jl. Ps. Baru Jl. Tj. Pura No.40, RT 1, Karangmalang, Kec. Indramayu, Kabupaten Indramayu, Jawa Barat 45213, Indonesia',
                'responden_name' => 'Abdul Ghoni',
                'responden_phone' => '82135734724',
                'prices' => ['35' => '34000'],
            ],
            [
                'nama_usaha' => 'Daging Ayam - Samsu Broiler',
                'location_name' => 'Pasar Indramayu',
                'location' => 'Jl. Ps. Baru Jl. Tj. Pura No.40, RT 1, Karangmalang, Kec. Indramayu, Kabupaten Indramayu, Jawa Barat 45213, Indonesia',
                'responden_name' => 'Samsul',
                'responden_phone' => '81222065999',
                'prices' => ['35' => '35000'],
            ],
            [
                'nama_usaha' => 'Telur - Bismillah',
                'location_name' => 'Pasar Indramayu',
                'location' => 'Jl. Ps. Baru Jl. Tj. Pura No.40, RT 1, Karangmalang, Kec. Indramayu, Kabupaten Indramayu, Jawa Barat 45213, Indonesia',
                'responden_name' => 'Suseno',
                'responden_phone' => '87866006729',
                'prices' => ['36' => '24000', '127' => '15700'],
            ],
            [
                'nama_usaha' => 'Beras - Sumber Waras',
                'location_name' => 'Pasar Indramayu',
                'location' => 'Jl. Ps. Baru Jl. Tj. Pura No.40, RT 1, Karangmalang, Kec. Indramayu, Kabupaten Indramayu, Jawa Barat 45213, Indonesia',
                'responden_name' => 'Hadi',
                'responden_phone' => '81912925050',
                'prices' => ['27' => '15000', '28' => '12750', '109' => '12000', '165' => '13500'],
            ],
            [
                'nama_usaha' => 'Sayur - Mustofa',
                'location_name' => 'Pasar Indramayu',
                'location' => 'M84J+WCQ, Jl. Ps. Baru, Karangmalang, Kec. Indramayu, Kabupaten Indramayu, Jawa Barat, Indonesia',
                'responden_name' => 'Mustofa',
                'responden_phone' => '895341891133',
                'prices' => ['30' => '36000', '32' => '60000', '126' => '36000', '33' => '72000'],
            ],
            [
                'nama_usaha' => 'Daging Ayam Sayur Karinah',
                'location_name' => 'Pasar Indramayu',
                'location' => 'Jl. Pasar Baru Kalimalang',
                'responden_name' => 'Karinah',
                'responden_phone' => '87724719344',
                'prices' => ['30' => '36000', '31' => '34000', '32' => '62000', '126' => '36000', '33' => '70000', '35' => '34000'],
            ],
            [
                'nama_usaha' => 'Sayuran - Uci',
                'location_name' => 'Pasar Indramayu',
                'location' => 'Jl. Pasar Baru, Karanglamang',
                'responden_name' => 'Uci',
                'responden_phone' => '82217472544',
                'prices' => ['30' => '36000', '31' => '35000', '32' => '62000', '126' => '36000', '33' => '72000'],
            ],
        ];

        $insertData = [];
        foreach ($seedRows as $idx => $r) {
            $insertData[] = [
                'entry_date' => $today,
                'sort_order' => $idx + 1,
                'status_kirim' => 'Belum',
                'nama_usaha' => $r['nama_usaha'],
                'location_name' => $r['location_name'],
                'location' => $r['location'],
                'responden_name' => $r['responden_name'],
                'responden_phone' => $r['responden_phone'],
                'alasan_laporan' => '',
                'prices' => json_encode($r['prices']),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('panel_harga_entries')->insert($insertData);
    }

    public function down(): void
    {
        Schema::dropIfExists('panel_harga_entries');
    }
};
