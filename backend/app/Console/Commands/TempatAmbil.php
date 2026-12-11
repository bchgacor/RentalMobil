<?php

namespace App\Console\Commands;

use App\Models\Tempat;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Mengambil nama jalan dan tempat bernama Malang Raya dari OpenStreetMap lewat Overpass API, lalu menulisnya ke
 * database/data/tempat.json.gz. Dijalankan sekali (atau saat data perlu disegarkan), butuh jaringan, tidak menyentuh database.
 * Muat ke tabel dengan `php artisan tempat:impor`.
 *
 * Sumber data: (c) para kontributor OpenStreetMap, lisensi Open Database License (ODbL) 1.0, https://www.openstreetmap.org/copyright
 * Bila data ini ditampilkan ke pengguna, atribusi itu wajib dicantumkan (lihat README).
 *
 * Format berkas (JSON, gzip): {sumber, lisensi, diambil, wilayah: [nama...], baris: [[nama, jenis(0 jalan|1 tempat), alamat, lat, lon, indeks wilayah]...]}
 */
class TempatAmbil extends Command
{
    protected $signature = 'tempat:ambil {--keluaran= : Berkas tujuan (bawaan database/data/tempat.json.gz)} {--jeda=10 : Detik jeda antarlangkah} {--ulang : Mulai dari awal dan hapus berkas sementara} {--sementara= : Folder hasil sementara (bawaan storage/app/tempat-ambil)} {--backoff=15 : Detik tunggu pertama saat server sibuk (dikali 1, 2, 4)}';

    protected $description = 'Ambil jalan dan tempat bernama Malang Raya dari OpenStreetMap (Overpass) ke berkas data. Dapat dilanjutkan bila gagal; tidak menyentuh database';

    private const JALAN = 'way["name"]["highway"~"^(motorway|trunk|primary|secondary|tertiary|unclassified|residential|living_street|pedestrian|road)(_link)?$"]';

    /** Tempat berguna untuk pengantaran: hotel, makan, sekolah/kampus, rumah sakit, ibadah, transportasi, wisata, belanja, kantor pemerintah. */
    private const TEMPAT = [
        'nwr["name"]["amenity"~"^(restaurant|cafe|school|college|university|hospital|place_of_worship|bus_station|townhall|courthouse)$"]',
        'nwr["name"]["tourism"~"^(hotel|guest_house|hostel|motel|resort|attraction|museum|theme_park|zoo)$"]',
        'nwr["name"]["railway"="station"]',
        'nwr["name"]["aeroway"~"^(aerodrome|terminal)$"]',
        'nwr["name"]["shop"="mall"]',
        'nwr["name"]["office"="government"]',
    ];

    public function handle(): int
    {
        ini_set('memory_limit', '1024M');
        $wilayah = array_keys(config('rental.tempat.wilayah'));
        $sementara = $this->option('sementara') ?: storage_path('app/tempat-ambil');
        if ($this->option('ulang')) {
            array_map('unlink', glob($sementara.'/*.json') ?: []);
        }
        @mkdir($sementara, 0777, true);

        $langkah = [];
        foreach (config('rental.tempat.wilayah') as $nama => $relasi) {
            $langkah[] = [$nama, $relasi, 'jalan', [self::JALAN.'(area.a);']];
            $langkah[] = [$nama, $relasi, 'tempat', array_map(fn ($f) => $f.'(area.a);', self::TEMPAT)];
        }

        $total = count($langkah);
        $perlu = false; // sudah memanggil Overpass: beri jeda sebelum panggilan berikutnya
        foreach ($langkah as $i => [$nama, $relasi, $jenis, $filter]) {
            $berkas = $sementara.'/'.md5($nama.$jenis).'.json';
            $label = ($i + 1)."/{$total} {$jenis} {$nama}";
            if (is_file($berkas)) {
                $this->line("[{$label}] sudah ada, dilewati");

                continue;
            }
            if ($perlu) {
                sleep(max(0, (int) $this->option('jeda'))); // Overpass publik membatasi beban per pengguna
            }
            $this->line("[{$label}] mengambil (relasi {$relasi}) ...");
            try {
                $elemen = $this->overpass($relasi, $filter, $label);
            } catch (Throwable $e) {
                $this->error("Gagal di langkah {$label}: ".mb_substr($e->getMessage(), 0, 200).'. Jalankan ulang perintah yang sama untuk melanjutkan (--ulang untuk mulai dari awal). Berkas tujuan tidak diubah.');

                return self::FAILURE;
            }
            $perlu = true;
            file_put_contents($berkas.'.tmp', json_encode($elemen));
            rename($berkas.'.tmp', $berkas);
            $this->line('  '.count($elemen).' elemen tersimpan');
        }

        // Semua langkah selesai: olah berurutan (penghapusan ganda lintas langkah bergantung urutan)
        $baris = [];
        $dilihat = []; // tipe/id OSM yang sudah masuk (batas wilayah tidak boleh menggandakan tempat)
        foreach ($langkah as [$nama, , $jenis]) {
            $elemen = json_decode(file_get_contents($sementara.'/'.md5($nama.$jenis).'.json'), true);
            $hasil = $jenis === 'jalan' ? self::olahJalan($elemen, $nama) : self::olahTempat($elemen, $nama, $dilihat);
            $indeks = array_search($nama, $wilayah, true);
            foreach ($hasil as $b) {
                $baris[] = [$b[0], $b[1], $b[2], $b[3], $b[4], $indeks];
            }
        }

        $tujuan = $this->option('keluaran') ?: config('rental.tempat.berkas');
        $isi = gzencode(json_encode([
            'sumber' => 'OpenStreetMap contributors (Overpass API)',
            'lisensi' => 'ODbL 1.0 https://www.openstreetmap.org/copyright',
            'diambil' => now()->toDateString(),
            'wilayah' => $wilayah,
            'baris' => $baris,
        ], JSON_UNESCAPED_UNICODE), 9);
        @mkdir(dirname($tujuan), 0777, true);
        file_put_contents($tujuan.'.tmp', $isi);
        rename($tujuan.'.tmp', $tujuan);
        array_map('unlink', glob($sementara.'/*.json') ?: []);

        $this->info(sprintf('Selesai: %d baris, %.1f KB (%s)', count($baris), strlen($isi) / 1024, $tujuan));

        return self::SUCCESS;
    }

