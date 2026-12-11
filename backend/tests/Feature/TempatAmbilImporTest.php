<?php

namespace Tests\Feature;

use App\Models\Tempat;
use Database\Seeders\TempatSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** tempat:ambil (Overpass di-fake, tanpa jaringan) dan tempat:impor / TempatSeeder (idempoten). */
class TempatAmbilImporTest extends TestCase
{
    use RefreshDatabase;

    private string $berkas;

    private string $sementara;

    protected function setUp(): void
    {
        parent::setUp();
        $this->berkas = sys_get_temp_dir().'/tempat-tes-'.uniqid().'.json.gz';
        $this->sementara = sys_get_temp_dir().'/tempat-sem-'.uniqid();
    }

    protected function tearDown(): void
    {
        @unlink($this->berkas);
        array_map('unlink', glob($this->sementara.'/*') ?: []);
        @rmdir($this->sementara);
        parent::tearDown();
    }

    private function fakeOverpass(): void
    {
        $jalan = [
            ['type' => 'way', 'id' => 1, 'center' => ['lat' => -7.90, 'lon' => 112.60], 'tags' => ['name' => 'Jalan Ijen', 'highway' => 'residential']],
            ['type' => 'way', 'id' => 2, 'center' => ['lat' => -7.91, 'lon' => 112.61], 'tags' => ['name' => 'jalan ijen', 'highway' => 'residential']],
            ['type' => 'way', 'id' => 3, 'center' => ['lat' => -7.92, 'lon' => 112.62], 'tags' => ['name' => 'Jalan Ijen', 'highway' => 'residential']],
            ['type' => 'way', 'id' => 4, 'center' => ['lat' => -7.95, 'lon' => 112.65], 'tags' => ['name' => '...', 'highway' => 'residential']],
        ];
        $tempat = [
            ['type' => 'node', 'id' => 10, 'lat' => -7.98, 'lon' => 112.63, 'tags' => ['name' => 'Hotel Tugu', 'addr:street' => 'Jalan Tugu', 'addr:housenumber' => '3', 'addr:suburb' => 'Klojen']],
            ['type' => 'way', 'id' => 11, 'center' => ['lat' => -7.97, 'lon' => 112.62], 'tags' => ['name' => 'Kampus UB']],
        ];
        Http::fake(fn ($r) => Http::response(['elements' => str_contains($r['data'], 'highway') ? $jalan : $tempat]));
    }

    public function test_ambil_menulis_berkas_dengan_jalan_digabung_dan_alamat_dari_tag_atau_wilayah(): void
    {
        $this->fakeOverpass();

        $this->assertSame(0, Artisan::call('tempat:ambil', ['--keluaran' => $this->berkas, '--jeda' => 0, '--backoff' => 0, '--sementara' => $this->sementara]));

        $data = json_decode(gzdecode(file_get_contents($this->berkas)), true);
        $this->assertSame(['Kota Malang', 'Kota Batu', 'Kabupaten Malang'], $data['wilayah']);
        $this->assertStringContainsString('ODbL', $data['lisensi']);
        $kotaMalang = array_values(array_filter($data['baris'], fn ($b) => $b[5] === 0));
        // 1 jalan (3 segmen digabung; "..." dibuang) + 2 tempat
        $this->assertCount(3, $kotaMalang);
        $this->assertSame(['Jalan Ijen', 0, 'Kota Malang', -7.91, 112.61], array_slice($kotaMalang[0], 0, 5)); // segmen terdekat ke rata-rata
        $this->assertSame('Jalan Tugu 3, Klojen, Kota Malang', $kotaMalang[1][2]);
        $this->assertSame('Kota Malang', $kotaMalang[2][2]);
        // ID relasi administrasi dipakai sebagai area Overpass (3600000000 + id)
        Http::assertSent(fn ($r) => str_contains($r['data'], 'area(id:3609674151)'));
        // Fake mengembalikan elemen yang sama untuk tiap wilayah: tempat (ID OSM sama) tidak digandakan, jalan satu baris per wilayah
        $this->assertCount(5, $data['baris']);
    }

    public function test_ambil_gagal_tidak_menimpa_berkas_lama(): void
    {
        file_put_contents($this->berkas, 'lama');
        Http::fake(['*' => Http::response('x', 400)]);

        $this->assertSame(1, Artisan::call('tempat:ambil', ['--keluaran' => $this->berkas, '--jeda' => 0, '--backoff' => 0, '--sementara' => $this->sementara]));
        $this->assertSame('lama', file_get_contents($this->berkas));
    }

