# Diskon PRO

Halaman Diskon PRO tersedia dari sidebar admin. Pilih paket Individual atau School, atau semua paket. Diskon dapat berupa persentase 1–99% atau potongan rupiah. Diskon khusus paket mengungguli diskon semua paket. Diskon tidak ditumpuk dan harga minimum Rp1. Jadwal menggunakan WIB, dengan waktu akhir eksklusif. Kosongkan jadwal untuk diskon tanpa batas waktu.

## Penerapan

1. Atur `AI_DATABASE_URL` pada admin dan aplikasi Ulanganku ke database Neon yang sama.
2. Jalankan `discount-schema.sql` pada database tersebut sebelum mengaktifkan versi checkout yang mendukung diskon.
3. Deploy aplikasi Ulanganku dengan integrasi checkout diskon. Admin dapat menyimpan dan menonaktifkan aturan melalui halaman Diskon PRO.
4. Periksa harga checkout dan riwayat perubahan. Pesanan menyimpan harga final saat dibuat. Pesanan yang sudah dibuat tidak diubah ketika aturan promo berubah.

Jangan jalankan migrasi pada database utama yang sudah penuh. Riwayat admin mencatat setiap penyimpanan dan penonaktifan.
