# Jamu Mak Yuli

Toko online **Jamu Mak Yuli**: ramuan rempah kering untuk ikhtiar program hamil pasutri, direbus sendiri di rumah. Semangat menjemput buah hati ❤️

![PHP](https://img.shields.io/badge/PHP-8.3-777BB4)
![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20)
![Livewire](https://img.shields.io/badge/Livewire-4-4E56A6)
![Tailwind CSS](https://img.shields.io/badge/Tailwind-4-38BDF8)

## Fitur

**Toko**
- Beranda dengan slider, sorotan Paket Promil, dan katalog ramuan rempah.
- Katalog dengan pencarian, filter kategori dan harga, serta halaman detail produk dengan sisa stok. Produk yang habis berlabel "Habis".
- Keranjang dan wishlist.
- Checkout dengan alamat bertingkat (provinsi, kota, kecamatan, kelurahan) dan ongkir JNE atau J&T.
- Pembayaran transfer bank dengan kode unik. Pembeli mengunggah bukti transfer di halaman pesanan, lalu admin memverifikasi dan menandai lunas. Midtrans siap dinyalakan kembali lewat `.env`.
- Konfirmasi pesanan via WhatsApp, lacak pesanan, dan invoice.
- Halaman Tentang Kami, FAQ, kebijakan, dan syarat reseller.
- Akun pelanggan: riwayat pesanan, notifikasi, wishlist, dan passkey. Checkout juga bisa tanpa akun.

**Panel admin**
- Produk, kategori, pesanan (resi manual, label pengiriman thermal, invoice PDF), slide, testimoni, halaman, pengaturan, dan pengguna.
- Gambar yang diunggah otomatis dikompres ke WebP.
- Bukti transfer diperiksa ketat (hanya JPG, PNG, WebP asli, tanpa kode tersisip), disimpan privat sebagai WebP, dan hanya bisa dibuka pembeli dan admin.

**Sedang dinonaktifkan**
- Stok opname, impor dan ekspor Excel, serta laporan penjualan. Halamannya dimatikan lewat `disabled_pages` di `config/storefront.php` dan membalas 404.
- Varian produk dan tombol di slide disembunyikan lewat `hidden` di file yang sama.

## Teknologi

| Area | Stack |
|------|-------|
| Backend | Laravel 13, PHP 8.3 |
| Frontend | Livewire 4, Flux UI 2, Alpine.js, Tailwind CSS 4, Vite |
| Database | MySQL |
| Pembayaran | Transfer bank manual (Midtrans Snap bisa dinyalakan) |
| Ongkir | RajaOngkir (Komerce) |
| Email | Brevo |
| Test | PHPUnit |

## Instalasi

```bash
git clone https://github.com/suwahadi/jamumakyuli.git
cd jamumakyuli

composer install
cp .env.example .env
php artisan key:generate

php artisan migrate --seed
php artisan storage:link

npm install
npm run build
```

Jalankan di lokal dengan `composer dev` (server, antrian, dan Vite sekaligus), lalu buka http://127.0.0.1:8000. Sesuaikan `APP_URL` dengan alamat ini supaya tautan gambar dan email benar.

Akun admin hasil seeder untuk lokal: `admin@jamumakyuli.com` / `password`. Ganti di production.

## Konfigurasi `.env`

```env
MIDTRANS_ENABLED=false
MIDTRANS_IS_PRODUCTION=false
MIDTRANS_MERCHANT_ID=
MIDTRANS_CLIENT_KEY=
MIDTRANS_SERVER_KEY=
MIDTRANS_SIGNATURE_SECRET_KEY=

RAJAONGKIR_API_KEY=
RAJAONGKIR_BASE_URL=https://rajaongkir.komerce.id/api/v1
RAJAONGKIR_MOCK=false

BREVO_API_KEY=
BREVO_SENDER_NAME="Jamu Mak Yuli"
BREVO_SENDER_EMAIL="no-reply@jamumakyuli.com"
BREVO_ADMIN_EMAIL="rimpangjamumakyuli@gmail.com"

MAIL_MAILER=brevo
MAIL_FROM_ADDRESS="no-reply@jamumakyuli.com"
```

`MIDTRANS_ENABLED` menyalakan pembayaran Midtrans. Selama bernilai `false`, rute Midtrans membalas 404, rekonsiliasi terjadwal tidak berjalan, dan pesanan baru memakai transfer bank.

`MIDTRANS_SIGNATURE_SECRET_KEY` diambil dari Dashboard Midtrans > Settings > Access Keys. Sejak 28 Oktober 2026 Midtrans memakai kunci ini untuk menandatangani notifikasi pembayaran. Server Key tetap dipakai untuk memanggil API, dan tetap diterima sebagai cadangan saat memeriksa tanda tangan.

Bukti transfer maksimal 5 MB dan 6000 piksel per sisi. Di server, set `upload_max_filesize` dan `post_max_size` minimal `8M`. Saat mengolah foto besar aplikasi menaikkan `memory_limit` sendiri; jika hosting melarang `ini_set`, set `memory_limit` minimal `256M`.

Rekening tujuan (maksimal 5) dan kode unik diatur di Admin > Pengaturan > Pembayaran. Kode unik bisa dimatikan, dan rentangnya diatur dari minimal sampai maksimal (bawaan 1 sampai 999). Selama belum ada rekening, checkout ditahan dan pembeli diarahkan ke WhatsApp.

Email pesanan dan reset kata sandi sama-sama dikirim lewat API Brevo dengan `BREVO_API_KEY`. IP server harus didaftarkan di Brevo (Security > Authorised IPs), kalau tidak Brevo menolak dengan status 401.

## Template email

Semua template ada di `resources/views/emails`:

| Lokasi | Isi |
|---|---|
| `layout.blade.php` | Kerangka: kepala hijau, judul, kaki |
| `components/` | Bagian bersama: `button` (selalu dengan tautan cadangan), `callout` (kotak status), `text`, `strong`, `order-summary`, `shipping` |
| `orders/` | Tujuh email pesanan, hanya berisi teks dan susunan komponen |
| `auth/reset-password.blade.php` | Email atur ulang kata sandi |

Warna diatur di `config/mail.php` (`palette` dan `tones`). Template di `orders/` dan `auth/` tidak boleh berisi `style=` atau `<table`; aturan ini dijaga oleh `tests/Feature/EmailTemplateStructureTest.php`.

## Test

```bash
composer test
```

Test memakai database MySQL terpisah bernama `jamumakyuli_test`. Buat database itu sebelum menjalankan test.

## Lisensi

Proprietary. © Jamu Mak Yuli. Tidak untuk didistribusikan ulang tanpa izin.