    private function opsi(array $tambah = []): array
    {
        return $tambah + ['--keluaran' => $this->berkas, '--jeda' => 0, '--backoff' => 0, '--sementara' => $this->sementara];
    }

    public function test_ambil_melanjutkan_setelah_gagal_di_tengah_tanpa_mengulang_langkah_selesai(): void
    {
        file_put_contents($this->berkas, 'lama');
        $penuh = true;
        Http::fake(function ($r) use (&$penuh) {
            return $penuh && str_contains($r['data'], 'area(id:3609674153)') ? Http::response('penuh', 502) : Http::response(['elements' => []]);
        });

        $this->assertSame(1, Artisan::call('tempat:ambil', $this->opsi()));
        $this->assertSame('lama', file_get_contents($this->berkas)); // berkas lama utuh
        $this->assertCount(2, glob($this->sementara.'/*.json')); // jalan dan tempat Kota Malang tersimpan

        $penuh = false;
        $this->assertSame(0, Artisan::call('tempat:ambil', $this->opsi()));
        Http::assertSentCount(10); // 2 Kota Malang (tidak diulang) + 4 percobaan Batu gagal + 4 langkah sisa
        $this->assertSame([], json_decode(gzdecode(file_get_contents($this->berkas)), true)['baris']);
        $this->assertSame([], glob($this->sementara.'/*.json')); // dibersihkan setelah sukses
    }

    public function test_ambil_dengan_ulang_memulai_dari_awal(): void
    {
        $this->fakeOverpass();
        mkdir($this->sementara);
        $basi = $this->sementara.'/basi.json';
        file_put_contents($basi, '[]');

        $this->assertSame(0, Artisan::call('tempat:ambil', $this->opsi(['--ulang' => true])));
        $this->assertFileDoesNotExist($basi);
        Http::assertSentCount(6);
    }

    public function test_ambil_memakai_url_overpass_dari_konfigurasi(): void
    {
        config(['rental.tempat.overpass_url' => 'https://cadangan.test/api/interpreter']);
        $this->fakeOverpass();

        Artisan::call('tempat:ambil', $this->opsi());
        Http::assertSent(fn ($r) => $r->url() === 'https://cadangan.test/api/interpreter');
    }

    public function test_impor_idempoten_dan_menormalisasi_nama_cari(): void
    {
        $this->fakeOverpass();
        Artisan::call('tempat:ambil', ['--keluaran' => $this->berkas, '--jeda' => 0, '--backoff' => 0, '--sementara' => $this->sementara]);

        $this->assertSame(0, Artisan::call('tempat:impor', ['--berkas' => $this->berkas]));
        $this->assertSame(0, Artisan::call('tempat:impor', ['--berkas' => $this->berkas]));

        $this->assertSame(5, Tempat::count());
        $this->assertSame('hotel tugu', Tempat::where('nama', 'Hotel Tugu')->value('nama_cari'));
        $this->assertSame('jalan', Tempat::where('nama', 'Jalan Ijen')->where('wilayah', 'Kota Batu')->value('jenis'));
    }

    public function test_impor_tanpa_berkas_gagal_dengan_pesan_dan_tidak_mengosongkan_tabel(): void
    {
        Tempat::create(['nama' => 'Lama', 'nama_cari' => 'lama', 'jenis' => 'tempat', 'alamat' => 'x', 'lat' => -7.9, 'lon' => 112.6, 'wilayah' => 'Kota Malang']);

        $this->assertSame(1, Artisan::call('tempat:impor', ['--berkas' => $this->berkas]));
        $this->assertSame(1, Tempat::count());
    }

    public function test_seeder_memuat_bila_berkas_ada_dan_dilewati_bila_tidak(): void
    {
        config(['rental.tempat.berkas' => $this->berkas]);
        $this->seed(TempatSeeder::class); // berkas belum ada: tidak error
        $this->assertSame(0, Tempat::count());

        $this->fakeOverpass();
        Artisan::call('tempat:ambil', ['--keluaran' => $this->berkas, '--jeda' => 0, '--backoff' => 0, '--sementara' => $this->sementara]);
        $this->seed(TempatSeeder::class);
        $this->seed(TempatSeeder::class);
        $this->assertSame(5, Tempat::count());
    }
}
