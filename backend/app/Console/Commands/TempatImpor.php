<?php

namespace App\Console\Commands;

use App\Services\TempatImpor as Impor;
use Illuminate\Console\Command;
use RuntimeException;

class TempatImpor extends Command
{
    protected $signature = 'tempat:impor {--berkas= : Lokasi berkas .json.gz (bawaan database/data/tempat.json.gz)}';

    protected $description = 'Muat data jalan dan tempat (hasil tempat:ambil) ke tabel tempat. Mengosongkan tabel lalu mengisi ulang';

    public function handle(Impor $impor): int
    {
        ini_set('memory_limit', '512M');
        try {
            $n = $impor->jalankan($this->option('berkas') ?: null);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info("Dimuat {$n} baris ke tabel tempat.");

        return self::SUCCESS;
    }
}
