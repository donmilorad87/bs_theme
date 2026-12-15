-- Payment methods limited to chosen carriers (id_reference). A method with no row here is offered for every carrier.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_payment_carrier (
  method varchar(64) NOT NULL,
  id_reference int(10) unsigned NOT NULL,
  PRIMARY KEY  (method,id_reference)
) {charset_collate};
