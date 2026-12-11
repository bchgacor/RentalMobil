<?php

namespace App\Services;

use App\Models\Tempat;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Memuat database/data/tempat.json.gz (hasil `php artisan tempat:ambil`) ke tabel tempat. Aman diulang: kosongkan lalu isi. */
class TempatImpor
{
    /** @return int jumlah baris yang dimuat */
    public function jalankan(?string $berkas = null): int
    {
        $berkas ??= config('rental.tempat.berkas');
        if (! is_file($berkas)) {
            throw new RuntimeException("Berkas data tidak ada: {$berkas}. Jalankan php artisan tempat:ambil dulu.");
        }
        $data = json_decode((string) gzdecode((string) file_get_contents($berkas)), true);
        if (! is_array($data) || ! is_array($data['wilayah'] ?? null) || ! is_array($data['baris'] ?? null)) {
            throw new RuntimeException('Isi berkas data tidak dikenali.');
        }

        $jumlah = 0;
        // Satu transaksi: bila gagal di tengah, isi lama tetap utuh
        DB::transaction(function () use ($data, &$jumlah) {
            DB::table('tempat')->delete();
            foreach (array_chunk($data['baris'], 1000) as $batch) {
                DB::table('tempat')->insert(array_map(fn ($b) => [
                    'nama' => $b[0],
                    'nama_cari' => Tempat::normalisasi($b[0]),
                    'jenis' => $b[1] === 0 ? 'jalan' : 'tempat',
                    'alamat' => $b[2],
                    'lat' => $b[3],
                    'lon' => $b[4],
                    'wilayah' => $data['wilayah'][$b[5]],
                ], $batch));
                $jumlah += count($batch);
            }
        });

        return $jumlah;
    }
}
