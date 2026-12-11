<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\Pelanggan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use App\Models\Tempat;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** GET /tempat/cari: tabel tempat sebagai sumber utama, Nominatim cadangan (selalu di-fake, tanpa jaringan sungguhan). */
class TempatCariTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/tempat/cari';

    private array $akun = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        
    }

    private function tempat(string $nama, string $jenis = 'tempat', string $alamat = 'Kota Malang', float $lat = -7.98, float $lon = 112.63): void
    {
        Tempat::create(['nama' => $nama, 'nama_cari' => Tempat::normalisasi($nama), 'jenis' => $jenis, 'alamat' => $alamat,
            'lat' => $lat, 'lon' => $lon, 'wilayah' => 'Kota Malang']);
    }

    private function item(string $nama, float $lon, float $lat, array $address = [], ?string $display = null): array
    {
        return ['name' => $nama, 'display_name' => $display ?? $nama.', Malang', 'lat' => (string) $lat, 'lon' => (string) $lon, 'address' => $address];
    }

    private function nominatim(array $item): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response($item)]);
    }

    private function user(string $peran = 'user'): Akun
    {
        return $this->akun[$peran] ??= $this->buatAkun($peran);
    }

    private function buatAkun(string $peran): Akun
    {
        $akun = Akun::create(['email' => $peran.'@mail.test', 'password' => 'rahasia123', 'role' => $peran, 'email_terverifikasi_at' => now()]);
        if ($peran === 'user') {
            Pelanggan::create(['id_akun' => $akun->id_akun, 'nama' => 'Budi', 'no_hp' => '081234567890', 'no_identitas' => '3573010000000001',
                'provinsi' => 'Jawa Timur', 'kota' => 'Kota Malang']);
        }

        return $akun;
    }

    /** $lepasGiliran: kosongkan slot 1 detik antarpanggilan supaya tes tidak saling menunggu. */
    private function cari(string $q, ?Akun $akun = null, bool $lepasGiliran = true)
    {
        if ($lepasGiliran) {
            Cache::forget('nominatim:giliran');
        }
        $this->app['auth']->forgetGuards();
        $token = ($akun ?? $this->user())->createToken('t', [$akun?->role ?? 'user'])->plainTextToken;

        return $this->withToken($token)->getJson(self::URL.'?q='.urlencode($q));
    }

    public function test_awalan_nama_dan_bentuk_respons(): void
    {
        $this->tempat('Jalan Ijen', 'jalan', 'Kota Malang', -7.9700, 112.6200);
        Http::fake();

        $this->cari('Jalan  Ij')->assertOk()->assertExactJson([
            'status' => 'berhasil', 'message' => 'Data berhasil ditemukan',
            'data' => [['nama' => 'Jalan Ijen', 'alamat' => 'Kota Malang', 'lat' => -7.97, 'lon' => 112.62]],
        ]);
    }

    public function test_awalan_kata_di_tengah_nama_ditemukan_tapi_potongan_kata_tidak(): void
    {
        $this->tempat('Jatim Park 1');
        $this->tempat('Jalan Galunggung', 'jalan');
        $this->tempat('Jalan Karangan'); // "anga" hanya potongan di tengah kata
        $this->nominatim([]); // hasil lokal 1 (<3) dan q >= 4 karakter: cadangan dipanggil tapi kosong

        $this->cari('park')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.nama', 'Jatim Park 1');
        $this->cari('galung')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.nama', 'Jalan Galunggung');
        $this->cari('ang')->assertOk()->assertJsonCount(0, 'data');
        Http::assertSentCount(2); // park dan galung; q 3 karakter ("ang") tidak memicu cadangan
    }

    public function test_urutan_awalan_nama_dulu_lalu_awalan_kata_nama_pendek_lebih_dulu_dan_jalan_tempat_bercampur(): void
    {
        $this->tempat('Taman Park Panjang Sekali Namanya');
        $this->tempat('Jatim Park');
        $this->tempat('Park Avenue Hotel');
        $this->tempat('Parkir Stasiun', 'jalan');
        $this->tempat('Park', 'jalan');
        Http::fake();

        $r = $this->cari('park')->assertOk();
        $this->assertSame(['Park', 'Parkir Stasiun', 'Park Avenue Hotel', 'Jatim Park', 'Taman Park Panjang Sekali Namanya'], array_column($r->json('data'), 'nama'));
    }

    public function test_maksimal_5_hasil(): void
    {
        foreach (range(1, 8) as $i) {
            $this->tempat("Hotel Malang {$i}");
        }
        Http::fake();

        $this->cari('hotel')->assertOk()->assertJsonCount(5, 'data');
        Http::assertNothingSent();
    }

    public function test_hasil_lokal_sedikit_digabung_dengan_nominatim_tanpa_duplikat_dan_parameter_sesuai_config(): void
    {
        $this->tempat('Alun-Alun Malang', 'tempat', 'Kota Malang', -7.9827, 112.6308);
        $this->nominatim([
            $this->item('Alun-Alun Malang', 112.6308, -7.9827, ['city' => 'Kota Malang']), // sudah ada di lokal
            $this->item('Alun Alun Batu', 112.5300, -7.8700, ['road' => 'Jalan Brantas', 'house_number' => '1', 'village' => 'Sisir', 'city_district' => 'Batu', 'city' => 'Kota Batu']),
            $this->item('Surabaya', 112.75, -7.25), // di luar bbox
        ]);

        $r = $this->cari('alun alun')->assertOk();
        $this->assertSame(['Alun-Alun Malang', 'Alun Alun Batu'], array_column($r->json('data'), 'nama'));
        $this->assertSame('Jalan Brantas 1, Sisir, Batu, Kota Batu', $r->json('data.1.alamat'));

        Http::assertSent(function ($r) {
            parse_str(parse_url($r->url(), PHP_URL_QUERY), $q);
            [$lonMin, $latMin, $lonMax, $latMax] = config('rental.nominatim.bbox');

            return str_contains($r->url(), '/search?') && $q['q'] === 'alun alun' && $q['limit'] === '5' && $q['format'] === 'jsonv2'
                && $q['bounded'] === '1' && $q['countrycodes'] === 'id' && $q['viewbox'] === implode(',', [$lonMin, $latMax, $lonMax, $latMin]);
        });
    }

    public function test_nominatim_tidak_dipanggil_bila_lokal_cukup_atau_q_kurang_dari_4_karakter(): void
    {
        foreach ([1, 2, 3] as $i) {
            $this->tempat("Kafe Merdeka {$i}");
        }
        Http::fake();

        $this->cari('kafe')->assertOk()->assertJsonCount(3, 'data'); // 3 hasil lokal = cukup
        $this->cari('xyz')->assertOk()->assertJsonCount(0, 'data'); // 3 karakter: tidak ada cadangan
        Http::assertNothingSent();
    }

    public function test_nominatim_gagal_tidak_merusak_hasil_lokal_dan_dicatat_satu_baris(): void
    {
        $this->tempat('Stasiun Malang');
        Log::spy();
        foreach (['500' => Http::response('boom internal', 500), 'koneksi' => Http::failedConnection(), 'rusak' => Http::response(['galat' => 'bukan daftar'])] as $kasus => $balasan) {
            Http::fake(['nominatim.openstreetmap.org/*' => $balasan]);
            $r = $this->cari('stasiun '.$kasus)->assertOk();
            $this->assertSame([], $r->json('data'));
        }

        Http::fake(['nominatim.openstreetmap.org/*' => Http::response('x', 500)]);
        $r = $this->cari('stasiun')->assertOk()->assertJsonPath('data.0.nama', 'Stasiun Malang');
        $this->assertStringNotContainsString('Nominatim', $r->getContent());
        Log::shouldHaveReceived('warning')->with(\Mockery::on(fn ($m) => str_contains($m, 'Nominatim gagal') && str_contains($m, 'HTTP 500')))->atLeast()->once();
    }

    public function test_503_hanya_bila_pencarian_lokal_gagal(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([$this->item('Ada', 112.63, -7.98)])]);
        Tempat::addGlobalScope('rusak', fn () => throw new \RuntimeException('db mati rahasia'));
        try {
            $r = $this->cari('malang')->assertStatus(503)->assertJsonPath('code', 'LAYANAN_PENCARIAN_TIDAK_TERSEDIA')->assertJsonPath('status', 'gagal');
            $this->assertStringNotContainsString('rahasia', $r->getContent());
            Http::assertNothingSent(); // Nominatim tidak dipakai menutupi galat lokal
        } finally {
            Tempat::clearBootedModels();
        }
    }

    public function test_hasil_nominatim_di_cache_dan_kegagalan_tidak_di_cache(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::sequence()
            ->push([$this->item('Stasiun Kota Baru', 112.6366, -7.9776)])
            ->push('x', 500)
            ->push([$this->item('Pulih', 112.63, -7.98)])]);

        $this->cari('Stasiun  Kota Baru')->assertOk();
        $this->cari(' stasiun kota baru ')->assertOk()->assertJsonPath('data.0.nama', 'Stasiun Kota Baru');
        Http::assertSentCount(1);

        $this->cari('pasar besar')->assertOk()->assertJsonCount(0, 'data');
        $this->cari('pasar besar')->assertOk()->assertJsonPath('data.0.nama', 'Pulih');
    }

    public function test_user_agent_memuat_nama_aplikasi_dan_kontak_dan_ada_batas_waktu_pendek(): void
    {
        config(['rental.nominatim.kontak' => 'admin@contoh.test']);
        $this->nominatim([]);

        $this->cari('malang')->assertOk();

        Http::assertSent(fn ($r) => str_contains($r->header('User-Agent')[0], config('app.name')) && str_contains($r->header('User-Agent')[0], 'admin@contoh.test'));
        $this->assertSame(3, config('rental.nominatim.timeout'));
    }

    public function test_satu_permintaan_keluar_per_detik_dan_giliran_penuh_melewati_cadangan_tanpa_menunggu(): void
    {
        $this->tempat('Pasar Besar');
        $this->nominatim([$this->item('Pasar Gadang', 112.63, -7.98)]);

        $this->cari('pasar', null, false)->assertOk()->assertJsonCount(2, 'data');
        $mulai = microtime(true);
        $this->cari('pasar lain', $this->user(), false)->assertOk()->assertJsonCount(0, 'data'); // slot terpakai: cadangan dilewati
        $this->assertLessThan(0.5, microtime(true) - $mulai);
        Http::assertSentCount(1);

        Cache::forget('nominatim:giliran'); // simulasi lewat 1 detik
        $this->cari('pasar lain', null, false)->assertOk()->assertJsonCount(1, 'data');
        Http::assertSentCount(2);
    }

    public function test_pencatatan_waktu_level_debug(): void
    {
        $this->nominatim([]);
        Log::spy();

        $this->cari('malang')->assertOk();

        Log::shouldHaveReceived('debug')->with('Pencarian alamat', \Mockery::on(fn ($c) => isset($c['total_ms'], $c['lokal_ms'], $c['tunggu_ms'], $c['nominatim_ms'])))->once();
    }

    public function test_q_hanya_tanda_baca_tidak_mencocokkan_semuanya(): void
    {
        $this->tempat('Hotel Malang');
        Http::fake();

        $this->cari('...')->assertOk()->assertJsonCount(0, 'data');
        $this->cari('%%%')->assertOk()->assertJsonCount(0, 'data');
        Http::assertNothingSent();
    }

    public function test_q_terlalu_pendek_atau_hilang_ditolak_tanpa_memanggil_nominatim(): void
    {
        Http::fake();

        $this->cari('ab')->assertStatus(422)->assertJsonPath('errors.q.0', 'Kata pencarian minimal 3 karakter');
        $this->cari(str_repeat('a', 101))->assertStatus(422)->assertJsonPath('errors.q.0', 'Kata pencarian maksimal 100 karakter');
        $this->cari('')->assertStatus(422)->assertJsonPath('errors.q.0', 'Kata pencarian wajib diisi');
        Http::assertNothingSent();
    }

    public function test_tanpa_login_ditolak_dan_admin_tidak_boleh(): void
    {
        Http::fake();

        $this->getJson(self::URL.'?q=malang')->assertUnauthorized();
        $this->cari('malang', $this->user('admin'))->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_batas_30_per_menit_per_akun_dengan_respons_429_seragam(): void
    {
        $this->nominatim([]);
        $a = $this->user();
        for ($i = 0; $i < 30; $i++) {
            $this->cari('malang', $a)->assertOk();
        }

        $this->cari('malang', $a)->assertStatus(429)->assertJsonPath('code', 'TERLALU_BANYAK_PERCOBAAN')->assertJsonPath('status', 'gagal');

        // Akun lain tidak ikut terkena
        $lain = Akun::create(['email' => 'lain@mail.test', 'password' => 'rahasia123', 'role' => 'user', 'email_terverifikasi_at' => now()]);
        $this->cari('malang', $lain)->assertOk();
    }
}
