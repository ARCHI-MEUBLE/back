-- 0025 back panels: the back of a furniture is a thinner panel (8 mm) that does not exist in every colour. The sample
-- admin ticks "Disponible en fond" on the colours that can be used as a back. Every colour that exists today stays
-- allowed, so nothing changes for the current furniture; a colour created from now on is not allowed until ticked.
-- The price of a back is unchanged (surface x panels.back.surface_factor x price of its material).
ALTER TABLE sample_colors ADD COLUMN IF NOT EXISTS back_allowed BOOLEAN NOT NULL DEFAULT TRUE;
ALTER TABLE sample_colors ALTER COLUMN back_allowed SET DEFAULT FALSE;
