-- First-install settings of the price engine, with the thirty bees defaults. Run once (see Migrator::migrate).
-- The priority list is separated by semicolons, which cannot be written in a seed value (statements are split on them): CHAR(59) is one.
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_SPECIFIC_PRICE_PRIORITIES', CONCAT_WS(CHAR(59), 'id_shop', 'id_currency', 'id_country', 'id_group'));
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_TAX', '1');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_USE_ECOTAX', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_ECOTAX_TAX_RULES_GROUP_ID', '0');
