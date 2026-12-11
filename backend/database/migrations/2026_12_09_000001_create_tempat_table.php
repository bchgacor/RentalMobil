<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sumber utama saran alamat (GET /tempat/cari): nama jalan dan tempat bernama Malang Raya dari OpenStreetMap. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tempat', function (Blueprint $t) {
            $t->id();
            $t->string('nama', 150);
            $t->string('nama_cari', 150)->index(); // huruf kecil tanpa tanda baca; LIKE 'kata%' memakai indeks ini
            $t->enum('jenis', ['jalan', 'tempat']);
            $t->string('alamat', 255);
            $t->decimal('lat', 9, 6);
            $t->decimal('lon', 9, 6);
            $t->enum('wilayah', ['Kota Malang', 'Kabupaten Malang', 'Kota Batu']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tempat');
    }
};
