-- 0030 realisation details: optional technical details shown under the photos of a project page (materials, finish,
-- handles, layout, manufacturing time). All free text and all optional, an empty field is simply not displayed.
ALTER TABLE realisations ADD COLUMN IF NOT EXISTS materiaux TEXT;
ALTER TABLE realisations ADD COLUMN IF NOT EXISTS finition TEXT;
ALTER TABLE realisations ADD COLUMN IF NOT EXISTS poignees TEXT;
ALTER TABLE realisations ADD COLUMN IF NOT EXISTS amenagements TEXT;
ALTER TABLE realisations ADD COLUMN IF NOT EXISTS duree_fabrication TEXT;