    /** Satu kueri Overpass untuk satu relasi administrasi (area id = 3600000000 + id relasi); diulang dengan backoff 1x, 2x, 4x bila server sibuk. */
    private function overpass(int $relasi, array $filter, string $label): array
    {
        $kueri = '[out:json][timeout:240];area(id:'.(3600000000 + $relasi).')->.a;('.implode('', $filter).');out center tags;';
        $tunggu = max(0, (int) $this->option('backoff'));
        for ($coba = 0; ; $coba++) {
            try {
                $r = Http::asForm()->timeout(300)->connectTimeout(15)
                    ->withUserAgent(config('app.name').' (rental mobil Malang; tempat:ambil)')
                    ->post(config('rental.tempat.overpass_url'), ['data' => $kueri])
                    ->throw();
                break;
            } catch (Throwable $e) {
                $sibuk = $e instanceof ConnectionException
                    || ($e instanceof RequestException && in_array($e->response->status(), [429, 502, 503, 504]));
                if (! $sibuk || $coba >= 3) {
                    throw $e;
                }
                $detik = $tunggu * (2 ** $coba);
                $this->warn("  [{$label}] server sibuk ({$e->getCode()}), coba lagi ".($coba + 1)."/3 dalam {$detik} detik ...");
                sleep($detik);
            }
        }
        $elemen = $r->json('elements');
        if (! is_array($elemen)) {
            throw new \UnexpectedValueException('respons Overpass tidak dikenali');
        }

        return $elemen;
    }

    /** Satu baris per nama jalan (tanpa beda huruf besar kecil) per wilayah; titiknya segmen yang paling dekat ke rata-rata semua segmen. */
    public static function olahJalan(array $elemen, string $wilayah): array
    {
        $grup = [];
        foreach ($elemen as $e) {
            $nama = trim((string) ($e['tags']['name'] ?? ''));
            $lat = $e['center']['lat'] ?? $e['lat'] ?? null;
            $lon = $e['center']['lon'] ?? $e['lon'] ?? null;
            $kunci = Tempat::normalisasi($nama);
            if ($kunci === '' || mb_strlen($nama) > 150 || $lat === null || $lon === null) {
                continue;
            }
            $grup[$kunci]['nama'] ??= $nama;
            $grup[$kunci]['titik'][] = [$lat, $lon];
        }

        $baris = [];
        foreach ($grup as $g) {
            $n = count($g['titik']);
            $rLat = array_sum(array_column($g['titik'], 0)) / $n;
            $rLon = array_sum(array_column($g['titik'], 1)) / $n;
            usort($g['titik'], fn ($a, $b) => (($a[0] - $rLat) ** 2 + ($a[1] - $rLon) ** 2) <=> (($b[0] - $rLat) ** 2 + ($b[1] - $rLon) ** 2));
            $baris[] = [$g['nama'], 0, $wilayah, round($g['titik'][0][0], 6), round($g['titik'][0][1], 6)];
        }

        return $baris;
    }

    /** Tempat bernama. Alamat dari addr:* (jalan dan nomor, kelurahan/desa/kecamatan) lalu nama wilayah; tanpa addr:* hanya nama wilayah. */
    public static function olahTempat(array $elemen, string $wilayah, array &$dilihat = []): array
    {
        $baris = [];
        foreach ($elemen as $e) {
            $t = $e['tags'] ?? [];
            $nama = trim((string) ($t['name'] ?? ''));
            $lat = $e['center']['lat'] ?? $e['lat'] ?? null;
            $lon = $e['center']['lon'] ?? $e['lon'] ?? null;
            $id = ($e['type'] ?? '?').'/'.($e['id'] ?? '?');
            if (Tempat::normalisasi($nama) === '' || mb_strlen($nama) > 150 || $lat === null || $lon === null || isset($dilihat[$id])) {
                continue;
            }
            $dilihat[$id] = true;
            $jalan = trim(($t['addr:street'] ?? '').' '.($t['addr:housenumber'] ?? ''));
            $kel = $t['addr:suburb'] ?? $t['addr:village'] ?? $t['addr:subdistrict'] ?? $t['addr:district'] ?? '';
            $alamat = implode(', ', array_filter([$jalan, trim($kel), $wilayah], fn ($x) => $x !== ''));
            $baris[] = [$nama, 1, mb_substr($alamat, 0, 255), round($lat, 6), round($lon, 6)];
        }

        return $baris;
    }
}
