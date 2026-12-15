-- Weight ranges of a carrier: from delimiter1 (included) to delimiter2 (excluded).
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_range_weight (
  id_range_weight int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_carrier int(10) unsigned NOT NULL,
  delimiter1 decimal(20,6) NOT NULL,
  delimiter2 decimal(20,6) NOT NULL,
  PRIMARY KEY  (id_range_weight),
  UNIQUE KEY id_carrier (id_carrier,delimiter1,delimiter2)
) {charset_collate};
