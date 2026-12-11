<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CariTempatRequest;
use App\Models\Tempat;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Saran alamat Malang Raya. Sumber utama tabel tempat (awalan nama atau awalan kata); Nominatim hanya cadangan
 * bila hasil lokal sedikit. 503 hanya bila pencarian lokal sendiri gagal.
 */
class TempatController extends Controller
{
    private const KUNCI_GILIRAN = 'nominatim:giliran';

    public function cari(CariTempatRequest $request): JsonResponse
    {
        $mulai = microtime(true);
        $cfg = config('rental.tempat');
        $q = Tempat::normalisasi($request->input('q'));
        $waktu = ['tunggu_ms' => 0, 'nominatim_ms' => null];

        try {
            // q hanya tanda baca: tidak ada yang dicari (dan LIKE kosong akan cocok dengan semuanya)
            $lokal = $q === '' ? [] : $this->lokal($q, $cfg['jumlah']);
        } catch (Throwable $e) {
            Log::warning('Pencarian alamat lokal gagal: '.class_basename($e).': '.mb_substr($e->getMessage(), 0, 80));
            throw new ApiException('Pencarian alamat sedang tidak tersedia, coba lagi sebentar lagi', 'LAYANAN_PENCARIAN_TIDAK_TERSEDIA', 503);
        }
        $lokalMs = (int) ((microtime(true) - $mulai) * 1000);

        $hasil = $lokal;
        if (count($lokal) < $cfg['min_lokal'] && mb_strlen($q) >= $cfg['min_q_cadangan']) {
            $ada = array_flip(array_map(fn ($h) => Tempat::normalisasi($h['nama']), $lokal));
            foreach ($this->cadangan($q, $waktu) as $h) {
                if (! isset($ada[Tempat::normalisasi($h['nama'])])) {
                    $hasil[] = $h;
                }
            }
            $hasil = array_slice($hasil, 0, $cfg['jumlah']);
        }

        // Pemantauan: level debug (LOG_LEVEL=debug); tunggu_ms = menunggu giliran 1 per detik, nominatim_ms = panggilan HTTP
        Log::debug('Pencarian alamat', ['q' => $q, 'lokal' => count($lokal), 'hasil' => count($hasil), 'lokal_ms' => $lokalMs,
            'total_ms' => (int) ((microtime(true) - $mulai) * 1000)] + $waktu);

        return response()->json(['data' => $hasil]);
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

    /** Cadangan; kegagalan apa pun hanya dicatat satu baris dan menghasilkan daftar kosong (tidak di-cache). */
    private function cadangan(string $q, array &$waktu): array
    {
        $cfg = config('rental.nominatim');
        $kunci = 'tempat:'.sha1($q);
        if (is_array($ada = Cache::get($kunci))) {
            return $ada;
        }
        $mulai = microtime(true);
        try {
            $tunggu = microtime(true);
            $dapat = $this->giliran($cfg['tunggu_maks_ms']);
            $waktu['tunggu_ms'] = (int) ((microtime(true) - $tunggu) * 1000);
            if (! $dapat) {
                return []; // 1 per detik sudah terpakai; cadangan dilewati
            }
            $hasil = $this->nominatim($q, $cfg);
            Cache::put($kunci, $hasil, now()->addMinutes($cfg['cache_menit']));

            return $hasil;
        } catch (Throwable $e) {
            Log::warning(sprintf('Cadangan Nominatim gagal: %s', $e instanceof \Illuminate\Http\Client\RequestException
                ? 'HTTP '.$e->response->status() : class_basename($e).': '.mb_substr($e->getMessage(), 0, 80)));

            return [];
        } finally {
            $waktu['nominatim_ms'] = (int) ((microtime(true) - $mulai) * 1000) - $waktu['tunggu_ms'];
        }
    }

    private function nominatim(string $q, array $cfg): array
    {
        [$lonMin, $latMin, $lonMax, $latMax] = $cfg['bbox'];
        $agen = config('app.name').' (rental mobil Malang'.($cfg['kontak'] !== '' ? '; '.$cfg['kontak'] : '').')';
        $item = Http::timeout($cfg['timeout'])->connectTimeout($cfg['connect_timeout'])->withUserAgent($agen)
            ->get($cfg['url'].'/search', [
                'format' => 'jsonv2',
                'q' => $q,
                'limit' => $cfg['jumlah'],
                'addressdetails' => 1,
                'accept-language' => 'id',
                'countrycodes' => 'id',
                // Nominatim: lon_min,lat_max,lon_max,lat_min (bbox config: lon_min,lat_min,lon_max,lat_max)
                'viewbox' => implode(',', [$lonMin, $latMax, $lonMax, $latMin]),
                'bounded' => 1,
            ])->throw()->json();
        if (! is_array($item) || ! array_is_list($item)) {
            throw new \UnexpectedValueException('respons tidak dikenali');
        }

        $hasil = [];
        foreach ($item as $r) {
            $lon = $r['lon'] ?? null;
            $lat = $r['lat'] ?? null;
            if (! is_numeric($lon) || ! is_numeric($lat) || $lon < $lonMin || $lon > $lonMax || $lat < $latMin || $lat > $latMax) {
                continue;
            }
            $alamat = $this->alamat($r['address'] ?? []);
            $nama = trim((string) ($r['name'] ?? ''));
            if ($nama === '') {
                $nama = trim(explode(',', (string) ($r['display_name'] ?? ''))[0]);
            }
            $hasil[mb_strtolower($nama.'|'.$alamat)] ??= ['nama' => $nama, 'alamat' => $alamat, 'lat' => (float) $lat, 'lon' => (float) $lon];
        }

        return array_values($hasil);
    }

    /** Jalan, kelurahan/desa, kecamatan, kota/kabupaten yang tersedia; bagian kembar berurutan digabung. */
    private function alamat(array $a): string
    {
        $pilih = fn (array $kunci) => collect($kunci)->map(fn ($k) => trim((string) ($a[$k] ?? '')))->first(fn ($v) => $v !== '') ?? '';
        $jalan = trim($pilih(['road', 'pedestrian', 'footway']).' '.($a['house_number'] ?? ''));
        $bagian = [$jalan, $pilih(['village', 'suburb', 'neighbourhood', 'quarter']), $pilih(['city_district', 'district', 'municipality']), $pilih(['city', 'town', 'county'])];

        $hasil = [];
        foreach ($bagian as $b) {
            if ($b !== '' && mb_strtolower($b) !== mb_strtolower(end($hasil) ?: '')) {
                $hasil[] = $b;
            }
        }

        return implode(', ', $hasil);
    }

    /** Satu permintaan keluar per detik untuk seluruh aplikasi: slot atomik berumur 1 detik; menunggu paling lama $maksMs (0 = tidak menunggu). */
    private function giliran(int $maksMs): bool
    {
        $batas = microtime(true) + $maksMs / 1000;
        while (! Cache::add(self::KUNCI_GILIRAN, 1, 1)) {
            if (microtime(true) >= $batas) {
                return false;
            }
            usleep(100_000);
        }

        return true;
    }
}
