<?php

namespace Tests\Feature;

use App\Models\Akun;
use App\Models\Pelanggan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use App\Models\Tempat;
use Tests\TestCase;

/** GET /tempat/cari: hanya dari tabel tempat; tes memastikan tidak ada panggilan HTTP keluar. */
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

    private function cari(string $q, ?Akun $akun = null)
    {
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
        Http::fake();

        $this->cari('park')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.nama', 'Jatim Park 1');
        $this->cari('galung')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.nama', 'Jalan Galunggung');
        $this->cari('ang')->assertOk()->assertJsonCount(0, 'data');
        Http::assertNothingSent();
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

    public function test_503_hanya_bila_pencarian_lokal_gagal(): void
    {
        Http::fake();
        Tempat::addGlobalScope('rusak', fn () => throw new \RuntimeException('db mati rahasia'));
        try {
            $r = $this->cari('malang')->assertStatus(503)->assertJsonPath('code', 'LAYANAN_PENCARIAN_TIDAK_TERSEDIA')->assertJsonPath('status', 'gagal');
            $this->assertStringNotContainsString('rahasia', $r->getContent());
            Http::assertNothingSent();
        } finally {
            Tempat::clearBootedModels();
        }
    }

    public function test_q_hanya_tanda_baca_tidak_mencocokkan_semuanya(): void
    {
        $this->tempat('Hotel Malang');
        Http::fake();

        $this->cari('...')->assertOk()->assertJsonCount(0, 'data');
        $this->cari('%%%')->assertOk()->assertJsonCount(0, 'data');
        Http::assertNothingSent();
    }

    public function test_q_terlalu_pendek_atau_hilang_ditolak_tanpa_memanggil_layanan_luar(): void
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
        Http::fake();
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
