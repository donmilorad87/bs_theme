-- Bookings (Model\Booking): held while in a cart, confirmed by an order, cancelled with it, completed after the end.
-- Times are UTC: date_start / date_end of the booking, occupied_start / occupied_end with its buffers, hold_expires.
-- id_customization is the cart personalisation row that shows the booking in the cart, the order and the emails.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_booking (
  id_booking int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_product int(10) unsigned NOT NULL,
  id_product_attribute int(10) unsigned NOT NULL DEFAULT 0,
  id_cart int(10) unsigned NOT NULL DEFAULT 0,
  id_order int(10) unsigned NOT NULL DEFAULT 0,
  id_customer int(10) unsigned NOT NULL DEFAULT 0,
  id_customization int(10) unsigned NOT NULL DEFAULT 0,
  date_start datetime NOT NULL,
  date_end datetime NOT NULL,
  occupied_start datetime NOT NULL,
  occupied_end datetime NOT NULL,
  status varchar(10) NOT NULL DEFAULT 'held',
  hold_expires datetime DEFAULT NULL,
  units int(10) unsigned NOT NULL DEFAULT 1,
  total_tax_excl decimal(20,6) NOT NULL DEFAULT 0.000000,
  total_tax_incl decimal(20,6) NOT NULL DEFAULT 0.000000,
  date_add datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_upd datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY  (id_booking),
  KEY id_product_time (id_product,occupied_start,occupied_end),
  KEY id_cart (id_cart),
  KEY id_order (id_order),
  KEY id_customer (id_customer)
) {charset_collate};
