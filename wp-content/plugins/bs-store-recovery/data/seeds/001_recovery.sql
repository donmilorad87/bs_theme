-- First-install data of BS Abandoned Carts: the reminder steps (three per kind) and the settings (Abandoned carts → Settings). Run once (see Migrator::migrate).
INSERT IGNORE INTO {prefix}bs_store_recovery_step (id_recovery_step, kind, position, active, delay_minutes, channels, voucher, voucher_type, voucher_value, voucher_days, voucher_minimum) VALUES (1, 'cart', 1, 1, 60, 'push,email', 0, 'percent', 0, 7, 0);
INSERT IGNORE INTO {prefix}bs_store_recovery_step (id_recovery_step, kind, position, active, delay_minutes, channels, voucher, voucher_type, voucher_value, voucher_days, voucher_minimum) VALUES (2, 'cart', 2, 1, 1440, 'sms,email', 0, 'percent', 0, 7, 0);
INSERT IGNORE INTO {prefix}bs_store_recovery_step (id_recovery_step, kind, position, active, delay_minutes, channels, voucher, voucher_type, voucher_value, voucher_days, voucher_minimum) VALUES (3, 'cart', 3, 1, 4320, 'email', 1, 'percent', 10, 7, 0);
INSERT IGNORE INTO {prefix}bs_store_recovery_step (id_recovery_step, kind, position, active, delay_minutes, channels, voucher, voucher_type, voucher_value, voucher_days, voucher_minimum) VALUES (4, 'checkout', 1, 1, 60, 'push,email', 0, 'percent', 0, 7, 0);
INSERT IGNORE INTO {prefix}bs_store_recovery_step (id_recovery_step, kind, position, active, delay_minutes, channels, voucher, voucher_type, voucher_value, voucher_days, voucher_minimum) VALUES (5, 'checkout', 2, 1, 1440, 'push,sms,email', 0, 'percent', 0, 7, 0);
INSERT IGNORE INTO {prefix}bs_store_recovery_step (id_recovery_step, kind, position, active, delay_minutes, channels, voucher, voucher_type, voucher_value, voucher_days, voucher_minimum) VALUES (6, 'checkout', 3, 1, 4320, 'email', 1, 'percent', 10, 7, 0);
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_RECOVERY_IDLE_MINUTES', '60');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_RECOVERY_LOST_DAYS', '30');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_RECOVERY_QUIET_START', '21');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_RECOVERY_QUIET_END', '9');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_RECOVERY_CAP_HOURS', '24');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_RECOVERY_LINK_DAYS', '14');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_RECOVERY_BATCH', '20');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_RECOVERY_CAPTURE', '1');
