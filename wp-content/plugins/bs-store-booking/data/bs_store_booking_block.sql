-- Times the shop owner blocks on the calendar (Model\BookingBlock); id_product 0 = every bookable product.
-- date_start and date_end are local times of the site's time zone, as typed in the form.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_booking_block (
  id_booking_block int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_product int(10) unsigned NOT NULL DEFAULT 0,
  date_start datetime NOT NULL,
  date_end datetime NOT NULL,
  note varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (id_booking_block),
  KEY id_product (id_product,date_start)
) {charset_collate};
