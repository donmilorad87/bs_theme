-- Payment methods limited to chosen currencys (id_currency). A method with no row here is offered for every currency.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_payment_currency (
  method varchar(64) NOT NULL,
  id_currency int(10) unsigned NOT NULL,
  PRIMARY KEY  (method,id_currency)
) {charset_collate};
