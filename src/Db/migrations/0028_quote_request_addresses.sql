-- 0028 addresses of a quote request: where the furniture will be installed and where the customer lives, often two
-- different places (a second home, a shop, a relative's flat). Both are what the customer typed, a full address or
-- only a town; customer_address repeats installation_address when the customer lives there. The quote shows them and
-- the acceptance form starts from them. Empty for the requests sent before.
ALTER TABLE quote_requests ADD COLUMN IF NOT EXISTS installation_address TEXT NOT NULL DEFAULT '';
ALTER TABLE quote_requests ADD COLUMN IF NOT EXISTS customer_address TEXT NOT NULL DEFAULT '';
