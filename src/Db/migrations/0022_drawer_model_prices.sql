-- 0017 drawer model prices: each drawer box (caisson) now has its own price per Merivox reference AND per slide
-- depth (mm), instead of the single flat fee ('fronts', 'drawer', 'fixed_price') that used to apply to every
-- tiroir regardless of which reference the client chose in the configurator. The calculator
-- (FurnitureCostLines::leaf) now looks up pricing_config('drawers', <reference in lowercase>, 'depth_<mm>').
-- Depths match DrawerModels::AVAILABLE_DEPTHS_MM (src/Domain/Pricing/DrawerModels.php), itself kept in sync by
-- hand with the front catalog (src/lib/configurator/drawerModels.ts). Every row starts at the old flat fee (110)
-- so this migration changes nothing until the admin adjusts prices per reference in the admin's "Tiroirs
-- (références)" tab.
INSERT INTO pricing_config (category, item_type, param_name, param_value, unit, description) VALUES
('drawers', 'n', 'depth_400', 110, 'eur', 'Merivox N, profondeur 400 mm : coulisses et caisson, par tiroir'),
('drawers', 'n', 'depth_450', 110, 'eur', 'Merivox N, profondeur 450 mm : coulisses et caisson, par tiroir'),
('drawers', 'n', 'depth_500', 110, 'eur', 'Merivox N, profondeur 500 mm : coulisses et caisson, par tiroir'),
('drawers', 'n', 'depth_550', 110, 'eur', 'Merivox N, profondeur 550 mm : coulisses et caisson, par tiroir'),
('drawers', 'm', 'depth_270', 110, 'eur', 'Merivox M, profondeur 270 mm : coulisses et caisson, par tiroir'),
('drawers', 'm', 'depth_300', 110, 'eur', 'Merivox M, profondeur 300 mm : coulisses et caisson, par tiroir'),
('drawers', 'm', 'depth_350', 110, 'eur', 'Merivox M, profondeur 350 mm : coulisses et caisson, par tiroir'),
('drawers', 'm', 'depth_400', 110, 'eur', 'Merivox M, profondeur 400 mm : coulisses et caisson, par tiroir'),
('drawers', 'm', 'depth_450', 110, 'eur', 'Merivox M, profondeur 450 mm : coulisses et caisson, par tiroir'),
('drawers', 'm', 'depth_500', 110, 'eur', 'Merivox M, profondeur 500 mm : coulisses et caisson, par tiroir'),
('drawers', 'm', 'depth_550', 110, 'eur', 'Merivox M, profondeur 550 mm : coulisses et caisson, par tiroir'),
('drawers', 'm', 'depth_600', 110, 'eur', 'Merivox M, profondeur 600 mm : coulisses et caisson, par tiroir'),
('drawers', 'k', 'depth_300', 110, 'eur', 'Merivox K, profondeur 300 mm : coulisses et caisson, par tiroir'),
('drawers', 'k', 'depth_350', 110, 'eur', 'Merivox K, profondeur 350 mm : coulisses et caisson, par tiroir'),
('drawers', 'k', 'depth_400', 110, 'eur', 'Merivox K, profondeur 400 mm : coulisses et caisson, par tiroir'),
('drawers', 'k', 'depth_450', 110, 'eur', 'Merivox K, profondeur 450 mm : coulisses et caisson, par tiroir'),
('drawers', 'k', 'depth_500', 110, 'eur', 'Merivox K, profondeur 500 mm : coulisses et caisson, par tiroir'),
('drawers', 'k', 'depth_550', 110, 'eur', 'Merivox K, profondeur 550 mm : coulisses et caisson, par tiroir'),
('drawers', 'k', 'depth_600', 110, 'eur', 'Merivox K, profondeur 600 mm : coulisses et caisson, par tiroir'),
('drawers', 'e_tube', 'depth_270', 110, 'eur', 'Merivox E Tube, profondeur 270 mm : coulisses et caisson, par tiroir'),
('drawers', 'e_tube', 'depth_300', 110, 'eur', 'Merivox E Tube, profondeur 300 mm : coulisses et caisson, par tiroir'),
('drawers', 'e_tube', 'depth_350', 110, 'eur', 'Merivox E Tube, profondeur 350 mm : coulisses et caisson, par tiroir'),
('drawers', 'e_tube', 'depth_400', 110, 'eur', 'Merivox E Tube, profondeur 400 mm : coulisses et caisson, par tiroir'),
('drawers', 'e_tube', 'depth_450', 110, 'eur', 'Merivox E Tube, profondeur 450 mm : coulisses et caisson, par tiroir'),
('drawers', 'e_tube', 'depth_500', 110, 'eur', 'Merivox E Tube, profondeur 500 mm : coulisses et caisson, par tiroir'),
('drawers', 'e_tube', 'depth_550', 110, 'eur', 'Merivox E Tube, profondeur 550 mm : coulisses et caisson, par tiroir'),
('drawers', 'e_tube', 'depth_600', 110, 'eur', 'Merivox E Tube, profondeur 600 mm : coulisses et caisson, par tiroir'),
('drawers', 'e_boxcap', 'depth_270', 110, 'eur', 'Merivox E Boxcap, profondeur 270 mm : coulisses et caisson, par tiroir'),
('drawers', 'e_boxcap', 'depth_300', 110, 'eur', 'Merivox E Boxcap, profondeur 300 mm : coulisses et caisson, par tiroir'),
('drawers', 'e_boxcap', 'depth_350', 110, 'eur', 'Merivox E Boxcap, profondeur 350 mm : coulisses et caisson, par tiroir'),
('drawers', 'e_boxcap', 'depth_400', 110, 'eur', 'Merivox E Boxcap, profondeur 400 mm : coulisses et caisson, par tiroir'),
('drawers', 'e_boxcap', 'depth_450', 110, 'eur', 'Merivox E Boxcap, profondeur 450 mm : coulisses et caisson, par tiroir'),
('drawers', 'e_boxcap', 'depth_500', 110, 'eur', 'Merivox E Boxcap, profondeur 500 mm : coulisses et caisson, par tiroir'),
('drawers', 'e_boxcap', 'depth_550', 110, 'eur', 'Merivox E Boxcap, profondeur 550 mm : coulisses et caisson, par tiroir'),
('drawers', 'e_boxcap', 'depth_600', 110, 'eur', 'Merivox E Boxcap, profondeur 600 mm : coulisses et caisson, par tiroir'),
('drawers', 'e_boxcover', 'depth_450', 110, 'eur', 'Merivox E Boxcover, profondeur 450 mm : coulisses et caisson, par tiroir'),
('drawers', 'e_boxcover', 'depth_500', 110, 'eur', 'Merivox E Boxcover, profondeur 500 mm : coulisses et caisson, par tiroir'),
('drawers', 'e_boxcover', 'depth_550', 110, 'eur', 'Merivox E Boxcover, profondeur 550 mm : coulisses et caisson, par tiroir'),
('drawers', 'e_boxcover', 'depth_600', 110, 'eur', 'Merivox E Boxcover, profondeur 600 mm : coulisses et caisson, par tiroir')
ON CONFLICT (category, item_type, param_name) DO NOTHING;

UPDATE pricing_config
SET description = 'Ancien forfait unique (coulisses et caisson), plus utilisé par le calcul : remplacé par les prix par référence Merivox de la rubrique « Tiroirs (références) »'
WHERE category = 'fronts' AND item_type = 'drawer' AND param_name = 'fixed_price';
