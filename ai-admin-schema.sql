-- Run on AI_DATABASE_URL after ai-schema.sql. Safe to re-run.
CREATE TABLE IF NOT EXISTS admin_payment_receipts (
  order_id uuid NOT NULL,
  kind text NOT NULL CHECK (kind IN ('pro','credit')),
  received_at timestamptz NOT NULL,
  verified_by text NOT NULL,
  created_at timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY (order_id, kind)
);
CREATE TABLE IF NOT EXISTS ai_admin_audit (
  id uuid PRIMARY KEY DEFAULT gen_random_uuid(),
  actor text NOT NULL, action text NOT NULL, reference text NOT NULL,
  created_at timestamptz NOT NULL DEFAULT now()
);
ALTER TABLE pro_conversion_claims ADD COLUMN IF NOT EXISTS contacted_at timestamptz;
ALTER TABLE pro_conversion_claims ADD COLUMN IF NOT EXISTS resolution_note text;
CREATE TABLE IF NOT EXISTS ai_admin_conversion_intents (
  operation_key text NOT NULL, original_order_id text NOT NULL, user_id text NOT NULL,
  email text NOT NULL, original_plan text NOT NULL, original_price_idr bigint NOT NULL CHECK (original_price_idr>0),
  school_id text, school_owner_email text NOT NULL, transferred_at timestamptz,
  state text NOT NULL DEFAULT 'prepared' CHECK(state IN ('prepared','completed','cancelled')),
  created_at timestamptz NOT NULL DEFAULT now(),
  PRIMARY KEY(operation_key,original_order_id)
);
