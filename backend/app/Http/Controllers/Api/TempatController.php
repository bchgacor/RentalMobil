<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CariTempatRequest;
use App\Models\Tempat;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Saran alamat Malang Raya, hanya dari tabel tempat (awalan nama atau awalan kata).
 * 503 bila pencarian lokal gagal.
 */
class TempatController extends Controller
{
    public function cari(CariTempatRequest $request): JsonResponse
    {
        $cfg = config('rental.tempat');
        $q = Tempat::normalisasi($request->input('q'));

        try {
            // q hanya tanda baca: tidak ada yang dicari (dan LIKE kosong akan cocok dengan semuanya)
            $lokal = $q === '' ? [] : $this->lokal($q, $cfg['jumlah']);
        } catch (Throwable $e) {
            Log::warning('Pencarian alamat lokal gagal: '.class_basename($e).': '.mb_substr($e->getMessage(), 0, 80));
            throw new ApiException('Pencarian alamat sedang tidak tersedia, coba lagi sebentar lagi', 'LAYANAN_PENCARIAN_TIDAK_TERSEDIA', 503);
        }

        return response()->json(['data' => $lokal]);
    }

    /** Awalan nama dulu, lalu awalan kata di dalam nama; nama pendek lebih dulu. Jalan dan tempat bercampur. */
    private function lokal(string $q, int $jumlah): array
    {
        return Tempat::query()
            ->where(fn ($w) => $w->where('nama_cari', 'like', $q.'%')->orWhere('nama_cari', 'like', '% '.$q.'%'))
            ->orderByRaw('nama_cari like ? desc', [$q.'%'])
            ->orderByRaw('char_length(nama_cari)')
            ->orderBy('nama_cari')
            ->limit($jumlah)
            ->get(['nama', 'alamat', 'lat', 'lon'])
            ->map(fn ($t) => ['nama' => $t->nama, 'alamat' => $t->alamat, 'lat' => (float) $t->lat, 'lon' => (float) $t->lon])
            ->all();
    }
}
