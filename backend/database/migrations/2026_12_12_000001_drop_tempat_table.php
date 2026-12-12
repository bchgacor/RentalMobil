<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fitur saran alamat dihapus; tabel tempat tidak dipakai lagi. down() membuat ulang skema dari create_tempat_table. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('tempat');
    }

    public function down(): void
    {
        Schema::create('tempat', function (Blueprint $t) {
            $t->id();
            $t->string('nama', 150);
            $t->string('nama_cari', 150)->index();
            $t->enum('jenis', ['jalan', 'tempat']);
            $t->string('alamat', 255);
            $t->decimal('lat', 9, 6);
            $t->decimal('lon', 9, 6);
            $t->enum('wilayah', ['Kota Malang', 'Kabupaten Malang', 'Kota Batu']);
        });
    }
};
