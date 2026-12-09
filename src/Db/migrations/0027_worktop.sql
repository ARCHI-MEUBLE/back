-- 0027 worktop (plateau de meuble): in the Doors & drawers step of the configurator the customer can lay one more board on
-- top of the furniture, like a kitchen worktop (config_data.features.worktop, prompt code W). It covers the width and
-- the depth of the furniture and is counted inside its total height, like the base. The board is priced like the
-- other panels (width x depth at the price per m2 of its material, see Worktop.php), plus the supplement below.
-- Its colour is config_data.componentColors.worktop; without a choice of the customer it is the default colour
-- below (a sample colour id, unit 'color'; 0 = same colour as the structure), read by the configurator on
-- GET pricing/worktop. Both rows are set in the admin, Prix & livraison > Plateau.
-- Numbered 0027 because dev already brings a 0025 (sample colours back_allowed) and a 0026 (back_default).
INSERT INTO pricing_config (category, item_type, param_name, param_value, unit, description) VALUES
('worktop', 'fixed', 'supplement', 0, 'eur', 'Supplément pour l''ajout d''un plateau, en plus de la planche comptée au m² de sa matière'),
('worktop', 'default', 'color_id', 0, 'color', 'Couleur de base du plateau, tant que le client n''en choisit pas une autre')
ON CONFLICT (category, item_type, param_name) DO NOTHING;
