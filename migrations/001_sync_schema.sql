-- Brings an older Ironcore database in line with the current code.
-- Safe to run more than once. Run with: psql -d ironcore -f 001_sync_schema.sql

BEGIN;

ALTER TABLE users
    ADD COLUMN IF NOT EXISTS session_version integer NOT NULL DEFAULT 1;

ALTER TABLE payments
    ADD COLUMN IF NOT EXISTS plan_id bigint REFERENCES membership_plans(id) ON DELETE RESTRICT,
    ADD COLUMN IF NOT EXISTS payment_type varchar(20) NOT NULL DEFAULT 'subscription',
    ADD COLUMN IF NOT EXISTS target_plan_id bigint REFERENCES membership_plans(id) ON DELETE RESTRICT;

    -- Ensure payment_type matches the current application logic.
        UPDATE payments
        SET payment_type = 'subscription'
        WHERE payment_type IS NULL
        OR payment_type = 'membership';

        ALTER TABLE payments
            ALTER COLUMN payment_type SET DEFAULT 'subscription';

        ALTER TABLE payments
            ALTER COLUMN payment_type SET NOT NULL;

UPDATE payments p
SET plan_id = s.plan_id
FROM subscriptions s
WHERE p.subscription_id = s.id
  AND p.plan_id IS NULL;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint
        WHERE conname = 'payments_plan_id_fkey'
          AND conrelid = 'public.payments'::regclass
    ) THEN
        ALTER TABLE public.payments
            ADD CONSTRAINT payments_plan_id_fkey
            FOREIGN KEY (plan_id) REFERENCES public.membership_plans(id)
            ON DELETE RESTRICT;
    END IF;
END $$;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'payments_payment_type_check') THEN
        ALTER TABLE payments ADD CONSTRAINT payments_payment_type_check
            CHECK (payment_type IN ('subscription', 'upgrade'));
    END IF;
END $$;

CREATE TABLE IF NOT EXISTS login_attempts (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    email varchar(150) NOT NULL,
    ip_address varchar(45) NOT NULL,
    successful boolean NOT NULL DEFAULT FALSE,
    attempted_at timestamp without time zone NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_login_attempts_lookup
    ON login_attempts (email, ip_address, attempted_at);

CREATE TABLE IF NOT EXISTS password_reset_attempts (
    id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    email varchar(150) NOT NULL,
    ip_address varchar(45) NOT NULL,
    attempted_at timestamp without time zone NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_password_reset_attempts_lookup
    ON password_reset_attempts (ip_address, attempted_at);

UPDATE subscriptions SET status = 'expired'
WHERE status = 'pending' AND end_date < CURRENT_DATE;

-- Keep the latest pending subscription per member and close older duplicates.
-- Preserve their records while failing any payment still awaiting processing.
WITH ranked_pending AS (
    SELECT
        id,
        ROW_NUMBER() OVER (
            PARTITION BY user_id
            ORDER BY created_at DESC NULLS LAST, id DESC
        ) AS position
    FROM subscriptions
    WHERE status = 'pending'
),
duplicate_pending AS (
    SELECT id
    FROM ranked_pending
    WHERE position > 1
)
UPDATE payments
SET status = 'failed'
WHERE status = 'pending'
  AND subscription_id IN (SELECT id FROM duplicate_pending);

WITH ranked_pending AS (
    SELECT
        id,
        ROW_NUMBER() OVER (
            PARTITION BY user_id
            ORDER BY created_at DESC NULLS LAST, id DESC
        ) AS position
    FROM subscriptions
    WHERE status = 'pending'
)
UPDATE subscriptions
SET status = 'cancelled',
    payment_status = 'failed'
WHERE id IN (
    SELECT id
    FROM ranked_pending
    WHERE position > 1
);

-- One pending subscription per member (stops double-submit duplicates).
CREATE UNIQUE INDEX IF NOT EXISTS unique_pending_subscription
    ON subscriptions (user_id) WHERE status = 'pending';

COMMIT;
