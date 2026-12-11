<?php

namespace Database\Seeders;

use App\Services\TempatImpor;
use Illuminate\Database\Seeder;

/** Memuat data jalan dan tempat bila berkasnya sudah ada (php artisan tempat:ambil); bila belum, dilewati dan pencarian memakai cadangan. */
class TempatSeeder extends Seeder
{
    public function run(TempatImpor $impor): void
    {
        if (! is_file(config('rental.tempat.berkas'))) {
            $this->command?->warn('database/data/tempat.json.gz belum ada; tabel tempat dikosongkan. Jalankan php artisan tempat:ambil lalu tempat:impor.');

            return;
        }
        ini_set('memory_limit', '512M');
        $impor->jalankan();
    }
}
