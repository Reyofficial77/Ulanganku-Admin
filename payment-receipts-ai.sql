-- Jalankan pada AI_DATABASE_URL setelah ai-schema.sql dari Ulanganku.
CREATE TABLE IF NOT EXISTS admin_payment_receipts (
  order_id uuid NOT NULL,
  kind text NOT NULL CHECK (kind IN ('pro','credit')),
  received_at timestamptz NOT NULL,
  verified_by text NOT NULL,
  verified_at timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (kind,order_id)
);
