-- Payment methods limited to chosen groups (id_group). A method with no row here is offered for every group.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_payment_group (
  method varchar(64) NOT NULL,
  id_group int(10) unsigned NOT NULL,
  PRIMARY KEY  (method,id_group)
) {charset_collate};
