-- Webservice keys. Only the SHA-256 hash of a key is stored; the key itself is shown once, when it is created.
-- {prefix} and {charset_collate} are filled in by Database\Migrator. dbDelta format: one column per line, two spaces after PRIMARY KEY.
CREATE TABLE {prefix}bs_store_webservice_account (
  id_webservice_account int(10) unsigned NOT NULL AUTO_INCREMENT,
  key_hash char(64) NOT NULL,
  description text,
  active tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY  (id_webservice_account),
  UNIQUE KEY key_hash (key_hash)
) {charset_collate};
