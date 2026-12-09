-- 0026 default back colour: one colour available as a back can be marked as the default back in the sample admin. The
-- configurator gives it to the back when the back has to leave a colour that does not exist as a back panel; without
-- it, the first colour available as a back is taken. A single default at a time, and only among the colours allowed.
ALTER TABLE sample_colors ADD COLUMN IF NOT EXISTS back_default BOOLEAN NOT NULL DEFAULT FALSE;
ALTER TABLE sample_colors DROP CONSTRAINT IF EXISTS sample_colors_back_default_allowed;
ALTER TABLE sample_colors ADD CONSTRAINT sample_colors_back_default_allowed CHECK (NOT back_default OR back_allowed);
CREATE UNIQUE INDEX IF NOT EXISTS idx_sample_colors_single_back_default ON sample_colors ((TRUE)) WHERE back_default;
