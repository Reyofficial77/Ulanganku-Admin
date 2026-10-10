-- Jalankan di Neon SQL Editor (database yang sama dengan Ulanganku).
-- Tabel ini juga dibuat otomatis oleh dashboard.php saat pertama dibuka.
CREATE TABLE IF NOT EXISTS pro_access (
    email TEXT PRIMARY KEY,                -- disimpan lowercase
    name TEXT NOT NULL DEFAULT '',
    expires_on DATE NOT NULL,              -- tanggal terakhir akses PRO masih aktif
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

-- Contoh pengecekan dari aplikasi Ulanganku (untuk fitur PRO):
-- SELECT 1 FROM pro_access
--  WHERE email = lower($1)
--    AND expires_on >= (now() AT TIME ZONE 'Asia/Jakarta')::date;

-- Pesanan upgrade PRO. Dibuat oleh Ulanganku saat pengguna menekan Upgrade ke PRO,
-- lalu dikonfirmasi (done) atau dibatalkan (cancelled) di dashboard admin.
CREATE TABLE IF NOT EXISTS pro_orders (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    email TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'pending',   -- pending | waiting_payment | done | cancelled
    payment_method TEXT,                       -- DANA | GoPay
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
