-- Run on AI_DATABASE_URL. One automatic discount per plan, with an optional global fallback.
CREATE TABLE IF NOT EXISTS pro_discounts (
  plan_code text PRIMARY KEY,
  label text NOT NULL,
  kind text NOT NULL CHECK (kind IN ('percent','fixed')),
  amount integer NOT NULL CHECK (amount > 0 AND (kind <> 'percent' OR amount < 100)),
  enabled boolean NOT NULL DEFAULT false,
  starts_at timestamptz,
  ends_at timestamptz,
  updated_at timestamptz NOT NULL DEFAULT now(),
  CHECK (starts_at IS NULL OR ends_at IS NULL OR ends_at > starts_at)
);
CREATE TABLE IF NOT EXISTS pro_discount_audit (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  actor text NOT NULL,
  plan_code text NOT NULL,
  action text NOT NULL,
  rule jsonb NOT NULL,
  created_at timestamptz NOT NULL DEFAULT now()
);
CREATE TABLE IF NOT EXISTS pro_promo_codes (
  code text PRIMARY KEY CHECK (code ~ '^[A-Z0-9][A-Z0-9_-]{2,31}$'),
  plan_code text NOT NULL,
  kind text NOT NULL CHECK (kind IN ('percent','fixed')),
  amount integer NOT NULL CHECK (amount > 0 AND (kind <> 'percent' OR amount < 100)),
  enabled boolean NOT NULL DEFAULT false,
  starts_at timestamptz,
  ends_at timestamptz,
  updated_at timestamptz NOT NULL DEFAULT now(),
  CHECK (starts_at IS NULL OR ends_at IS NULL OR ends_at > starts_at)
);
