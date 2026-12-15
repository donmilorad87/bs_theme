-- What a webservice key may do: one row per resource and HTTP method.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_webservice_permission (
  id_webservice_permission int(10) unsigned NOT NULL AUTO_INCREMENT,
  id_webservice_account int(10) unsigned NOT NULL,
  resource varchar(50) NOT NULL,
  method varchar(6) NOT NULL,
  PRIMARY KEY  (id_webservice_permission),
  UNIQUE KEY permission (id_webservice_account,resource,method)
) {charset_collate};
