-- 0021 quotes: the purchase flow becomes « demande → devis → acceptation → paiement », managed in the admin.
-- quote_requests now holds every request (configurator button and /demande-devis form) with a status the admin
-- follows; the configurator ones keep the code of the shared furniture and the price estimated when sent.
-- quotes are immutable documents like invoices: a continuous yearly series (invoice_counters, series DEV), a frozen
-- snapshot and its PDF. A new version supersedes the previous one. The public token is the customer's only key:
-- no account, the link in the e-mail opens the quote, its acceptance, then the follow-up of the order.
-- quote_request_events is the timeline shown in the admin (notes, messages, quote sent, viewed, accepted...).

ALTER TABLE quote_requests ADD COLUMN IF NOT EXISTS source TEXT NOT NULL DEFAULT 'form';
ALTER TABLE quote_requests ADD COLUMN IF NOT EXISTS share_code TEXT;
ALTER TABLE quote_requests ADD COLUMN IF NOT EXISTS estimated_price NUMERIC(12, 2);
ALTER TABLE quote_requests ADD COLUMN IF NOT EXISTS order_id INTEGER;
ALTER TABLE quote_requests ALTER COLUMN status SET DEFAULT 'new';

UPDATE quote_requests SET status = 'new'
WHERE status NOT IN ('new', 'quoted', 'changes_requested', 'accepted', 'declined', 'refused', 'closed');

ALTER TABLE quote_requests DROP CONSTRAINT IF EXISTS quote_requests_status_check;
ALTER TABLE quote_requests ADD CONSTRAINT quote_requests_status_check
    CHECK (status IN ('new', 'quoted', 'changes_requested', 'accepted', 'declined', 'refused', 'closed'));
ALTER TABLE quote_requests DROP CONSTRAINT IF EXISTS quote_requests_source_check;
ALTER TABLE quote_requests ADD CONSTRAINT quote_requests_source_check CHECK (source IN ('form', 'configurator'));

CREATE INDEX IF NOT EXISTS quote_requests_status_idx ON quote_requests (status, created_at DESC);

CREATE TABLE IF NOT EXISTS quotes (
    id SERIAL PRIMARY KEY,
    number TEXT NOT NULL UNIQUE,
    series TEXT NOT NULL,
    year INTEGER NOT NULL,
    sequence INTEGER NOT NULL,
    request_id INTEGER NOT NULL REFERENCES quote_requests (id) ON DELETE CASCADE,
    version INTEGER NOT NULL,
    token TEXT NOT NULL UNIQUE,
    status TEXT NOT NULL DEFAULT 'sent' CHECK (status IN ('sent', 'accepted', 'declined', 'superseded', 'withdrawn')),
    share_code TEXT,
    configurator_id TEXT,
    furniture_name TEXT NOT NULL,
    designation TEXT NOT NULL,
    price NUMERIC(12, 2) NOT NULL,
    shipping_amount NUMERIC(12, 2) NOT NULL DEFAULT 0,
    total_ttc NUMERIC(12, 2) NOT NULL,
    deposit_percentage NUMERIC(5, 2) NOT NULL DEFAULT 0,
    lead_time TEXT NOT NULL,
    valid_until DATE NOT NULL,
    message TEXT,
    created_by TEXT NOT NULL,
    snapshot JSONB NOT NULL,
    pdf_base64 TEXT NOT NULL,
    sent_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    viewed_at TIMESTAMP,
    decided_at TIMESTAMP,
    decision_name TEXT,
    decision_ip TEXT,
    decline_reason TEXT,
    order_id INTEGER,
    UNIQUE (series, year, sequence),
    UNIQUE (request_id, version)
);

CREATE INDEX IF NOT EXISTS quotes_request_id_idx ON quotes (request_id);
CREATE INDEX IF NOT EXISTS quotes_order_id_idx ON quotes (order_id);

CREATE TABLE IF NOT EXISTS quote_request_events (
    id SERIAL PRIMARY KEY,
    request_id INTEGER NOT NULL REFERENCES quote_requests (id) ON DELETE CASCADE,
    quote_id INTEGER REFERENCES quotes (id) ON DELETE SET NULL,
    kind TEXT NOT NULL CHECK (kind IN ('note', 'message', 'quote_sent', 'quote_viewed', 'quote_accepted', 'quote_declined', 'change_requested', 'refused', 'closed', 'reopened')),
    actor TEXT NOT NULL DEFAULT '',
    body TEXT NOT NULL DEFAULT '',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS quote_request_events_request_idx ON quote_request_events (request_id, created_at);
