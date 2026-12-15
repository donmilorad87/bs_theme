-- First-install settings of orders and payments. Run once (see Migrator::migrate). Cash on delivery and pay at the store start switched on so a new shop can take orders; bank wire, Stripe and PayPal stay off until their details are filled in.
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_INVOICE_PREFIX', '#IN');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_INVOICE_START_NUMBER', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_DELIVERY_PREFIX', '#DE');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_DELIVERY_NUMBER', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_ORDER_RETURN', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_ORDER_RETURN_NB_DAYS', '14');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_PAYMENT_CASHONDELIVERY_ACTIVE', '1');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_PAYMENT_CASHONDELIVERY_FEE', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_PAYMENT_STOREPAYMENT_ACTIVE', '1');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_PAYMENT_BANKWIRE_ACTIVE', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_PAYMENT_STRIPE_ACTIVE', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_PAYMENT_STRIPE_TEST_MODE', '1');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_PAYMENT_PAYPAL_ACTIVE', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_PAYMENT_PAYPAL_SANDBOX', '1');
