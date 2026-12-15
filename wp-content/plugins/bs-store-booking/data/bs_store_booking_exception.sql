-- Dates with other opening hours (Model\BookingException): closed, or special hours ("10:00-14:00, 15:00-16:00")
-- that replace the weekly hours from date_from to date_to (empty date_to = one day). Dates in the site's time zone.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_booking_exception (
  id_booking_exception int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_product int(10) unsigned NOT NULL,
  date_from date NOT NULL,
  date_to date DEFAULT NULL,
  closed tinyint(1) NOT NULL DEFAULT 1,
  hours varchar(255) NOT NULL DEFAULT '',
  note varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (id_booking_exception),
  KEY id_product (id_product,date_from)
) {charset_collate};
