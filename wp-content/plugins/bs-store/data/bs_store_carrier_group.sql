-- Customer groups that may choose a carrier.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_carrier_group (
  id_carrier int(10) unsigned NOT NULL,
  id_group int(10) unsigned NOT NULL,
  PRIMARY KEY  (id_carrier,id_group)
) {charset_collate};
