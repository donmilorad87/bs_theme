-- First-install settings of Advanced Parameters: logs are not mailed (5 = never), multistore and the webservice are off.
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_LOGS_BY_EMAIL', '5');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_MULTISHOP_FEATURE_ACTIVE', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_WEBSERVICE', '0');
