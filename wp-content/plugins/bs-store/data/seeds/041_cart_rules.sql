-- First-install settings of the cart rules (vouchers). Run once (see Migrator::migrate).
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_CART_RULE_FEATURE_ACTIVE', '1');
