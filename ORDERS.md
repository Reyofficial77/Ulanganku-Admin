# Pesanan dan pembayaran

Dashboard menampilkan pesanan PRO Individual, PRO School, dan top up kredit AI dari kedua database. Pesanan tertunda melewati 30 menit sejak dibuat ditampilkan pada tab Dibatalkan sebagai waktu pembayaran habis. Admin dapat mengonfirmasi pesanan yang sudah kedaluwarsa hanya bila waktu penerimaan pembayaran yang diperiksa berada dalam jendela 30 menit. Waktu dimasukkan dalam WIB dan dicatat bersama admin yang memverifikasi.

## Penerapan

- Jalankan payment-receipts-main.sql pada DATABASE_URL.
- Pastikan AI_DATABASE_URL mengarah ke database AI yang sama dengan Ulanganku. Jalankan ai-schema.sql dari aplikasi Ulanganku jika skema AI belum tersedia, lalu payment-receipts-ai.sql pada AI_DATABASE_URL.
- Untuk aktivasi School, database utama memerlukan skema school_plans dan kolom PRO School dari schema.sql Ulanganku.
- Pembatasan pembuatan dan penggunaan sesi pembayaran juga perlu diterapkan pada backend Ulanganku. Admin memvalidasi waktu penerimaan saat konfirmasi. Pesanan lama dihitung dari created_at.
