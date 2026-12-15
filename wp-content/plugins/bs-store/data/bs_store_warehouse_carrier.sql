-- Carriers that can ship from a warehouse. id_carrier holds the carrier's id_reference, so the link survives edits of the carrier (as in thirty bees).
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_warehouse_carrier (
  id_warehouse int(10) unsigned NOT NULL,
  id_carrier int(10) unsigned NOT NULL,
  PRIMARY KEY  (id_warehouse,id_carrier),
  KEY id_carrier (id_carrier)
) {charset_collate};
