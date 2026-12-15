-- Payment methods limited to chosen countrys (id_country). A method with no row here is offered for every country.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_payment_country (
  method varchar(64) NOT NULL,
  id_country int(10) unsigned NOT NULL,
  PRIMARY KEY  (method,id_country)
) {charset_collate};
