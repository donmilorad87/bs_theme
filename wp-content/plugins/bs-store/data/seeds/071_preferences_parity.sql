-- Preferences settings added for thirty bees parity, with the thirty bees install values (install-dev/data/xml/configuration.xml). Run once (see Migrator::migrate). Two start differently: BS_ALLOW_ACCENTED_CHARS_URL on (names in Cyrillic keep their letters, as before the setting existed) and BS_CUSTOMER_FULL_FIRSTNAME on (lists keep showing full names).
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_DISPLAY_PDF_INLINE', '1');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_MAIL_EMAIL_MESSAGE', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_FORCE_FRIENDLY_PRODUCT', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_DEFAULT_WAREHOUSE_NEW_PRODUCT', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_CUSTOMER_FULL_FIRSTNAME', '1');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_CUSTOMER_SERVICE_SIGNATURE', '');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_ALLOW_ACCENTED_CHARS_URL', '1');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_CANONICAL_REDIRECT', '1');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_EMIT_SEO_FIELDS', '1');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_STORES_DISPLAY_FOOTER', '1');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_STORES_DISPLAY_SITEMAP', '1');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_LOGO_MAIL', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_STORES_ICON', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_CUSTOMCODE_ORDERCONF_JS', '');
