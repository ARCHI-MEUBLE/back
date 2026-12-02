-- 0020 email_log: every email the site sends (to customers and to the admin) is recorded with its outcome, so the
-- admin can check that a customer really received a payment link, an order confirmation or an invoice. Only the
-- recipient, subject and status are kept (no body), and rows older than a year are purged when new ones are written.
-- status: 'sent' (accepted by Resend), 'failed' (refused or unreachable, see error), 'simulated' (no Resend key, local).

CREATE TABLE IF NOT EXISTS email_log (
    id SERIAL PRIMARY KEY,
    recipient TEXT NOT NULL,
    subject TEXT NOT NULL,
    status TEXT NOT NULL CHECK (status IN ('sent', 'failed', 'simulated')),
    error TEXT,
    attachments INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS email_log_recipient_idx ON email_log (LOWER(recipient), created_at DESC);
CREATE INDEX IF NOT EXISTS email_log_created_at_idx ON email_log (created_at);
