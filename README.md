# Ulanganku Admin

Panel admin untuk mengelola akses fitur PRO Ulanganku (pesanan masuk, Paket Sekolah, kuota email anggota, whitelist email, status, dan tanggal kadaluarsa).
Dibuat dengan PHP, tampilannya memakai CSS yang sama dengan dashboard Ulanganku.

## Struktur
- `api/login.php` : halaman login admin (URL: `/login`)
- `api/dashboard.php` : pesanan masuk (Individu & Sekolah), manajemen **Paket Sekolah** & anggota email, serta tabel whitelist PRO (URL: `/dashboard`)
- `api/logout.php` : keluar, POST + CSRF (URL: `/logout`)
- `lib/bootstrap.php` : sesi, CSRF, koneksi database, helper tampilan
- `vercel.json` : runtime PHP untuk `api/*.php` dan rewrite URL ke file di atas
- `schema.sql` : skema tabel `pro_access`, `pro_orders`, `school_plans`, dan `school_plan_members`
- `.gitignore` : mengecualikan `node_modules/` / `Node_Modules/`, file `.env*`, cache, log, dan file patch lokal

Runtime PHP Vercel hanya mengenali file di folder `api/`, jadi halaman PHP ditaruh di sana.

## Fitur Ulanganku v3.4 yang Didukung
- **Pesanan Checkout Baru**: menampilkan nama lengkap pembeli (`customer_name`), nomor telepon/WhatsApp (`customer_phone` dengan tautan langsung `wa.me`), nama sekolah (`school_name`), tipe paket (`individual` / `school`), serta jumlah kuota email (`max_seats`).
- **Paket PRO Individu**: Pro 1 Bulan (30 hari), Pro 3 Bulan (90 hari), dan Pro Selamanya (Lifetime).
- **Pro Plan Sekolah (Bulanan & Tahunan)**:
  - **School Pro Starter** (15 email): Rp 130.000/bulan · Rp 1.250.000/tahun
  - **School Pro Medium** (35 email): Rp 275.000/bulan · Rp 2.575.000/tahun
  - **School Pro Max** (70 email): Rp 450.000/bulan · Rp 4.250.000/tahun
- **Panel Paket Sekolah (`#sekolah`)**: lihat pemakaian kursi (`used / max_seats`), ubah nama sekolah, kuota, masa berlaku, dan pengaturan waris branding (`inherit_branding`), serta tambah/cabut email anggota secara massal atau cabut seluruh Paket Sekolah.

## Environment variables (Vercel > Settings > Environment Variables)
| Nama | Keterangan |
|---|---|
| `ADMIN_USERNAME` | Username admin (Secret) |
| `ADMIN_PASSWORD` | Password admin, minimal 16 karakter acak (Secret) |
| `DATABASE_URL` | Sama dengan Ulanganku (Neon) |

## Deploy
1. Buat project baru di Vercel, lalu import folder/repo ini.
2. Isi ketiga environment variable di atas.
3. Deploy. Ganti nama project menjadi `ulanganku-admin` agar URL-nya `ulanganku-admin.vercel.app`.
4. Buka `https://ulanganku-admin.vercel.app` lalu login.

Catatan: runtime PHP memakai `vercel-php@0.7.4` (diatur di `vercel.json`). Jika build gagal,
cek versi terbaru di https://github.com/vercel-community/php lalu ganti angkanya.

## Keamanan yang sudah diterapkan
- Query selalu memakai parameter (`$1`, `$2`), tidak ada SQL yang disusun dari input user (anti SQL injection).
- Semua output di-escape dengan `htmlspecialchars` (anti XSS), ditambah header CSP ketat tanpa inline script/style.
- Form memakai token CSRF. Cookie sesi `HttpOnly`, `Secure`, `SameSite=Strict`, berlaku 8 jam.
- Sesi ditandatangani HMAC dengan kunci turunan `ADMIN_PASSWORD`, jadi ganti password otomatis mencabut sesi lama.
- Jeda 0,8 detik setiap login gagal untuk memperlambat percobaan tebak password.

## Alur pesanan
1. Pengguna mengisi checkout di `/unlockpro` pada Ulanganku, lalu memilih DANA atau GoPay dan diarahkan ke WhatsApp admin.
2. Pesanan muncul di panel **Pesanan masuk** pada `/dashboard` (tab "Perlu diproses") lengkap dengan detail paket, nomor HP, dan nama sekolah.
3. Setelah pembayaran diterima, tekan **Selesai**, periksa durasi & tipe paket (Individu atau Paket Sekolah), maka email pemesan (serta record `school_plans` bila Paket Sekolah) otomatis aktif.
   Tekan **Batal** jika pembayaran tidak ada. Kode pesanan di WhatsApp sama dengan yang tampil di panel.

**Penting**: `DATABASE_URL` di project admin harus sama dengan project Ulanganku, kalau tidak pesanan dan Paket Sekolah tidak akan sinkron.
