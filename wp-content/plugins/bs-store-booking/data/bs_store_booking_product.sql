-- Booking settings of a store product (Model\BookingProduct); one row per product, keyed by id_product.
-- Durations, steps, buffers and lead time are minutes; window_days is how far ahead customers may book (0 = no limit).
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_booking_product (
  id_booking_product int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_product int(10) unsigned NOT NULL,
  is_bookable tinyint(1) NOT NULL DEFAULT 0,
  duration_mode varchar(8) NOT NULL DEFAULT 'fixed',
  duration_min int(10) unsigned NOT NULL DEFAULT 60,
  duration_max int(10) unsigned NOT NULL DEFAULT 60,
  slot_step_min int(10) unsigned NOT NULL DEFAULT 30,
  buffer_before_min int(10) unsigned NOT NULL DEFAULT 0,
  buffer_after_min int(10) unsigned NOT NULL DEFAULT 0,
  price_unit varchar(8) NOT NULL DEFAULT 'booking',
  capacity int(10) unsigned NOT NULL DEFAULT 1,
  lead_time_min int(10) unsigned NOT NULL DEFAULT 0,
  window_days int(10) unsigned NOT NULL DEFAULT 90,
  hold_minutes int(10) unsigned NOT NULL DEFAULT 15,
  date_upd datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_booking_product),
  UNIQUE KEY id_product (id_product)
) {charset_collate};
