-- First-install data of BS Marketplace: settings (Marketplace → Settings). Run once (see Migrator::migrate).
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_MP_AUTO_APPROVE', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_MP_MODERATION', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_MP_COMMISSION', '10');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_MP_SETTLE_STATE', '4');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_MP_SETTLE_DAYS', '14');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_MP_MAX_PRODUCTS', '100');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_MP_PRODUCT_TYPES', 'both');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_MP_IMAGE_MAX_KB', '4096');
