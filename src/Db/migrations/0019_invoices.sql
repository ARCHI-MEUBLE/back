-- 0019 invoices: compliant invoicing. Each payment (full, deposit, balance) and each refund issues one immutable
-- document: its number comes from a continuous yearly series per prefix (invoice_counters, incremented in the same
-- transaction as the insert, so a failure leaves no gap), and the document keeps a snapshot of the seller settings,
-- the customer and the lines, plus its PDF, so it never changes afterwards even if the order or the settings do.
-- Invoices are kept without a foreign key to orders: they must outlive a deleted order (10-year retention).
-- invoice_settings holds the seller identity and the legal mentions, edited in the admin.

CREATE TABLE IF NOT EXISTS invoice_settings (
    id SMALLINT PRIMARY KEY DEFAULT 1 CHECK (id = 1),
    data JSONB NOT NULL DEFAULT '{}'::jsonb,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO invoice_settings (id, data) VALUES (1, '{}'::jsonb) ON CONFLICT (id) DO NOTHING;

CREATE TABLE IF NOT EXISTS invoice_counters (
    series TEXT NOT NULL,
    year INTEGER NOT NULL,
    last_number INTEGER NOT NULL DEFAULT 0,
    PRIMARY KEY (series, year)
);

CREATE TABLE IF NOT EXISTS invoices (
    id SERIAL PRIMARY KEY,
    number TEXT NOT NULL UNIQUE,
    series TEXT NOT NULL,
    year INTEGER NOT NULL,
    sequence INTEGER NOT NULL,
    kind TEXT NOT NULL CHECK (kind IN ('invoice', 'deposit', 'balance', 'credit_note')),
    order_id INTEGER NOT NULL,
    source_key TEXT NOT NULL UNIQUE,
    related_invoice_id INTEGER REFERENCES invoices (id),
    customer_name TEXT NOT NULL DEFAULT '',
    total_ht NUMERIC(12, 2) NOT NULL,
    total_vat NUMERIC(12, 2) NOT NULL,
    total_ttc NUMERIC(12, 2) NOT NULL,
    issued_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    snapshot JSONB NOT NULL,
    pdf_base64 TEXT NOT NULL,
    UNIQUE (series, year, sequence)
);

CREATE INDEX IF NOT EXISTS invoices_order_id_idx ON invoices (order_id);
CREATE INDEX IF NOT EXISTS invoices_issued_at_idx ON invoices (issued_at);
