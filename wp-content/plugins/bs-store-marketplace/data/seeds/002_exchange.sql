-- First-install data of BS Exchange: settings (Marketplace → Exchange settings). Run once (see Migrator::migrate).
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_MP_EXCHANGE', '1');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_MP_EXCHANGE_DAYS', '7');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_MP_EXCHANGE_COMMISSION', '');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_MP_EXCHANGE_SHIPPING', 'sender');
