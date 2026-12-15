-- First-install settings of invoices, delivery slips, credit slips and merchandise returns. Run once (see Migrator::migrate).
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_INVOICE', '1');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_INVOICE_LEGAL_FREE_TEXT', '');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_INVOICE_FREE_TEXT', '');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_PDF_IMG_INVOICE', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_PDF_IMG_DELIVERY', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_PDF_LOGO', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_CREDIT_SLIP_PREFIX', '#CS');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_RETURN_PREFIX', '#RE');
