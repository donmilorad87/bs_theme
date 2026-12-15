-- Weekly opening hours of a bookable product (Model\BookingRule): one row per range, weekday 1 = Monday … 7 = Sunday.
-- Times are "HH:MM" in the site's time zone; 24:00 may end a range.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_booking_rule (
  id_booking_rule int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_product int(10) unsigned NOT NULL,
  weekday tinyint(1) unsigned NOT NULL,
  time_from char(5) NOT NULL DEFAULT '00:00',
  time_to char(5) NOT NULL DEFAULT '00:00',
  PRIMARY KEY  (id_booking_rule),
  KEY id_product (id_product,weekday)
) {charset_collate};
