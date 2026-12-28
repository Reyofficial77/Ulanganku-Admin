# Ulanganku Admin

Panel admin untuk mengelola akses fitur PRO Ulanganku (whitelist email, status, dan tanggal kadaluarsa).
Dibuat dengan PHP, tampilannya memakai CSS yang sama dengan dashboard Ulanganku.

## Struktur
- `api/login.php` : halaman login admin (URL: `/login`)
- `api/dashboard.php` : pesanan masuk (Selesai/Batal) dan tabel whitelist PRO, tambah, ubah, cabut (URL: `/dashboard`)
- `api/logout.php` : keluar, POST + CSRF (URL: `/logout`)
- `lib/bootstrap.php` : sesi, CSRF, koneksi database, helper tampilan
- `vercel.json` : runtime PHP untuk `api/*.php` dan rewrite URL ke file di atas

Runtime PHP Vercel hanya mengenali file di folder `api/`, jadi halaman PHP ditaruh di sana.
- `schema.sql` : tabel `pro_access`

## Environment variables (Vercel > Settings > Environment Variables)
| Nama | Keterangan |
|---|---|
| `ADMIN_USERNAME` | Username admin (Secret) |
| `ADMIN_PASSWORD` | Password admin, minimal 16 karakter acak (Secret) |
| `DATABASE_URL` | Sama dengan Ulanganku (Neon) |
| `ALT_DATABASE_URL` | Database yang sama dengan Work untuk iklan dan announcement |
| `AI_DATABASE_URL` | Database AI yang sama dengan Work untuk diskon, promo, dan kredit |

## Deploy
1. Buat project baru di Vercel, lalu import folder/repo ini.
2. Isi ketiga environment variable di atas.
3. Deploy. Ganti nama project menjadi `ulanganku-admin` agar URL-nya `ulanganku-admin.vercel.app`.
4. Buka `https://ulanganku-admin.vercel.app` lalu login.

Catatan: runtime PHP memakai `vercel-php@0.7.4` (diatur di `vercel.json`). Jika build gagal,
cek versi terbaru di https://github.com/vercel-community/php lalu ganti angkanya.

## Keamanan yang sudah diterapkan
- Query selalu memakai parameter (`$1`, `$2`), tidak ada SQL yang disusun dari input user (anti SQL injection).
- Semua output di-escape dengan `htmlspecialchars` (anti XSS), ditambah header CSP.
- Form memakai token CSRF. Cookie sesi `HttpOnly`, `Secure`, `SameSite=Strict`, berlaku 8 jam.
- Sesi ditandatangani HMAC dengan kunci turunan `ADMIN_PASSWORD`, jadi ganti password otomatis mencabut sesi lama.
- Jeda 0,8 detik setiap login gagal untuk memperlambat percobaan tebak password.

## Cara aplikasi Ulanganku memakai data ini
Aplikasi Ulanganku cukup mengecek tabel `pro_access` dengan email pengguna yang sedang login
(lihat contoh di `schema.sql`). Pengecekan di sisi Ulanganku belum termasuk dalam proyek ini.

## Alur pesanan
1. Pengguna menekan Upgrade ke PRO di Ulanganku, lalu memilih DANA atau GoPay dan dikirim ke WhatsApp admin.
2. Pesanan muncul di panel **Pesanan masuk** pada `/dashboard` (tab "Perlu diproses").
3. Setelah pembayaran diterima, tekan **Selesai**, pilih durasi akses, maka email pemesan otomatis masuk whitelist PRO.
   Tekan **Batal** jika pembayaran tidak ada. Kode pesanan di WhatsApp sama dengan yang tampil di panel.

**Penting**: `DATABASE_URL` di project admin harus sama dengan project Ulanganku, kalau tidak pesanan tidak akan muncul.

## Iklan, announcement, diskon, dan kredit AI

- Buka **Iklan & Announcement** untuk menambah konten Markdown, banner HTTPS, kategori, dan jadwal. Panel dan Work harus memakai `ALT_DATABASE_URL` yang sama. Jalankan `dashboard-notices-schema.sql` dari repo Work pada database ALT.
- Buka **Diskon PRO** untuk mengatur diskon otomatis dan kode promo. Jalankan `discount-schema.sql` dan `promo-code-schema.sql` dari repo Work pada `AI_DATABASE_URL` yang dipakai kedua aplikasi.
- Buka **AI & Kredit** untuk mengisi harga rupiah dan mengaktifkan paket top up. Paket tanpa harga atau yang nonaktif tidak muncul untuk pengguna. Jalankan `ai-schema.sql` pada database AI terlebih dahulu.
- Pesanan kredit yang pending dapat dikonfirmasi di **AI & Kredit** setelah pembayaran diperiksa. Tindakan ini menambahkan saldo pengguna melalui fungsi database `ai_confirm_topup`.
