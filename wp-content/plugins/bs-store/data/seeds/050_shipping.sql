-- First-install data of the Shipping section: the in-store pickup carrier of thirty bees (free, every zone, every customer group) and the shipping preferences.
INSERT IGNORE INTO {prefix}bs_store_carrier (id_carrier, id_reference, id_tax_rules_group, name, url, delay, active, deleted, shipping_handling, range_behavior, is_free, shipping_external, need_range, shipping_method, position) VALUES (1, 1, 0, 'In-store pickup', '', 'Pick up in-store', 1, 0, 0, 0, 1, 0, 0, 0, 0);
INSERT IGNORE INTO {prefix}bs_store_carrier_zone (id_carrier, id_zone) SELECT 1, id_zone FROM {prefix}bs_store_zone;
INSERT IGNORE INTO {prefix}bs_store_carrier_group (id_carrier, id_group) VALUES (1, 1), (1, 2), (1, 3);
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_CARRIER_DEFAULT', '1');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_SHIPPING_HANDLING', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_SHIPPING_FREE_PRICE', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_SHIPPING_FREE_WEIGHT', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_CARRIER_DEFAULT_SORT', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_CARRIER_DEFAULT_ORDER', '0');
