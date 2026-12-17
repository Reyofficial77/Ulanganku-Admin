-- Jalankan di Neon SQL Editor (database yang sama dengan Ulanganku).
-- Tabel ini juga dibuat otomatis oleh api/dashboard.php saat pertama dibuka.
CREATE TABLE IF NOT EXISTS pro_access (
    email TEXT PRIMARY KEY,                -- disimpan lowercase
    name TEXT NOT NULL DEFAULT '',
    expires_on DATE NOT NULL,              -- tanggal terakhir akses PRO masih aktif
    plan_tier TEXT NOT NULL DEFAULT 'individual', -- individual | school
    max_seats INT NOT NULL DEFAULT 1,
    school_name TEXT NOT NULL DEFAULT '',
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
ALTER TABLE pro_access ADD COLUMN IF NOT EXISTS plan_tier TEXT NOT NULL DEFAULT 'individual';
ALTER TABLE pro_access ADD COLUMN IF NOT EXISTS max_seats INT NOT NULL DEFAULT 1;
ALTER TABLE pro_access ADD COLUMN IF NOT EXISTS school_name TEXT NOT NULL DEFAULT '';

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
    plan_code TEXT,                            -- 1_month | 3_months | lifetime | school_pro_starter_{monthly,yearly} | school_pro_medium_{monthly,yearly} | school_pro_max_{monthly,yearly}
    plan_label TEXT,                           -- Pro 1 Bulan | Pro 3 Bulan | Pro Selamanya | School Pro Starter/Medium/Max (Bulanan/Tahunan)
    price_idr INT,                             -- 30000 | 50000 | 100000 | 130000 | 1250000 | 275000 | 2575000 | 450000 | 4250000
    duration_days INT,                         -- 30 | 90 | 365 | NULL (selamanya)
    plan_tier TEXT NOT NULL DEFAULT 'individual', -- individual | school
    max_seats INT NOT NULL DEFAULT 1,
    school_name TEXT NOT NULL DEFAULT '',
    customer_name TEXT NOT NULL DEFAULT '',
    customer_phone TEXT NOT NULL DEFAULT '',
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
ALTER TABLE pro_orders ADD COLUMN IF NOT EXISTS plan_code TEXT;
ALTER TABLE pro_orders ADD COLUMN IF NOT EXISTS plan_label TEXT;
ALTER TABLE pro_orders ADD COLUMN IF NOT EXISTS price_idr INT;
ALTER TABLE pro_orders ADD COLUMN IF NOT EXISTS duration_days INT;
ALTER TABLE pro_orders ADD COLUMN IF NOT EXISTS plan_tier TEXT NOT NULL DEFAULT 'individual';
ALTER TABLE pro_orders ADD COLUMN IF NOT EXISTS max_seats INT NOT NULL DEFAULT 1;
ALTER TABLE pro_orders ADD COLUMN IF NOT EXISTS school_name TEXT NOT NULL DEFAULT '';
ALTER TABLE pro_orders ADD COLUMN IF NOT EXISTS customer_name TEXT NOT NULL DEFAULT '';
ALTER TABLE pro_orders ADD COLUMN IF NOT EXISTS customer_phone TEXT NOT NULL DEFAULT '';

-- Pro Plan Sekolah & pembagian kuota email (Ulanganku v3.4)
CREATE TABLE IF NOT EXISTS school_plans (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    owner_user_id TEXT REFERENCES users(id) ON DELETE SET NULL,
    owner_email TEXT NOT NULL UNIQUE,
    school_name TEXT NOT NULL DEFAULT '',
    plan_code TEXT NOT NULL DEFAULT 'school_pro_starter_monthly',
    max_seats INT NOT NULL DEFAULT 15,
    inherit_branding BOOLEAN NOT NULL DEFAULT true,
    expires_on DATE NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS school_plan_members (
    id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    plan_id UUID NOT NULL REFERENCES school_plans(id) ON DELETE CASCADE,
    member_email TEXT NOT NULL,
    role TEXT NOT NULL DEFAULT 'member' CHECK (role IN ('admin', 'member')),
    added_by_user_id TEXT REFERENCES users(id) ON DELETE SET NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (plan_id, member_email)
);
CREATE INDEX IF NOT EXISTS school_plan_members_email_idx ON school_plan_members (member_email);
CREATE INDEX IF NOT EXISTS school_plan_members_plan_idx ON school_plan_members (plan_id, created_at DESC);
