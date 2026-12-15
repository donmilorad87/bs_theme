-- Groups a customer belongs to (the default group is one of them).
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_customer_group (
  id_customer int(10) unsigned NOT NULL,
  id_group int(10) unsigned NOT NULL,
  PRIMARY KEY  (id_customer,id_group),
  KEY id_group (id_group)
) {charset_collate};
