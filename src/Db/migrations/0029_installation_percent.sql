-- 0029 installation percent: the installation and assembly at the customer's home (config_data.features.installation)
-- is now a percentage of the price of the furniture, delivery excluded, instead of a price per m2 of front with a
-- minimum (0016). The amount is rounded like the price, so the "+ X €" shown in the configurator is exactly what the
-- price goes up by. The rate is set in the admin: Prix & livraison > Livraison & pose.
DELETE FROM pricing_config
WHERE category = 'installation' AND item_type = 'furniture' AND param_name IN ('price_per_m2', 'minimum');

INSERT INTO pricing_config (category, item_type, param_name, param_value, unit, description) VALUES
('installation', 'furniture', 'percent', 10, 'percent', 'Pose et montage d''un meuble chez le client, en pourcentage du prix du meuble (livraison non comprise)')
ON CONFLICT (category, item_type, param_name) DO NOTHING;
