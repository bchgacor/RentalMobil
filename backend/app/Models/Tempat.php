<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Jalan atau tempat bernama (data OpenStreetMap, lisensi ODbL; lihat README). */
class Tempat extends Model
{
    protected $table = 'tempat';

    public $timestamps = false;

    protected $guarded = [];

    /** Huruf kecil, selain huruf dan angka menjadi spasi, spasi dirapikan. Dipakai untuk nama_cari dan kata kunci. */
    public static function normalisasi(string $teks): string
    {
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($teks)));
    }
}
