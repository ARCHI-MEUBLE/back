-- 0023 order_sample_items.sample_color_id: the foreign key says ON DELETE SET NULL but the column was NOT NULL, so deleting
-- a sample colour that had ever been ordered failed with a not-null violation (HTTP 500 in the sample admin). The order
-- line keeps its own copy of the name, material, image and hex, so it stays readable once the colour is gone.
ALTER TABLE order_sample_items ALTER COLUMN sample_color_id DROP NOT NULL;
