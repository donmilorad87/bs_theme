-- First-install settings of Preferences → Search, with the thirty bees defaults (install-dev/data/xml/configuration.xml; settings it has no row for are off). Run once (see Migrator::migrate).
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_SEARCH_AJAX', '1');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_INSTANT_SEARCH', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_SEARCH_START', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_SEARCH_END', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_SEARCH_SIMILAR', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_SEARCH_INSTOCK', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_SEARCH_MINWORDLEN', '3');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_SEARCH_BLACKLIST', '');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_SEARCH_WEIGHT_PNAME', '6');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_SEARCH_WEIGHT_REF', '10');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_SEARCH_WEIGHT_SHORTDESC', '1');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_SEARCH_WEIGHT_DESC', '1');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_SEARCH_WEIGHT_CNAME', '3');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_SEARCH_WEIGHT_MNAME', '3');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_SEARCH_WEIGHT_TAG', '4');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_SEARCH_WEIGHT_ATTRIBUTE', '2');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_SEARCH_WEIGHT_FEATURE', '2');
