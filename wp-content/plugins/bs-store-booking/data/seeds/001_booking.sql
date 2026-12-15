-- First-install data of BS Booking: store-wide defaults (Booking → Settings). Run once (see Migrator::migrate).
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_BOOKING_BUFFER_BEFORE', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_BOOKING_BUFFER_AFTER', '0');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_BOOKING_STEP', '30');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_BOOKING_HOLD_MINUTES', '15');
INSERT IGNORE INTO {prefix}bs_store_configuration (name, value) VALUES ('BS_BOOKING_CANCEL_HOURS', '24');
