<?php

return [
    // Tautan di email mengarah ke aplikasi tampilan (frontend)
    'frontend_url' => rtrim(env('FRONTEND_URL', 'http://localhost:5173'), '/'),

    // Masa berlaku token login (menit), berlaku sebagai idle timeout: setiap permintaan terautentikasi yang berhasil memperpanjang
    // expires_at (hanya bila sisa waktu tinggal separuh, lihat PerpanjangToken). Diatur lewat TOKEN_ADMIN_MENIT dan TOKEN_USER_MENIT.
    'token_admin_menit' => (int) env('TOKEN_ADMIN_MENIT', 120),
    'token_user_menit' => (int) env('TOKEN_USER_MENIT', 120),

    // Masa berlaku tautan verifikasi email (menit). Diatur lewat VERIFIKASI_MENIT; token reset kata sandi memakai reset_menit.
    'verifikasi_menit' => max(1, (int) env('VERIFIKASI_MENIT', 10)),
    // Akun user belum terverifikasi baru bisa ditimpa pendaftaran ulang (email sama) setelah sekian menit sejak dibuat.
    // Sebelum itu pendaftaran ulang ditolak, supaya orang lain tidak bisa memasang kata sandinya sendiri di akun yang baru dibuat.
    'daftar_ulang_tunggu_menit' => (int) env('DAFTAR_ULANG_TUNGGU_MENIT', 60),

    // Masa berlaku token reset kata sandi (menit)
    'reset_menit' => 60,

    // Akun admin awal (seeder). Kata sandi diatur lewat ADMIN_PASSWORD; kosong memakai nilai bawaan (ditolak di production).
    'admin_email' => env('ADMIN_EMAIL', 'admin@rental.test'),
    'admin_password' => env('ADMIN_PASSWORD') ?: 'rahasia1',
    'admin_nama' => env('ADMIN_NAMA', 'Admin Utama'),

    // Aturan tanggal pemesanan
    'maks_hari_ke_depan' => 30,
    'maks_durasi' => 30,
    'batas_bayar_menit' => 60,

    // Serah terima hanya pada atau setelah tgl_mulai, penyelesaian hanya pada atau setelah tgl_kembali. Matikan (RENTAL_BATASI_TANGGAL=false) untuk demo dan uji manual.
    'batasi_tanggal' => filter_var(env('RENTAL_BATASI_TANGGAL', true), FILTER_VALIDATE_BOOLEAN),

    // Jam serah lepas kunci (ambil di kantor atau diantar)
    'jam_serah_mulai' => '07:00',
    'jam_serah_akhir' => '21:00',

    // Kota yang dihitung Malang Raya (huruf kecil); selain itu luar_malang_raya
    'kota_malang_raya' => ['kota malang', 'kabupaten malang', 'kota batu'],

    // php artisan demo:reset: satu-satunya database yang boleh direset, dan folder upload milik aplikasi ini (per disk).
    // Nama lain ditolak. Diatur lewat DEMO_RESET_DATABASE; rentalmobil dan rentalmobil_test (proyek lain) selalu ditolak, apa pun isinya.
    'demo_reset_database' => env('DEMO_RESET_DATABASE', 'rental_mobil'),
    'demo_reset_terlarang' => ['rentalmobil', 'rentalmobil_test'],
    'folder_upload' => [
        'public' => ['tipe', 'profil'],
        'local' => ['jaminan', 'serah-terima', 'pengembalian'],
    ],

    // Tempat sampah tipe dan unit: lama (hari) sebelum dibuang permanen oleh `php artisan sampah:bersihkan` (terjadwal harian)
    'hari_sampah' => (int) env('HARI_SAMPAH', 30),

    // Interval servis bawaan (km); nilai aktif ada di tabel pengaturan
    'interval_km' => 5000,
    'interval_bulan' => 6,

    // Saran alamat (GET /tempat/cari): sumber utama tabel tempat (database/data/tempat.json.gz, php artisan tempat:ambil lalu
    // tempat:impor); Nominatim hanya cadangan bila hasil lokal kurang dari min_lokal dan q minimal min_q_cadangan karakter.
    // Data dari OpenStreetMap (c) para kontributor OpenStreetMap, lisensi ODbL, diambil lewat Overpass API.
    // wilayah = ID relasi administrasi OSM (terverifikasi lewat Overpass 2026-12-08: name, admin_level=5, boundary=administrative).
    'tempat' => [
        'berkas' => database_path('data/tempat.json.gz'),
        'overpass_url' => env('OVERPASS_URL', 'https://overpass-api.de/api/interpreter'),
        'wilayah' => ['Kota Malang' => 9674151, 'Kota Batu' => 9674153, 'Kabupaten Malang' => 9674152],
        'jumlah' => 5,
        'min_lokal' => 3,
        'min_q_cadangan' => 4,
    ],

    // Cadangan: Nominatim (OpenStreetMap, gratis). NOMINATIM_URL bisa diarahkan ke instance sendiri.
    // Aturan layanan publik: maksimal 1 permintaan per detik untuk seluruh aplikasi dan User-Agent yang mengidentifikasi
    // aplikasi; NOMINATIM_KONTAK (email atau URL kontak, bukan rahasia) ikut dikirim di User-Agent.
    // bbox = [lon_min, lat_min, lon_max, lat_max]: gabungan kotak pembatas relasi administrasi OSM
    // Kota Malang (9674151), Kabupaten Malang (9674152) dan Kota Batu (9674153), diambil dari Nominatim
    // (nominatim.openstreetmap.org/search?format=json) pada 2026-12-08. Lat min -8.4639336 dan lon max 112.9564715 dari
    // Kab. Malang, lat max -7.7238778 dari Kota Batu, lon min 112.2874069 dari Kab. Malang. Dibulatkan keluar 4 desimal.
    // Parameter viewbox Nominatim berurutan lon_min,lat_max,lon_max,lat_min (BERBEDA dari urutan bbox di atas); controller menyusun ulang.
    'nominatim' => [
        'url' => rtrim(env('NOMINATIM_URL', 'https://nominatim.openstreetmap.org'), '/'),
        'kontak' => trim((string) env('NOMINATIM_KONTAK', '')),
        'jumlah' => 5,
        'timeout' => (int) env('NOMINATIM_TIMEOUT', 3), // tanpa retry: cadangan tidak boleh memperlambat jawaban
        'connect_timeout' => (int) env('NOMINATIM_CONNECT_TIMEOUT', 2),
        'tunggu_maks_ms' => 0, // 1 permintaan keluar per detik untuk seluruh aplikasi; giliran penuh = cadangan dilewati, tidak menunggu
        'cache_menit' => 24 * 60,
        'bbox' => [112.2874, -8.4640, 112.9565, -7.7238],
    ],
];
