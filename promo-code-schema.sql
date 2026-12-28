-- Run on AI_DATABASE_URL after discount-schema.sql.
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
